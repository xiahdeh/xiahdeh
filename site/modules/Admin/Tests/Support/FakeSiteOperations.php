<?php

namespace Modules\Admin\Tests\Support;

use Modules\Admin\Domain\Updates\SiteOperations;
use RuntimeException;

/** A stand-in for the running site: records what the installer asked and can be told to fail. */
final class FakeSiteOperations implements SiteOperations
{
    /** @var list<string> */
    public array $calls = [];

    public bool $down = false;

    public bool $failMigrate = false;

    public ?string $healthProblem = null;

    /** @var list<array{0: string, 1: ?string, 2: ?string, 3: ?string}> */
    public array $notified = [];

    public function isDown(): bool
    {
        return $this->down;
    }

    public function maintenanceOn(): ?string
    {
        $this->calls[] = 'down';
        $this->down = true;

        return 'https://site.test/secret';
    }

    public function maintenanceOff(): void
    {
        $this->calls[] = 'up';
        $this->down = false;
    }

    public function clearCaches(): void
    {
        $this->calls[] = 'clear';
    }

    public bool $rebuildOk = true;

    public function rebuildCaches(): bool
    {
        $this->calls[] = 'rebuild';

        return $this->rebuildOk;
    }

    public function migrate(): void
    {
        $this->calls[] = 'migrate';
        if ($this->failMigrate) {
            throw new RuntimeException('Migration failed');
        }
    }

    public function health(): ?string
    {
        $this->calls[] = 'health';

        return $this->healthProblem;
    }

    public function notify(string $outcome, ?string $fromId, ?string $toId, ?string $error): void
    {
        $this->notified[] = [$outcome, $fromId, $toId, $error];
    }
}
