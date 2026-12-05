<?php

namespace Modules\Admin\Domain\Updates;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\Admin\Console\Heartbeat;
use Modules\Admin\Domain\Notifications\UpdateFinished;
use Modules\Admin\Domain\Support\Administrators;
use Modules\Core\Module\ModuleRegistry;
use RuntimeException;
use Throwable;

/** The installer's view of the real site: maintenance mode, caches, migrations, a health look, an e-mail to the administrators. */
final class LaravelSiteOperations implements SiteOperations
{
    public function isDown(): bool
    {
        return app()->isDownForMaintenance();
    }

    public function maintenanceOn(): ?string
    {
        Artisan::call('down', ['--with-secret' => true, '--retry' => 60]);
        $secret = json_decode((string) @file_get_contents(storage_path('framework/down')), true)['secret'] ?? null;

        return is_string($secret) && $secret !== '' ? url('/'.$secret) : null;
    }

    public function maintenanceOff(): void
    {
        Artisan::call('up');
    }

    public function clearCaches(): void
    {
        // The scheduler's heartbeat lives in the cache that is emptied below: put it back, otherwise a scheduler that only
        // passes every 15 minutes shows as "no run recorded" (and the preflight refuses the next installation) after every update.
        $beat = Heartbeat::last();
        foreach (['view:clear', 'config:clear', 'route:clear', 'event:clear', 'cache:clear'] as $command) {
            Artisan::call($command);
        }
        if ($beat !== null) {
            Cache::forever(Heartbeat::CACHE_KEY, $beat);
        }
        if (function_exists('opcache_reset')) {
            @opcache_reset(); // only this process's cache; the web server's OPcache follows file dates (see the Updates page)
        }
    }

    public function rebuildCaches(): bool
    {
        try {
            return Artisan::call('optimize') === 0;
        } catch (Throwable $e) {
            report($e); // an uncached site is slower, not broken

            return false;
        }
    }

    public function migrate(): void
    {
        if (Artisan::call('migrate', ['--force' => true]) !== 0) {
            throw new RuntimeException('Migration failed: '.trim(Artisan::output()));
        }
    }

    public function health(): ?string
    {
        try {
            DB::connection()->getPdo();
        } catch (Throwable $e) {
            return 'the database does not answer ('.$e->getMessage().')';
        }
        foreach (app(ModuleRegistry::class)->all() as $slug => $module) {
            if ($module['status'] === ModuleRegistry::FAILED) {
                return "module {$slug} failed: ".$module['error'];
            }
        }

        return null;
    }

    public function notify(string $outcome, ?string $fromId, ?string $toId, ?string $error): void
    {
        if ($outcome === 'done') {
            app(EngineUpdater::class)->request();   // the same release carries the engine: the server installs it too
        }
        try {
            app(Administrators::class)->notify(new UpdateFinished($outcome, $fromId, $toId, $error));
        } catch (Throwable $e) {
            report($e); // a mail problem must never undo or hide the update itself
        }
    }
}
