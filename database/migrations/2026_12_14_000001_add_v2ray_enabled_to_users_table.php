<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Additive, idempotent migration: lets administrators disable V2Ray sales
 * for a specific reseller/sub-reseller without affecting other protocols.
 * NULL/absent column is treated as enabled for backward compatibility.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('users') || Schema::hasColumn('users', 'v2ray_enabled')) {
            return;
        }

        Schema::table('users', function (Blueprint $table) {
            $table->boolean('v2ray_enabled')->default(1)->after('is_active');
        });
    }

    public function down(): void
    {
        if (Schema::hasTable('users') && Schema::hasColumn('users', 'v2ray_enabled')) {
            Schema::table('users', function (Blueprint $table) {
                $table->dropColumn('v2ray_enabled');
            });
        }
    }
};
