<?php

namespace Modules\Core\Support;

use Illuminate\Foundation\Http\MaintenanceModeBypassCookie;
use Illuminate\Support\Facades\Cookie;

/**
 * Maintenance mode lets through whoever carries the cookie made from its secret. An administrator who signs in while the
 * site is in maintenance receives that cookie with the sign-in, so they can work (and put the site back online) while
 * visitors and ordinary users still see the "back soon" page.
 */
final class Maintenance
{
    /** The secret of the running maintenance, or null (site online, or maintenance started without a secret). */
    public static function secret(): ?string
    {
        $file = storage_path('framework/down');
        $secret = is_file($file) ? (json_decode((string) @file_get_contents($file), true)['secret'] ?? null) : null;

        return is_string($secret) && $secret !== '' ? $secret : null;
    }

    /** Queues the pass for the current response when the site is down; returns whether one was queued. */
    public static function letInCurrentAdministrator(): bool
    {
        if (! app()->isDownForMaintenance() || ($secret = self::secret()) === null) {
            return false;
        }
        Cookie::queue(MaintenanceModeBypassCookie::create($secret));

        return true;
    }
}
