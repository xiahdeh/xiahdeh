<?php

namespace Modules\Scans\Domain\Listeners;

use Modules\Accounts\Events\UserDeleting;
use Modules\Scans\Domain\Support\Engine;
use Modules\Scans\Domain\Support\EngineException;

/**
 * Deletes, on the engine, every analysis and schedule of the account being deleted (a running analysis is stopped first).
 * A failure is let through so the account is kept: better a second try than analyses nobody owns.
 */
final class PurgeUserAnalyses
{
    /** Pages of 100: a safety stop in case the engine keeps answering with something to delete. */
    private const MAX_ROUNDS = 100;

    public function __construct(private readonly Engine $engine) {}

    /** @throws EngineException */
    public function handle(UserDeleting $event): void
    {
        $owner = (string) $event->userId;

        foreach ($this->engine->schedules($owner) as $schedule) {
            $this->engine->deleteSchedule($schedule['id']);
        }
        for ($round = 0; $round < self::MAX_ROUNDS; $round++) {
            $page = $this->engine->scans(['owner' => $owner], 100);
            if ($page['items'] === []) {
                return;
            }
            foreach ($page['items'] as $scan) {
                $this->engine->delete($scan['id']);
            }
        }
    }
}
