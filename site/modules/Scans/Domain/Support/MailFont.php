<?php

namespace Modules\Scans\Domain\Support;

/**
 * Text for the pictures of the e-mails. GD has no font to draw with here, so the letters come from a picture made once with the font of
 * the site (`resources/mail/font.png`, the width of each letter in `font.json`): digits, Latin letters with their accents and a little
 * punctuation. A character the picture does not hold is skipped.
 */
final class MailFont
{
    /** @var array{height: int, glyphs: array<string, array{int, int}>}|null */
    private static ?array $metrics = null;

    private static ?\GdImage $atlas = null;

    /** Distance from the top of a letter to its baseline in the picture (the text is placed by its baseline). */
    private const BASELINE = 26;

    public static function width(string $text): int
    {
        return array_sum(array_map(fn (string $char) => self::glyphs()[$char][1] ?? 0, mb_str_split($text)));
    }

    /** Draws the text with its baseline at `$y`; `$align` is the side of `$x` the text keeps to: start, middle or end. */
    public static function draw(\GdImage $image, string $text, int $x, int $y, string $align = 'start'): void
    {
        $x -= match ($align) {
            'middle' => intdiv(self::width($text), 2),
            'end' => self::width($text),
            default => 0,
        };
        $atlas = self::atlas();
        foreach (mb_str_split($text) as $char) {
            [$at, $width] = self::glyphs()[$char] ?? [0, 0];
            if ($width > 0) {
                imagecopy($image, $atlas, $x, $y - self::BASELINE, $at, 0, $width, self::metrics()['height']);
            }
            $x += $width;
        }
    }

    /** @return array<string, array{int, int}> */
    private static function glyphs(): array
    {
        return self::metrics()['glyphs'];
    }

    /** @return array{height: int, glyphs: array<string, array{int, int}>} */
    private static function metrics(): array
    {
        return self::$metrics ??= json_decode((string) file_get_contents(__DIR__.'/../../resources/mail/font.json'), true);
    }

    private static function atlas(): \GdImage
    {
        if (self::$atlas === null) {
            self::$atlas = imagecreatefrompng(__DIR__.'/../../resources/mail/font.png');
            imagealphablending(self::$atlas, true);
        }

        return self::$atlas;
    }
}
