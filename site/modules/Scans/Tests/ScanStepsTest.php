<?php

namespace Modules\Scans\Tests;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Modules\Accounts\Domain\Factories\UserFactory;
use Modules\Scans\Domain\Support\ScanSteps;
use Modules\Scans\Http\Livewire\ScanShow;
use Tests\TestCase;

class ScanStepsTest extends TestCase
{
    use RefreshDatabase;

    private const ID = '0123456789abcdef0123456789abcdef';

    /** @return array<string, string> */
    private function states(array $overrides = []): array
    {
        return $overrides + array_fill_keys(['browser', 'page', 'greenit', 'psi_mobile', 'psi_desktop', 'security_headers', 'gemini', 'opquast'], 'pending');
    }

    /** @return array<string, string> */
    private function stages(array $states, string $status = 'running'): array
    {
        return array_column(ScanSteps::stages($states, $status), 'state', 'id');
    }

    public function test_the_five_stages_follow_the_tools_behind_each_pillar(): void
    {
        $this->assertSame(
            ['init' => 'running', 'responsibility' => 'pending', 'performance' => 'pending', 'security' => 'pending', 'report' => 'pending'],
            $this->stages($this->states()),
        );
        $this->assertSame('pending', $this->stages($this->states(), 'queued')['init']);

        $stages = $this->stages($this->states(['psi_mobile' => 'done', 'psi_desktop' => 'running', 'security_headers' => 'running']));
        $this->assertEqualsCanonicalizing(['init' => 'done', 'performance' => 'running', 'security' => 'running', 'responsibility' => 'pending'], array_intersect_key($stages, array_flip(['init', 'performance', 'security', 'responsibility'])));
    }

    public function test_a_pillar_is_done_only_when_all_its_tools_are_over_and_a_shared_tool_counts_for_both(): void
    {
        $page = $this->stages($this->states(['page' => 'running']));
        $this->assertSame('running', $page['responsibility']);
        $this->assertSame('running', $page['security']);

        $over = $this->states(['browser' => 'done', 'page' => 'done', 'greenit' => 'done', 'psi_mobile' => 'done', 'psi_desktop' => 'error', 'security_headers' => 'done', 'gemini' => 'error', 'opquast' => 'done']);
        $stages = $this->stages($over);
        $this->assertSame('done', $stages['responsibility']);
        $this->assertSame('done', $stages['performance'], 'an optional tool failing does not fail the stage');
        $this->assertSame('done', $stages['security']);
        $this->assertSame('running', $stages['report'], 'the report is prepared once every pillar is over');

        $this->assertSame('error', $this->stages($this->states(['psi_mobile' => 'error', 'psi_desktop' => 'error']))['performance'], 'every tool failed');
        $this->assertSame('pending', $this->stages($this->states(['psi_mobile' => 'done', 'psi_desktop' => 'done']))['report']);
        $this->assertSame(['done'], array_values(array_unique($this->stages(array_map(fn () => 'done', $this->states()), 'done'))), 'a finished scan shows every stage done');
    }

    public function test_deleting_an_analysis_still_running_goes_back_to_a_new_analysis(): void
    {
        $owner = UserFactory::new()->create();
        $state = ['status' => 'running'];
        Http::fake([
            'engine.test/v1/scans/'.self::ID => fn ($request) => $request->method() === 'DELETE'
                ? Http::response(['ok' => true])
                : Http::response(['scan' => ['id' => self::ID, 'url' => 'https://example.com/', 'host' => 'example.com', 'owner' => (string) $owner->id, 'progress' => 10, 'steps' => [], 'createdAt' => 1_795_000_000_000] + $state, 'report' => null, 'history' => []]),
        ]);

        Livewire::actingAs($owner)->test(ScanShow::class, ['id' => self::ID])->assertSee('Stop and delete this analysis for good?')->call('delete')->assertRedirect(route('scans.create'));
        Http::assertSent(fn ($request) => $request->method() === 'DELETE');
    }
}
