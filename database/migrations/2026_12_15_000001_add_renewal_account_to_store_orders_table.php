<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Additive, idempotent migration: a paid store order can target an existing
 * service for renewal instead of always issuing a brand-new account.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('store_orders') || Schema::hasColumn('store_orders', 'renewal_account_id')) {
            return;
        }

        Schema::table('store_orders', function (Blueprint $table) {
            $table->unsignedBigInteger('renewal_account_id')->nullable()->after('account_id');
            $table->index('renewal_account_id');
        });
    }

    public function down(): void
    {
        if (Schema::hasTable('store_orders') && Schema::hasColumn('store_orders', 'renewal_account_id')) {
            Schema::table('store_orders', function (Blueprint $table) {
                $table->dropIndex(['renewal_account_id']);
                $table->dropColumn('renewal_account_id');
            });
        }
    }
};
