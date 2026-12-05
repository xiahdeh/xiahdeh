<?php

namespace Modules\Scans\Domain\Support;

use Modules\Accounts\Domain\Models\User;

/** What the analyses module holds about a member (it lives on the engine): the list of their analyses and of their schedules, for "Download my data". */
final class ScansPersonalData
{
    /** 20 pages of 100: a safety stop. */
    private const MAX_PAGES = 20;

    private const SCAN_FIELDS = ['id', 'url', 'host', 'status', 'createdAt', 'finishedAt', 'scores', 'pinned', 'engineVersion'];

    /** @return array{data: array<string, mixed>} */
    public static function export(User $user, ?Engine $engine = null): array
    {
        $engine ??= app(Engine::class);
        $owner = (string) $user->id;

        $scans = [];
        for ($page = 0; $page < self::MAX_PAGES; $page++) {
            $items = $engine->scans(['owner' => $owner], 100, $page * 100)['items'];
            foreach ($items as $scan) {
                $scans[] = array_intersect_key($scan, array_flip(self::SCAN_FIELDS));
            }
            if (count($items) < 100) {
                break;
            }
        }

        return ['data' => [
            'analyses' => $scans,
            'schedules' => array_map(
                fn (array $schedule) => array_intersect_key($schedule, array_flip(['id', 'name', 'url', 'frequency', 'time', 'day', 'month', 'timezone', 'recipients', 'active'])),
                $engine->schedules($owner),
            ),
        ]];
    }
}
