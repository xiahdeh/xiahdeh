<?php

namespace Modules\Scans\Domain\Support;

use Modules\Core\Support\Format;

/**
 * The history chart of the page (`evolution-chart`) as a PNG, for the e-mails (a mail client shows no SVG): the quality as a thick blue
 * line with a dot per analysis, a pillar as a solid black line and a sub-pillar as a dashed one, on the grid 0 to 100. Same geometry as
 * the page, in the size of its 560 x 190 drawing at double density.
 */
final class HistoryImage
{
    public const WIDTH = 560;

    public const HEIGHT = 190;

    /** Analyses drawn at most (the most recent ones), as on the page. */
    public const MAX_POINTS = 30;

    private const SCALE = 2;

    private const SUPERSAMPLE = 4;

    private const LEFT = 36;

    private const RIGHT = 14;

    private const TOP = 12;

    private const BOTTOM = 28;

    /** @param  list<array<string, mixed>>  $history  oldest first, `finishedAt` in milliseconds, `scores` */
    public static function png(array $history): string
    {
        $points = array_slice($history, -self::MAX_POINTS);
        $n = count($points);
        $big = self::SCALE * self::SUPERSAMPLE;
        $canvas = imagecreatetruecolor(self::WIDTH * $big, self::HEIGHT * $big);
        imagefill($canvas, 0, 0, imagecolorallocate($canvas, 255, 255, 255));

        $color = fn (string $hex) => imagecolorallocate($canvas, hexdec(substr($hex, 1, 2)), hexdec(substr($hex, 3, 2)), hexdec(substr($hex, 5, 2)));
        $x = fn (int $i) => (self::LEFT + (self::WIDTH - self::LEFT - self::RIGHT) * ($n === 1 ? 0.5 : $i / ($n - 1))) * $big;
        $y = fn (int|float $value) => (self::TOP + (self::HEIGHT - self::TOP - self::BOTTOM) * (1 - $value / 100)) * $big;

        $grid = $color('#e6e6dc');
        imagesetthickness($canvas, $big);
        foreach ([0, 25, 50, 75, 100] as $level) {
            imageline($canvas, (int) (self::LEFT * $big), (int) $y($level), (int) ((self::WIDTH - self::RIGHT) * $big), (int) $y($level), $grid);
        }

        $blue = $color('#117db0');
        $black = $color('#000000');
        foreach (array_reverse(ChartSeries::all()) as $series) {   // the quality is drawn last, on top
            $line = [];
            foreach ($points as $i => $point) {
                $value = $point['scores'][$series['key']] ?? null;
                $line[] = $value === null ? null : [$x($i), $y($value)];
            }
            [$thickness, $dash] = match (true) {
                $series['family'] === 'quality' => [3.2, null],
                $series['sub'] => [1.5, [6, 4]],
                default => [2, null],
            };
            self::polyline($canvas, $line, $series['family'] === 'quality' ? $blue : $black, $thickness * $big, $dash === null ? null : [$dash[0] * $big, $dash[1] * $big]);
        }

        $white = $color('#ffffff');
        foreach ($points as $i => $point) {
            $value = $point['scores']['quality'] ?? null;
            if ($value === null) {
                continue;
            }
            $current = $i === $n - 1;
            $radius = ($current ? 5.5 : 6) * $big;
            // As on the page: an analysis is a ring (white inside, blue outline), the one looked at a blue disc with a white edge.
            $disc = fn (float $r, int $fill) => imagefilledellipse($canvas, (int) $x($i), (int) $y($value), (int) (2 * $r), (int) (2 * $r), $fill);
            $disc($radius + ($current ? 1.25 * $big : 0), $current ? $white : $blue);
            $disc($radius - ($current ? 1.25 * $big : 1.5 * $big), $current ? $blue : $white);
        }

        $picture = imagecreatetruecolor(self::WIDTH * self::SCALE, self::HEIGHT * self::SCALE);
        imagecopyresampled($picture, $canvas, 0, 0, 0, 0, self::WIDTH * self::SCALE, self::HEIGHT * self::SCALE, self::WIDTH * $big, self::HEIGHT * $big);
        imagealphablending($picture, true);
        self::axes($picture, $points);

        ob_start();
        imagepng($picture, null, 9);

        return (string) ob_get_clean();
    }

    /**
     * @param  list<?array{float, float}>  $line  a gap (null) lifts the pen
     * @param  ?array{float, float}  $dash  length of a dash and of the gap after it
     */
    private static function polyline(\GdImage $canvas, array $line, int $color, float $thickness, ?array $dash): void
    {
        imagesetthickness($canvas, max(1, (int) round($thickness)));
        $phase = 0.0;
        for ($i = 1, $count = count($line); $i < $count; $i++) {
            if ($line[$i - 1] === null || $line[$i] === null) {
                $phase = 0.0;

                continue;
            }
            [[$x1, $y1], [$x2, $y2]] = [$line[$i - 1], $line[$i]];
            if ($dash === null) {
                imageline($canvas, (int) $x1, (int) $y1, (int) $x2, (int) $y2, $color);

                continue;
            }
            $length = hypot($x2 - $x1, $y2 - $y1);
            for ($at = 0.0; $at < $length;) {
                $cycle = fmod($phase, $dash[0] + $dash[1]);
                $step = min($cycle < $dash[0] ? $dash[0] - $cycle : $dash[0] + $dash[1] - $cycle, $length - $at);
                if ($cycle < $dash[0]) {
                    imageline($canvas, (int) ($x1 + ($x2 - $x1) * $at / $length), (int) ($y1 + ($y2 - $y1) * $at / $length), (int) ($x1 + ($x2 - $x1) * ($at + $step) / $length), (int) ($y1 + ($y2 - $y1) * ($at + $step) / $length), $color);
                }
                $at += $step;
                $phase += $step;
            }
        }
    }

    /** The figures of the grid and the dates under the first, the last (and, when there are few, every) analysis, as on the page. @param  list<array<string, mixed>>  $points */
    private static function axes(\GdImage $picture, array $points): void
    {
        $n = count($points);
        $scale = self::SCALE;
        foreach ([0, 25, 50, 75, 100] as $level) {
            $y = (self::TOP + (self::HEIGHT - self::TOP - self::BOTTOM) * (1 - $level / 100)) * $scale;
            MailFont::draw($picture, (string) $level, (int) ((self::LEFT - 6) * $scale), (int) round($y + 3.5 * $scale), 'end');
        }
        $moments = array_map(fn (array $point) => Format::moment((int) $point['finishedAt']), $points);
        $sameDay = count(array_unique(array_map(fn ($moment) => $moment->format('Y-m-d'), $moments))) < $n;
        foreach ($moments as $i => $moment) {
            if ($n > 6 && $i !== 0 && $i !== $n - 1) {
                continue;
            }
            $x = (self::LEFT + (self::WIDTH - self::LEFT - self::RIGHT) * ($n === 1 ? 0.5 : $i / ($n - 1))) * $scale;
            MailFont::draw($picture, $sameDay ? Format::shortDay($moment).' '.Format::date($moment, 'H:i') : Format::shortDate($moment), (int) round($x), (int) ((self::HEIGHT - 8) * $scale), $i === 0 && $n > 1 ? 'start' : ($i === $n - 1 && $n > 1 ? 'end' : 'middle'));
        }
    }
}
