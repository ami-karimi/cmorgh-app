<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Carry-over counters for a V2Ray client that moved to another panel.
 *
 * 3x-ui counters are per client, so a new panel starts at zero. Keeping the
 * previously observed values on the mapping lets the subscription report a
 * monotonic usage instead of "reset" traffic after a server change.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('xui_clients')) {
            return;
        }

        Schema::table('xui_clients', function (Blueprint $table) {
            if (! Schema::hasColumn('xui_clients', 'carried_up')) {
                $table->unsignedBigInteger('carried_up')->default(0)->after('last_down');
            }
            if (! Schema::hasColumn('xui_clients', 'carried_down')) {
                $table->unsignedBigInteger('carried_down')->default(0)->after('carried_up');
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('xui_clients')) {
            return;
        }

        Schema::table('xui_clients', function (Blueprint $table) {
            $table->dropColumn(['carried_up', 'carried_down']);
        });
    }
};
