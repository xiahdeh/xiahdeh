<?php

namespace Modules\Scans\Domain\Support;

/**
 * The scores drawn as lines in the progress chart, in the order of its legend: the overall quality, then each pillar
 * followed by its two sub-pillars. The quality is a thick blue line, a pillar a solid black one
 * and a sub-pillar a dashed black one (`--chart-quality`, `--chart-pillar`, `--chart-sub`); the legend tells them apart.
 */
final class ChartSeries
{
    public const PILLARS = [
        'responsibility' => ['accessibility', 'sobriety'],
        'performance' => ['efficiency', 'visibility'],
        'security' => ['stability', 'conformity'],
    ];

    /** @return list<array{key: string, label: string, family: string, sub: bool}> */
    public static function all(): array
    {
        $labels = Pillars::labels(['quality', ...array_keys(self::PILLARS), ...array_merge(...array_values(self::PILLARS))]);
        $series = [['key' => 'quality', 'label' => $labels['quality'], 'family' => 'quality', 'sub' => false]];
        foreach (self::PILLARS as $pillar => $subs) {
            $series[] = ['key' => $pillar, 'label' => $labels[$pillar], 'family' => $pillar, 'sub' => false];
            foreach ($subs as $sub) {
                $series[] = ['key' => $sub, 'label' => $labels[$sub], 'family' => $pillar, 'sub' => true];
            }
        }

        return $series;
    }
}
