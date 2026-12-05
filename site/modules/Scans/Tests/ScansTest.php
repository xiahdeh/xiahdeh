<?php

namespace Modules\Scans\Tests;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Modules\Accounts\Domain\Factories\UserFactory;
use Modules\Scans\Domain\Actions\StartScan;
use Modules\Scans\Domain\Support\Catalog;
use Modules\Scans\Domain\Support\Grade;
use Modules\Scans\Http\Livewire\NewScan;
use Modules\Scans\Http\Livewire\ScanList;
use Modules\Scans\Http\Livewire\ScanShow;
use Tests\TestCase;

class ScansTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['xiahdeh.turnstile' => ['site_key' => null, 'secret' => null]]);   // the signed-in form skips the check without keys (one test turns it on)
    }

    private const ID = '0123456789abcdef0123456789abcdef';

    /** @return array<string, mixed> */
    private function scan(string $status = 'done', array $overrides = []): array
    {
        return array_replace_recursive([
            'id' => self::ID, 'token' => 'ffffffffffffffffffffffffffffffff', 'url' => 'https://example.com/', 'host' => 'example.com',
            'status' => $status, 'progress' => $status === 'done' ? 100 : 40, 'steps' => ['security_headers' => 'done', 'psi_mobile' => 'running'],
            'createdAt' => 1_795_000_000_000,
            'scores' => ['quality' => 82, 'responsibility' => 70, 'accessibility' => 65, 'sobriety' => 75, 'performance' => 91, 'efficiency' => 93, 'visibility' => 89, 'security' => 40, 'stability' => 35, 'conformity' => 45],
        ], $overrides);
    }

    public function test_the_pages_are_for_signed_in_users(): void
    {
        $this->get(route('scans.create'))->assertRedirect(route('login'));
        $this->get(route('scans.index'))->assertRedirect(route('login'));
        $this->get(route('scans.show', ['id' => self::ID]))->assertRedirect(route('login'));
    }

    public function test_a_scan_is_sent_to_the_engine_with_the_server_side_key_then_the_progress_page_opens(): void
    {
        Http::fake(['engine.test/v1/scans' => Http::response(['id' => self::ID, 'token' => 't', 'status' => 'queued', 'position' => 1], 202)]);

        Livewire::actingAs(UserFactory::new()->admin()->create())->test(NewScan::class)
            ->set('address', 'example.com')
            ->call('submit')
            ->assertRedirect(route('scans.show', ['id' => self::ID]));

        Http::assertSent(fn (Request $request) => $request->url() === 'http://engine.test/v1/scans'
            && $request->hasHeader('X-API-Key', 'test-key')
            && $request['url'] === 'https://example.com'
            && $request['locale'] === 'en');
    }

    public function test_an_invalid_address_never_reaches_the_engine(): void
    {
        Http::fake();

        Livewire::actingAs(UserFactory::new()->admin()->create())->test(NewScan::class)
            ->set('address', 'not a url')
            ->call('submit')
            ->assertHasErrors('address');
        Livewire::actingAs(UserFactory::new()->admin()->create())->test(NewScan::class)
            ->set('address', 'ftp://example.com')
            ->call('submit')
            ->assertHasErrors('address');

        Http::assertNothingSent();
    }

    public function test_an_address_refused_by_the_engine_says_why(): void
    {
        Http::fake(['engine.test/*' => Http::response(['error' => 'non_public_host'], 400)]);

        Livewire::actingAs(UserFactory::new()->admin()->create())->test(NewScan::class)
            ->set('address', 'http://intranet.local')
            ->call('submit')
            ->assertHasErrors('address')
            ->assertSee('does not point to a public website');
    }

    public function test_an_unreachable_engine_is_a_polite_message_not_an_error_page(): void
    {
        Http::fake(['engine.test/*' => Http::response('', 502)]);

        Livewire::actingAs(UserFactory::new()->admin()->create())->test(NewScan::class)
            ->set('address', 'example.com')
            ->call('submit')
            ->assertHasErrors('address')
            ->assertSee('not available right now');
    }

    public function test_the_list_shows_the_scans(): void
    {
        Http::fake(['engine.test/v1/scans*' => Http::response(['total' => 1, 'items' => [$this->scan()]])]);

        $this->actingAs(UserFactory::new()->admin()->create())->get(route('scans.index'))->assertOk()->assertSee('example.com')->assertSee('Done')->assertSee(route('scans.show', ['id' => self::ID]), false);
    }

    public function test_the_list_tags_each_scan_with_its_date_version_and_who_asked_for_it(): void
    {
        $owner = UserFactory::new()->create(['name' => 'Marie Dupont']);
        Http::fake(['engine.test/v1/scans*' => Http::response(['total' => 2, 'items' => [
            $this->scan('done', ['owner' => (string) $owner->id, 'engineVersion' => '2026.11.22.5']),
            $this->scan('done', ['id' => str_repeat('b', 32), 'owner' => null, 'email' => 'visitor@example.org', 'kind' => 'public']),
        ]])]);

        $html = $this->actingAs(UserFactory::new()->admin()->create())->get(route('scans.index'))->assertOk()->getContent();

        foreach (['Marie Dupont', '2026.11.22.5', 'Visitor', 'visitor@example.org'] as $expected) {   // a visitor's report goes to the address he gave: a recipient tag
            $this->assertStringContainsString($expected, $html, $expected);
        }
    }

    public function test_the_list_survives_an_engine_outage(): void
    {
        Http::fake(['engine.test/*' => Http::response('', 500)]);

        Livewire::actingAs(UserFactory::new()->admin()->create())->test(ScanList::class)->assertSee('not available right now');
    }

    public function test_a_running_scan_shows_its_progress_and_keeps_polling(): void
    {
        Http::fake(['engine.test/v1/scans/*' => Http::response(['scan' => $this->scan('running'), 'report' => null])]);

        $html = $this->actingAs(UserFactory::new()->admin()->create())->get(route('scans.show', ['id' => self::ID]))->assertOk()->getContent();

        $this->assertStringContainsString('<progress', $html);
        $this->assertStringContainsString('value="40"', $html);
        $this->assertStringContainsString('wire:poll', $html);
        $this->assertStringContainsString('Analysis in progress', $html);
    }

    public function test_a_finished_scan_shows_grade_tags_and_stops_polling(): void
    {
        Http::fake(['engine.test/v1/scans/*' => Http::response(['scan' => $this->scan(), 'report' => []])]);

        $html = $this->actingAs(UserFactory::new()->admin()->create())->get(route('scans.show', ['id' => self::ID]))->assertOk()->getContent();

        $this->assertStringContainsString('Grade B, 82%', $html);   // quality 82 => B
        $this->assertStringContainsString('Grade E, 35%', $html);   // stability 35 => E
        $this->assertSame(9, substr_count($html, 'class="scans__radar-axis'), 'one point per pillar and sub-pillar');
        $this->assertStringContainsString('scans__radar-hub', $html);   // the quality sits in the centre
        $this->assertStringContainsString("wire:click=\"setSection('stability')\"", $html);   // a sub-pillar of the list opens its details
        $this->assertStringNotContainsString('scans__summary--stack', $html);
        $this->assertStringNotContainsString('wire:poll.3s', $html);   // the bell polls on its own, slowly
    }

    /** @return array<string, mixed> a report with the tools the sub-pillars list */
    private function report(): array
    {
        $axe = array_map(fn (int $i) => ['id' => "rule-$i", 'status' => 'failed', 'impact' => 'serious', 'title' => "Axe failed rule $i", 'url' => 'https://dequeuniversity.com/rules/axe/4.11/x', 'count' => 2, 'items' => [['target' => '#a', 'html' => '<img src="x">']]], range(1, 7));

        return ['tools' => [
            'ecoindex' => ['score' => 43, 'grade' => 'D', 'dom' => 1470, 'requests' => 40, 'size' => 1.099, 'water' => 3.21, 'gas' => 2.14],
            'axe' => ['scores' => ['failed' => 7, 'passed' => 1], 'rules' => [...$axe, ['id' => 'ok', 'status' => 'passed', 'impact' => null, 'title' => 'Passed rule', 'url' => '', 'count' => 9]]],
            'greenit' => ['evaluated' => 2, 'rules' => [
                ['id' => 35, 'status' => 'failed', 'value' => 13, 'limit' => 10, 'sub-pillars' => ['sobriety', 'efficiency']],
                ['id' => 32, 'status' => 'passed', 'sub-pillars' => ['sobriety']],
                ['id' => 1, 'status' => 'skipped', 'sub-pillars' => ['sobriety']],
            ]],
            'opquast' => ['evaluated' => 2, 'rules' => [
                ['id' => 136, 'status' => 'failed', 'ai' => true, 'details' => ['Lien sans <b>intitulé</b>'], 'sub-pillars' => ['accessibility', 'visibility']],
                ['id' => 130, 'status' => 'passed', 'ai' => false, 'sub-pillars' => ['accessibility']],
            ]],
            'securityheaders' => ['rules' => [['id' => 'content-security-policy', 'present' => false, 'value' => null], ['id' => 'x-frame-options', 'present' => true, 'value' => 'DENY']]],
        ], 'errors' => ['gemini' => 'Gemini : HTTP 503']];
    }

    public function test_a_client_sees_five_rules_per_list_and_the_booking_banner_when_looking_into_a_sub_pillar(): void
    {
        Http::fake(['engine.test/v1/scans/*' => Http::response(['scan' => $this->scan(), 'report' => $this->report()])]);
        $admin = UserFactory::new()->admin()->create();
        $show = fn (array $query) => $this->actingAs($admin)->get(route('scans.show', ['id' => self::ID, 'client' => 1] + $query))->assertOk()->getContent();   // an administrator looking as a client

        $overview = $show([]);
        $this->assertStringContainsString('href="https://meet.brevo.com/xiahdeh"', $overview);                // the sticky banner
        $this->assertStringContainsString('Need to improve the quality of your website?', $overview);
        $this->assertStringContainsString('Analysis details', $overview);
        $this->assertStringNotContainsString('Axe failed rule 6', $overview);                                  // nothing is open: no grey box, no tool (the action plan only names the first five unmet rules)
        $this->assertStringNotContainsString('Select a sub-pillar', $overview);
        $this->assertStringContainsString('aria-haspopup="dialog"', $overview);                              // a sub-pillar opens a sheet
        $this->assertStringNotContainsString('scans__sheet', $overview);

        $axe = $show(['section' => 'accessibility', 'outil' => 'axe']);
        $this->assertStringContainsString('scans__sheet', $axe);                                               // the full-screen sheet of the sub-pillar
        $this->assertStringContainsString('wire:click="closeSection"', $axe);
        foreach (range(1, 5) as $i) {
            $this->assertStringContainsString("Axe failed rule $i", $axe);
        }
        $this->assertStringNotContainsString('Axe failed rule 6', $axe);                                       // only the first five
        $this->assertStringContainsString('You are limited to 5 items per category.', $axe);               // the dashed note
        $this->assertStringContainsString('scans__ring-part--failed', $axe);                                   // the ring beside the grade tag...
        $this->assertStringContainsString('1 respected', $axe);                                                 // ...read as a sentence, with its total
        $this->assertStringNotContainsString('Passed rule', $axe);
        $this->assertStringContainsString("setFilter('passed')", $axe);                // the same filters for everybody
        $this->assertStringNotContainsString('The AI reading of the page failed', $axe);
        $this->assertStringNotContainsString('HTTP 503', $axe);                                                // the technical error stays in the engine

        $this->assertStringContainsString('Passed rule', $show(['section' => 'accessibility', 'outil' => 'axe', 'filtre' => 'passed']));
        $this->assertStringContainsString('The label of each link is present in the source code', $show(['section' => 'accessibility', 'outil' => 'opquast']));   // Opquast rule 136
        $greenit = $show(['section' => 'sobriety', 'outil' => 'greenit']);
        $this->assertStringContainsString('Limit the number of CSS', $greenit);                                // GreenIT rule 35, English title
        $this->assertStringNotContainsString('Eliminate non-essential features', $greenit);                    // a skipped rule is not listed
        $eco = $show(['section' => 'sobriety', 'outil' => 'ecoindex']);
        $this->assertStringContainsString('1,470', $eco);                                                       // DOM elements, locale-formatted
        $this->assertStringContainsString('D • 43%', $eco);                                                     // EcoIndex "D" as a tag
    }

    public function test_a_rule_opens_in_the_side_panel_with_its_explanation_and_the_site_content_is_escaped(): void
    {
        Http::fake(['engine.test/v1/scans/*' => Http::response(['scan' => $this->scan(), 'report' => $this->report()])]);
        $admin = UserFactory::new()->admin()->create();

        Livewire::actingAs($admin)->test(ScanShow::class, ['id' => self::ID])
            ->assertDontSee('aria-labelledby="rule-title"', false)
            ->call('openRule', 'opquast:136')
            ->assertSee('aria-labelledby="rule-title"', false)
            ->assertSee('Objectives')
            ->assertSee('AI')
            ->assertSee('Lien sans &lt;b&gt;intitulé&lt;/b&gt;', false)
            ->assertDontSee('<b>intitulé</b>', false)
            ->assertSee('href="https://checklists.opquast.com/', false)
            ->call('closeRule')->assertDontSee('aria-labelledby="rule-title"', false)
            ->call('openRule', 'axe:rule-2')->assertSee('Axe failed rule 2')->assertSee('href="https://dequeuniversity.com/rules/axe/4.11/x"', false)
            ->call('openRule', 'greenit:35')->assertSee('Measured')->assertSee('13 (10)');
    }

    public function test_only_rules_the_page_shows_can_be_opened_by_a_client(): void
    {
        Http::fake(['engine.test/v1/scans/*' => Http::response(['scan' => $this->scan(), 'report' => $this->report()])]);

        Livewire::actingAs(UserFactory::new()->admin()->create())->test(ScanShow::class, ['id' => self::ID])
            ->call('toggleClientView')->assertSet('clientView', true)
            ->call('openRule', 'axe:rule-5')->assertDontSee('aria-labelledby="rule-title"', false)            // nothing is open yet: no rule is listed
            ->call('setSection', 'accessibility')->call('setTool', 'axe')
            ->call('openRule', 'axe:rule-6')->assertDontSee('aria-labelledby="rule-title"', false)            // the 6th one is not listed
            ->call('openRule', 'axe:rule-5')->assertSee('aria-labelledby="rule-title"', false)
            ->call('openRule', 'nope:1')->assertDontSee('aria-labelledby="rule-title"', false)
            ->call('openRule', 'axe:../../etc')->assertDontSee('aria-labelledby="rule-title"', false);
    }

    public function test_the_rules_a_tool_could_not_judge_are_listed_under_their_own_filter_and_the_side_panel_tags_them(): void
    {
        Http::fake(['engine.test/v1/scans/*' => Http::response(['scan' => $this->scan(), 'report' => $this->report()])]);

        $page = Livewire::actingAs(UserFactory::new()->admin()->create())->test(ScanShow::class, ['id' => self::ID])
            ->call('setSection', 'sobriety')->call('setTool', 'greenit');

        $page->assertSee('Unmet rules')->assertSee('Met rules')->assertSee('Unassessed rules')
            ->assertSee(' not evaluated')->assertSee('1 not respected')->assertSee('1 respected')
            ->assertSee(Catalog::for('greenit', 'en')['rules'][35])->assertDontSee(Catalog::for('greenit', 'en')['rules'][1]);
        $page->call('setFilter', 'neutral')->assertSee(Catalog::for('greenit', 'en')['rules'][1])->assertSee('data-status="neutral"', false)->assertDontSee('data-status="failed"', false);   // the action plan names rule 35 as a tag: look at the status dots
        $page->call('setFilter', 'all')->assertSee(Catalog::for('greenit', 'en')['rules'][1])->assertSee('data-status="failed"', false)->assertSee('data-status="passed"', false);
        // The singular tag is the one of the side panel, not of the list.
        $page->call('openRule', 'greenit:1')->assertSee('Not evaluated');
        $page->call('openRule', 'greenit:35')->assertSee('Not respected');
        $page->call('openRule', 'greenit:32')->assertSee('Respected');
    }

    public function test_the_pagespeed_measures_are_shown_to_a_client_too(): void
    {
        $report = $this->report();
        $report['tools']['pagespeedinsights'] = ['scores' => ['mobile' => ['performance' => 70], 'desktop' => ['performance' => 90]], 'metrics' => ['mobile' => ['lcp' => ['display' => '3,1 s', 'score' => 60]]], 'rules' => ['mobile' => [], 'desktop' => []]];
        Http::fake(['engine.test/v1/scans/*' => Http::response(['scan' => $this->scan(), 'report' => $report])]);

        Livewire::actingAs(UserFactory::new()->admin()->create())->test(ScanShow::class, ['id' => self::ID])
            ->call('toggleClientView')->assertSet('clientView', true)
            ->call('setSection', 'efficiency')->call('setTool', 'pagespeed')
            ->assertSee('Largest Contentful Paint')->assertSee('3,1 s')->assertSee('Measured by Google PageSpeed Insights');
    }

    public function test_an_administrator_sees_every_rule_and_can_look_as_a_client_while_a_member_always_does(): void
    {
        $member = UserFactory::new()->create();
        Http::fake(['engine.test/v1/scans/*' => Http::response(['scan' => $this->scan(overrides: ['owner' => (string) $member->id]), 'report' => $this->report()])]);

        Livewire::actingAs($member)->test(ScanShow::class, ['id' => self::ID])
            ->assertDontSee('Simplified view')->call('toggleClientView')->assertSet('clientView', false)
            ->call('setSection', 'accessibility')->assertSee('Axe failed rule 5')->assertDontSee('Axe failed rule 6')->assertSee('Need to improve the quality of your website?');

        $component = Livewire::actingAs(UserFactory::new()->admin()->create())->test(ScanShow::class, ['id' => self::ID])
            ->assertSee('Simplified view')->assertDontSee('Need to improve the quality of your website?')   // no banner for the administrator
            ->call('setSection', 'accessibility')->assertSet('section', 'accessibility')->assertSee('An accessible website is a usable website.')->assertSee('Axe failed rule 6')   // every rule, not only five
            ->call('closeSection')->assertSet('section', '')
            ->call('setSection', 'accessibility')->call('setTool', 'opquast')->assertSee('The label of each link is present in the source code')->assertDontSee('Axe failed rule 6')
            ->call('setFilter', 'passed')->assertSee(Catalog::for('opquast', 'en')['rules'][130])
            ->call('toggleClientView')->assertSet('clientView', true)->assertSee('Leave the simplified view')->assertSee('Need to improve the quality of your website?')
            ->call('setTool', 'axe')->call('setFilter', 'failed')->assertSee('Axe failed rule 5')->assertDontSee('Axe failed rule 6');
        $component->call('setSection', 'bogus')->assertSet('section', '')->call('setTool', 'bogus')->assertSet('tool', '')->call('setFilter', 'bogus')->assertSet('filter', 'failed');
    }

    public function test_the_analyses_of_the_same_address_show_a_chart_and_a_header_button_to_switch_between_them(): void
    {
        $older = ['id' => str_repeat('1', 32), 'finishedAt' => 1_794_000_000_000, 'scores' => ['quality' => 60, 'responsibility' => 70, 'performance' => 91, 'security' => 55]];
        $middle = ['id' => str_repeat('2', 32), 'finishedAt' => 1_794_500_000_000, 'scores' => ['quality' => 70, 'responsibility' => 70, 'performance' => 91, 'security' => 40]];
        $current = ['id' => self::ID, 'finishedAt' => 1_795_000_060_000, 'scores' => $this->scan()['scores']];
        Http::fake(['engine.test/v1/scans/*' => Http::response(['scan' => $this->scan(), 'report' => [], 'history' => [$older, $middle, $current]])]);
        $this->travelTo(Carbon::createFromTimestamp(1_795_100_000));   // the default period is the last month

        $html = $this->actingAs(UserFactory::new()->admin()->create())->get(route('scans.show', ['id' => self::ID]))->assertOk()->getContent();

        $this->assertStringContainsString('Analysis history', $html);
        $this->assertStringContainsString('<svg viewBox="0 0 560', $html);                      // the chart
        $this->assertStringContainsString('scans__chart-line--quality', $html);
        $this->assertSame(3, substr_count($html, 'class="scans__chart-hit"'), 'one clickable point per analysis');
        $this->assertStringContainsString('class="scans__tip', $html);                          // the box a point opens
        $this->assertSame(10, substr_count($html, 'class="scans__legend-btn"'), 'quality, 3 pillars and 6 sub-pillars: each entry shows or hides its line');
        $this->assertStringContainsString('scans__chart-line--accessibility', $html);                    // the sub-pillars are drawn too
        $this->assertStringContainsString('class="dropdown__panel scans__switch"', $html);     // the header button lists the analyses of the address...
        $this->assertStringContainsString('href="'.route('scans.show', ['id' => $older['id']]).'"', $html);   // ...each opens that analysis
        $this->assertStringContainsString('aria-current="page"', $html);
        $this->assertStringContainsString('id="chart-range"', $html, 'the period of the chart can be chosen');
        $this->assertStringContainsString('shiftChart(1)', $html);
        $this->assertStringNotContainsString('▲', $html);
    }

    public function test_a_visitor_switches_between_his_own_analyses_by_token(): void
    {
        $token = str_repeat('f', 32);
        $older = ['token' => str_repeat('e', 32), 'finishedAt' => 1_794_000_000_000, 'scores' => ['quality' => 60]];
        $current = ['token' => $token, 'finishedAt' => 1_795_000_060_000, 'scores' => ['quality' => 82]];
        Http::fake(['engine.test/v1/public/*' => Http::response(['scan' => $this->scan(), 'position' => 0, 'report' => [], 'history' => [$older, $current]])]);

        $html = $this->get(route('visitor.show', ['token' => $token]))->assertOk()->getContent();

        $this->assertStringContainsString('href="'.route('visitor.show', ['token' => $older['token']]).'"', $html);
        $this->assertStringContainsString('scans__chart-hit', $html);
    }

    public function test_an_address_analysed_once_has_no_progress_card(): void
    {
        Http::fake(['engine.test/v1/scans/*' => Http::response(['scan' => $this->scan(), 'report' => [], 'history' => [['id' => self::ID, 'finishedAt' => 1_795_000_060_000, 'scores' => $this->scan()['scores']]]])]);

        $this->actingAs(UserFactory::new()->admin()->create())->get(route('scans.show', ['id' => self::ID]))->assertOk()->assertDontSee('Analysis history');
    }

    public function test_the_header_has_the_pin_and_delete_buttons_and_they_act_on_this_analysis(): void
    {
        $owner = UserFactory::new()->create();
        Http::fake([
            'engine.test/v1/scans/'.self::ID.'/pin' => Http::response(['ok' => true]),
            'engine.test/v1/scans/'.self::ID => fn ($request) => $request->method() === 'DELETE' ? Http::response(['ok' => true]) : Http::response(['scan' => $this->scan('done', ['owner' => (string) $owner->id, 'pinned' => false]), 'report' => [], 'history' => []]),
        ]);

        $this->actingAs($owner)->get(route('scans.show', ['id' => self::ID]))->assertOk()->assertSee('wire:click="pin(true)"', false)->assertSee('wire:click="delete"', false);

        Livewire::actingAs($owner)->test(ScanShow::class, ['id' => self::ID])->call('pin', true)->assertDispatched('toast');
        Http::assertSent(fn ($request) => str_ends_with($request->url(), '/pin') && $request['pinned'] === true);

        Livewire::actingAs($owner)->test(ScanShow::class, ['id' => self::ID])->call('delete')->assertRedirect(route('scans.index'));
        Http::assertSent(fn ($request) => $request->method() === 'DELETE');
    }

    public function test_the_header_card_shows_the_tags_of_the_analysis_and_who_asked_for_it(): void
    {
        $owner = UserFactory::new()->create(['name' => 'Marie Dupont']);
        Http::fake(['engine.test/v1/scans/*' => Http::response(['scan' => $this->scan('done', ['owner' => (string) $owner->id, 'engineVersion' => '2026.11.22.5', 'recipients' => ['pierre@dupont.fr', 'a@b.fr', 'c@d.fr'], 'kind' => 'schedule']), 'report' => [], 'history' => []])]);

        $html = $this->actingAs(UserFactory::new()->admin()->create())->get(route('scans.show', ['id' => self::ID]))->assertOk()->getContent();

        foreach (['2026.11.22.5', 'Marie Dupont', 'pierre@dupont.fr', 'a@b.fr', '+1'] as $expected) {
            $this->assertStringContainsString($expected, $html, $expected);
        }
        $this->assertStringNotContainsString('c@d.fr', $html, 'only two addresses are written out');
        $this->assertStringNotContainsString('Origin :', $html, 'a scheduled analysis belongs to its account: no extra origin tag');
    }

    public function test_a_scan_without_browser_measurements_says_so(): void
    {
        Http::fake(['engine.test/v1/scans/*' => Http::response(['scan' => $this->scan(), 'report' => ['errors' => ['browser' => 'HTTP 403']]])]);

        $html = $this->actingAs(UserFactory::new()->admin()->create())->get(route('scans.show', ['id' => self::ID]))->assertOk()->getContent();

        $this->assertStringContainsString('could not be made for this scan', $html);
        $this->assertStringNotContainsString('HTTP 403', $html); // the raw tool error stays on the engine side
        $this->assertStringNotContainsString('Environmental impact', $html);
    }

    public function test_an_unknown_scan_is_a_404(): void
    {
        Http::fake(['engine.test/v1/scans/*' => Http::response(['error' => 'not_found'], 404)]);

        $this->actingAs(UserFactory::new()->admin()->create())->get(route('scans.show', ['id' => self::ID]))->assertNotFound();
        $this->actingAs(UserFactory::new()->admin()->create())->get('/analyses/not-an-id')->assertNotFound();
    }

    public function test_grades_follow_the_engine_thresholds(): void
    {
        $this->assertSame('A', Grade::letter(90));
        $this->assertSame('B', Grade::letter(89));
        $this->assertSame('B', Grade::letter(75));
        $this->assertSame('C', Grade::letter(60));
        $this->assertSame('D', Grade::letter(45));
        $this->assertSame('E', Grade::letter(30));
        $this->assertSame('F', Grade::letter(29));
        $this->assertNull(Grade::letter(null));
    }

    public function test_the_scheme_is_added_when_forgotten(): void
    {
        $this->assertSame('https://example.com', StartScan::normalize(' example.com '));
        $this->assertSame('http://example.com', StartScan::normalize('http://example.com'));
    }
}
