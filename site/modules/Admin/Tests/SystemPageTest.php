<?php

namespace Modules\Admin\Tests;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Modules\Accounts\Domain\Factories\UserFactory;
use Modules\Admin\Console\Heartbeat;
use Modules\Admin\Domain\Actions\SendTestEmail;
use Modules\Admin\Domain\Actions\SetMaintenanceMode;
use Modules\Admin\Domain\Models\AdminLog;
use Modules\Admin\Domain\Support\Check;
use Modules\Admin\Domain\Support\ReleaseInfo;
use Modules\Admin\Domain\Support\SystemStatus;
use Modules\Admin\Domain\Updates\LaravelSiteOperations;
use Modules\Admin\Domain\Updates\SiteOperations;
use Modules\Admin\Http\Livewire\SystemPage;
use Modules\Admin\Tests\Support\FakeSiteOperations;
use Modules\Core\Support\Version;
use Tests\TestCase;

/** Administration > System: read-only health of the installation plus a few safe actions, administrators only. */
class SystemPageTest extends TestCase
{
    use RefreshDatabase;

    private ?string $releaseFile = null;

    protected function tearDown(): void
    {
        // A maintenance file left behind would answer 503 to every later test.
        Artisan::call('up');
        if ($this->releaseFile !== null) {
            @unlink($this->releaseFile);
        }
        parent::tearDown();
    }

    /** @return array<string, Check> every line of the page, by its label */
    private function lines(): array
    {
        $lines = [];
        foreach (app(SystemStatus::class)->sections() as $checks) {
            foreach ($checks as $check) {
                $lines[$check->label] = $check;
            }
        }

        return $lines;
    }

    private function release(array $content): void
    {
        $this->releaseFile = sys_get_temp_dir().DIRECTORY_SEPARATOR.'xiahdeh-release-'.uniqid().'.json';
        file_put_contents($this->releaseFile, json_encode($content));
        $this->app->instance(ReleaseInfo::class, new ReleaseInfo($this->releaseFile));
    }

    public function test_only_administrators_open_the_page(): void
    {
        $this->get(route('admin.system'))->assertRedirect();
        $this->actingAs(UserFactory::new()->create())->get(route('admin.system'))->assertForbidden();
        $this->actingAs(UserFactory::new()->create())->get(route('admin.system'))->assertForbidden();

        $this->actingAs(UserFactory::new()->admin()->create())->get(route('admin.system'))
            ->assertOk()->assertSee('Laravel')->assertSee('PHP')->assertSee(__('Run the migrations'));
    }

    public function test_the_actions_are_closed_to_members_even_through_livewire(): void
    {
        Livewire::actingAs(UserFactory::new()->create())->test(SystemPage::class)->assertForbidden();
    }

    public function test_a_development_copy_is_reported_as_information_not_as_a_problem(): void
    {
        $lines = $this->lines();

        $this->assertNotSame(Check::BAD, $lines[__('Debug mode')]->status);
        $this->assertNotSame(Check::BAD, $lines[__('Scheduler')]->status);
        $this->assertNotSame(Check::BAD, $lines[__('E-mail')]->status);
        $this->assertSame(Check::OK, $lines[__('Database')]->status);
        $this->assertSame(Check::OK, $lines[__('Migrations')]->status);
    }

    public function test_production_settings_that_should_not_be_there_are_problems(): void
    {
        $this->app['env'] = 'production';
        config(['app.debug' => true, 'app.url' => 'http://example.test', 'session.secure' => false, 'mail.default' => 'log']);

        $lines = $this->lines();

        $this->assertSame(Check::BAD, $lines[__('Debug mode')]->status);
        $this->assertSame(Check::BAD, $lines[__('Secure address')]->status);
        $this->assertSame(Check::WARN, $lines[__('Secure cookies')]->status);
        $this->assertSame(Check::BAD, $lines[__('E-mail')]->status);
        $this->assertSame(Check::BAD, $lines[__('Scheduler')]->status, 'no heartbeat yet');
    }

    public function test_the_engine_is_asked_with_the_sites_key_in_the_header_the_engine_reads(): void
    {
        config(['xiahdeh.engine.url' => 'http://engine.test', 'xiahdeh.engine.key' => 'site-key']);
        $version = Version::current();
        Http::fake(function (Request $request) use (&$version) {
            return $request->hasHeader('X-API-Key', 'site-key')
                ? Http::response(['version' => $version, 'role' => 'admin'])
                : Http::response(['error' => 'unauthorized'], 401);
        });

        $this->assertSame(Check::OK, $this->lines()[__('Scan engine')]->status);

        $version = '2020.01.01';
        $this->assertSame(Check::WARN, $this->lines()[__('Scan engine')]->status, 'another version than the site');

        config(['xiahdeh.engine.key' => 'another-key']);
        $this->assertSame(Check::BAD, $this->lines()[__('Scan engine')]->status, 'the engine refuses a key it does not know');
    }

    public function test_the_heartbeat_tells_whether_the_cron_runs(): void
    {
        $this->app['env'] = 'production';

        $this->artisan('xiahdeh:heartbeat')->assertSuccessful();
        $this->assertSame(Check::OK, $this->lines()[__('Scheduler')]->status);

        Cache::forever(Heartbeat::CACHE_KEY, now()->subMinutes(30)->timestamp);
        $this->assertSame(Check::BAD, $this->lines()[__('Scheduler')]->status);
    }

    public function test_nothing_is_said_twice_on_the_page(): void
    {
        // The release block says the version and the release waiting; the Ecosystem folds say the vulnerabilities:
        // the status list has no "Application" section, no "Updates" line and no vulnerability line of its own.
        $this->assertArrayNotHasKey(__('Application'), app(SystemStatus::class)->sections());
        $this->assertArrayNotHasKey(__('Version'), $this->lines());
        $this->assertArrayNotHasKey(__('Updates'), $this->lines());
        $this->assertArrayNotHasKey(__('Known vulnerabilities'), $this->lines());
    }

    public function test_the_page_has_every_fold_closed_and_no_yellow_banner(): void
    {
        DB::table('migrations')->where('migration', 'like', '%create_admin_logs_table')->delete();   // a point to look at, still closed
        $this->release(['id' => '2026.11.23', 'type' => 'minor']);

        $page = $this->actingAs(UserFactory::new()->admin()->create())->get(route('admin.system'))->assertOk();

        $page->assertDontSee('need your attention')->assertDontSee('needs your attention')->assertDontSee('Everything looks fine');
        $this->assertSame(0, preg_match('/<details[^>]*\sopen[\s>=]/', $page->getContent()), 'every fold is closed when the page opens');
        $page->assertSee(__('Self-update'))->assertSee(__('Version :version', ['version' => Version::current()]));
    }

    public function test_the_version_of_a_release_is_its_id_and_never_carries_a_time(): void
    {
        $file = sys_get_temp_dir().DIRECTORY_SEPARATOR.'xiahdeh-release-'.uniqid().'.json';
        file_put_contents($file, json_encode(['id' => '2026.11.23']));

        $this->assertSame('2026.11.23', Version::release($file));
        file_put_contents($file, json_encode(['id' => '2026.11.23.2']));
        $this->assertSame('2026.11.23.2', Version::release($file), 'a second release of the day carries a counter');
        file_put_contents($file, json_encode(['id' => 'latest']));
        $this->assertNull(Version::release($file));
        @unlink($file);
        $this->assertNull(Version::release($file), 'a development copy has no release file');

        $script = (string) file_get_contents(base_path('bin/release.ps1'));
        $this->assertStringNotContainsString("ToString('yyyy.MM.dd.HHmm')", $script);
    }

    public function test_the_old_updates_address_leads_to_the_system_page(): void
    {
        $this->actingAs(UserFactory::new()->admin()->create())->get(route('admin.updates'))->assertRedirect('/administration/systeme');
    }

    public function test_a_migration_that_has_not_run_is_flagged(): void
    {
        DB::table('migrations')->where('migration', 'like', '%create_admin_logs_table')->delete();

        $this->assertSame(Check::WARN, $this->lines()[__('Migrations')]->status);
    }

    public function test_maintenance_mode_is_switched_from_the_page_and_journaled(): void
    {
        $admin = UserFactory::new()->admin()->create();

        $bypass = app(SetMaintenanceMode::class)($admin, true);
        $this->assertTrue(app()->isDownForMaintenance());
        $this->assertNotNull($bypass);
        $this->assertSame($bypass, app(SystemStatus::class)->maintenanceBypassUrl());

        $this->assertNull(app(SetMaintenanceMode::class)($admin, false));
        $this->assertFalse(app()->isDownForMaintenance());
        $this->assertTrue(AdminLog::query()->where('action', 'system.maintenance_on')->where('admin_id', $admin->id)->exists());
        $this->assertTrue(AdminLog::query()->where('action', 'system.maintenance_off')->exists());
    }

    public function test_the_safe_actions_run_and_are_journaled(): void
    {
        $admin = UserFactory::new()->admin()->create();
        // The real operations would write the caches of this test run into bootstrap/cache: a stand-in records the calls.
        $site = new FakeSiteOperations;
        $this->app->instance(SiteOperations::class, $site);
        Cache::forever(Heartbeat::CACHE_KEY, ['at' => now()->timestamp, 'php' => PHP_VERSION, 'memory' => '256M']);

        Livewire::actingAs($admin)->test(SystemPage::class)
            ->call('migrate')->assertDispatched('toast')
            ->call('retryJobs')->assertDispatched('toast')
            ->call('clearCaches')->assertDispatched('toast', message: __('Caches refreshed.'), type: 'success');

        $this->assertSame(['clear', 'rebuild'], $site->calls, 'the caches are emptied then built again');
        $this->assertNotNull(Heartbeat::last(), 'the scheduler heartbeat lives in the cache: it must survive');
        $this->assertTrue(AdminLog::query()->where('action', 'system.caches_cleared')->exists());
        $this->assertFalse(AdminLog::query()->where('action', 'system.migrated')->exists(), 'nothing was pending');
    }

    public function test_the_installers_cache_clearing_keeps_the_scheduler_heartbeat(): void
    {
        $beat = ['at' => now()->subMinutes(7)->timestamp, 'php' => PHP_VERSION, 'memory' => '256M'];
        Cache::forever(Heartbeat::CACHE_KEY, $beat);

        (new LaravelSiteOperations)->clearCaches();   // what every installation does: it empties the cache the heartbeat lives in

        $this->assertSame($beat, Heartbeat::last(), 'a 15-minute scheduler must not look stopped after an update');
    }

    public function test_failed_jobs_are_listed_with_what_failed_and_why(): void
    {
        DB::table('failed_jobs')->insert(['uuid' => 'abc-123', 'connection' => 'database', 'queue' => 'default', 'payload' => json_encode(['displayName' => 'App\\Jobs\\SendTheThing']), 'exception' => "RuntimeException: boom in the mailer\n#0 trace", 'failed_at' => now()]);

        $this->actingAs(UserFactory::new()->admin()->create())->get(route('admin.system'))->assertOk()
            ->assertSee('SendTheThing')->assertSee('RuntimeException: boom in the mailer')->assertSee('Retry the failed jobs');
    }

    public function test_putting_the_site_in_maintenance_keeps_the_administrator_on_the_page(): void
    {
        Livewire::actingAs(UserFactory::new()->admin()->create())->test(SystemPage::class)->call('toggleMaintenance')->assertNoRedirect()->assertDispatched('toast');

        $bypass = collect(Cookie::getQueuedCookies())->first(fn ($cookie) => $cookie->getName() === 'laravel_maintenance');
        $this->assertNotNull($bypass, 'the bypass cookie rides on the response that switches the site off');
    }

    public function test_the_test_email_goes_to_the_administrator_only(): void
    {
        config(['mail.default' => 'array']);
        $admin = UserFactory::new()->admin()->create(['email' => 'boss@example.test']);

        app(SendTestEmail::class)($admin);

        $sent = app('mail.manager')->mailer('array')->getSymfonyTransport()->messages();
        $this->assertCount(1, $sent);
        $this->assertSame('boss@example.test', $sent[0]->getOriginalMessage()->getTo()[0]->getAddress());
        $this->assertTrue(AdminLog::query()->where('action', 'system.test_email_sent')->exists());
    }

    public function test_every_module_is_listed_with_its_state(): void
    {
        $lines = $this->lines();

        $this->assertSame(Check::OK, $lines['Core']->status);
        $this->assertSame(Check::OK, $lines['Admin']->status);
    }

    public function test_every_fold_lists_its_lines_in_alphabetical_order(): void
    {
        $admin = UserFactory::new()->admin()->create();

        $html = Livewire::actingAs($admin)->test(SystemPage::class)->html();

        // Modules fold: Accounts, Admin, Core, Notifications, Scans, whatever the order the registry gives them.
        preg_match_all('#<strong>(Accounts|Admin|Core|Notifications|Scans)</strong>#', $html, $found);
        $names = $found[1];
        $sorted = $names;
        sort($sorted, SORT_NATURAL | SORT_FLAG_CASE);
        $this->assertGreaterThan(1, count($names));
        $this->assertSame($sorted, $names);
    }
}
