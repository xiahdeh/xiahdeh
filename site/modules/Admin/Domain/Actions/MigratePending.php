<?php

namespace Modules\Admin\Domain\Actions;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Artisan;
use Modules\Admin\Domain\Support\PendingMigrations;
use Modules\Core\Events\AdminActionPerformed;

/** Runs the migrations that have not run yet (the same as `php artisan migrate --force` at the end of an update). */
final class MigratePending
{
    public function __construct(private readonly PendingMigrations $pending) {}

    /** @return int how many migrations ran */
    public function __invoke(Authenticatable $admin): int
    {
        $names = $this->pending->names();
        if ($names === []) {
            return 0;
        }

        Artisan::call('migrate', ['--force' => true]);
        AdminActionPerformed::dispatch($admin, 'system.migrated', details: ['migrations' => $names]);

        return count($names);
    }
}
