<?php

namespace Modules\Scans\Domain\Support;

use Modules\Core\Support\Format;

/**
 * The small tags that sum an analysis up: when, with which version of the engine, who asked for it, who gets the report.
 * Everybody sees the date, the time and the version; who asked and who receives the report is for the pages of the people
 * who own the analysis (never on a page, a PDF or an e-mail that a visitor may share).
 */
final class ScanTags
{
    /** At most this many addresses are written out; the others are counted. */
    private const MAX_ADDRESSES = 2;

    /**
     * @param  array<string, mixed>  $scan  as the engine returns it (a public view works too, without the "who" part)
     * @param  bool  $withWho  who asked for it (an account, a visitor or the API) and the recipients
     * @param  ?string  $ownerName  name of the account that owns it (null for a visitor, a partner calling the API...)
     * @param  ?int  $score  the overall quality: the first tag is then its grade and score on the grade's colour
     * @return list<array{icon: ?string, text: string, label: string, tone?: string}>
     */
    public static function for(array $scan, bool $withWho = false, ?string $ownerName = null, ?string $version = null, ?int $score = null): array
    {
        $tags = [];
        if ($score !== null) {
            $letter = Grade::letter($score);
            $tags[] = ['icon' => null, 'text' => $letter.' • '.$score.'%', 'label' => __('Quality'), 'tone' => strtolower($letter ?? 'na')];
        }
        $moment = Format::moment((int) ($scan['finishedAt'] ?? $scan['createdAt'] ?? now()->getTimestampMs()));
        $tags[] = ['icon' => 'calendar-days', 'text' => Format::date($moment, 'j F Y'), 'label' => __('Date')];
        $tags[] = ['icon' => 'clock', 'text' => $moment->format('H:i'), 'label' => __('Time')];

        $version ??= $scan['engineVersion'] ?? null;
        if (is_string($version) && $version !== '') {
            $tags[] = ['icon' => 'tag', 'text' => $version, 'label' => __('Version')];
        }

        $kind = $scan['kind'] ?? null;
        if ($kind === 'schedule') {
            $tags[] = ['icon' => 'arrow-path', 'text' => __('Scheduled analysis'), 'label' => __('Type')];
        }

        if (! $withWho) {
            return $tags;
        }

        $tags[] = match (true) {
            $kind === 'public' => ['icon' => 'eye', 'text' => __('Visitor'), 'label' => __('Asked by')],
            $ownerName !== null => ['icon' => 'user', 'text' => $ownerName, 'label' => __('Asked by')],
            default => ['icon' => 'key', 'text' => __('API'), 'label' => __('Asked by')],
        };

        $addresses = array_values(array_unique(array_filter([...($scan['recipients'] ?? []), ...(($scan['kind'] ?? null) === 'public' ? [$scan['email'] ?? null] : [])])));
        foreach (array_slice($addresses, 0, self::MAX_ADDRESSES) as $address) {
            $tags[] = ['icon' => 'envelope', 'text' => (string) $address, 'label' => __('Recipient')];
        }
        if (count($addresses) > self::MAX_ADDRESSES) {
            $tags[] = ['icon' => 'envelope', 'text' => '+'.(count($addresses) - self::MAX_ADDRESSES), 'label' => __('Other recipients')];
        }

        return $tags;
    }
}
