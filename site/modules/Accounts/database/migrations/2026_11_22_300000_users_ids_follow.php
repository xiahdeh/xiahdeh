<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * SQLite's AUTOINCREMENT never gives a deleted number again (36, then 40 after three deletions). Without it the next account
 * takes the highest number + 1. That is safe because deleting an account now deletes everything that pointed at its number.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() !== 'sqlite') {
            return;
        }

        DB::statement('PRAGMA foreign_keys = OFF');
        DB::transaction(function (): void {
            DB::statement('CREATE TABLE users_new (
                id INTEGER PRIMARY KEY,
                name VARCHAR(160) NOT NULL,
                email VARCHAR(255) NOT NULL,
                password VARCHAR(255) NOT NULL,
                role VARCHAR(20) NOT NULL DEFAULT \'member\',
                status VARCHAR(20) NOT NULL DEFAULT \'active\',
                two_factor_email TINYINT(1) NOT NULL DEFAULT 0,
                locale VARCHAR(5),
                last_login_at DATETIME,
                remember_token VARCHAR(100),
                created_at DATETIME,
                updated_at DATETIME
            )');
            DB::statement('INSERT INTO users_new (id, name, email, password, role, status, two_factor_email, locale, last_login_at, remember_token, created_at, updated_at)
                           SELECT id, name, email, password, role, status, two_factor_email, locale, last_login_at, remember_token, created_at, updated_at FROM users');
            DB::statement('DROP TABLE users');
            DB::statement('ALTER TABLE users_new RENAME TO users');
            DB::statement('CREATE UNIQUE INDEX users_email_unique ON users (email)');
            DB::statement('CREATE INDEX users_role_index ON users (role)');
            DB::statement('CREATE INDEX users_status_index ON users (status)');
        });
        DB::statement('PRAGMA foreign_keys = ON');
    }

    public function down(): void
    {
        // Nothing to undo: both table shapes behave the same for the application.
    }
};
