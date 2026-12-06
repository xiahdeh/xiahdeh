<?php

namespace Modules\Scans\Tests;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;
use Modules\Accounts\Domain\Factories\UserFactory;
use Modules\Accounts\Domain\Models\User;
use Modules\Accounts\Http\Livewire\AdminUsers;
use Modules\Admin\Domain\Models\AdminLog;
use Modules\Admin\Http\Livewire\JournalPage;
use Modules\Core\Support\Format;
use Modules\Scans\Domain\Support\Grade;
use Modules\Scans\Domain\Support\ReportPdf;
use Modules\Scans\Http\Livewire\NewScan;
use Modules\Scans\Http\Livewire\ScanList;
use Modules\Scans\Http\Livewire\ScanShow;
use Modules\Scans\Http\Livewire\ScheduleList;
use Modules\Scans\Http\Livewire\VisitorScanShow;
use Modules\Scans\Mail\BatchReportMail;
use Modules\Scans\Mail\ScanReportMail;
use Modules\Scans\Mail\ScheduleReportMail;
use Tests\TestCase;

/** Who sees what, stopping / deleting / pinning, comparing, schedules, bulk import and the report e-mail of manual scans. */
class ManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['xiahdeh.turnstile' => ['site_key' => null, 'secret' => null]]);   // the signed-in form skips the check without keys (one test turns it on)
    }

    private const A = '0123456789abcdef0123456789abcdef';

    private const B = 'fedcba9876543210fedcba9876543210';

    private const C = 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa';

    /** @return array<string, mixed> */
    private function scan(string $id, ?string $owner, string $status = 'done', array $extra = []): array
    {
        return array_replace_recursive([
            'id' => $id, 'token' => str_repeat('f', 32), 'url' => 'https://example.com/', 'host' => 'example.com', 'kind' => 'manual', 'status' => $status,
            'progress' => 40, 'steps' => [], 'owner' => $owner, 'recipients' => [], 'pinned' => false, 'createdAt' => 1_795_000_000_000, 'finishedAt' => 1_795_000_060_000,
            'scores' => ['quality' => 82, 'responsibility' => 70, 'accessibility' => 65, 'sobriety' => 75, 'performance' => 91, 'efficiency' => 93, 'visibility' => 89, 'security' => 40, 'stability' => 35, 'conformity' => 45],
        ], $extra);
    }

    private function member(): User
    {
        return UserFactory::new()->create();
    }

    // ── Who sees what ───────────────────────────────────────────────────────

    public function test_a_member_opens_his_own_scan_but_somebody_elses_is_a_404(): void
    {
        $me = $this->member();
        $other = $this->member();
        Http::fake([
            'engine.test/v1/scans/'.self::A => Http::response(['scan' => $this->scan(self::A, (string) $me->id), 'report' => []]),
            'engine.test/v1/scans/'.self::B => Http::response(['scan' => $this->scan(self::B, (string) $other->id), 'report' => []]),
        ]);

        $this->actingAs($me)->get(route('scans.show', ['id' => self::A]))->assertOk();
        $this->actingAs($me)->get(route('scans.show', ['id' => self::B]))->assertNotFound();
        $this->actingAs(UserFactory::new()->admin()->create())->get(route('scans.show', ['id' => self::B]))->assertOk();
    }

    public function test_all_scans_are_for_administrators_and_my_scans_ask_the_engine_for_my_own_only(): void
    {
        $me = $this->member();
        Http::fake(['engine.test/v1/scans*' => Http::response(['total' => 0, 'items' => []])]);

        $this->actingAs($me)->get(route('scans.all'))->assertForbidden();
        $this->actingAs(UserFactory::new()->admin()->create())->get(route('scans.all'))->assertOk()->assertSee('All scans');

        $this->actingAs($me)->get(route('scans.index'))->assertOk();
        Http::assertSent(fn (Request $request) => str_contains($request->url(), '/v1/scans?') && ($request->data()['owner'] ?? null) === (string) $me->id);
    }

    public function test_the_menu_shows_all_scans_only_to_administrators(): void
    {
        Http::fake(['engine.test/*' => Http::response(['total' => 0, 'items' => []])]);

        $this->actingAs($this->member())->get(route('scans.index'))->assertDontSee(route('scans.all'), false)->assertSee(route('schedules.index'), false);
        $this->actingAs(UserFactory::new()->admin()->create())->get(route('scans.index'))->assertSee(route('scans.all'), false);
    }

    // ── Stop, delete, pin ───────────────────────────────────────────────────

    public function test_the_filters_become_engine_query_parameters(): void
    {
        Http::fake(['engine.test/v1/scans*' => Http::response(['total' => 0, 'items' => []])]);

        Livewire::actingAs(UserFactory::new()->admin()->create())->test(ScanList::class, ['scope' => 'all'])
            ->call('setTab', 'active')->set('origin', 'public')->set('search', ' dupont ');

        Http::assertSent(fn (Request $request) => ($request->data()['status'] ?? null) === 'queued,running' && ($request->data()['kind'] ?? null) === 'public' && ($request->data()['q'] ?? null) === 'dupont' && ! isset($request->data()['owner']));
    }

    public function test_the_search_also_finds_the_analyses_of_an_account_by_its_name(): void
    {
        Http::fake(['engine.test/v1/scans*' => Http::response(['total' => 0, 'items' => []])]);
        $alice = UserFactory::new()->create(['name' => 'Alice Martin']);
        UserFactory::new()->create(['name' => 'Bruno Durand']);

        Livewire::actingAs(UserFactory::new()->admin()->create())->test(ScanList::class, ['scope' => 'all'])->set('search', 'alice');
        Http::assertSent(fn (Request $request) => ($request->data()['q'] ?? null) === 'alice' && ($request->data()['q_owner'] ?? null) === (string) $alice->id);

        // Members only search their own analyses: no account lookup.
        $me = $this->member();
        Livewire::actingAs($me)->test(ScanList::class)->set('search', 'alice');
        Http::assertSent(fn (Request $request) => ($request->data()['q'] ?? null) === 'alice' && ! isset($request->data()['q_owner']));
    }

    public function test_the_origins_are_users_visitors_and_the_api_and_the_old_ones_are_gone(): void
    {
        Http::fake([
            'engine.test/v1/me' => Http::response(['id' => str_repeat('c', 32), 'name' => 'site', 'role' => 'admin']),
            'engine.test/v1/scans*' => Http::response(['total' => 0, 'items' => []]),
        ]);
        $list = Livewire::actingAs(UserFactory::new()->admin()->create())->test(ScanList::class, ['scope' => 'all']);

        $list->set('origin', 'users');
        Http::assertSent(fn (Request $request) => ($request->data()['client'] ?? null) === str_repeat('c', 32) && ! isset($request->data()['kind']));

        $list->set('origin', 'api');
        Http::assertSent(fn (Request $request) => ($request->data()['not_client'] ?? null) === str_repeat('c', 32) && ($request->data()['kind'] ?? null) === 'manual,schedule,bulk');

        $list->set('origin', 'schedule')->assertSet('origin', '');   // the old origins no longer exist
        $list->assertSee('Users')->assertSee('Visitors')->assertSee('API')->assertDontSee('Bulk');
    }

    public function test_an_administrator_filters_by_one_or_several_accounts_added_from_a_list(): void
    {
        $marie = UserFactory::new()->create(['name' => 'Marie Dupont']);
        $paul = UserFactory::new()->create(['name' => 'Paul Martin']);
        Http::fake([
            'engine.test/v1/me' => Http::response(['id' => str_repeat('c', 32), 'name' => 'site', 'role' => 'admin']),
            'engine.test/v1/scans*' => Http::response(['total' => 0, 'items' => []]),
        ]);
        $list = Livewire::actingAs(UserFactory::new()->admin()->create())->test(ScanList::class, ['scope' => 'all'])
            ->assertSee('Marie Dupont')->assertSee('Paul Martin');

        $list->set('addUser', (string) $marie->id)->assertSet('users', [$marie->id])->assertSet('origin', 'users')->assertSet('addUser', '');
        Http::assertSent(fn (Request $request) => ($request->data()['owner'] ?? null) === (string) $marie->id);

        $list->set('addUser', (string) $paul->id)->set('addUser', (string) $paul->id)->assertSet('users', [$marie->id, $paul->id]);   // twice: once
        Http::assertSent(fn (Request $request) => ($request->data()['owner'] ?? null) === $marie->id.','.$paul->id);

        $list->set('addUser', '99999')->assertSet('users', [$marie->id, $paul->id]);   // not an account: ignored
        $list->call('removeUser', $marie->id)->assertSet('users', [$paul->id]);
        $list->set('origin', 'public')->assertSet('users', []);                          // another origin empties the accounts
    }

    public function test_a_member_has_neither_the_origins_nor_the_accounts_filter(): void
    {
        $me = $this->member();
        Http::fake(['engine.test/v1/scans*' => Http::response(['total' => 0, 'items' => []])]);

        Livewire::actingAs($me)->test(ScanList::class)->assertDontSee('Add a user to the filter')->assertSet('users', []);
        Livewire::withQueryParams(['utilisateurs' => [$me->id], 'origine' => 'api'])->actingAs($me)->test(ScanList::class)->assertSet('users', [])->assertSet('origin', '');
    }

    public function test_a_member_cannot_stop_delete_or_pin_somebody_elses_scan(): void
    {
        $me = $this->member();
        Http::fake(['engine.test/v1/scans/'.self::B => Http::response(['scan' => $this->scan(self::B, 'someone-else', 'running'), 'report' => null])]);

        Livewire::actingAs($me)->test(ScanList::class)->call('cancel', self::B)->call('delete', self::B)->call('pin', self::B, true);

        Http::assertNotSent(fn (Request $request) => $request->method() !== 'GET');
    }

    public function test_a_member_stops_deletes_and_pins_his_own_scans(): void
    {
        $me = $this->member();
        Http::fake([
            'engine.test/v1/scans/'.self::A => fn (Request $request) => Http::response($request->method() === 'DELETE' ? ['ok' => true] : ['scan' => $this->scan(self::A, (string) $me->id, 'running'), 'report' => null]),
            'engine.test/v1/scans/'.self::A.'/cancel' => Http::response(['ok' => true]),
            'engine.test/v1/scans/'.self::A.'/pin' => Http::response(['ok' => true]),
            'engine.test/v1/scans*' => Http::response(['total' => 0, 'items' => []]),
        ]);

        Livewire::actingAs($me)->test(ScanList::class)
            ->call('cancel', self::A)->assertDispatched('toast', message: 'The analysis was stopped.', type: 'success')
            ->call('pin', self::A, true)->assertDispatched('toast', message: 'Added to favourites.', type: 'success')
            ->call('delete', self::A)->assertDispatched('toast', message: 'The analysis was deleted.', type: 'success');

        Http::assertSent(fn (Request $request) => $request->url() === 'http://engine.test/v1/scans/'.self::A.'/pin' && $request['pinned'] === true);
    }

    public function test_the_progress_page_has_a_cancel_button_that_stops_the_scan(): void
    {
        $me = $this->member();
        Http::fake([
            'engine.test/v1/scans/'.self::A.'/cancel' => Http::response(['ok' => true]),
            'engine.test/v1/scans/'.self::A => Http::response(['scan' => $this->scan(self::A, (string) $me->id, 'running'), 'report' => null]),
        ]);

        $this->actingAs($me)->get(route('scans.show', ['id' => self::A]))->assertSee('Cancel the analysis');
        Livewire::actingAs($me)->test(ScanShow::class, ['id' => self::A])->call('cancel')->assertDispatched('toast', message: 'The analysis was stopped.', type: 'success');
    }

    public function test_a_canceled_scan_says_so(): void
    {
        Http::fake(['engine.test/v1/scans/'.self::A => Http::response(['scan' => $this->scan(self::A, null, 'canceled'), 'report' => null])]);

        $this->actingAs(UserFactory::new()->admin()->create())->get(route('scans.show', ['id' => self::A]))->assertSee('This analysis was canceled.');
    }

    public function test_the_visitor_waiting_for_his_report_can_cancel_it_with_the_token(): void
    {
        $token = str_repeat('f', 32);
        Http::fake([
            'engine.test/v1/public/'.$token.'/cancel' => Http::response(['ok' => true]),
            'engine.test/v1/public/'.$token => Http::response(['scan' => ['token' => $token, 'host' => 'example.com', 'status' => 'running', 'progress' => 10, 'steps' => [], 'locale' => 'en', 'scores' => []], 'position' => 0, 'report' => null]),
        ]);

        $this->get(route('visitor.show', ['token' => $token]))->assertSee('Cancel the analysis');
        Livewire::test(VisitorScanShow::class, ['token' => $token])->call('cancel')->assertDispatched('toast', message: 'The analysis was stopped.', type: 'success');
        Http::assertSent(fn (Request $request) => $request->url() === 'http://engine.test/v1/public/'.$token.'/cancel');
    }

    // ── Compare ─────────────────────────────────────────────────────────────

    public function test_two_or_three_finished_analyses_are_compared_and_somebody_elses_is_left_out(): void
    {
        $me = $this->member();
        Http::fake([
            'engine.test/v1/scans/'.self::A => Http::response(['scan' => $this->scan(self::A, (string) $me->id, extra: ['scores' => ['quality' => 60]]), 'report' => null]),
            'engine.test/v1/scans/'.self::B => Http::response(['scan' => $this->scan(self::B, (string) $me->id, extra: ['host' => 'second.example', 'scores' => ['quality' => 75]]), 'report' => null]),
            'engine.test/v1/scans/'.self::C => Http::response(['scan' => $this->scan(self::C, 'someone-else'), 'report' => null]),
        ]);

        $this->actingAs($me)->get(route('scans.compare', ['ids' => self::A.','.self::B]))->assertOk()->assertSee('second.example')->assertSee('+15', false);
        $this->actingAs($me)->get(route('scans.compare', ['ids' => self::A]))->assertNotFound();
        $this->actingAs($me)->get(route('scans.compare', ['ids' => self::A.','.self::C]))->assertNotFound();
        $this->actingAs($me)->get(route('scans.compare', ['ids' => implode(',', [self::A, self::B, self::C, str_repeat('b', 32)])]))->assertNotFound();
    }

    public function test_the_comparison_header_shows_the_version_of_each_analysis_as_a_tag(): void
    {
        $me = $this->member();
        Http::fake([
            'engine.test/v1/scans/'.self::A => Http::response(['scan' => $this->scan(self::A, (string) $me->id, extra: ['engineVersion' => '2026.11.20']), 'report' => null]),
            'engine.test/v1/scans/'.self::B => Http::response(['scan' => $this->scan(self::B, (string) $me->id, extra: ['engineVersion' => '2026.11.22.5']), 'report' => null]),
        ]);

        $this->actingAs($me)->get(route('scans.compare', ['ids' => self::A.','.self::B]))->assertOk()->assertSee('2026.11.20')->assertSee('2026.11.22.5')->assertSee('scans__tags--center', false);
    }

    public function test_the_list_sends_two_or_three_selected_scans_to_the_comparison(): void
    {
        Http::fake(['engine.test/v1/scans*' => Http::response(['total' => 0, 'items' => []])]);
        $component = Livewire::actingAs($this->member())->test(ScanList::class);

        $component->set('selected', [self::A])->call('compare')->assertNoRedirect()->assertDispatched('toast', type: 'warning');
        $component->set('selected', [self::A, self::B])->call('compare')->assertRedirect(route('scans.compare', ['ids' => self::A.','.self::B]));
    }

    // ── New scan: recipients and bulk import ────────────────────────────────

    public function test_an_administrator_sends_a_scan_with_recipients_and_the_site_tags_it_with_its_user(): void
    {
        Http::fake(['engine.test/v1/scans' => Http::response(['id' => self::A, 'token' => 't', 'status' => 'queued', 'position' => 0], 202)]);
        $admin = UserFactory::new()->admin()->create();
        app()->setLocale('fr');   // the report is written in the language of the interface

        Livewire::actingAs($admin)->test(NewScan::class)
            ->set('address', 'example.com')->set('recipients', "Pierre@Dupont.fr, marie@dupont.fr\nPierre@dupont.fr")
            ->call('submit')->assertRedirect(route('scans.show', ['id' => self::A]));

        Http::assertSent(fn (Request $request) => $request['owner'] === (string) $admin->id && $request['recipients'] === ['pierre@dupont.fr', 'marie@dupont.fr'] && $request['locale'] === 'fr');
    }

    public function test_a_member_cannot_choose_who_gets_the_report(): void
    {
        Http::fake(['engine.test/v1/scans' => Http::response(['id' => self::A, 'token' => 't', 'status' => 'queued', 'position' => 0], 202)]);

        Livewire::actingAs($this->member())->test(NewScan::class)->set('address', 'example.com')->set('recipients', 'stranger@example.net')->call('submit');

        Http::assertSent(fn (Request $request) => ! isset($request['recipients']));
    }

    public function test_invalid_recipients_never_reach_the_engine(): void
    {
        Http::fake();

        Livewire::actingAs(UserFactory::new()->admin()->create())->test(NewScan::class)->set('address', 'example.com')->set('recipients', 'ok@example.com, nope')->call('submit')->assertHasErrors('recipients');

        Http::assertNothingSent();
    }

    public function test_a_list_of_websites_reports_what_was_refused(): void
    {
        Http::fake(['engine.test/v1/scans/bulk' => Http::response(['accepted' => [['id' => self::A, 'token' => 't', 'url' => 'https://a.example/']], 'rejected' => [['url' => 'http://10.0.0.1/', 'reason' => 'non_public_host']]], 202)]);

        $admin = UserFactory::new()->admin()->create();
        Livewire::actingAs($admin)->test(NewScan::class)->call('setBulk', true)->assertSet('bulk', true)
            ->set('addresses', "a.example\nhttp://10.0.0.1/\nnot a url ftp://x.example")
            ->call('submit')
            ->assertRedirect(route('scans.all', ['statut' => 'active']))
            ->assertDispatched('toast', type: 'warning');

        Http::assertSent(fn (Request $request) => $request->url() === 'http://engine.test/v1/scans/bulk' && $request['owner'] === (string) $admin->id
            && in_array('https://a.example', $request['urls'], true) && in_array('http://10.0.0.1/', $request['urls'], true));
    }

    public function test_a_member_lists_up_to_ten_websites_and_an_administrator_has_no_limit_of_ours(): void
    {
        Http::fake(['engine.test/v1/scans/bulk' => Http::response(['accepted' => [['id' => self::A, 'token' => 't', 'url' => 'https://a.example/']], 'rejected' => []], 202)]);
        $twelve = implode("\n", array_map(fn (int $n) => "site{$n}.example", range(1, 12)));

        Livewire::actingAs($this->member())->test(NewScan::class)->set('bulk', true)->set('addresses', $twelve)->call('submit')->assertRedirect(route('scans.index', ['statut' => 'active']));
        Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/scans/bulk') && count($request['urls']) === 10);

        Livewire::actingAs(UserFactory::new()->admin()->create())->test(NewScan::class)->set('bulk', true)->set('addresses', $twelve)->call('submit');
        Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/scans/bulk') && count($request['urls']) === 12);
    }

    public function test_the_recipients_of_an_administrator_apply_to_a_whole_list_and_a_member_has_none(): void
    {
        Http::fake(['engine.test/v1/scans/bulk' => Http::response(['accepted' => [['id' => self::A, 'token' => 't', 'url' => 'https://a.example/']], 'rejected' => []], 202)]);

        Livewire::actingAs(UserFactory::new()->admin()->create())->test(NewScan::class)->call('setBulk', true)
            ->set('addresses', 'a.example
b.example')->set('recipients', 'client@example.com
boss@example.com')->call('submit')->assertHasNoErrors();
        Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/scans/bulk') && $request['recipients'] === ['client@example.com', 'boss@example.com']);

        Livewire::actingAs(UserFactory::new()->admin()->create())->test(NewScan::class)->call('setBulk', true)
            ->set('addresses', 'a.example')->set('recipients', 'not an address')->call('submit')->assertHasErrors('recipients');

        Livewire::actingAs($this->member())->test(NewScan::class)->set('bulk', true)->set('addresses', 'a.example')->set('recipients', 'client@example.com')->call('submit');
        Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/scans/bulk') && ! isset($request['recipients']));
    }

    public function test_switching_between_one_and_several_analyses_never_shows_an_error_and_an_empty_list_asks_for_an_address(): void
    {
        Http::fake();

        $form = Livewire::actingAs($this->member())->test(NewScan::class)->call('setBulk', true)->assertHasNoErrors()->call('setBulk', false)->assertHasNoErrors()->assertSet('bulk', false);
        $form->call('submit')->assertHasErrors('address');
        $form->call('setBulk', true)->assertHasNoErrors()->call('submit')->assertHasErrors('addresses');
        Http::assertNothingSent();
    }

    public function test_the_anti_robot_check_guards_the_signed_in_form_when_its_keys_are_set(): void
    {
        config(['xiahdeh.turnstile' => ['site_key' => 'site', 'secret' => 'secret']]);
        Http::fake([
            'challenges.cloudflare.com/*' => fn (Request $request) => Http::response(['success' => $request['response'] === 'good']),
            'engine.test/v1/scans' => Http::response(['id' => self::A, 'token' => 't', 'status' => 'queued', 'position' => 0], 202),
        ]);
        $form = Livewire::actingAs($this->member())->test(NewScan::class)->set('address', 'example.com');

        $form->call('submit')->assertHasErrors('turnstile')->assertDispatched('turnstile-reset');
        $form->set('turnstile', 'bad')->call('submit')->assertHasErrors('turnstile');
        Http::assertNotSent(fn (Request $request) => str_contains($request->url(), 'engine.test'));

        $form->set('turnstile', 'good')->call('submit')->assertHasNoErrors()->assertRedirect(route('scans.show', ['id' => self::A]));
    }

    // ── Schedules ───────────────────────────────────────────────────────────

    /** @return array<string, mixed> */
    private function schedule(?string $owner, array $extra = []): array
    {
        return array_replace([
            'id' => self::A, 'owner' => $owner, 'name' => 'Client Dupont', 'url' => 'https://dupont.example/', 'host' => 'dupont.example', 'frequency' => 'monthly', 'time' => '08:00',
            'day' => 1, 'month' => null, 'recipients' => ['pierre@dupont.fr'], 'locale' => 'fr', 'active' => true, 'nextRunAt' => 1_795_000_000_000, 'lastScanId' => null,
        ], $extra);
    }

    public function test_the_schedules_of_a_member_are_asked_for_his_own_only_and_an_administrator_sees_all(): void
    {
        $me = $this->member();
        Http::fake(['engine.test/v1/schedules*' => Http::response(['items' => [$this->schedule((string) $me->id)]])]);

        $this->actingAs($me)->get(route('schedules.index'))->assertOk()->assertSee('Client Dupont')->assertSee('On day 1 of every month at 08:00');
        Http::assertSent(fn (Request $request) => ($request->data()['owner'] ?? null) === (string) $me->id);

        Http::fake(['engine.test/v1/schedules*' => Http::response(['items' => []])]);
        $this->actingAs(UserFactory::new()->admin()->create())->get(route('schedules.index'))->assertOk();
        Http::assertSent(fn (Request $request) => str_contains($request->url(), '/v1/schedules') && ! isset($request->data()['owner']));
    }

    public function test_an_administrator_creates_a_monthly_schedule_with_several_recipients(): void
    {
        Http::fake(['engine.test/v1/schedules' => Http::response($this->schedule('1'), 201)]);
        $admin = UserFactory::new()->admin()->create();

        Livewire::actingAs($admin)->test(ScheduleList::class)->call('create')
            ->set('name', 'Client Dupont')->set('address', 'dupont.example')->set('recipients', "pierre@dupont.fr\nmarie@dupont.fr")
            ->call('save')->assertHasNoErrors()->assertSet('editing', null)->assertDispatched('toast', type: 'success');

        Http::assertSent(fn (Request $request) => $request->url() === 'http://engine.test/v1/schedules' && $request->method() === 'POST'
            && $request['owner'] === (string) $admin->id && $request['url'] === 'https://dupont.example' && $request['frequency'] === 'monthly' && $request['day'] === 1
            && $request['time'] === '08:00' && $request['recipients'] === ['pierre@dupont.fr', 'marie@dupont.fr'] && $request['month'] === null);
    }

    public function test_a_member_schedule_is_always_e_mailed_to_himself(): void
    {
        Http::fake(['engine.test/v1/schedules' => Http::response($this->schedule('1'), 201)]);
        $me = UserFactory::new()->create(['email' => 'me@example.com']);

        Livewire::actingAs($me)->test(ScheduleList::class)->call('create')
            ->set('name', 'Mon site')->set('address', 'mon.example')->set('recipients', 'stranger@example.net')->call('save')->assertHasNoErrors();

        Http::assertSent(fn (Request $request) => $request->method() === 'POST' && $request['recipients'] === ['me@example.com']);
    }

    public function test_schedule_fields_are_validated_before_the_engine_is_asked(): void
    {
        Http::fake();
        $component = Livewire::actingAs(UserFactory::new()->admin()->create())->test(ScheduleList::class)->call('create');

        $component->set('name', '')->set('address', 'a.example')->call('save')->assertHasErrors('name');
        $component->set('name', 'x')->set('time', '25:99')->call('save')->assertHasErrors('time');
        $component->set('time', '08:00')->set('frequency', 'weekly')->set('day', 9)->call('save')->assertHasErrors('day');
        $component->set('frequency', 'monthly')->set('day', 29)->call('save')->assertHasErrors('day');
        $component->set('day', 1)->set('recipients', 'ok@example.com bad')->call('save')->assertHasErrors('recipients');

        Http::assertNotSent(fn (Request $request) => $request->method() !== 'GET');
    }

    public function test_a_member_cannot_touch_somebody_elses_schedule(): void
    {
        $me = $this->member();
        Http::fake(['engine.test/v1/schedules/'.self::A => Http::response($this->schedule('someone-else'))]);

        foreach (['edit', 'toggle', 'runNow', 'delete'] as $action) {
            Livewire::actingAs($me)->test(ScheduleList::class)->call($action, self::A)->assertNotFound();
        }
        Http::assertNotSent(fn (Request $request) => $request->method() !== 'GET');
    }

    public function test_the_owner_runs_pauses_and_deletes_his_schedule(): void
    {
        $me = $this->member();
        Http::fake([
            'engine.test/v1/schedules/'.self::A.'/run' => Http::response(['id' => self::B, 'token' => 't', 'status' => 'queued', 'position' => 0], 202),
            'engine.test/v1/schedules/'.self::A => fn (Request $request) => Http::response($request->method() === 'GET' ? $this->schedule((string) $me->id) : ($request->method() === 'DELETE' ? ['ok' => true] : $this->schedule((string) $me->id, ['active' => false]))),
            'engine.test/v1/schedules*' => Http::response(['items' => []]),
        ]);

        Livewire::actingAs($me)->test(ScheduleList::class)
            ->call('runNow', self::A)->assertDispatched('toast', message: 'The analysis was started.', type: 'success')
            ->call('toggle', self::A)
            ->call('delete', self::A)->assertDispatched('toast', message: 'The schedule was deleted.', type: 'success');

        Http::assertSent(fn (Request $request) => $request->method() === 'PATCH' && $request['active'] === false);
    }

    public function test_a_schedule_can_start_and_end_on_a_date_and_time_in_paris(): void
    {
        Http::fake(['engine.test/v1/schedules' => Http::response($this->schedule('1'), 201)]);

        $component = Livewire::actingAs(UserFactory::new()->admin()->create())->test(ScheduleList::class)->call('create')
            ->set('name', 'Client Dupont')->set('address', 'dupont.example')->set('startsAt', '2027-01-04T09:30')->set('endsAt', '2027-01-04T09:00')
            ->call('save')->assertHasErrors('endsAt');

        $component->set('endsAt', '2027-03-01T18:00')->call('save')->assertHasNoErrors();

        // Paris is UTC+1 in winter: 09:30 → 08:30 UTC, 18:00 → 17:00 UTC.
        Http::assertSent(fn (Request $request) => $request->method() === 'POST' && $request['active'] === true
            && $request['startsAt'] === 1_799_051_400_000 && $request['endsAt'] === 1_803_920_400_000);
    }

    public function test_the_last_e_mail_of_a_schedule_is_sent_again_to_its_recipients_and_only_so_often(): void
    {
        $me = $this->member();
        Mail::fake();
        Http::fake([
            'engine.test/v1/scans/'.self::A => Http::response($this->followUpView()),
            'engine.test/v1/schedules/'.self::A => Http::response($this->schedule((string) $me->id, ['lastScanId' => self::A, 'recipients' => ['me@example.com', 'other@example.com']])),
            'engine.test/v1/schedules/'.self::B => Http::response($this->schedule((string) $me->id, ['id' => self::B])),
        ]);

        $component = Livewire::actingAs($me)->test(ScheduleList::class);
        $component->call('resend', self::A)->assertDispatched('toast', type: 'success');
        Mail::assertSent(ScheduleReportMail::class, fn (ScheduleReportMail $mail) => $mail->hasTo('me@example.com') && $mail->hasTo('other@example.com'));

        $component->call('resend', self::B)->assertDispatched('toast', type: 'warning');   // never analysed: nothing to send
        Mail::assertSent(ScheduleReportMail::class, 1);

        $component->set('selected', [self::A])->call('bulk', 'resend')->assertDispatched('toast', type: 'success');
        Mail::assertSent(ScheduleReportMail::class, 2);
    }

    public function test_a_member_cannot_resend_the_e_mail_of_somebody_elses_schedule(): void
    {
        Mail::fake();
        Http::fake(['engine.test/v1/schedules/'.self::A => Http::response($this->schedule('someone-else', ['lastScanId' => self::A]))]);

        Livewire::actingAs($this->member())->test(ScheduleList::class)->call('resend', self::A)->assertNotFound();
        Mail::assertNothingSent();
    }

    public function test_dates_are_written_day_first_in_french_and_month_first_in_english(): void
    {
        $date = Format::moment(1_799_051_400_000);

        app()->setLocale('en');
        $this->assertSame('01/04/2027', Format::shortDate($date));
        $this->assertSame('01/04/2027 09:30', Format::dateTime($date));

        app()->setLocale('fr');
        $this->assertSame('04/01/2027', Format::shortDate($date));
        $this->assertSame('04/01', Format::shortDay($date));
    }

    public function test_a_change_in_points_is_written_with_its_sign_and_a_percent(): void
    {
        $this->assertSame('+4%', Grade::move(4));
        $this->assertSame('−3%', Grade::move(-3));
        $this->assertSame('=', Grade::move(0));
    }

    // ── Report e-mail of manual and scheduled scans ─────────────────────────

    /** @param  array<string, mixed>  $extra */
    private function deliver(array $extra, string $eventId, string $event = 'scan.finished')
    {
        $body = json_encode(array_replace([
            'event' => $event, 'scanId' => self::A, 'token' => str_repeat('f', 32), 'host' => 'example.com', 'kind' => 'schedule', 'status' => 'done', 'email' => null,
            'recipients' => ['pierre@dupont.fr', 'marie@dupont.fr'], 'locale' => 'fr', 'scores' => ['quality' => 82],
        ], $extra));
        $timestamp = time();

        return $this->call('POST', '/api/v1/webhooks/engine', server: [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_XIAHDEH_EVENT_ID' => $eventId,
            'HTTP_X_XIAHDEH_TIMESTAMP' => (string) $timestamp,
            'HTTP_X_XIAHDEH_SIGNATURE' => 'sha256='.hash_hmac('sha256', $timestamp.'.'.$body, 'test-webhook-secret-site'),
        ], content: $body);
    }

    /** @return array<string, mixed> the engine's view of the scheduled scan: this analysis and the ones of the same address before it */
    private function followUpView(): array
    {
        $points = [
            ['id' => str_repeat('1', 32), 'finishedAt' => 1_793_000_000_000, 'scores' => ['quality' => 60, 'responsibility' => 70, 'performance' => 50, 'security' => 60, 'accessibility' => 70, 'sobriety' => 70]],
            ['id' => str_repeat('2', 32), 'finishedAt' => 1_794_000_000_000, 'scores' => ['quality' => 70, 'responsibility' => 72, 'performance' => 70, 'security' => 68, 'accessibility' => 70, 'sobriety' => 74]],
            ['id' => self::A, 'finishedAt' => 1_795_000_060_000, 'scores' => $this->scan(self::A, null)['scores']],
        ];

        return ['scan' => $this->scan(self::A, null, 'done', ['kind' => 'schedule']), 'report' => null, 'history' => $points];
    }

    public function test_a_scheduled_scan_sends_one_follow_up_to_all_its_recipients_signed_with_the_site_clients_secret(): void
    {
        config(['xiahdeh.engine.webhook_secrets' => ['test-webhook-secret', 'test-webhook-secret-site']]);
        Mail::fake();
        Http::fake(['engine.test/v1/scans/'.self::A => Http::response($this->followUpView())]);
        Cache::flush();

        $this->deliver([], '31')->assertOk();

        Mail::assertSent(ScheduleReportMail::class, 1);
        Mail::assertNotSent(ScanReportMail::class);
        Mail::assertSent(ScheduleReportMail::class, fn (ScheduleReportMail $mail) => $mail->hasTo('pierre@dupont.fr') && $mail->hasTo('marie@dupont.fr'));
    }

    public function test_the_follow_up_shows_where_the_site_stands_how_it_moved_and_every_analysis_in_a_chart(): void
    {
        $mail = new ScheduleReportMail(
            host: 'example.com', link: 'https://app.test/rapport/x', scores: $this->scan(self::A, null)['scores'],
            previous: ['quality' => 70, 'responsibility' => 72, 'performance' => 70, 'security' => 68, 'accessibility' => 70, 'sobriety' => 74],
            history: $this->followUpView()['history'],
        );
        app()->setLocale('en');

        $html = $mail->render();

        $this->assertSame('Follow-up of example.com: 82% (+12%)', $mail->envelope()->subject);
        $this->assertStringContainsString('Overall quality', $html);
        $this->assertStringContainsString('▲ +12%', $html);                    // quality 70 -> 82
        $this->assertStringContainsString('▲ +21%', $html);                    // performance 70 -> 91
        $this->assertStringContainsString('▼ −28%', $html);                    // security 68 -> 40
        $this->assertStringContainsString('Analysis history', $html);
        $this->assertStringContainsString('cid:history@xiahdeh', $html);      // the chart of the page, as a picture inside the message
        $this->assertStringNotContainsString('What changed', $html);          // the moves are in the list of the details
        $this->assertStringContainsString('Accessibility', $html);            // a sub-pillar that moved (70 -> 65)
        $this->assertStringContainsString('See the full report', $html);
        $this->assertStringNotContainsString('Your first actions', $html);    // the one-shot report's text is not repeated
        $this->assertStringNotContainsString('Need help to improve', $html);
        $this->assertStringContainsString('Quality 82%, +12% since the previous analysis.', $html);   // the preview text
    }

    public function test_the_first_follow_up_of_an_address_says_so_and_has_no_comparison(): void
    {
        $mail = new ScheduleReportMail('example.com', 'https://app.test/rapport/x', ['quality' => 82, 'responsibility' => 70, 'performance' => 91, 'security' => 40], null, [['id' => self::A, 'finishedAt' => 1_795_000_060_000, 'scores' => ['quality' => 82]]]);
        app()->setLocale('en');

        $html = $mail->render();

        $this->assertStringContainsString('First analysis of this address', $html);
        $this->assertStringNotContainsString('cid:history@xiahdeh', $html);   // a single analysis draws no history
        $this->assertSame('Follow-up of example.com: 82%', $mail->envelope()->subject);
    }

    public function test_a_follow_up_is_not_sent_without_its_comparison_the_engine_retries_later(): void
    {
        config(['xiahdeh.engine.webhook_secrets' => ['test-webhook-secret-site']]);
        Mail::fake();
        Http::fake(['engine.test/v1/scans/*' => Http::response([], 503)]);
        Cache::flush();

        $this->deliver([], '35')->assertStatus(500);

        Mail::assertNothingSent();
    }

    // ── The bell and the e-mail choice of the owner ─────────────────────────

    public function test_the_owner_gets_a_bell_entry_and_keeps_the_report_in_his_own_mailbox_unless_he_turned_it_off(): void
    {
        config(['xiahdeh.engine.webhook_secrets' => ['test-webhook-secret-site']]);
        Mail::fake();
        Http::fake(['engine.test/v1/public/*' => Http::response([], 503)]);
        Cache::flush();
        $owner = UserFactory::new()->create(['email' => 'pierre@dupont.fr']);

        $this->deliver(['kind' => 'manual', 'owner' => (string) $owner->id], '61')->assertOk();

        Mail::assertSent(ScanReportMail::class, fn (ScanReportMail $mail) => $mail->hasTo('pierre@dupont.fr') && $mail->hasTo('marie@dupont.fr'));
        $this->assertSame(1, $owner->notifications()->count());
        $this->assertSame('The analysis of example.com is ready', $owner->notifications()->first()->data['title']);
        $this->assertSame(route('scans.show', ['id' => self::A]), $owner->notifications()->first()->data['url']);

        $owner->setNotificationPreference('analysis_finished', 'email', false);
        $this->deliver(['kind' => 'manual', 'owner' => (string) $owner->id], '62')->assertOk();

        Mail::assertSent(ScanReportMail::class, fn (ScanReportMail $mail) => ! $mail->hasTo('pierre@dupont.fr') && $mail->hasTo('marie@dupont.fr'));   // a stranger's address is not his to switch off
        $this->assertSame(2, $owner->notifications()->count());
    }

    public function test_an_owner_who_turned_the_app_choice_off_gets_no_bell_entry(): void
    {
        config(['xiahdeh.engine.webhook_secrets' => ['test-webhook-secret-site']]);
        Mail::fake();
        Http::fake(['engine.test/v1/public/*' => Http::response([], 503)]);
        $owner = UserFactory::new()->create();
        $owner->setNotificationPreference('analysis_finished', 'app', false);

        $this->deliver(['kind' => 'manual', 'owner' => (string) $owner->id, 'recipients' => []], '71')->assertOk();

        $this->assertSame(0, $owner->notifications()->count());
    }

    public function test_a_failed_analysis_is_in_the_bell_but_sends_no_e_mail(): void
    {
        config(['xiahdeh.engine.webhook_secrets' => ['test-webhook-secret-site']]);
        Mail::fake();
        $owner = UserFactory::new()->create();

        $this->deliver(['kind' => 'manual', 'owner' => (string) $owner->id, 'status' => 'error'], '81', 'scan.failed')->assertOk();

        Mail::assertNothingSent();
        $this->assertSame('The analysis of example.com could not be completed', $owner->notifications()->first()->data['title']);
    }

    public function test_a_failed_manual_scan_and_a_scan_without_recipients_send_nothing(): void
    {
        config(['xiahdeh.engine.webhook_secrets' => ['test-webhook-secret-site']]);
        Mail::fake();
        Http::fake(['engine.test/v1/public/*' => Http::response([], 503)]);

        $this->deliver(['status' => 'error'], '41', 'scan.failed')->assertOk();
        $this->deliver(['recipients' => []], '42')->assertOk();
        $this->deliver(['recipients' => ['not-an-address']], '43')->assertOk();

        Mail::assertNothingSent();
    }

    // ── A bulk list: one e-mail for the whole list ───────────────────────────

    private const BATCH = 'abababababababababababababababab';

    /** @param  list<array<string, mixed>>  $scans */
    private function fakeBatch(array $scans): void
    {
        Http::fake([
            'engine.test/v1/scans*' => Http::response(['items' => array_reverse($scans), 'total' => count($scans)]),
            'engine.test/v1/public/*' => Http::response([], 503),
        ]);
    }

    /** @return array<string, mixed> */
    private function inList(string $host, string $status = 'done', int $quality = 70): array
    {
        return $this->scan(str_repeat('c', 32), null, $status, ['host' => $host, 'kind' => 'bulk', 'token' => str_repeat($host[0], 32), 'scores' => ['quality' => $quality]]);
    }

    public function test_a_list_sends_nothing_while_one_of_its_analyses_is_open(): void
    {
        config(['xiahdeh.engine.webhook_secrets' => ['test-webhook-secret-site']]);
        Mail::fake();

        $this->deliver(['kind' => 'bulk', 'batch' => self::BATCH, 'batchOpen' => 2], '91')->assertOk();

        Mail::assertNothingSent();
    }

    public function test_the_last_analysis_of_a_list_sends_one_e_mail_with_a_link_to_each_report_and_only_once(): void
    {
        config(['xiahdeh.engine.webhook_secrets' => ['test-webhook-secret-site']]);
        Mail::fake();
        $this->fakeBatch([$this->inList('a.example', 'done', 82), $this->inList('b.example', 'error'), $this->inList('c.example', 'canceled'), $this->inList('d.example', 'done', 55)]);

        $this->deliver(['kind' => 'bulk', 'batch' => self::BATCH, 'batchOpen' => 0], '92')->assertOk();
        $this->deliver(['kind' => 'bulk', 'batch' => self::BATCH, 'batchOpen' => 0], '93')->assertOk();   // the same list reported again: nothing more

        Mail::assertSent(BatchReportMail::class, 1);
        Mail::assertSent(BatchReportMail::class, function (BatchReportMail $mail) {
            return $mail->hasTo('pierre@dupont.fr') && $mail->hasTo('marie@dupont.fr')
                && array_column($mail->rows, 'host') === ['a.example', 'b.example', 'd.example']
                && array_column($mail->rows, 'status') === ['done', 'failed', 'done']
                && $mail->rows[0]['quality'] === 82 && str_contains($mail->rows[0]['link'], str_repeat('a', 32));
        });
        Mail::assertNotSent(ScanReportMail::class);

        $mail = Mail::sent(BatchReportMail::class)->first();
        $html = $mail->render();
        $text = view($mail->content()->text, $mail->content()->with)->render();
        foreach (['a.example', 'b.example', 'd.example', '82%'] as $needle) {
            $this->assertStringContainsString($needle, $html);
            $this->assertStringContainsString($needle, $text);
        }
        $this->assertStringNotContainsString('c.example', $html, 'a canceled analysis is not listed');
    }

    public function test_a_list_closed_by_a_cancel_reports_on_the_analyses_that_did_finish(): void
    {
        config(['xiahdeh.engine.webhook_secrets' => ['test-webhook-secret-site']]);
        Mail::fake();
        $this->fakeBatch([$this->inList('a.example'), $this->inList('b.example', 'canceled')]);

        $this->deliver(['kind' => 'bulk', 'batch' => self::BATCH, 'batchOpen' => 0], '94', 'scan.canceled')->assertOk();

        Mail::assertSent(BatchReportMail::class, fn (BatchReportMail $mail) => count($mail->rows) === 1 && $mail->rows[0]['host'] === 'a.example');
    }

    public function test_a_list_where_everything_was_canceled_sends_nothing(): void
    {
        config(['xiahdeh.engine.webhook_secrets' => ['test-webhook-secret-site']]);
        Mail::fake();
        $this->fakeBatch([$this->inList('a.example', 'canceled'), $this->inList('b.example', 'canceled')]);

        $this->deliver(['kind' => 'bulk', 'batch' => self::BATCH, 'batchOpen' => 0], '95', 'scan.canceled')->assertOk();

        Mail::assertNothingSent();
    }

    public function test_a_list_of_one_analysis_keeps_the_usual_report(): void
    {
        config(['xiahdeh.engine.webhook_secrets' => ['test-webhook-secret-site']]);
        Mail::fake();
        $this->fakeBatch([$this->inList('solo.example')]);

        $this->deliver(['kind' => 'bulk', 'batch' => self::BATCH, 'batchOpen' => 0], '96')->assertOk();
        Mail::assertSent(ScanReportMail::class, fn (ScanReportMail $mail) => $mail->hasTo('pierre@dupont.fr'));
        Mail::assertNotSent(BatchReportMail::class);
    }

    // ── PDF ─────────────────────────────────────────────────────────────────

    /** @return array<string, mixed> */
    private function publicView(): array
    {
        return ['scan' => $this->scan(self::A, null, 'done', ['locale' => 'fr']), 'position' => 0,
            'report' => ['analysis' => ['summary' => 'Résumé.', 'actions' => []], 'tools' => ['axe' => ['rules' => [['id' => 'x', 'status' => 'failed', 'title' => 'Une règle', 'count' => 1]]]]]];
    }

    public function test_the_pdf_page_is_self_contained_and_written_in_the_scans_language(): void
    {
        $html = ReportPdf::html($this->scan(self::A, null), $this->publicView()['report'], [], 'fr');

        $this->assertStringContainsString('<style>', $html);
        $this->assertStringContainsString('data:font/woff2;base64,', $html);            // DM Sans travels with the document
        $this->assertStringNotContainsString('http-equiv', $html);
        $this->assertDoesNotMatchRegularExpression('/<(script|link)\b/i', $html);       // nothing to fetch, nothing to run
        $this->assertStringContainsString('Rapport de qualité web', $html);
        $this->assertStringContainsString('Une règle', $html);
        $this->assertSame('en', app()->getLocale(), 'the locale of the page is restored');
    }

    public function test_the_pdf_carries_the_tags_the_progress_chart_and_the_invitation_with_the_booking_link(): void
    {
        $scan = $this->scan(self::A, null, 'done', ['locale' => 'fr', 'engineVersion' => '2026.11.22.5']);
        $history = [
            ['id' => str_repeat('1', 32), 'finishedAt' => 1_794_000_000_000, 'scores' => ['quality' => 60, 'responsibility' => 70, 'performance' => 91, 'security' => 55]],
            ['id' => self::A, 'finishedAt' => 1_795_000_060_000, 'scores' => $scan['scores']],
        ];
        $report = $this->publicView()['report'];
        $report['tools']['axe']['rules'] = array_map(fn (int $i) => ['id' => "r$i", 'status' => 'failed', 'title' => "Règle $i", 'count' => 1], range(1, 7));

        $html = ReportPdf::html($scan, $report, $history, 'fr');

        $this->assertStringContainsString('2026.11.22.5', $html);                       // the version is on the cover
        $this->assertStringContainsString('scans__chart-line--quality', $html);        // the progress chart is drawn in the document
        $this->assertStringContainsString('href="https://meet.brevo.com/xiahdeh"', $html);
        $this->assertStringContainsString('more-points', $html);                        // more than five points: an invitation, not a count
    }

    public function test_a_finished_scan_mail_carries_the_pdf_when_the_engine_made_one_and_none_when_it_is_busy(): void
    {
        config(['xiahdeh.engine.webhook_secrets' => ['test-webhook-secret-site']]);
        Mail::fake();
        Http::fake([
            'engine.test/v1/public/*' => Http::response($this->publicView()),
            'engine.test/v1/pdf' => Http::sequence()->push('%PDF-1.4 fake', 200, ['Content-Type' => 'application/pdf'])->push(['error' => 'busy'], 503),
        ]);
        Cache::flush();

        $this->deliver(['kind' => 'manual'], '51')->assertOk();
        Cache::flush(); // the finished PDF of a report is kept for a few minutes: the second delivery must ask again
        $this->deliver(['kind' => 'manual'], '52')->assertOk();

        Mail::assertSent(ScanReportMail::class, 2);
        $sent = Mail::sent(ScanReportMail::class);
        $this->assertSame('%PDF-1.4 fake', $sent[0]->pdf);
        $this->assertNull($sent[1]->pdf, 'a busy engine: the e-mail goes out with the link only');
        $this->assertCount(1, $sent[0]->attachments());
        $this->assertSame([], $sent[1]->attachments());
    }

    public function test_the_pdf_download_asks_the_engine_and_says_so_when_it_cannot(): void
    {
        $admin = UserFactory::new()->admin()->create();
        $view = ['scan' => $this->scan(self::A, null), 'report' => ['tools' => []]];
        Http::fake([
            'engine.test/v1/scans/'.self::A => Http::response($view),
            'engine.test/v1/pdf' => Http::sequence()->push('%PDF-1.4 fake', 200)->push(['error' => 'busy'], 503),
        ]);
        Cache::flush();

        Livewire::actingAs($admin)->test(ScanShow::class, ['id' => self::A])->call('downloadPdf')->assertFileDownloaded('analyse-example.com.pdf', '%PDF-1.4 fake');
        Cache::flush();
        Livewire::actingAs($admin)->test(ScanShow::class, ['id' => self::A])->call('downloadPdf')->assertDispatched('toast', message: 'The PDF cannot be made right now. Try again in a minute.', type: 'warning');
    }

    // ── An iframe for one sub-pillar ────────────────────────────────────────

    public function test_a_visitor_page_can_focus_on_one_sub_pillar_and_the_form_carries_it(): void
    {
        $token = str_repeat('f', 32);
        $view = $this->publicView();
        $view['scan']['token'] = $token;
        $view['report']['tools'] += [
            'ecoindex' => ['score' => 43, 'grade' => 'D', 'dom' => 1470, 'requests' => 40, 'size' => 1.099, 'water' => 3.21, 'gas' => 2.14],
        ];
        Http::fake(['engine.test/v1/public/'.$token => Http::response($view)]);

        $focused = $this->get(route('visitor.show', ['token' => $token, 'section' => 'sobriety']))->assertOk();
        $focused->assertSee('EcoIndex')->assertSee('Sobriété')->assertDontSee('Une règle')->assertDontSee('Responsabilité'); // the scan speaks French
        $this->get(route('visitor.show', ['token' => $token, 'section' => 'nonsense']))->assertSee('Responsabilité');   // unknown sub-pillar: the usual report

        $this->get(route('visitor.form', ['section' => 'sobriety']))->assertSee('name="section" value="sobriety"', false);
        $this->get(route('visitor.form', ['section' => 'x<script>']))->assertDontSee('name="section"', false);
    }

    // ── Deleting an account deletes its analyses ────────────────────────────

    public function test_deleting_an_account_deletes_its_analyses_and_schedules_on_the_engine_and_frees_its_number(): void
    {
        $admin = UserFactory::new()->admin()->create();
        $gone = $this->member();
        $other = $this->member();
        AdminLog::query()->create(['admin_id' => $gone->id, 'admin_label' => 'gone@example.com', 'action' => 'x', 'subject_type' => 'user', 'subject_id' => $gone->id]);
        $listed = 0;
        Http::fake(function (Request $request) use ($gone, &$listed) {
            if ($request->method() === 'DELETE') {
                return Http::response(['ok' => true]);
            }
            if (str_contains($request->url(), '/v1/schedules')) {
                return Http::response(['items' => [$this->schedule((string) $gone->id)]]);
            }

            return Http::response($listed++ === 0
                ? ['total' => 2, 'items' => [$this->scan(self::A, (string) $gone->id), $this->scan(self::B, (string) $gone->id)]]
                : ['total' => 0, 'items' => []]);
        });
        Livewire::actingAs($admin)->test(AdminUsers::class)->call('delete', $gone->id)->assertDispatched('toast', type: 'success');

        $this->assertNull(User::query()->find($gone->id));
        $this->assertNotNull(User::query()->find($other->id));
        Http::assertSent(fn (Request $request) => $request->method() === 'DELETE' && str_ends_with($request->url(), '/v1/scans/'.self::A));
        Http::assertSent(fn (Request $request) => $request->method() === 'DELETE' && str_ends_with($request->url(), '/v1/scans/'.self::B));
        Http::assertSent(fn (Request $request) => $request->method() === 'DELETE' && str_contains($request->url(), '/v1/schedules/'));
        Http::assertSent(fn (Request $request) => ($request->data()['owner'] ?? null) === (string) $gone->id);
        $this->assertNull(AdminLog::query()->where('admin_label', 'gone@example.com')->first()->admin_id, 'the journal keeps the name, not the reusable number');
        $this->assertNull(AdminLog::query()->where('admin_label', 'gone@example.com')->first()->subject_id);

        $freedId = $gone->id;
        $newcomer = $this->member();
        $this->assertSame($freedId, $newcomer->id, 'the next account takes the freed number: no hole');
        $this->assertSame($other->id + 1, $this->member()->id, 'then the numbers go on');
    }

    public function test_when_the_engine_cannot_delete_the_analyses_the_account_is_kept(): void
    {
        $gone = $this->member();
        Http::fake(['engine.test/*' => Http::response('', 500)]);

        Livewire::actingAs(UserFactory::new()->admin()->create())->test(AdminUsers::class)->call('delete', $gone->id)->assertDispatched('toast', type: 'error');

        $this->assertNotNull(User::query()->find($gone->id));
    }

    // ── Paging, select all, mass actions ────────────────────────────────────

    /** @return list<array<string, mixed>> */
    private function scanRows(int $count, string $owner, int $from = 1): array
    {
        return array_map(fn (int $i) => $this->scan(str_pad((string) $i, 32, '0', STR_PAD_LEFT), $owner), range($from, $from + $count - 1));
    }

    public function test_lists_show_100_rows_by_default_and_the_size_can_be_changed_on_the_spot(): void
    {
        Http::fake(['engine.test/v1/scans*' => Http::response(['total' => 230, 'items' => $this->scanRows(3, 'x')])]);
        $admin = UserFactory::new()->admin()->create();

        $page = Livewire::actingAs($admin)->test(ScanList::class, ['scope' => 'all'])->assertSet('perPage', 100)->assertSet('page', 1)->assertSee('1 to 100 of 230', false);
        Http::assertSent(fn (Request $request) => ($request->data()['limit'] ?? null) == 100 && ($request->data()['offset'] ?? null) == 0);

        $page->call('goTo', 3)->assertSee('201 to 230 of 230', false);
        Http::assertSent(fn (Request $request) => ($request->data()['limit'] ?? null) == 100 && ($request->data()['offset'] ?? null) == 200);

        $page->set('perPage', 50)->assertSet('page', 1);
        Http::assertSent(fn (Request $request) => ($request->data()['limit'] ?? null) == 50);
        $page->set('perPage', 7)->assertSet('perPage', 100);   // a size that is not offered falls back to the default
    }

    public function test_a_page_number_beyond_the_last_goes_back_to_the_last_page(): void
    {
        Http::fake(['engine.test/v1/scans*' => fn (Request $request) => Http::response(($request->data()['offset'] ?? 0) >= 100
            ? ['total' => 130, 'items' => []]
            : ['total' => 130, 'items' => $this->scanRows(2, 'x')])]);

        Livewire::actingAs(UserFactory::new()->admin()->create())->test(ScanList::class, ['scope' => 'all'])->call('goTo', 9)->assertSet('page', 2);
    }

    public function test_select_all_ticks_the_page_then_unticks_it_and_the_mass_actions_work_on_the_selection(): void
    {
        $me = $this->member();
        $rows = $this->scanRows(3, (string) $me->id);
        Http::fake([
            'engine.test/v1/scans/*/pin' => Http::response(['ok' => true]),
            'engine.test/v1/scans/*' => fn (Request $request) => Http::response(['scan' => $rows[0], 'report' => null]),
            'engine.test/v1/scans*' => Http::response(['total' => 3, 'items' => $rows]),
        ]);
        $ids = array_column($rows, 'id');

        $page = Livewire::actingAs($me)->test(ScanList::class)
            ->call('togglePage')->assertSet('selected', $ids)
            ->call('togglePage')->assertSet('selected', []);

        $page->call('togglePage')->call('pinSelected', true)->assertDispatched('toast', type: 'success');
        foreach ($ids as $id) {
            Http::assertSent(fn (Request $request) => str_ends_with($request->url(), $id.'/pin') && $request['pinned'] === true);
        }

        $page->call('clearSelection')->assertSet('selected', []);
    }

    public function test_select_every_result_is_capped_to_what_one_action_may_handle(): void
    {
        $me = $this->member();
        Http::fake(['engine.test/v1/scans*' => fn (Request $request) => Http::response(['total' => 500, 'items' => $this->scanRows(100, (string) $me->id, ((int) ($request->data()['offset'] ?? 0)) + 1)])]);

        Livewire::actingAs($me)->test(ScanList::class)->call('selectEveryResult')->assertCount('selected', 200);
    }

    public function test_the_schedules_list_is_paged_and_its_mass_actions_skip_other_peoples_schedules(): void
    {
        $me = $this->member();
        $mine = [self::A, self::B];
        $schedules = fn (string $id, string $owner) => array_replace($this->schedule($owner), ['id' => $id]);
        Http::fake([
            'engine.test/v1/schedules/'.self::A => fn (Request $request) => Http::response($schedules(self::A, (string) $me->id)),
            'engine.test/v1/schedules/'.self::B => Http::response($schedules(self::B, 'someone-else')),
            'engine.test/v1/schedules*' => Http::response(['items' => [$schedules(self::A, (string) $me->id), $schedules(self::B, (string) $me->id)]]),
        ]);

        Livewire::actingAs($me)->test(ScheduleList::class)->assertSet('perPage', 100)
            ->call('togglePage')->assertSet('selected', $mine)
            ->call('bulk', 'pause');

        Http::assertSent(fn (Request $request) => $request->method() === 'PATCH' && str_ends_with($request->url(), self::A) && $request['active'] === false);
        Http::assertNotSent(fn (Request $request) => $request->method() === 'PATCH' && str_ends_with($request->url(), self::B));
        Livewire::actingAs($me)->test(ScheduleList::class)->call('bulk', 'format-the-disk')->assertStatus(422);
    }

    public function test_the_users_and_the_journal_are_paged_too(): void
    {
        $admin = UserFactory::new()->admin()->create();
        UserFactory::new()->count(120)->create();
        foreach (range(1, 130) as $i) {
            AdminLog::query()->create(['action' => "act-$i", 'admin_label' => 'x']);
        }

        Livewire::actingAs($admin)->test(AdminUsers::class)->assertSet('perPage', 100)->assertSee('1 to 100 of 121', false)->call('goTo', 2)->assertSee('101 to 121 of 121', false);
        Livewire::actingAs($admin)->test(JournalPage::class)->assertSee('1 to 100 of 130', false)->set('perPage', 25)->assertSee('1 to 25 of 130', false);
    }
}
