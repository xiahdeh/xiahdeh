<?php

namespace Modules\Admin\Tests;

use Composer\InstalledVersions;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Modules\Accounts\Domain\Factories\UserFactory;
use Modules\Admin\Console\Heartbeat;
use Modules\Admin\Domain\Actions\CancelInstall;
use Modules\Admin\Domain\Actions\CheckForUpdate;
use Modules\Admin\Domain\Actions\CheckPackages;
use Modules\Admin\Domain\Actions\QueueInstall;
use Modules\Admin\Domain\Actions\QueueRollback;
use Modules\Admin\Domain\Models\AdminLog;
use Modules\Admin\Domain\Notifications\SecurityAdvisoryFound;
use Modules\Admin\Domain\Notifications\UpdateFinished;
use Modules\Admin\Domain\Support\ReleaseInfo;
use Modules\Admin\Domain\Updates\Installer;
use Modules\Admin\Domain\Updates\LaravelSiteOperations;
use Modules\Admin\Domain\Updates\PackageMonitor;
use Modules\Admin\Domain\Updates\PackageReport;
use Modules\Admin\Domain\Updates\ReleaseFeed;
use Modules\Admin\Domain\Updates\ReleaseSignature;
use Modules\Admin\Domain\Updates\UpdatePaths;
use Modules\Admin\Domain\Updates\UpdatePreflight;
use Modules\Admin\Domain\Updates\UpdateRefused;
use Modules\Admin\Domain\Updates\UpdateSettings;
use Modules\Admin\Domain\Updates\UpdateState;
use Modules\Admin\Http\Livewire\EcosystemPanel;
use Modules\Admin\Http\Livewire\UpdatesPage;
use Modules\Admin\Tests\Support\FakeSiteOperations;
use Tests\TestCase;
use ZipArchive;

/** Detection of a dropped package, queueing and the automatic mode of the update system (the file work itself: InstallerTest). */
class UpdateSystemTest extends TestCase
{
    use RefreshDatabase;

    private const INSTALLED = '2026.01.01.0100';

    private const NEXT = '2026.02.01.0100';

    private string $dir;

    private string $private;

    private string $public;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = sys_get_temp_dir().DIRECTORY_SEPARATOR.'xiahdeh-updates-'.bin2hex(random_bytes(4));
        mkdir($this->dir);
        [$this->private, $this->public] = ReleaseSignature::generateKeyPair(2048);

        $this->app->instance(UpdatePaths::class, new UpdatePaths($this->dir));
        $this->app->instance(ReleaseSignature::class, new ReleaseSignature($this->public));
        $this->installedRelease(self::INSTALLED);
        $this->cronIsRunning();
    }

    protected function tearDown(): void
    {
        $this->remove($this->dir);
        parent::tearDown();
    }

    private function installedRelease(?string $id): void
    {
        $file = $this->dir.DIRECTORY_SEPARATOR.'installed-release.json';
        @unlink($file);
        if ($id !== null) {
            file_put_contents($file, json_encode(['id' => $id, 'type' => 'minor', 'built_at' => now()->toIso8601String(), 'audit' => null]));
        }
        $this->app->instance(ReleaseInfo::class, new ReleaseInfo($file));
    }

    private function cronIsRunning(): void
    {
        Cache::forever(Heartbeat::CACHE_KEY, ['at' => now()->timestamp, 'php' => PHP_VERSION, 'memory' => '256M']);
    }

    /** @return array{0: string, 1: string} the bytes of a release zip and its signature file */
    private function package(string $id = self::NEXT, string $type = 'minor', ?string $privateKey = null): array
    {
        $path = $this->dir.DIRECTORY_SEPARATOR.'build-'.$id.'.zip';
        @unlink($path);
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::CREATE);
        $zip->addFromString('app/a.php', 'new');
        $zip->addFromString('release.json', json_encode(['id' => $id, 'type' => $type]));
        $zip->close();

        return [(string) file_get_contents($path), ReleaseSignature::sign($path, $id, $type, $privateKey ?? $this->private)];
    }

    /** Puts a release (zip and signature) in the incoming folder, as dropping it by FTP does. */
    private function announce(string $id = self::NEXT, string $type = 'minor', ?string $privateKey = null, ?string $bytes = null): void
    {
        [$zipBytes, $signature] = $this->package($id, $type, $privateKey);
        $paths = app(UpdatePaths::class);
        $paths->ensure();
        file_put_contents($paths->packagePath($id), $bytes ?? $zipBytes);
        file_put_contents($paths->signaturePath($id), $signature);
    }

    private function state(): array
    {
        return app(UpdateState::class)->get();
    }

    public function test_a_signed_package_in_the_incoming_folder_is_announced(): void
    {
        $this->announce(type: 'patch');

        $this->assertTrue(app(CheckForUpdate::class)());

        $available = $this->state()['available'];
        $this->assertSame(self::NEXT, $available['id']);
        $this->assertSame('patch', $available['type']);
        $this->assertArrayNotHasKey('zip_url', $available, 'nothing is fetched from the internet any more');
    }

    public function test_an_older_forged_or_tampered_package_announces_nothing(): void
    {
        $check = app(CheckForUpdate::class);
        $paths = app(UpdatePaths::class);

        $this->announce('2025.01.01.0100'); // older than the installed release
        $this->assertFalse($check());
        $this->assertNull($this->state()['available']);
        @unlink($paths->packagePath('2025.01.01.0100'));
        @unlink($paths->signaturePath('2025.01.01.0100'));

        $this->announce(privateKey: ReleaseSignature::generateKeyPair(2048)[0]); // signed by anyone else
        $this->assertFalse($check());
        $this->assertNull($this->state()['available'], 'a package signed by anyone else is ignored');

        $this->announce(bytes: 'not the signed package'); // bytes changed after signing
        $this->assertFalse($check());

        $this->announce();
        @unlink($paths->signaturePath(self::NEXT)); // no signature at all
        $this->assertFalse($check());

        $this->announce();
        $this->assertTrue($check(), 'the right package, signed by the owner, is accepted');
    }

    public function test_an_install_is_queued_only_when_every_guard_agrees(): void
    {
        $admin = UserFactory::new()->admin()->create();
        $queue = app(QueueInstall::class);

        $this->refuses(fn () => $queue($admin), 'No update is announced'); // nothing announced

        $this->announce();
        app(CheckForUpdate::class)();
        @unlink(app(UpdatePaths::class)->packagePath(self::NEXT));
        $this->refuses(fn () => $queue($admin), 'incoming');

        $this->announce();
        $this->installedRelease(null);
        $this->refuses(fn () => $queue($admin), 'development copy');

        $this->installedRelease('2027.01.01.0100'); // already newer than the announced one
        $this->refuses(fn () => $queue($admin), 'not newer');

        $this->installedRelease(self::INSTALLED);
        Cache::forget(Heartbeat::CACHE_KEY);
        $this->refuses(fn () => $queue($admin), 'cron');

        $this->cronIsRunning();
        $queue($admin);
        $state = $this->state();
        $this->assertSame(UpdateState::QUEUED, $state['status']);
        $this->assertSame('install', $state['command']);
        $this->assertSame(self::NEXT, $state['target']['id']);
        $this->assertSame($admin->email, $state['requested_by']);
        $this->assertTrue(AdminLog::query()->where('action', 'system.update_queued')->where('admin_id', $admin->id)->exists());

        $this->refuses(fn () => $queue($admin), 'already under way');

        app(CancelInstall::class)($admin);
        $this->assertSame(UpdateState::IDLE, $this->state()['status']);
        $this->refuses(fn () => app(CancelInstall::class)($admin), 'Nothing is waiting');
    }

    public function test_a_package_that_stopped_verifying_is_not_queued(): void
    {
        $this->announce();
        app(CheckForUpdate::class)();
        $paths = app(UpdatePaths::class);
        file_put_contents($paths->packagePath(self::NEXT), 'swapped after it was announced');

        $this->refuses(fn () => app(QueueInstall::class)(UserFactory::new()->admin()->create()), 'signature');
    }

    public function test_the_automatic_mode_queues_only_the_allowed_types(): void
    {
        $settings = app(UpdateSettings::class);

        foreach ([[UpdateSettings::OFF, 'patch', false], [UpdateSettings::PATCH, 'minor', false], [UpdateSettings::PATCH, 'patch', true], [UpdateSettings::ALL, 'major', true]] as [$mode, $type, $queued]) {
            app(UpdateState::class)->change(fn (array $s) => [...$s, 'status' => UpdateState::IDLE, 'available' => null, 'target' => null]);
            @unlink(app(UpdatePaths::class)->packagePath(self::NEXT));
            @unlink(app(UpdatePaths::class)->signaturePath(self::NEXT));
            $settings->setMode($mode);
            $this->announce(type: $type);

            $this->artisan('xiahdeh:updates:check');

            $this->assertSame($queued, $this->state()['status'] === UpdateState::QUEUED, "{$mode} / {$type}");
            $this->assertSame($queued, $this->state()['auto'] ?? false);
        }
    }

    public function test_a_rollback_is_offered_only_when_a_backup_exists(): void
    {
        $admin = UserFactory::new()->admin()->create();
        $rollback = app(QueueRollback::class);
        $this->assertNull($rollback->target());

        $paths = app(UpdatePaths::class);
        $paths->ensure();
        file_put_contents($paths->backupPath('2025.12.01.0100'), 'zip');
        app(UpdateState::class)->change(fn (array $s) => [...$s, 'status' => UpdateState::DONE, 'from' => '2025.12.01.0100']);

        $this->assertSame('2025.12.01.0100', $rollback->target());
        $rollback($admin);
        $this->assertSame('rollback', $this->state()['command']);
        $this->assertSame('2025.12.01.0100', $this->state()['target']['id']);
        $this->assertTrue(AdminLog::query()->where('action', 'system.update_rollback_queued')->exists());
    }

    public function test_the_page_is_closed_to_members_and_changes_the_automatic_mode(): void
    {
        $this->actingAs(UserFactory::new()->create())->get(route('admin.system'))->assertForbidden();
        Livewire::actingAs(UserFactory::new()->create())->test(UpdatesPage::class)->assertForbidden();

        $admin = UserFactory::new()->admin()->create();
        $this->actingAs($admin)->get(route('admin.system'))->assertOk()->assertSee(__('Install by itself'));

        Livewire::actingAs($admin)->test(UpdatesPage::class)
            ->set('mode', 'patch')->assertSet('mode', 'patch')
            ->set('mode', 'everything-now')->assertSet('mode', 'patch', 'an unknown choice is refused and the saved one is shown');
        $this->assertSame(UpdateSettings::PATCH, app(UpdateSettings::class)->mode());
        $this->assertTrue(AdminLog::query()->where('action', 'system.update_mode_changed')->exists());
    }

    public function test_the_page_asks_before_it_installs_and_shows_refusals_as_messages(): void
    {
        $admin = UserFactory::new()->admin()->create();

        Livewire::actingAs($admin)->test(UpdatesPage::class)
            ->call('checkNow')->assertDispatched('toast', message: __('No new release found.'), type: 'warning')
            ->call('install')->assertDispatched('toast', message: __('No update is announced.'), type: 'error');

        $this->announce();
        Livewire::actingAs($admin)->test(UpdatesPage::class)
            ->call('checkNow')->assertDispatched('toast', message: __('A new release is ready to install.'), type: 'success')
            ->assertSee(__('Signature verified: ready to install.'))
            ->assertSeeHtml('wire:click="install"')   // the button is there, right under the release
            ->call('install')->assertDispatched('toast', message: __('Installation started. The page reloads when it is over.'), type: 'success')
            ->assertDispatched('update-advance');   // the page then does the steps at once instead of waiting for the scheduler
        $this->assertSame(UpdateState::QUEUED, $this->state()['status']);
    }

    public function test_when_the_server_cannot_install_yet_the_button_is_disabled_and_says_why(): void
    {
        $this->announce();
        Cache::forget(Heartbeat::CACHE_KEY);   // no sign of the cron: the preflight refuses

        Livewire::actingAs(UserFactory::new()->admin()->create())->test(UpdatesPage::class)
            ->call('checkNow')
            ->assertSee('This server cannot install it yet')->assertSee('Scheduler')
            ->assertDontSeeHtml('wire:click="install"');
    }

    public function test_the_system_page_shows_the_release_waiting_with_its_install_button(): void
    {
        $this->announce();
        app(CheckForUpdate::class)();

        $this->actingAs(UserFactory::new()->admin()->create())->get(route('admin.system'))->assertOk()
            ->assertSee('ready to install')->assertSeeHtml('wire:click="install"');
    }

    public function test_the_advance_address_does_the_next_step_for_administrators_only_and_even_in_maintenance(): void
    {
        $url = route('admin.updates.advance');
        $this->postJson($url)->assertUnauthorized();
        $this->actingAs(UserFactory::new()->create())->postJson($url)->assertForbidden();
        $this->actingAs(UserFactory::new()->create())->postJson($url)->assertForbidden();

        $admin = UserFactory::new()->admin()->create();
        $this->actingAs($admin)->postJson($url)->assertOk()->assertExactJson(['step' => null, 'status' => 'idle', 'error' => null]);   // nothing waits: nothing happens

        // The site is in maintenance (the first step does that): the second step still gets through.
        Artisan::call('down');
        try {
            $this->actingAs($admin)->postJson($url)->assertOk();
        } finally {
            Artisan::call('up');
        }
    }

    public function test_the_advance_address_runs_the_waiting_installation_step_by_step(): void
    {
        $this->announce();
        app(CheckForUpdate::class)();
        $admin = UserFactory::new()->admin()->create();
        app(QueueInstall::class)($admin);
        $this->assertSame(UpdateState::QUEUED, $this->state()['status']);

        // Never against the real project: the installer works on an empty stand-in folder (no release.json: it refuses and puts nothing anywhere).
        $root = sys_get_temp_dir().DIRECTORY_SEPARATOR.'xiahdeh-adv-'.uniqid();
        mkdir($root);
        $this->app->instance(Installer::class, new Installer(app(UpdatePaths::class), app(UpdateState::class), new FakeSiteOperations, app(ReleaseSignature::class), $root));

        $first = $this->actingAs($admin)->postJson(route('admin.updates.advance'))->assertOk()->json();
        $this->assertSame('failed', $first['step'], 'the first call does the first step at once (here refused: the stand-in folder is no installed release)');
        $this->assertNotSame(UpdateState::QUEUED, $this->state()['status']);
        @rmdir($root);
    }

    public function test_a_release_that_is_not_newer_than_the_installed_one_is_not_offered(): void
    {
        $this->announce('2025.01.01.0100');   // older than the installed release

        Livewire::actingAs(UserFactory::new()->admin()->create())->test(UpdatesPage::class)
            ->assertDontSeeHtml('wire:click="install"')->assertSee('Up to date');
    }

    public function test_the_preflight_blocks_what_would_make_an_installation_unsafe(): void
    {
        $this->assertNull(app(UpdatePreflight::class)->blocking());

        $this->app->instance(ReleaseSignature::class, new ReleaseSignature(null));
        $this->assertSame(__('Signature key'), app(UpdatePreflight::class)->blocking()?->label);

        $this->app->instance(ReleaseSignature::class, new ReleaseSignature($this->public));
        Cache::put(Heartbeat::CACHE_KEY, ['at' => now()->subHour()->timestamp, 'php' => PHP_VERSION, 'memory' => '256M']);
        $this->assertSame(__('Scheduler'), app(UpdatePreflight::class)->blocking()?->label);

        Cache::put(Heartbeat::CACHE_KEY, ['at' => now()->timestamp, 'php' => '8.2.0', 'memory' => '256M']);
        $this->assertSame(__('PHP of the cron'), app(UpdatePreflight::class)->blocking()?->label, 'the cron must run a PHP the new code supports');
    }

    public function test_the_schedule_checks_for_a_release_at_every_pass_then_runs_the_updater(): void
    {
        $events = collect(app(Schedule::class)->events())->map(fn ($event) => $event->command.' @ '.$event->expression)->values();

        // No hour: every pass of the scheduler looks in the incoming folder, and what it queues is started in the same pass.
        $check = $events->search(fn ($e) => str_contains($e, 'xiahdeh:updates:check') && str_ends_with($e, '* * * * *'));
        $run = $events->search(fn ($e) => str_contains($e, 'xiahdeh:updates:run') && str_ends_with($e, '* * * * *'));
        $this->assertNotFalse($check);
        $this->assertNotFalse($run);
        $this->assertLessThan($run, $check, 'the check comes before the runner');
        $this->assertTrue($events->contains(fn ($e) => str_contains($e, 'xiahdeh:heartbeat')));
    }

    public function test_the_update_mails_have_the_shape_of_the_other_mails_of_the_application(): void
    {
        $admin = UserFactory::new()->admin()->create(['name' => 'Quentin Durand']);

        foreach ([
            (new UpdateFinished('done', '2026.11.23.2', '2026.11.23.3', null))->toMail($admin),
            (new UpdateFinished('failed', '2026.11.23.2', '2026.11.23.3', 'Boom'))->toMail($admin),
            (new SecurityAdvisoryFound([['id' => 'PKSA-1', 'package' => 'acme/lib', 'installed' => '1.0.0', 'title' => 'Flaw', 'cve' => null, 'link' => null]]))->toMail($admin),
        ] as $mail) {
            $this->assertNull($mail->greeting, 'the greeting is added by the mail channel, like for every other notification');
            $this->assertSame('Open the System page', $mail->actionText);
            $this->assertSame(route('admin.system'), $mail->actionUrl, 'the updates are on the System page now');
        }
    }

    public function test_every_mail_wears_the_theme_of_the_application_and_speaks_the_language_of_the_site(): void
    {
        app()->setLocale('fr');
        $admin = UserFactory::new()->admin()->create(['name' => 'Quentin Durand']);

        $html = (new UpdateFinished('done', '2026.11.23.3', '2026.11.23.4', null))->toMail($admin)->render()->toHtml();

        $this->assertStringContainsString('#117db0', $html, 'the blue button of the brand, not the default black one');
        $this->assertStringContainsString('#f2f7ff', $html, 'the light blue page');
        $this->assertStringContainsString('Cordialement', $html);
        $this->assertStringContainsString('Tous droits réservés', $html);
        $this->assertStringContainsString('copiez l\'adresse ci-dessous', $html);
        $this->assertStringNotContainsString('Regards', $html);
        $this->assertStringNotContainsString('All rights reserved', $html);
        $this->assertStringNotContainsString('trouble clicking', $html);
    }

    public function test_the_mail_theme_is_where_the_release_script_will_ship_it(): void
    {
        $paths = (array) config('mail.markdown.paths');
        $theme = $paths[0].'/html/themes/'.config('mail.markdown.theme').'.css';
        $this->assertFileExists($theme);

        // The release script leaves out every folder of these names, wherever it is: the theme must not sit in one of them.
        preg_match('/\\$excludeDirs = @\\((.*?)\\)/', (string) file_get_contents(base_path('bin/release.ps1')), $found);
        $excluded = array_map(fn ($name) => trim($name, " '"), explode(',', $found[1] ?? ''));
        $this->assertNotEmpty($excluded);
        foreach (explode('/', str_replace('\\', '/', substr($theme, strlen(base_path()) + 1))) as $segment) {
            $this->assertNotContains($segment, $excluded, "the folder \"{$segment}\" is left out of the release ZIP");
        }
    }

    public function test_a_release_the_installer_already_gave_up_is_not_queued_again_by_itself(): void
    {
        $this->announce();
        app(CheckForUpdate::class)();
        app(UpdateSettings::class)->setMode(UpdateSettings::ALL);
        $id = app(UpdateState::class)->get()['available']['id'];
        app(UpdateState::class)->change(fn (array $s) => [...$s, 'status' => UpdateState::ROLLED_BACK, 'target' => ['id' => $id, 'type' => 'minor']]);

        $this->artisan('xiahdeh:updates:check')->assertSuccessful();

        $this->assertSame(UpdateState::ROLLED_BACK, $this->state()['status'], 'not queued again: an administrator may install it by hand');
    }

    public function test_package_advisories_and_new_versions_come_from_the_registry(): void
    {
        $installed = ltrim((string) InstalledVersions::getPrettyVersion('laravel/framework'), 'v');
        Http::swap(new HttpFactory);
        Http::fake([
            'packagist.org/api/security-advisories/*' => Http::response(['advisories' => [
                'laravel/framework' => [
                    ['advisoryId' => 'PKSA-hit', 'title' => 'Hits this version', 'cve' => 'CVE-2099-0001', 'link' => 'https://example.test/hit', 'affectedVersions' => '>=1.0.0,<999.0.0'],
                    ['advisoryId' => 'PKSA-old', 'title' => 'Fixed long ago', 'cve' => null, 'link' => 'javascript:alert(1)', 'affectedVersions' => '>=1.0.0,<2.0.0'],
                    ['advisoryId' => 'PKSA-garbage', 'title' => 'Unreadable range', 'affectedVersions' => 'whatever ~~'],
                ],
            ]]),
            'repo.packagist.org/p2/*' => Http::response(['packages' => ['laravel/framework' => [['version' => '99.0.0'], ['version' => '14.0.0-beta1'], ['version' => $installed], ['version' => 'dev-main']]]]),
        ]);

        $result = app(PackageMonitor::class)->check();

        $this->assertCount(1, $result['advisories']);
        $this->assertSame('PKSA-hit', $result['advisories'][0]['id']);
        $this->assertSame($installed, $result['advisories'][0]['installed']);
        $this->assertSame('https://example.test/hit', $result['advisories'][0]['link']);
        $this->assertSame('99.0.0', $result['packages']['laravel/framework']['latest'], 'pre-releases and dev branches are not "latest"');
        $this->assertArrayNotHasKey('phpunit/phpunit', $result['packages'], 'development tools are not on the server');
    }

    public function test_administrators_hear_about_a_new_advisory_once_and_never_about_the_first_run(): void
    {
        Notification::fake();
        $admin = UserFactory::new()->admin()->create();
        $member = UserFactory::new()->create();
        $installed = ltrim((string) InstalledVersions::getPrettyVersion('laravel/framework'), 'v');
        $advisories = fn (array $ids) => Http::response(['advisories' => ['laravel/framework' => array_map(fn ($id) => ['advisoryId' => $id, 'title' => 'Flaw '.$id, 'affectedVersions' => '>=1.0.0,<999.0.0'], $ids)]]);
        $run = function (array $ids) use ($advisories): bool {
            Http::swap(new HttpFactory);
            Http::fake(['packagist.org/api/security-advisories/*' => $advisories($ids), 'repo.packagist.org/p2/*' => Http::response(['packages' => []])]);

            return app(CheckPackages::class)();
        };

        $this->assertTrue($run(['PKSA-1']));
        Notification::assertNothingSent(); // the first run only records what already exists
        $this->assertCount(1, app(PackageReport::class)->get()['advisories']);

        $run(['PKSA-1', 'PKSA-2']);
        Notification::assertSentTo($admin, SecurityAdvisoryFound::class, fn ($n) => count($n->advisories) === 1 && $n->advisories[0]['id'] === 'PKSA-2');
        Notification::assertNotSentTo($member, SecurityAdvisoryFound::class);

        $run(['PKSA-1', 'PKSA-2']);
        Notification::assertSentToTimes($admin, SecurityAdvisoryFound::class, 1);

        // the Security flaws fold of the System page lists them
        Livewire::actingAs($admin)->test(EcosystemPanel::class)->assertViewHas('advisories', fn (array $advisories) => count($advisories) >= 1);
        $this->assertNotEmpty($installed);
    }

    public function test_an_unreachable_registry_keeps_the_previous_answer(): void
    {
        app(PackageReport::class)->put(['checked_at' => 123, 'packages' => [], 'advisories' => [], 'announced' => []]);
        Http::swap(new HttpFactory);
        Http::fake(['*' => Http::response('down', 503)]);

        $this->assertFalse(app(CheckPackages::class)());
        $this->assertSame(123, app(PackageReport::class)->get()['checked_at']);
    }

    public function test_the_real_site_operations_close_reopen_and_check_the_site(): void
    {
        $site = new LaravelSiteOperations;

        try {
            $this->assertFalse($site->isDown());
            $this->assertNull($site->health(), 'a normally booted site is healthy');

            $bypass = $site->maintenanceOn();
            $this->assertTrue($site->isDown());
            $this->assertStringStartsWith(url('/'), (string) $bypass, 'the administrator keeps a secret way in');
            $site->maintenanceOff();
            $this->assertFalse($site->isDown());

            $site->clearCaches();
            $this->assertNull($site->health());
        } finally {
            Artisan::call('up'); // a maintenance file left behind would answer 503 to every later test
        }
    }

    /** @param callable(): mixed $call */
    private function refuses(callable $call, string $messageContains): void
    {
        try {
            $call();
            $this->fail("Expected a refusal containing \"{$messageContains}\".");
        } catch (UpdateRefused $e) {
            $this->assertStringContainsString($messageContains, $e->getMessage());
        }
    }

    /** @return array{0: string, 1: string} zip bytes and signature of a release, as published on GitHub */
    private function fakeRepository(string $id = self::NEXT, ?string $privateKey = null, array $zipAsset = [], string $zipLocation = 'https://release-assets.githubusercontent.com/zip', array $release = []): array
    {
        config(['xiahdeh.update.repo' => 'acme/site', 'xiahdeh.update.token' => 't0ken-secret']);
        [$zip, $sig] = $this->package($id, 'patch', $privateKey);
        Http::swap(new HttpFactory);
        Http::fake([
            'https://api.github.com/repos/acme/site/releases?*' => Http::response([$release + [
                'tag_name' => 'v'.$id, 'draft' => false, 'prerelease' => false,
                'assets' => [
                    $zipAsset + ['id' => 11, 'name' => 'xiahdeh-'.$id.'.zip', 'size' => strlen($zip)],
                    ['id' => 12, 'name' => 'xiahdeh-'.$id.'.zip.sig', 'size' => strlen($sig)],
                ],
            ]]),
            'https://api.github.com/repos/acme/site/releases/assets/11' => Http::response('', 302, ['Location' => $zipLocation]),
            'https://api.github.com/repos/acme/site/releases/assets/12' => Http::response('', 302, ['Location' => 'https://release-assets.githubusercontent.com/sig']),
            'https://release-assets.githubusercontent.com/zip' => Http::response($zip),
            'https://release-assets.githubusercontent.com/sig' => Http::response($sig),
            '*' => Http::response('unexpected', 500),
        ]);

        return [$zip, $sig];
    }

    public function test_a_release_published_on_github_is_downloaded_verified_and_announced(): void
    {
        $this->fakeRepository();

        $this->assertTrue(app(CheckForUpdate::class)(true));

        $this->assertSame(self::NEXT, $this->state()['available']['id']);
        $paths = app(UpdatePaths::class);
        $this->assertFileExists($paths->packagePath(self::NEXT));
        $this->assertFileExists($paths->signaturePath(self::NEXT));
        $this->assertSame([], glob($paths->incoming().'/*.part') ?: [], 'no temporary file is left');
        // The read-only token goes to the API, never to the download host.
        Http::assertSent(fn ($request) => str_starts_with($request->url(), 'https://api.github.com/') && $request->header('Authorization') === ['Bearer t0ken-secret']);
        Http::assertSent(fn ($request) => str_contains($request->url(), 'githubusercontent.com') && ! $request->hasHeader('Authorization'));
        // The file must be asked as a file: with the JSON type added next to it (headers merge by default) GitHub answers with the file's description instead.
        Http::assertSent(fn ($request) => str_contains($request->url(), '/releases/assets/11') && $request->header('Accept') === ['application/octet-stream']);
        $this->assertNotNull(app(ReleaseFeed::class)->status()['last_ok_at']);
    }

    public function test_a_download_that_is_not_signed_by_the_owner_is_deleted_and_reported(): void
    {
        $this->fakeRepository(privateKey: ReleaseSignature::generateKeyPair(2048)[0]);

        $this->assertFalse(app(CheckForUpdate::class)(true));

        $this->assertNull($this->state()['available']);
        $this->assertSame([], glob(app(UpdatePaths::class)->incoming().'/xiahdeh-*') ?: [], 'nothing unverified stays on the disk');
        $this->assertStringContainsString('valid signature', (string) app(ReleaseFeed::class)->status()['error']);
    }

    public function test_a_redirect_to_another_host_is_refused_and_never_followed(): void
    {
        $this->fakeRepository(zipLocation: 'https://evil.example.com/zip');

        $this->assertFalse(app(CheckForUpdate::class)(true));

        Http::assertNotSent(fn ($request) => str_contains($request->url(), 'evil.example.com'));
        $this->assertNull($this->state()['available']);
        $this->assertStringContainsString('not allowed', (string) app(ReleaseFeed::class)->status()['error']);
    }

    public function test_an_oversized_package_is_refused_before_it_is_downloaded(): void
    {
        $this->fakeRepository(zipAsset: ['size' => 900 * 1024 * 1024]);

        $this->assertFalse(app(CheckForUpdate::class)(true));

        Http::assertNotSent(fn ($request) => str_contains($request->url(), '/assets/11'));
        $this->assertStringContainsString('size', (string) app(ReleaseFeed::class)->status()['error']);
    }

    public function test_only_final_releases_named_like_a_version_and_newer_than_the_installed_one_count(): void
    {
        $this->fakeRepository(release: ['draft' => true]);
        $this->assertFalse(app(CheckForUpdate::class)(true), 'a draft is ignored');

        $this->fakeRepository(release: ['prerelease' => true]);
        $this->assertFalse(app(CheckForUpdate::class)(true), 'a pre-release is ignored');

        $this->fakeRepository(release: ['tag_name' => 'latest']);
        $this->assertFalse(app(CheckForUpdate::class)(true), 'a tag that is not a version is ignored');

        $this->fakeRepository('2025.01.01.0100');
        $this->assertFalse(app(CheckForUpdate::class)(true), 'an older release is ignored');
        Http::assertNotSent(fn ($request) => str_contains($request->url(), '/assets/'));
    }

    public function test_the_repository_is_not_asked_again_within_ten_minutes_except_by_the_check_button(): void
    {
        $this->fakeRepository();
        $check = app(CheckForUpdate::class);

        $check();
        $check();
        Http::assertSentCount(5);   // the list, then each file twice (address, then content): the second call stayed local

        $check(true);
        Http::assertSentCount(6);   // the button asks again (the package is already here: only the list)
    }

    public function test_without_a_repository_or_on_a_development_copy_nothing_is_fetched(): void
    {
        Http::fake();
        app(CheckForUpdate::class)(true);
        Http::assertNothingSent();

        $this->fakeRepository();
        $this->installedRelease(null);   // a development copy
        $this->assertFalse(app(CheckForUpdate::class)(true));
        Http::assertNothingSent();
    }

    public function test_a_silent_release_server_is_shown_on_the_page(): void
    {
        $admin = UserFactory::new()->admin()->create();
        config(['xiahdeh.update.repo' => 'acme/site']);
        Http::fake(['*' => Http::response('down', 500)]);

        Livewire::actingAs($admin)->test(UpdatesPage::class)
            ->assertSee('acme/site')
            ->assertSee(__('The release server has not answered for several days.'))
            ->call('checkNow')->assertDispatched('toast', type: 'error');
    }

    public function test_system_notifications_follow_the_administrators_choices(): void
    {
        $admin = UserFactory::new()->admin()->create(['name' => 'Quentin Durand']);
        $advisory = new SecurityAdvisoryFound([['id' => 'PKSA-1', 'package' => 'acme/lib', 'installed' => '1.0.0', 'title' => 'Flaw', 'cve' => null, 'link' => null]]);
        $update = new UpdateFinished('done', '2026.11.23.2', '2026.11.23.3', null);
        $builtIn = fn (object $n) => $n->via($admin->fresh());

        $this->assertSame(['database', 'mail'], $builtIn($advisory), 'default: bell and e-mail');

        $admin->setNotificationPreference('system_security', 'email', false);
        $this->assertSame(['database'], $builtIn($advisory));
        $this->assertSame(['database', 'mail'], $builtIn($update), 'the update category is separate');

        $admin->setNotificationPreference('system_updates', 'app', false);
        $this->assertSame(['mail'], $builtIn($update));

        // The bell entry is built from the mail and opens the System page.
        $admin->setNotificationPreference('system_security', 'email', true);
        $admin->fresh()->notify($advisory);
        $data = $admin->notifications()->first()->data;
        $this->assertSame('system_security', $data['category']);
        $this->assertSame(route('admin.system'), $data['url']);
    }

    private function remove(string $path): void
    {
        if (! is_dir($path)) {
            @unlink($path);

            return;
        }
        foreach (scandir($path) ?: [] as $item) {
            if ($item !== '.' && $item !== '..') {
                $this->remove($path.DIRECTORY_SEPARATOR.$item);
            }
        }
        @rmdir($path);
    }
}
