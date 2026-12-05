<?php

use App\Providers\AppServiceProvider;
use Modules\Core\CoreServiceProvider;

return [
    AppServiceProvider::class,
    // Core loads every other module (see config/modules.php).
    CoreServiceProvider::class,
];
