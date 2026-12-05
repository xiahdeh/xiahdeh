<?php

namespace Modules\Admin\Domain\Actions;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Foundation\Http\MaintenanceModeBypassCookie;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cookie;
use Modules\Core\Events\AdminActionPerformed;

/**
 * Puts the site in or out of maintenance mode. Going down generates a secret address: whoever opens it gets a cookie
 * that lets them through, so the administrator who switched it on is not locked out (and can switch it off). The cookie is
 * attached to the very response that switches the site off, so the administrator stays on the page they were on.
 */
final class SetMaintenanceMode
{
    /** @return ?string the address that bypasses the maintenance page (when going down), otherwise null */
    public function __invoke(Authenticatable $admin, bool $down): ?string
    {
        if (! $down) {
            Artisan::call('up');
            AdminActionPerformed::dispatch($admin, 'system.maintenance_off');

            return null;
        }

        Artisan::call('down', ['--with-secret' => true, '--retry' => 60]);
        AdminActionPerformed::dispatch($admin, 'system.maintenance_on');

        $secret = json_decode((string) @file_get_contents(storage_path('framework/down')), true)['secret'] ?? null;
        if (is_string($secret) && $secret !== '') {
            Cookie::queue(MaintenanceModeBypassCookie::create($secret));
        }

        return is_string($secret) && $secret !== '' ? url('/'.$secret) : null;
    }
}
