<?php

namespace Modules\Scans\Domain\Support;

/** Where an analysis of a series (see the engine's `history`) is shown: a user's page by its id, a visitor's page by its token. */
final class SeriesLink
{
    /** @param  array<string, mixed>  $point */
    public static function key(array $point): ?string
    {
        return $point['id'] ?? $point['token'] ?? null;
    }

    /**
     * @param  array<string, mixed>  $point
     * @param  array<string, string>  $query  kept from the page being left (the report shown, the sub-pillar of an iframe)
     */
    public static function to(array $point, string $mode, array $query = []): string
    {
        return $mode === 'public'
            ? route('visitor.show', ['token' => $point['token']] + $query)
            : route('scans.show', ['id' => $point['id']] + $query);
    }
}
