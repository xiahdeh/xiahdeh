<?php

namespace Modules\Core\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Route;
use Modules\Core\Support\Nav;

/**
 * "/" sends a signed-in user to the first entry of the main navigation (the scan form when the
 * Scans module is loaded) and everybody else to sign in. Never a 404, whatever modules are enabled.
 */
class HomeController
{
    public function __invoke(Nav $nav): RedirectResponse
    {
        if (! auth()->check()) {
            return redirect()->route('login');
        }

        foreach ($nav->items('main') as $item) {
            if (Route::has($item['route'])) {
                return redirect()->route($item['route']);
            }
        }

        return redirect()->route('account.settings');
    }
}
