<?php

namespace Modules\Admin\Domain\Support;

use Illuminate\Database\Migrations\Migrator;

/** The migrations that exist on disk (application and modules) but have not run on this database yet. */
final class PendingMigrations
{
    public function __construct(private readonly Migrator $migrator) {}

    /** @return list<string> migration names, oldest first */
    public function names(): array
    {
        $files = $this->migrator->getMigrationFiles(array_merge($this->migrator->paths(), [database_path('migrations')]));
        $repository = $this->migrator->getRepository();
        $ran = $repository->repositoryExists() ? $repository->getRan() : [];

        return array_values(array_diff(array_keys($files), $ran));
    }

    public function count(): int
    {
        return count($this->names());
    }
}
