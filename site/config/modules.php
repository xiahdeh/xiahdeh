<?php

use Modules\Accounts\AccountsServiceProvider;
use Modules\Admin\AdminServiceProvider;
use Modules\Notifications\NotificationsServiceProvider;
use Modules\Scans\ScansServiceProvider;

/*
|--------------------------------------------------------------------------
| Modules
|--------------------------------------------------------------------------
|
| One entry per brick of the application: slug => service provider. The order
| does not matter (dependencies are resolved), but a module can only depend on
| `core` and on modules it declares in `ModuleServiceProvider::dependencies()`.
|
| Disable a module without touching code:  XIAHDEH_DISABLED_MODULES=scans
| A module that fails to load (exception, missing dependency) is skipped and
| reported: the rest of the application keeps working.
|
*/

return [

    'modules' => [
        'accounts' => AccountsServiceProvider::class,
        'scans' => ScansServiceProvider::class,
        'admin' => AdminServiceProvider::class,
        'notifications' => NotificationsServiceProvider::class,
    ],

    'disabled' => array_values(array_filter(array_map(
        'trim',
        explode(',', (string) env('XIAHDEH_DISABLED_MODULES', '')),
    ))),

];
