<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\Accounts\Domain\Factories\UserFactory;

/**
 * Local/demo data only. Refuses to run in production.
 * Accounts (password: DEV_PASSWORD, default "xiahdeh-dev-2026"): admin@xiahdeh.test (administrator), user@xiahdeh.test.
 */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        abort_if(app()->isProduction(), 500, 'Never seed demo data in production.');

        $password = env('DEV_PASSWORD', 'xiahdeh-dev-2026');

        UserFactory::new()->admin()->create(['name' => 'Admin XIAHDEH', 'email' => 'admin@xiahdeh.test', 'password' => $password]);
        UserFactory::new()->create(['name' => 'Utilisateur Test', 'email' => 'user@xiahdeh.test', 'password' => $password]);
    }
}
