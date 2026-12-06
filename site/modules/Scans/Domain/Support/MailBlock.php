<?php

namespace Modules\Scans\Domain\Support;

use Illuminate\Support\HtmlString;
use Symfony\Component\Mime\Part\DataPart;

/**
 * The rich parts of the report e-mails (grade boxes, the pictures of the charts, the invitation) are small views in
 * `scans::mail.blocks`. They sit inside the common markdown template, where an HTML block ends at the first blank line
 * and an indented line becomes code: the rendered HTML is therefore squeezed into one run of tags.
 */
final class MailBlock
{
    /** The Content-ID of the web chart picture the details block points to (`cid:`). */
    public const RADAR_CID = 'radar@xiahdeh';

    /** The Content-ID of the history chart picture the trend block points to. */
    public const HISTORY_CID = 'history@xiahdeh';

    /** @param  array<string, mixed>  $data */
    public static function render(string $name, array $data = []): HtmlString
    {
        $html = view('scans::mail.blocks.'.$name, $data)->render();

        return new HtmlString((string) preg_replace('/>\s+</', '><', trim($html)));
    }

    /**
     * The web chart of the details as an inline picture, to add to the message (the `details` block points to it).
     *
     * @param  array<string, int|float|null>  $scores
     */
    public static function radar(array $scores, string $locale): DataPart
    {
        return (new DataPart(RadarImage::png($scores, $locale), 'radar.png', 'image/png'))->asInline()->setContentId(self::RADAR_CID);
    }

    /**
     * The history chart as an inline picture, to add to the message (the `trend` block points to it).
     *
     * @param  list<array<string, mixed>>  $history
     */
    public static function history(array $history): DataPart
    {
        return (new DataPart(HistoryImage::png($history), 'history.png', 'image/png'))->asInline()->setContentId(self::HISTORY_CID);
    }

    /** The signed difference of two scores for display ("+4%", "−3%", "=") with its colour; null when one of them is missing. @return ?array{text: string, color: string, arrow: string, value: int} */
    public static function delta(int|float|null $now, int|float|null $before): ?array
    {
        if ($now === null || $before === null) {
            return null;
        }
        $value = (int) round($now) - (int) round($before);

        return match (true) {
            $value > 0 => ['text' => Grade::move($value), 'color' => '#15803d', 'arrow' => '▲', 'value' => $value],
            $value < 0 => ['text' => Grade::move($value), 'color' => '#b91c1c', 'arrow' => '▼', 'value' => $value],
            default => ['text' => '=', 'color' => '#000000', 'arrow' => '►', 'value' => 0],
        };
    }
}
