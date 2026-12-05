<?php

namespace Modules\Core\Tests;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Middleware\TrustProxies;
use Modules\Accounts\Domain\Factories\UserFactory;
use Modules\Core\CoreServiceProvider;
use Tests\TestCase;

class ProxyAndHeadersTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        TrustProxies::flushState();
        parent::tearDown();
    }

    public function test_pages_carry_the_security_headers_and_a_nonce_based_csp(): void
    {
        config(['xiahdeh.csp.enabled' => true]);

        $response = $this->get(route('login'))->assertOk();

        $this->assertSame('DENY', $response->headers->get('X-Frame-Options'));
        $this->assertSame('nosniff', $response->headers->get('X-Content-Type-Options'));
        $this->assertSame('strict-origin-when-cross-origin', $response->headers->get('Referrer-Policy'));
        $csp = $response->headers->get('Content-Security-Policy');
        $this->assertMatchesRegularExpression("/script-src 'self' 'nonce-[A-Za-z0-9+\\/=]+'/", $csp);
        $this->assertStringContainsString("object-src 'none'", $csp);
        // The nonce in the header is the one stamped on the inline Livewire tags.
        preg_match("/'nonce-([^']+)'/", $csp, $match);
        $this->assertStringContainsString('nonce="'.$match[1].'"', $response->getContent());
    }

    public function test_hsts_is_sent_on_https_only(): void
    {
        $this->get(route('login'))->assertHeaderMissing('Strict-Transport-Security');
        $this->get(route('login'), ['X-Forwarded-Proto' => 'https'])->assertHeaderMissing('Strict-Transport-Security');
    }

    public function test_forwarded_headers_are_ignored_unless_proxies_are_trusted(): void
    {
        UserFactory::new()->create(['email' => 'p@example.com']);

        // No trusted proxy configured: a spoofed X-Forwarded-For must not become the client address.
        $request = $this->withHeaders(['X-Forwarded-For' => '203.0.113.9'])->get(route('login'));
        $request->assertOk();
        $this->assertNotSame('203.0.113.9', request()->ip());
    }

    public function test_configured_proxies_are_trusted(): void
    {
        config(['xiahdeh.trusted_proxies' => '*']);
        (new CoreServiceProvider($this->app))->boot($this->app['router']);

        $this->withHeaders(['X-Forwarded-For' => '203.0.113.9', 'X-Forwarded-Proto' => 'https'])
            ->get(route('login'))
            ->assertOk()
            ->assertHeader('Strict-Transport-Security');
    }
}
