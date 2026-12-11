<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('announcement_events')) {
            try {
                Schema::table('announcement_events', function (Blueprint $table) {
                    $table->index(['event', 'user_key'], 'announcement_events_unique_viewer_index');
                });
            } catch (\Throwable) {
                // Index already present.
            }
        }

        if (Schema::hasTable('announcement_daily_stats')) {
            try {
                Schema::table('announcement_daily_stats', function (Blueprint $table) {
                    $table->index(['event', 'stat_date'], 'announcement_daily_event_index');
                });
            } catch (\Throwable) {
                // Index already present.
            }
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('announcement_events')) {
            try {
                Schema::table('announcement_events', fn (Blueprint $table) => $table->dropIndex('announcement_events_unique_viewer_index'));
            } catch (\Throwable) {
            }
        }

        if (Schema::hasTable('announcement_daily_stats')) {
            try {
                Schema::table('announcement_daily_stats', fn (Blueprint $table) => $table->dropIndex('announcement_daily_event_index'));
            } catch (\Throwable) {
            }
        }
    }
};
