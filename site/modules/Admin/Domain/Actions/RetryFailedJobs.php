<?php

namespace Modules\Admin\Domain\Actions;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Core\Events\AdminActionPerformed;

/** Puts every failed job back in the waiting line. */
final class RetryFailedJobs
{
    /** @return int how many jobs were put back */
    public function __invoke(Authenticatable $admin): int
    {
        $count = Schema::hasTable('failed_jobs') ? DB::table('failed_jobs')->count() : 0;
        if ($count === 0) {
            return 0;
        }

        Artisan::call('queue:retry', ['id' => ['all']]);
        AdminActionPerformed::dispatch($admin, 'system.jobs_retried', details: ['jobs' => $count]);

        return $count;
    }
}
