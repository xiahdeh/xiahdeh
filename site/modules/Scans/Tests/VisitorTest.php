<?php

namespace Modules\Scans\Tests;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Modules\Scans\Mail\ScanReportMail;
use Tests\TestCase;

class VisitorTest extends TestCase
{
    use RefreshDatabase;

    private const TOKEN = 'ffffffffffffffffffffffffffffffff';

    private const TURNSTILE = 'challenges.cloudflare.com/turnstile/v0/siteverify';

    /** @return array<string, mixed> */
    private function form(array $overrides = []): array
    {
        return array_replace(['address' => 'example.com', 'email' => 'Visitor@Example.com', 'consent' => '1', 'cf-turnstile-response' => 'solved'], $overrides);
    }

    private function fakeEngineAccepting(bool $turnstile = true): void
    {
        Http::fake([
            self::TURNSTILE => Http::response(['success' => $turnstile]),
            'engine.test/v1/scans' => Http::response(['id' => 'a', 'token' => self::TOKEN, 'status' => 'queued', 'position' => 0], 202),
        ]);
    }

    // ── The form ─────────────────────────────────────────────────────────────

    public function test_the_form_is_public_and_shows_the_turnstile_widget(): void
    {
        $this->get(route('visitor.form'))->assertOk()
            ->assertSee('class="cf-turnstile" data-sitekey="test-site-key"', false)
            ->assertSee('name="consent"', false);
    }

    public function test_the_form_pages_may_be_framed_by_the_marketing_site_and_nothing_else_may(): void
    {
        config(['xiahdeh.csp.enabled' => true]);

        $form = $this->get(route('visitor.form'));
        $policy = (string) $form->headers->get('Content-Security-Policy');
        $this->assertStringContainsString("frame-ancestors 'self' https://www.xiahdeh.com https://xiahdeh.com", $policy);
        $this->assertMatchesRegularExpression('/script-src [^;]*https:\/\/challenges\.cloudflare\.com/', $policy);
        $this->assertNull($form->headers->get('X-Frame-Options'));

        // The widget origin is allowed everywhere once the keys are set (signed-in forms load it after a wire:navigate)...
        $this->assertStringContainsString('challenges.cloudflare.com', (string) $this->get(route('visitor.show', ['token' => self::TOKEN]))->headers->get('Content-Security-Policy'));
        // ...but only the form pages may be framed.
        $login = $this->get(route('login'));
        $this->assertStringContainsString("frame-ancestors 'none'", (string) $login->headers->get('Content-Security-Policy'));
        $this->assertSame('DENY', $login->headers->get('X-Frame-Options'));
    }

    public function test_a_visitor_scan_goes_to_the_engine_with_the_public_key_the_email_and_the_consent(): void
    {
        $this->fakeEngineAccepting();

        $this->post(route('visitor.store'), $this->form())->assertRedirect(route('visitor.show', ['token' => self::TOKEN]));

        Http::assertSent(fn (Request $request) => $request->url() === 'http://engine.test/v1/scans'
            && $request->hasHeader('X-API-Key', 'test-public-key')
            && $request['url'] === 'https://example.com'
            && $request['email'] === 'visitor@example.com'
            && $request['consent'] === true
            && $request['locale'] === 'en');
        Http::assertSent(fn (Request $request) => str_contains($request->url(), self::TURNSTILE) && $request['secret'] === 'test-turnstile-secret' && $request['response'] === 'solved');
    }

    public function test_without_a_solved_challenge_nothing_reaches_the_engine(): void
    {
        $this->fakeEngineAccepting(turnstile: false);

        $this->post(route('visitor.store'), $this->form())->assertSessionHasErrors('turnstile');
        $this->post(route('visitor.store'), $this->form(['cf-turnstile-response' => '']))->assertSessionHasErrors('turnstile');

        Http::assertNotSent(fn (Request $request) => str_contains($request->url(), 'engine.test'));
    }

    public function test_the_form_stays_closed_when_turnstile_is_not_configured(): void
    {
        config(['xiahdeh.turnstile.site_key' => null, 'xiahdeh.turnstile.secret' => null]);
        Http::fake();

        $this->get(route('visitor.form'))->assertOk()->assertDontSee('cf-turnstile')->assertSee('not available right now');
        $this->post(route('visitor.store'), $this->form())->assertSessionHasErrors('turnstile');

        Http::assertNothingSent();
    }

    public function test_the_form_requires_a_valid_address_an_email_and_the_consent(): void
    {
        $this->fakeEngineAccepting();

        $this->post(route('visitor.store'), $this->form(['address' => 'not a url']))->assertSessionHasErrors('address');
        $this->post(route('visitor.store'), $this->form(['address' => 'ftp://example.com']))->assertSessionHasErrors('address');
        $this->post(route('visitor.store'), $this->form(['email' => 'nope']))->assertSessionHasErrors('email');
        $this->post(route('visitor.store'), $this->form(['consent' => null]))->assertSessionHasErrors('consent');

        Http::assertNotSent(fn (Request $request) => str_contains($request->url(), 'engine.test'));
    }

    public function test_one_address_cannot_be_flooded_with_reports(): void
    {
        $this->fakeEngineAccepting();

        foreach (range(1, 5) as $i) {
            $this->post(route('visitor.store'), $this->form())->assertRedirect();
        }
        $this->post(route('visitor.store'), $this->form())->assertSessionHasErrors('email');
    }

    public function test_the_engine_refusals_are_explained_to_the_visitor(): void
    {
        Http::fake([
            self::TURNSTILE => Http::response(['success' => true]),
            'engine.test/v1/scans' => Http::sequence()
                ->push(['error' => 'too_many_pending'], 429)
                ->push(['error' => 'non_public_host'], 400)
                ->push([], 503),
        ]);

        $this->post(route('visitor.store'), $this->form())->assertSessionHasErrors(['address' => 'You already have analyses waiting. Wait for the report e-mail before asking for another one.']);
        $this->post(route('visitor.store'), $this->form())->assertSessionHasErrors(['address' => 'This address cannot be analysed: it does not point to a public website.']);
        $this->post(route('visitor.store'), $this->form())->assertSessionHasErrors(['address' => 'The scan engine is not available right now. Try again in a moment.']);
    }

    // ── The result page ──────────────────────────────────────────────────────

    /** @return array<string, mixed> */
    private function visitorScan(string $status, array $extra = []): array
    {
        return array_replace_recursive([
            'scan' => [
                'token' => self::TOKEN, 'url' => 'https://example.com/', 'host' => 'example.com', 'status' => $status, 'progress' => 40, 'locale' => 'fr',
                'steps' => ['security_headers' => 'done', 'psi_mobile' => 'running'],
                'scores' => ['quality' => 82, 'responsibility' => 70, 'performance' => 91, 'security' => 40],
            ],
            'position' => 0,
            'report' => null,
        ], $extra);
    }

    public function test_the_result_page_follows_the_scan_in_the_language_it_was_asked_in(): void
    {
        Http::fake(['engine.test/v1/public/'.self::TOKEN => Http::response($this->visitorScan('queued', ['position' => 2]))]);

        $this->get(route('visitor.show', ['token' => self::TOKEN]))->assertOk()
            ->assertSee('wire:poll', false)
            ->assertSee('En file d\'attente')
            ->assertSee('2 analyses devant la vôtre')
            ->assertSee('par e-mail');
        Http::assertSent(fn (Request $request) => $request->hasHeader('X-API-Key', 'test-key')); // reading by token is done with the site's key: the token is the secret
    }

    public function test_a_finished_scan_shows_the_scores_and_the_action_plan_written_from_them_but_not_the_technical_detail(): void
    {
        $report = ['tools' => ['securityheaders' => ['rules' => [['id' => 'x', 'present' => true, 'value' => 'SECRET-TECHNICAL-VALUE']]]]];
        Http::fake(['engine.test/v1/public/'.self::TOKEN => Http::response($this->visitorScan('done', ['report' => $report]))]);

        $html = $this->get(route('visitor.show', ['token' => self::TOKEN]))->assertOk()->getContent();

        $this->assertStringNotContainsString('wire:poll', $html);
        $this->assertStringContainsString('Votre site internet présente un niveau de qualité satisfaisante', $html);                            // quality 82 => B
        $this->assertStringContainsString('Votre site internet présente des problèmes sérieux de stabilité et de conformité', $html);                           // security 40 => E
        $this->assertStringContainsString('Votre site internet offre un bon niveau de Performance', $html);                                  // performance 91 => A
        $this->assertLessThan(strpos($html, 'Votre site internet offre un bon niveau de Performance'), strpos($html, 'Votre site internet présente des problèmes sérieux de stabilité et de conformité'), 'the pillars come weakest first: Security (E) before Performance (A)');
        $this->assertStringContainsString('Accessibilité', $html);                                                            // the tags of the sub-pillars
        $this->assertStringNotContainsString('Rédigé par une IA', $html);
        $this->assertStringNotContainsString('SECRET-TECHNICAL-VALUE', $html);
    }

    public function test_an_unknown_token_is_a_404(): void
    {
        Http::fake(['engine.test/v1/public/*' => Http::response(['error' => 'not_found'], 404)]);

        $this->get(route('visitor.show', ['token' => self::TOKEN]))->assertNotFound();
        $this->get('/rapport/not-a-token')->assertNotFound();
    }

    public function test_the_engine_being_down_shows_a_message_not_a_crash(): void
    {
        Http::fake(['engine.test/v1/public/*' => Http::response([], 503)]);

        $this->get(route('visitor.show', ['token' => self::TOKEN]))->assertOk()->assertSee('not available right now');
    }

    // ── The webhook and the e-mail ───────────────────────────────────────────

    /** @return array<string, mixed> */
    private function event(string $event = 'scan.finished', array $extra = []): array
    {
        return array_replace([
            'event' => $event, 'scanId' => 'a', 'token' => self::TOKEN, 'url' => 'https://example.com/', 'host' => 'example.com', 'kind' => 'public',
            'status' => 'done', 'email' => 'visitor@example.com', 'locale' => 'fr', 'scores' => ['quality' => 82, 'responsibility' => 70, 'performance' => 91, 'security' => 40],
        ], $extra);
    }

    /** @param  array<string, mixed>  $payload */
    private function deliver(array $payload, string $eventId = '1', ?int $timestamp = null, ?string $secret = null)
    {
        $body = json_encode($payload);
        $timestamp ??= time();

        return $this->call('POST', '/api/v1/webhooks/engine', server: [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_XIAHDEH_EVENT_ID' => $eventId,
            'HTTP_X_XIAHDEH_TIMESTAMP' => (string) $timestamp,
            'HTTP_X_XIAHDEH_SIGNATURE' => 'sha256='.hash_hmac('sha256', $timestamp.'.'.$body, $secret ?? 'test-webhook-secret'),
        ], content: $body);
    }

    public function test_a_signed_finished_event_sends_the_report_mail_in_the_visitors_language_with_the_details_and_the_action_plan(): void
    {
        Mail::fake();
        Http::fake(['engine.test/v1/public/'.self::TOKEN => Http::response($this->visitorScan('done', ['report' => ['tools' => ['securityheaders' => ['rules' => [['id' => 'content-security-policy', 'present' => false, 'value' => null]]]]]]))]);

        $this->deliver($this->event())->assertOk();

        Mail::assertSent(ScanReportMail::class, function (ScanReportMail $mail) {
            $this->assertTrue($mail->hasTo('visitor@example.com'));
            $this->assertSame('fr', $mail->locale);
            app()->setLocale('fr');   // the real send does this around the build; here the envelope is read directly
            $this->assertSame('Votre analyse de example.com est prête', $mail->envelope()->subject);
            $html = $mail->render();
            $this->assertStringContainsString(route('visitor.show', ['token' => self::TOKEN]), $html);
            $this->assertStringContainsString("Détails de l'analyse", $html);
            $this->assertStringContainsString('cid:radar@xiahdeh', $html);   // the web chart travels inside the message
            $this->assertStringContainsString("Plan d'action", $html);
            $this->assertSame('security', $mail->plan['points'][0]['pillar']);   // the weakest pillar first (security 40)
            $this->assertNotSame([], $mail->plan['points'][0]['subs'][0]['tools']);   // with the unmet rules of its tools
            $this->assertStringContainsString('>B<', $html);   // quality 82 = B

            return true;
        });
    }

    public function test_the_mail_still_goes_out_when_the_report_cannot_be_read(): void
    {
        Mail::fake();
        Http::fake(['engine.test/v1/public/*' => Http::response([], 503)]);

        $this->deliver($this->event())->assertOk();

        Mail::assertSent(ScanReportMail::class, fn (ScanReportMail $mail) => $mail->plan === null && $mail->scores['quality'] === 82);
    }

    public function test_a_failed_scan_sends_a_mail_that_leads_back_to_the_form(): void
    {
        Mail::fake();

        $this->deliver($this->event('scan.failed', ['status' => 'error', 'scores' => []]))->assertOk();

        Mail::assertSent(ScanReportMail::class, function (ScanReportMail $mail) {
            $this->assertTrue($mail->failed);
            $this->assertSame(route('visitor.form'), $mail->link);
            app()->setLocale('fr');
            $this->assertSame('Votre analyse de example.com n\'a pas pu être terminée', $mail->envelope()->subject);

            return true;
        });
    }

    public function test_a_wrong_stale_or_unsigned_call_is_refused_and_sends_nothing(): void
    {
        Mail::fake();

        $this->deliver($this->event(), secret: 'another-secret')->assertUnauthorized();
        $this->deliver($this->event(), timestamp: time() - 3600)->assertUnauthorized();
        $this->postJson('/api/v1/webhooks/engine', $this->event())->assertUnauthorized();
        config(['xiahdeh.engine.webhook_secrets' => []]);
        $this->deliver($this->event(), secret: '')->assertUnauthorized();

        Mail::assertNothingSent();
    }

    public function test_a_repeated_delivery_sends_one_mail_and_other_scans_send_none(): void
    {
        Mail::fake();
        Http::fake(['engine.test/v1/public/*' => Http::response([], 503)]);

        $this->deliver($this->event(), eventId: '7')->assertOk();
        $this->deliver($this->event(), eventId: '7')->assertOk()->assertJson(['duplicate' => true]);
        Mail::assertSent(ScanReportMail::class, 1);

        $this->deliver($this->event(extra: ['kind' => 'manual']), eventId: '8')->assertOk();            // an administrator's scan
        $this->deliver($this->event(extra: ['email' => null]), eventId: '9')->assertOk();
        $this->deliver($this->event(extra: ['email' => 'not-an-address']), eventId: '10')->assertOk();
        Mail::assertSent(ScanReportMail::class, 1);
    }

    public function test_a_mail_that_fails_is_not_marked_as_delivered_so_the_engine_tries_again(): void
    {
        Http::fake(['engine.test/v1/public/*' => Http::response([], 503)]);
        Mail::shouldReceive('to')->andThrow(new \RuntimeException('SMTP down'));

        $this->withoutExceptionHandling();
        try {
            $this->deliver($this->event(), eventId: '55');
            $this->fail('The failure must reach the engine as a 5xx');
        } catch (\RuntimeException) {
            $this->assertFalse(Cache::has('engine-event:55'));
        }
    }

    public function test_an_unsupported_event_is_a_400(): void
    {
        $this->deliver(['event' => 'scan.deleted'])->assertStatus(400);
    }
}
