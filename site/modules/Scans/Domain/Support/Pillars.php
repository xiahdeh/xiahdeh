<?php

namespace Modules\Scans\Domain\Support;

/**
 * The names of the quality score, the three pillars and the six sub-pillars, each with its emoji (the one of the first version):
 * the one place where those labels are written, so every page, mail and PDF shows them the same way.
 */
final class Pillars
{
    private const EMOJIS = [
        'responsibility' => '🌍', 'performance' => '⚡', 'security' => '🛡️',
        'accessibility' => '👤', 'sobriety' => '🌿', 'efficiency' => '🎯',
        'visibility' => '👁️', 'stability' => '💗', 'conformity' => '⚖️',
    ];

    public static function emoji(string $key): string
    {
        return self::EMOJIS[$key] ?? '';
    }

    /** The plain name of a score ("Accessibility"), without its emoji. */
    public static function name(string $key): string
    {
        return match ($key) {
            'quality' => __('Overall quality'),
            'responsibility' => __('Responsibility'),
            'performance' => __('Performance'),
            'security' => __('Security'),
            'accessibility' => __('Accessibility'),
            'sobriety' => __('Sobriety'),
            'efficiency' => __('Efficiency'),
            'visibility' => __('Visibility'),
            'stability' => __('Stability'),
            'conformity' => __('Conformity'),
            default => $key,
        };
    }

    /** One sentence on what a pillar or a sub-pillar stands for ('A responsible website is an accessible and sober website.'). */
    public static function description(string $key): string
    {
        return match ($key) {
            'responsibility' => __('A responsible website is an accessible and sober website.'),
            'performance' => __('A high-performing website is an efficient and visible website.'),
            'security' => __('A secure website is a stable and compliant website.'),
            'accessibility' => __('An accessible website is a usable website.'),
            'sobriety' => __('A sober website is a simple website.'),
            'efficiency' => __('An efficient website is a pleasant website.'),
            'visibility' => __('A visible website is a credible website.'),
            'stability' => __('A stable website is a lasting website.'),
            'conformity' => __('A compliant website is a reliable website.'),
            default => '',
        };
    }

    /** The name with its emoji in front ("👤 Accessibility"). */
    public static function label(string $key): string
    {
        $emoji = self::emoji($key);

        return $emoji === '' ? self::name($key) : $emoji.' '.self::name($key);
    }

    /**
     * @param  list<string>  $keys
     * @return array<string, string>
     */
    public static function labels(array $keys): array
    {
        return array_combine($keys, array_map(self::label(...), $keys));
    }
}
