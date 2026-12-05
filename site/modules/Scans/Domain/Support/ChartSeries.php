<?php

namespace Modules\Scans\Domain\Support;

/**
 * The scores drawn as lines in the progress chart, in the order of its legend: the overall quality, then each pillar
 * followed by its two sub-pillars. A series is coloured by the `--chart-<key>` token; sub-pillars are a darker and a
 * lighter shade of their pillar's colour so that they stand out from it and from each other.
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
        $labels = [
            'quality' => __('Overall quality'), 'responsibility' => __('Responsibility'), 'performance' => __('Performance'), 'security' => __('Security'),
            'accessibility' => __('Accessibility'), 'sobriety' => __('Sobriety'), 'efficiency' => __('Efficiency'),
            'visibility' => __('Visibility'), 'stability' => __('Stability'), 'conformity' => __('Conformity'),
        ];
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
