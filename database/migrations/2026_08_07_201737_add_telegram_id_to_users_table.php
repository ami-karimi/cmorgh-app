<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('users') && ! Schema::hasColumn('users', 'telegram_id')) {
            Schema::table('users', fn (Blueprint $table) => $table->string('telegram_id')->nullable()->unique()->after('email'));
        }

        if (Schema::hasTable('accounts') && ! Schema::hasColumn('accounts', 'telegram_id')) {
            Schema::table('accounts', fn (Blueprint $table) => $table->string('telegram_id')->nullable()->unique()->after('username'));
        }
    }

    public function down(): void
    {
        // Column may be part of the legacy schema; do not drop automatically.
    }
};
