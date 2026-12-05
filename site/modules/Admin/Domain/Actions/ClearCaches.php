<?php

namespace Modules\Admin\Domain\Actions;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Cache;
use Modules\Admin\Console\Heartbeat;
use Modules\Admin\Domain\Updates\SiteOperations;
use Modules\Core\Events\AdminActionPerformed;

/**
 * Empties the framework's caches (configuration, routes, views, events, application cache) and builds them again, which
 * is what `php artisan optimize` does: after files were copied by FTP the site must forget what it knew about the old
 * ones. The scheduler's heartbeat survives (the cache it lives in is emptied, and a 15-minute scheduler would otherwise
 * show as "stopped" until its next pass).
 */
final class ClearCaches
{
    public function __construct(private readonly SiteOperations $site) {}

    /** @return bool false when the caches were emptied but could not be rebuilt (the site then runs uncached, which is only slower) */
    public function __invoke(Authenticatable $admin): bool
    {
        $beat = Heartbeat::last();
        $this->site->clearCaches();
        $rebuilt = $this->site->rebuildCaches();
        if ($beat !== null) {
            Cache::forever(Heartbeat::CACHE_KEY, $beat);
        }
        AdminActionPerformed::dispatch($admin, 'system.caches_cleared', details: ['rebuilt' => $rebuilt]);

        return $rebuilt;
    }
}
