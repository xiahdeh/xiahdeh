<?php

namespace Modules\Scans\Domain\Support;

use Illuminate\Support\HtmlString;

/**
 * The rich parts of the report e-mails (grade boxes, the progress bars, the invitation) are small views in
 * `scans::mail.blocks`. They sit inside the common markdown template, where an HTML block ends at the first blank line
 * and an indented line becomes code: the rendered HTML is therefore squeezed into one run of tags.
 */
final class MailBlock
{
    /** @param  array<string, mixed>  $data */
    public static function render(string $name, array $data = []): HtmlString
    {
        $html = view('scans::mail.blocks.'.$name, $data)->render();

        return new HtmlString((string) preg_replace('/>\s+</', '><', trim($html)));
    }

    /** The signed difference of two scores for display ("+4", "−3", "=") with its colour; null when one of them is missing. @return ?array{text: string, color: string, arrow: string, value: int} */
    public static function delta(int|float|null $now, int|float|null $before): ?array
    {
        if ($now === null || $before === null) {
            return null;
        }
        $value = (int) round($now) - (int) round($before);

        return match (true) {
            $value > 0 => ['text' => '+'.$value, 'color' => '#15803d', 'arrow' => '▲', 'value' => $value],
            $value < 0 => ['text' => '−'.abs($value), 'color' => '#b91c1c', 'arrow' => '▼', 'value' => $value],
            default => ['text' => '=', 'color' => '#546175', 'arrow' => '►', 'value' => 0],
        };
    }
}
