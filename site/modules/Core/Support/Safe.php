<?php

namespace Modules\Core\Support;

use Throwable;

/**
 * Backs the `@safe ... @endsafe` Blade directive: whatever is inside the block
 * is rendered in isolation. If it throws, the page still renders without it.
 */
final class Safe
{
    /** Tests flip this to see the exception instead of swallowing it. */
    public static bool $rethrow = false;

    public static function failed(Throwable $e): string
    {
        if (self::$rethrow) {
            throw $e;
        }

        report($e);

        return config('app.debug')
            ? '<div class="slot-error" role="alert">'.e($e::class.': '.$e->getMessage()).'</div>'
            : '';
    }
}
