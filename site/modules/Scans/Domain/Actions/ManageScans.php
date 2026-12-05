<?php

namespace Modules\Scans\Domain\Actions;

use Modules\Scans\Domain\Support\Engine;
use Modules\Scans\Domain\Support\EngineException;
use Modules\Scans\Domain\Support\ScanAccess;

/**
 * What a user can do with existing scans: stop, delete, pin. Each id is checked against the engine first
 * ({@see ScanAccess}): a request that names somebody else's scan (or none) does nothing.
 */
final class ManageScans
{
    /** One bulk action never touches more than this many scans (one engine call each). */
    public const MAX_BULK = 200;

    public function __construct(private readonly Engine $engine) {}

    /** @throws EngineException */
    public function cancel(string $id): bool
    {
        return ScanAccess::find($this->engine, $id) !== null && $this->engine->cancel($id);
    }

    /** @throws EngineException */
    public function delete(string $id): bool
    {
        return ScanAccess::find($this->engine, $id) !== null && $this->engine->delete($id);
    }

    /** @throws EngineException */
    public function pin(string $id, bool $pinned): bool
    {
        return ScanAccess::find($this->engine, $id) !== null && $this->engine->pin($id, $pinned);
    }

    /**
     * Applies an action to several scans; returns how many were done.
     *
     * @param  list<string>  $ids
     * @param  'cancel'|'delete'|'pin'|'unpin'  $action
     *
     * @throws EngineException
     */
    public function many(string $action, array $ids): int
    {
        $done = 0;
        foreach (array_slice(array_values(array_unique($ids)), 0, self::MAX_BULK) as $id) {
            $done += (int) match ($action) {
                'cancel' => $this->cancel($id),
                'pin' => $this->pin($id, true),
                'unpin' => $this->pin($id, false),
                default => $this->delete($id),
            };
        }

        return $done;
    }
}
