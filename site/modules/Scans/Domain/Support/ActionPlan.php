<?php

namespace Modules\Scans\Domain\Support;

use Modules\Scans\Http\Livewire\ScanShow;

/**
 * The "Action plan" of a report, written from the scores alone (no AI): one sentence on the overall quality, then the three pillars,
 * the weakest first and numbered, each with its own sentence, its two sub-pillars (the weakest first) and, for every tool of a
 * sub-pillar, the first rules it did not respect as tags. Every sentence is a ready-made one (the texts of the first version: one per
 * grade for the quality, one per level for a pillar), so the text never varies from one analysis to the next.
 */
final class ActionPlan
{
    /**
     * @param  array<string, int|float|null>  $scores
     * @param  array<string, mixed>  $report  the engine report: without it the sub-pillars come without their rules
     * @param  ?int  $rulesPerTool  how many unmet rules a tool shows (the page and the visitor's e-mail: five), null = all of them (the e-mail of a scheduled analysis)
     * @return array{summary: string, points: list<array{rank: int, pillar: string, score: ?int, letter: string, label: string, tone: string, text: string, subs: list<array{key: string, label: string, score: ?int, tone: string, tools: list<array{name: string, rules: list<string>}>}>}>}
     */
    public static function for(array $scores, array $report = [], string $locale = 'en', ?int $rulesPerTool = ScanShow::SIMPLE_LIMIT): array
    {
        $labels = collect(ChartSeries::all())->pluck('label', 'key')->all();
        $tone = fn (string $key) => strtolower(Grade::letter($scores[$key] ?? null) ?? 'na');
        // A score that could not be assessed goes last; equal scores keep the usual order.
        $weakestFirst = fn (array $keys) => collect($keys)->sortBy(fn (string $key) => $scores[$key] ?? 101)->values()->all();

        $points = [];
        foreach ($weakestFirst(array_keys(ChartSeries::PILLARS)) as $i => $pillar) {
            $points[] = [
                'rank' => $i + 1,
                'pillar' => $pillar,
                'label' => $labels[$pillar],
                'score' => isset($scores[$pillar]) ? (int) $scores[$pillar] : null,
                'letter' => Grade::letter($scores[$pillar] ?? null) ?? '–',
                'tone' => $tone($pillar),
                'text' => self::pillarSentence($pillar, Grade::letter($scores[$pillar] ?? null)),
                'subs' => array_map(fn (string $sub) => [
                    'key' => $sub,
                    'label' => $labels[$sub],
                    'score' => isset($scores[$sub]) ? (int) $scores[$sub] : null,
                    'tone' => $tone($sub),
                    'tools' => self::unmetRules($report, $sub, $locale, $rulesPerTool),
                ], $weakestFirst(ChartSeries::PILLARS[$pillar])),
            ];
        }

        return ['summary' => self::summary(Grade::letter($scores['quality'] ?? null)), 'points' => $points];
    }

    /** @return list<array{name: string, rules: list<string>}> the tools of a sub-pillar that have unmet rules, each with its first ones */
    private static function unmetRules(array $report, string $sub, string $locale, ?int $limit): array
    {
        $tools = [];
        foreach (ReportData::toolsOf($sub) as $key) {
            $tool = $report === [] ? null : ReportData::tool($report, $key, $sub, $locale);
            $rules = $tool === null ? [] : array_slice(ReportData::filter($tool['rules'], 'failed'), 0, $limit);
            if ($rules !== []) {
                $tools[] = ['name' => ReportData::toolInfo($key)['name'], 'rules' => array_column($rules, 'title')];
            }
        }

        return $tools;
    }

    private static function summary(?string $letter): string
    {
        return match ($letter) {
            'A' => __('Your website shows an excellent level of quality, consider keeping it that way.'),
            'B' => __('Your website shows a satisfactory level of quality, consider a few optimisations.'),
            'C' => __('Your website shows an average level of quality, consider targeted corrections.'),
            'D' => __('Your website shows an insufficient level of quality, consider bringing it up to standard.'),
            'E' => __('Your website shows a poor level of quality, consider a quick intervention.'),
            'F' => __('Your website shows a critical level of quality, consider urgent measures.'),
            default => __('The quality of your website could not be assessed.'),
        };
    }

    /** Three levels, as in the first version: A and B are good, C and D need work, E and F are poor. */
    private static function pillarSentence(string $pillar, ?string $letter): string
    {
        $level = match ($letter) {
            'A', 'B' => 'good',
            'C', 'D' => 'average',
            'E', 'F' => 'poor',
            default => null,
        };

        return match ($pillar) {
            'responsibility' => match ($level) {
                'good' => __('Your website reaches a good level of Responsibility. Optimisations are still possible to make it accessible and sober.'),
                'average' => __('Your website has gaps in Responsibility. Optimisations are recommended to make it accessible and sober.'),
                'poor' => __('Your website has problems with Responsibility. Optimisations are necessary to make it accessible and sober.'),
                default => __('This part could not be assessed.'),
            },
            'performance' => match ($level) {
                'good' => __('Your website offers a good level of Performance. Optimisations are still possible to make it efficient and visible.'),
                'average' => __('Your website has gaps in Performance. Optimisations are recommended to make it efficient and visible.'),
                'poor' => __('Your website has serious problems with efficiency and visibility. Optimisations are necessary to make it efficient and visible.'),
                default => __('This part could not be assessed.'),
            },
            default => match ($level) {
                'good' => __('Your website offers a good level of stability and compliance. Optimisations are still possible to make it stable and compliant.'),
                'average' => __('Your website has gaps in stability and compliance. Optimisations are recommended to make it stable and compliant.'),
                'poor' => __('Your website has serious problems with stability and compliance. Optimisations are necessary to make it stable and compliant.'),
                default => __('This part could not be assessed.'),
            },
        };
    }
}
