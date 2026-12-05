<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // What the user chose to be told of, per category and channel: {"analysis_finished": {"app": true, "email": false}}.
            // A choice never made counts as "yes" (see User::wantsNotification).
            $table->json('notification_prefs')->nullable()->after('two_factor_email');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('notification_prefs');
        });
    }
};
