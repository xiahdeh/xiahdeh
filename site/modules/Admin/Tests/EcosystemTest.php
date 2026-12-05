<?php

namespace Modules\Admin\Tests;

use Composer\InstalledVersions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Modules\Accounts\Domain\Factories\UserFactory;
use Modules\Admin\Domain\Updates\UpdatePaths;
use Modules\Admin\Http\Livewire\EcosystemPanel;
use Modules\Core\Support\Tabs;
use Tests\TestCase;

/** Administration > System > Ecosystem: versions and known flaws, asked of the outside world only while the screen is open. */
class EcosystemTest extends TestCase
{
    use RefreshDatabase;

    private string $tmp;

    protected function setUp(): void
    {
        parent::setUp();
        $this->tmp = sys_get_temp_dir().DIRECTORY_SEPARATOR.'xiahdeh-eco-test-'.uniqid();
        $this->app->instance(UpdatePaths::class, new UpdatePaths($this->tmp));
        Http::swap(new HttpFactory);
        $installed = ltrim((string) InstalledVersions::getPrettyVersion('laravel/framework'), 'v');
        Http::fake([
            'packagist.org/api/security-advisories/*' => Http::response(['advisories' => ['laravel/framework' => [
                ['advisoryId' => 'PKSA-hit', 'title' => 'Hits this version', 'cve' => 'CVE-2099-0001', 'link' => 'https://example.test/hit', 'affectedVersions' => '>=1.0.0,<999.0.0'],
            ]]]),
            'repo.packagist.org/p2/*' => Http::response(['packages' => ['laravel/framework' => [['version' => '99.0.0'], ['version' => $installed]]]]),
        ]);
    }

    protected function tearDown(): void
    {
        Artisan::call('up');
        foreach (glob($this->tmp.'/{,.}*', GLOB_BRACE) ?: [] as $file) {
            is_file($file) && @unlink($file);
        }
        @rmdir($this->tmp);
        parent::tearDown();
    }

    private function registryRequests(): int
    {
        return Http::recorded(fn (Request $request) => str_contains($request->url(), 'packagist.org'))->count();
    }

    public function test_the_system_page_is_one_card_release_then_actions_then_folds_without_asking_anybody(): void
    {
        $page = $this->actingAs(UserFactory::new()->admin()->create())->get(route('admin.system'))->assertOk();

        $html = $page->getContent();
        $positions = array_map(fn (string $title) => strpos($html, $title), ['data-live="updates"', __('Run the migrations'), '>'.__('Security').'<', '>Versions<']);
        $this->assertNotContains(false, $positions);
        $sorted = $positions;
        sort($sorted);
        $this->assertSame($sorted, $positions, 'the release block, then the actions, then the folds with the ecosystem at the end');
        $this->assertSame(0, $this->registryRequests(), 'the registry is only asked once the screen is open and asks for it');
    }

    public function test_system_comes_first_and_journal_last_among_the_tabs(): void
    {
        $this->actingAs(UserFactory::new()->admin()->create())->get(route('administration'))->assertRedirect(route('admin.system'));

        $this->actingAs(UserFactory::new()->admin()->create());
        $labels = array_column(app(Tabs::class)->tabs('admin'), 'label');
        $this->assertSame('System', $labels[0]);
        $this->assertSame('Journal', end($labels));
        $this->assertNotContains('Updates', $labels, 'the updates are part of the System page');
    }

    public function test_opening_the_panel_asks_the_registry_and_shows_versions_and_flaws(): void
    {
        Livewire::actingAs(UserFactory::new()->admin()->create())->test(EcosystemPanel::class)
            ->call('load')
            ->assertSet('loaded', true)
            ->assertSet('unreachable', false)
            ->assertSee('Hits this version')
            ->assertSee('99.0.0')
            ->assertSee('Laravel');

        $this->assertGreaterThan(0, $this->registryRequests());
    }

    public function test_a_recent_answer_is_reused_until_refresh_is_pressed(): void
    {
        $panel = Livewire::actingAs(UserFactory::new()->admin()->create())->test(EcosystemPanel::class)->call('load');
        $after = $this->registryRequests();

        $panel->call('load');
        $this->assertSame($after, $this->registryRequests(), 'less than ten minutes old: nothing is asked again');

        $panel->call('refresh');
        $this->assertGreaterThan($after, $this->registryRequests());
    }

    public function test_an_unreachable_registry_is_said_by_a_message_when_refreshing_and_the_last_known_figures_stay(): void
    {
        Http::swap(new HttpFactory);
        Http::fake(['*' => Http::response('', 500)]);

        // No standing note on the page any more: the Refresh button answers with a message.
        Livewire::actingAs(UserFactory::new()->admin()->create())->test(EcosystemPanel::class)
            ->call('load')
            ->assertSet('unreachable', true)
            ->assertDontSee('could not be reached')->assertDontSee('asked only while this screen is open')
            ->call('refresh')->assertDispatched('toast', message: __('The package registry could not be reached.'), type: 'error');
    }

    public function test_the_panel_is_closed_to_members(): void
    {
        Livewire::actingAs(UserFactory::new()->create())->test(EcosystemPanel::class)->assertForbidden();
    }

    public function test_the_nightly_update_check_no_longer_asks_the_package_registry(): void
    {
        $this->artisan('xiahdeh:updates:check');

        $this->assertSame(0, $this->registryRequests());
    }
}
