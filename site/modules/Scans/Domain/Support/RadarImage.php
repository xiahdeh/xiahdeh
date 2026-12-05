<?php

namespace Modules\Scans\Domain\Support;

/**
 * The web (radar) chart of the analysis details as a PNG, for the e-mails (a mail client shows no SVG). Same drawing as the page
 * (`details`): nine spokes in the order of the hexagon scheme, a point at the height of each score, the quality in the hub. GD has no
 * font to draw with here, so the names are small pictures made once with the font of the site (`resources/mail/radar/<locale>`).
 */
final class RadarImage
{
    /** Clockwise from the top; a pillar sits between its two sub-pillars. */
    public const SPOKES = ['responsibility', 'sobriety', 'stability', 'security', 'conformity', 'visibility', 'performance', 'efficiency', 'accessibility'];

    /** The picture is the 560 x 330 drawing of the page at this scale (sharp on a high-density screen); drawn four times bigger and shrunk, for smooth edges. */
    private const SCALE = 2;

    private const SUPERSAMPLE = 4;

    private const CENTER = [280, 175];

    private const RADIUS = 120;

    /** Width and height of the picture in CSS pixels, as it is shown in the e-mail. */
    public const WIDTH = 560;

    public const HEIGHT = 330;

    /** @param  array<string, int|float|null>  $scores */
    public static function png(array $scores, string $locale): string
    {
        $big = self::SCALE * self::SUPERSAMPLE;
        $canvas = imagecreatetruecolor(self::WIDTH * $big, self::HEIGHT * $big);
        imagefill($canvas, 0, 0, imagecolorallocate($canvas, 255, 255, 255));

        $color = fn (string $hex, int $alpha = 0) => imagecolorallocatealpha($canvas, hexdec(substr($hex, 1, 2)), hexdec(substr($hex, 3, 2)), hexdec(substr($hex, 5, 2)), $alpha);
        $at = fn (int $i, float $r) => [(self::CENTER[0] + $r * sin(deg2rad($i * 360 / count(self::SPOKES)))) * $big, (self::CENTER[1] - $r * cos(deg2rad($i * 360 / count(self::SPOKES)))) * $big];
        $polygon = function (array $points, int $fill, ?int $stroke) use ($canvas, $big) {
            $flat = array_merge(...$points);
            imagefilledpolygon($canvas, $flat, $fill);
            if ($stroke !== null) {
                imagesetthickness($canvas, $big);
                imagepolygon($canvas, $flat, $stroke);
            }
        };
        $none = $color('#ffffff', 127);
        $line = $color('#b9c2cb');

        foreach ([20, 40, 60, 80, 100] as $level) {
            $polygon(array_map(fn (int $i) => $at($i, self::RADIUS * $level / 100), array_keys(self::SPOKES)), $none, $line);
        }
        imagesetthickness($canvas, $big);
        foreach (array_keys(self::SPOKES) as $i) {
            $tip = $at($i, self::RADIUS);
            imageline($canvas, self::CENTER[0] * $big, self::CENTER[1] * $big, (int) $tip[0], (int) $tip[1], $line);
        }

        $height = fn (string $key) => self::RADIUS * min(max((float) ($scores[$key] ?? 0), 0), 100) / 100;
        $blue = $color('#117db0');
        $polygon(array_map(fn (int $i) => $at($i, $height(self::SPOKES[$i])), array_keys(self::SPOKES)), $color('#d8eaf3'), $blue);

        $dot = function (float $x, float $y, float $radius, ?string $letter) use ($canvas, $big, $color) {
            imagefilledellipse($canvas, (int) $x, (int) $y, (int) (2 * ($radius + 1.5) * $big), (int) (2 * ($radius + 1.5) * $big), $color('#ffffff'));
            imagefilledellipse($canvas, (int) $x, (int) $y, (int) (2 * $radius * $big), (int) (2 * $radius * $big), $color(Grade::color($letter)));
        };
        foreach (self::SPOKES as $i => $key) {
            [$x, $y] = $at($i, $height($key));
            $dot($x, $y, in_array($key, ['responsibility', 'performance', 'security'], true) ? 7 : 6, Grade::letter($scores[$key] ?? null));
        }
        $dot(self::CENTER[0] * $big, self::CENTER[1] * $big, 14, Grade::letter($scores['quality'] ?? null));

        $picture = imagecreatetruecolor(self::WIDTH * self::SCALE, self::HEIGHT * self::SCALE);
        imagecopyresampled($picture, $canvas, 0, 0, 0, 0, self::WIDTH * self::SCALE, self::HEIGHT * self::SCALE, self::WIDTH * $big, self::HEIGHT * $big);
        imagealphablending($picture, true);
        self::labels($picture, $locale);

        ob_start();
        imagepng($picture, null, 9);

        return (string) ob_get_clean();
    }

    /** Each name next to the tip of its spoke, on the side the spoke leans to (as the labels of the page). */
    private static function labels(\GdImage $picture, string $locale): void
    {
        $folder = __DIR__.'/../../resources/mail/radar/'.(is_dir(__DIR__.'/../../resources/mail/radar/'.$locale) ? $locale : 'en');
        foreach (self::SPOKES as $i => $key) {
            $angle = deg2rad($i * 360 / count(self::SPOKES));
            [$sin, $cos] = [sin($angle), cos($angle)];
            $label = imagecreatefrompng($folder.'/'.$key.'.png');
            [$w, $h] = [imagesx($label), imagesy($label)];
            $x = (self::CENTER[0] + (self::RADIUS + 16) * $sin) * self::SCALE;
            $y = (self::CENTER[1] - (self::RADIUS + 16) * $cos) * self::SCALE;
            $left = abs($sin) < 0.2 ? $x - $w / 2 : ($sin > 0 ? $x + 2 * self::SCALE : $x - $w - 2 * self::SCALE);
            $top = $cos > 0.5 ? $y - $h - 2 * self::SCALE : ($cos < -0.5 ? $y + 2 * self::SCALE : $y - $h / 2);
            imagecopy($picture, $label, (int) round($left), (int) round($top), 0, 0, $w, $h);
        }
    }
}
