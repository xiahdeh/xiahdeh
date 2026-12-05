<?php

namespace Modules\Core\Tests;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Mechanisms\HandleRequests\EndpointResolver;
use Modules\Accounts\Domain\Factories\UserFactory;
use Tests\TestCase;

class CspTest extends TestCase
{
    use RefreshDatabase;

    /**
     * One request per test (Livewire renders its script tag once per application instance).
     *
     * @return array{policy: string, script: string}
     */
    private function page(string $url): array
    {
        $response = $this->get($url)->assertOk();
        preg_match('/<script[^>]+src="([^"]*livewire[^"]*\.js[^"]*)"/', $response->getContent(), $m);

        return ['policy' => (string) $response->headers->get('Content-Security-Policy'), 'script' => $m[1] ?? ''];
    }

    public function test_strict_mode_removes_eval_from_the_application_and_serves_the_csp_build(): void
    {
        config(['xiahdeh.csp.enabled' => true, 'xiahdeh.csp.strict' => true]);

        $page = $this->page('/connexion');

        $this->assertStringNotContainsString("'unsafe-eval'", $page['policy']);
        $this->assertStringContainsString('-csp', $page['script']);
    }

    public function test_the_relaxed_mode_keeps_working_for_a_rollback(): void
    {
        config(['xiahdeh.csp.enabled' => true, 'xiahdeh.csp.strict' => false]);

        $page = $this->page('/connexion');

        $this->assertStringContainsString("'unsafe-eval'", $page['policy']);
        $this->assertNotSame('', $page['script']);
        $this->assertStringNotContainsString('-csp', $page['script']);
    }

    public function test_the_administration_uses_the_same_strict_policy_and_is_never_cached(): void
    {
        config(['xiahdeh.csp.enabled' => true, 'xiahdeh.csp.strict' => true]);
        $admin = UserFactory::new()->admin()->create();

        $response = $this->actingAs($admin)->get(route('admin.users'))->assertOk();

        $this->assertStringNotContainsString("'unsafe-eval'", (string) $response->headers->get('Content-Security-Policy'));
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        $this->assertStringContainsString('noindex', (string) $response->headers->get('X-Robots-Tag'));
    }

    public function test_nothing_of_the_application_is_ever_indexed(): void
    {
        $header = fn ($response) => (string) $response->headers->get('X-Robots-Tag');

        // A public page, a page that does not exist and a signed-in page: all carry the header.
        $this->assertStringContainsString('noindex', $header($this->get(route('login'))));
        $this->assertStringContainsString('noindex', $header($this->get('/this-page-does-not-exist')));
        $this->assertStringContainsString('noindex', $header($this->actingAs(UserFactory::new()->create())->get(route('scans.create'))));

        $this->assertStringContainsString('Disallow: /', (string) file_get_contents(public_path('robots.txt')));
    }

    public function test_the_script_route_serves_the_build_the_page_asked_for(): void
    {
        $path = '/'.ltrim(EndpointResolver::scriptPath(), '/');
        $contents = fn (string $id) => file_get_contents($this->get($path.'?id='.$id)->assertOk()->baseResponse->getFile()->getPathname());

        $this->assertStringNotContainsString('function normalEvaluator', $contents('abc-csp'), 'the CSP build has no string evaluator');
        $this->assertStringContainsString('function normalEvaluator', $contents('abc'));
    }
}
