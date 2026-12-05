<?php

namespace Modules\Scans\Tests;

use Modules\Scans\Domain\Support\ActionPlan;
use Tests\TestCase;

class ActionPlanTest extends TestCase
{
    private const SCORES = [
        'quality' => 60, 'responsibility' => 70, 'performance' => 91, 'security' => 40,
        'accessibility' => 80, 'sobriety' => 60, 'efficiency' => 95, 'visibility' => 88, 'stability' => 20, 'conformity' => 60,
    ];

    public function test_the_pillars_come_weakest_first_and_numbered_with_their_sub_pillars_weakest_first(): void
    {
        $points = ActionPlan::for(self::SCORES)['points'];

        $this->assertSame(['security', 'responsibility', 'performance'], array_column($points, 'pillar'));
        $this->assertSame([1, 2, 3], array_column($points, 'rank'));
        $this->assertSame(['stability', 'conformity'], array_column($points[0]['subs'], 'key'));
        $this->assertSame(['sobriety', 'accessibility'], array_column($points[1]['subs'], 'key'));
    }

    public function test_a_tool_shows_its_first_three_unmet_rules_as_tags(): void
    {
        $headers = ['content-security-policy', 'x-frame-options', 'x-content-type-options', 'referrer-policy', 'permissions-policy'];
        $report = ['tools' => ['securityheaders' => ['rules' => array_map(fn (string $id) => ['id' => $id, 'present' => false, 'value' => null], $headers)]]];

        $stability = ActionPlan::for(self::SCORES, $report)['points'][0]['subs'][0];

        $this->assertSame('stability', $stability['key']);
        $this->assertCount(1, $stability['tools']);
        $this->assertCount(5, $stability['tools'][0]['rules']);
        $this->assertCount(8, ActionPlan::for(self::SCORES, $this->report(8), 'en', null)['points'][0]['subs'][0]['tools'][0]['rules']);   // a scheduled analysis lists them all
    }

    private function report(int $unmet): array
    {
        return ['tools' => ['securityheaders' => ['rules' => array_map(fn (int $i) => ['id' => 'rule-'.$i, 'present' => false, 'value' => null], range(1, $unmet))]]];
    }

    public function test_without_a_report_the_sub_pillars_come_without_rules(): void
    {
        $this->assertSame([], ActionPlan::for(self::SCORES)['points'][0]['subs'][0]['tools']);
    }
}
