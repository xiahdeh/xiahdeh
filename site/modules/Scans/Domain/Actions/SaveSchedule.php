<?php

namespace Modules\Scans\Domain\Actions;

use Modules\Scans\Domain\Support\Engine;
use Modules\Scans\Domain\Support\EngineException;
use Modules\Scans\Domain\Support\ScanAccess;

/** Creates or changes a schedule (a recurring analysis) on the engine. The engine re-validates every field. */
final class SaveSchedule
{
    public function __construct(private readonly Engine $engine) {}

    /**
     * @param  ?string  $id  the schedule to change, null to create one (the user must be allowed to see an existing one)
     * @param  array<string, mixed>  $fields  name, url, frequency, time, day, month, recipients, locale, active
     * @return array<string, mixed> the schedule as stored by the engine
     *
     * @throws EngineException
     */
    public function __invoke(?string $id, array $fields): array
    {
        if ($id === null) {
            return $this->engine->createSchedule([...$fields, 'owner' => ScanAccess::owner()]);
        }
        $current = $this->engine->schedule($id);
        abort_if($current === null || ! ScanAccess::allows($current), 404);

        return $this->engine->updateSchedule($id, $fields);
    }

    /** The schedule when it exists and is this user's (or the user is an administrator). */
    public function find(string $id): ?array
    {
        $schedule = preg_match('/^[0-9a-f]{32}$/', $id) === 1 ? $this->engine->schedule($id) : null;

        return $schedule !== null && ScanAccess::allows($schedule) ? $schedule : null;
    }
}
