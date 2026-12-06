<?php

namespace Modules\Scans\Domain\Support;

/** Letter grades of the 0-100 scores (same thresholds as the engine's scoring). */
final class Grade
{
    /** The grade colours for places that cannot read the CSS tokens (e-mails). Keep in step with --grade-* in 01-tokens.css. */
    private const COLORS = ['A' => '#15803d', 'B' => '#4d7c0f', 'C' => '#a16207', 'D' => '#c2410c', 'E' => '#b91c1c', 'F' => '#7f1d1d'];

    /** A change of score for display, always in percent: "+4%", "−3%", "=" when nothing moved. */
    public static function move(int $value): string
    {
        return match (true) {
            $value > 0 => '+'.$value.'%',
            $value < 0 => '−'.abs($value).'%',
            default => '=',
        };
    }

    public static function color(?string $letter): string
    {
        return self::COLORS[$letter] ?? '#64748b';
    }

    /** One plain sentence on the overall quality, for the top of a report (no jargon: the reader is a business owner). */
    public static function verdict(int|float|null $score): string
    {
        return match (self::letter($score)) {
            'A' => __('Your website shows an excellent level of quality: keep it up.'),
            'B' => __('Your website shows a satisfactory level of quality: a few optimisations are worth considering.'),
            'C' => __('Your website shows an average level of quality: several improvements would make a real difference.'),
            'D', 'E', 'F' => __('Your website shows a low level of quality: important points need attention.'),
            default => __('The quality of your website could not be assessed.'),
        };
    }

    /** "A" to "F", or null when the score is missing. */
    public static function letter(int|float|null $score): ?string
    {
        return match (true) {
            $score === null => null,
            $score >= 90 => 'A',
            $score >= 75 => 'B',
            $score >= 60 => 'C',
            $score >= 45 => 'D',
            $score >= 30 => 'E',
            default => 'F',
        };
    }
}
