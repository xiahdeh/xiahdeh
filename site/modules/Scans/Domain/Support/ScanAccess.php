<?php

namespace Modules\Scans\Domain\Support;

use Illuminate\Support\Facades\Gate;

/**
 * Who may see and act on a scan. The engine tags each scan with an `owner` (the id of the user who started it); the
 * site holds the engine's admin key, so this is the only place that keeps a user away from other people's scans.
 * Administrators see everything: visitors' scans, partners' scans arriving through the API, schedules' scans.
 */
final class ScanAccess
{
    public static function isAdministrator(): bool
    {
        return Gate::allows('administer');
    }

    /** The `owner` reference this user's scans carry. */
    public static function owner(): string
    {
        return (string) auth()->id();
    }

    /** @param  array<string, mixed>  $scanOrSchedule  as returned by the engine (carries `owner`) */
    public static function allows(array $scanOrSchedule): bool
    {
        return self::isAdministrator() || (isset($scanOrSchedule['owner']) && $scanOrSchedule['owner'] === self::owner());
    }

    /**
     * The scan with this id when it exists and this user may act on it; null otherwise (an unknown scan and somebody
     * else's look the same).
     *
     * @return ?array{scan: array<string, mixed>, report: ?array<string, mixed>, history: list<array<string, mixed>>}
     */
    public static function find(Engine $engine, string $id): ?array
    {
        if (preg_match('/^[0-9a-f]{32}$/', $id) !== 1) {
            return null;
        }
        $data = $engine->scan($id);

        return $data !== null && self::allows($data['scan']) ? $data : null;
    }
}
