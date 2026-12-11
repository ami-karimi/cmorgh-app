<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('announcements')) {
            $definitions = [
                'category_id' => fn (Blueprint $table) => $table->unsignedBigInteger('category_id')->nullable()->index(),
                'short_description' => fn (Blueprint $table) => $table->string('short_description', 500)->nullable(),
                'image_path' => fn (Blueprint $table) => $table->string('image_path', 500)->nullable(),
                'image_alt' => fn (Blueprint $table) => $table->string('image_alt', 255)->nullable(),
                'image_link' => fn (Blueprint $table) => $table->string('image_link', 500)->nullable(),
                'banner_path' => fn (Blueprint $table) => $table->string('banner_path', 500)->nullable(),
                'banner_alt' => fn (Blueprint $table) => $table->string('banner_alt', 255)->nullable(),
                'banner_link' => fn (Blueprint $table) => $table->string('banner_link', 500)->nullable(),
                'link_url' => fn (Blueprint $table) => $table->string('link_url', 500)->nullable(),
                'button_text' => fn (Blueprint $table) => $table->string('button_text', 80)->nullable(),
                'status' => fn (Blueprint $table) => $table->string('status', 20)->default('draft')->index(),
                'priority' => fn (Blueprint $table) => $table->integer('priority')->default(0),
                'published_at' => fn (Blueprint $table) => $table->timestamp('published_at')->nullable(),
                'starts_at' => fn (Blueprint $table) => $table->timestamp('starts_at')->nullable(),
                'ends_at' => fn (Blueprint $table) => $table->timestamp('ends_at')->nullable(),
                'channels' => fn (Blueprint $table) => $table->json('channels')->nullable(),
                'audience_roles' => fn (Blueprint $table) => $table->json('audience_roles')->nullable(),
                'placement_pages' => fn (Blueprint $table) => $table->json('placement_pages')->nullable(),
                'targeting' => fn (Blueprint $table) => $table->json('targeting')->nullable(),
                'theme' => fn (Blueprint $table) => $table->json('theme')->nullable(),
                'popup_settings' => fn (Blueprint $table) => $table->json('popup_settings')->nullable(),
                'template' => fn (Blueprint $table) => $table->string('template', 40)->nullable(),
                'content_format' => fn (Blueprint $table) => $table->string('content_format', 20)->default('html'),
                'allow_raw_html' => fn (Blueprint $table) => $table->boolean('allow_raw_html')->default(false),
                'created_by' => fn (Blueprint $table) => $table->unsignedBigInteger('created_by')->nullable()->index(),
                'updated_by' => fn (Blueprint $table) => $table->unsignedBigInteger('updated_by')->nullable()->index(),
                'impressions_count' => fn (Blueprint $table) => $table->unsignedBigInteger('impressions_count')->default(0),
                'unique_viewers_count' => fn (Blueprint $table) => $table->unsignedBigInteger('unique_viewers_count')->default(0),
                'banner_clicks_count' => fn (Blueprint $table) => $table->unsignedBigInteger('banner_clicks_count')->default(0),
                'cta_clicks_count' => fn (Blueprint $table) => $table->unsignedBigInteger('cta_clicks_count')->default(0),
                'dismissals_count' => fn (Blueprint $table) => $table->unsignedBigInteger('dismissals_count')->default(0),
                'reads_count' => fn (Blueprint $table) => $table->unsignedBigInteger('reads_count')->default(0),
            ];

            $missing = array_values(array_filter(
                array_keys($definitions),
                fn (string $column) => ! Schema::hasColumn('announcements', $column)
            ));

            if ($missing !== []) {
                Schema::table('announcements', function (Blueprint $table) use ($missing, $definitions) {
                    foreach ($missing as $column) {
                        $definitions[$column]($table);
                    }
                });
            }

            try {
                Schema::table('announcements', function (Blueprint $table) {
                    $table->index(['status', 'starts_at', 'ends_at'], 'announcements_status_window_index');
                });
            } catch (\Throwable) {
                // The index already exists on installations that ran a partial migration.
            }
        }

        if (! Schema::hasTable('announcement_user_states')) {
            Schema::create('announcement_user_states', function (Blueprint $table) {
                $table->id();
                $table->foreignId('announcement_id')->constrained('announcements')->cascadeOnDelete();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->timestamp('bar_dismissed_at')->nullable();
                $table->timestamp('popup_dismissed_at')->nullable();
                $table->unsignedInteger('popup_view_count')->default(0);
                $table->timestamp('popup_last_viewed_at')->nullable();
                $table->timestamp('read_at')->nullable();
                $table->timestamp('clicked_at')->nullable();
                $table->timestamps();
                $table->unique(['announcement_id', 'user_id']);
                $table->index(['user_id', 'read_at']);
            });
        }

        if (! Schema::hasTable('announcement_media')) {
            Schema::create('announcement_media', function (Blueprint $table) {
                $table->id();
                $table->string('path', 500);
                $table->string('thumb_path', 500)->nullable();
                $table->string('original_name', 255)->nullable();
                $table->string('mime', 80)->default('image/webp');
                $table->unsignedBigInteger('size_bytes')->default(0);
                $table->unsignedInteger('width')->default(0);
                $table->unsignedInteger('height')->default(0);
                $table->string('alt', 255)->nullable();
                $table->unsignedBigInteger('created_by')->nullable()->index();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('announcement_events')) {
            Schema::create('announcement_events', function (Blueprint $table) {
                $table->id();
                $table->foreignId('announcement_id')->constrained('announcements')->cascadeOnDelete();
                $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('user_key', 64)->index();
                $table->string('role', 20)->nullable();
                $table->string('event', 30);
                $table->dateTime('occurred_at');
                $table->date('occurred_on');
                $table->string('dedupe_key', 64)->unique();
                $table->timestamp('created_at')->nullable();
                $table->index(['announcement_id', 'event', 'occurred_on'], 'announcement_events_summary_index');
                $table->index(['occurred_on', 'event'], 'announcement_events_day_index');
            });
        }

        if (! Schema::hasTable('announcement_daily_stats')) {
            Schema::create('announcement_daily_stats', function (Blueprint $table) {
                $table->id();
                $table->foreignId('announcement_id')->constrained('announcements')->cascadeOnDelete();
                $table->date('stat_date');
                $table->string('event', 30);
                $table->string('role', 20)->default('all');
                $table->unsignedBigInteger('total')->default(0);
                $table->timestamps();
                $table->unique(['announcement_id', 'stat_date', 'event', 'role'], 'announcement_daily_unique');
                $table->index(['stat_date', 'event']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('announcement_daily_stats');
        Schema::dropIfExists('announcement_events');
        Schema::dropIfExists('announcement_media');
        Schema::dropIfExists('announcement_user_states');

        if (Schema::hasTable('announcements')) {
            $columns = [
                'category_id', 'short_description', 'image_path', 'image_alt', 'image_link',
                'banner_path', 'banner_alt', 'banner_link', 'link_url', 'button_text', 'status',
                'priority', 'published_at', 'starts_at', 'ends_at', 'channels', 'audience_roles',
                'placement_pages', 'targeting', 'theme', 'popup_settings', 'template',
                'content_format', 'allow_raw_html', 'created_by', 'updated_by',
                'impressions_count', 'unique_viewers_count', 'banner_clicks_count',
                'cta_clicks_count', 'dismissals_count', 'reads_count',
            ];

            $existing = array_values(array_filter(
                $columns,
                fn (string $column) => Schema::hasColumn('announcements', $column)
            ));

            if ($existing !== []) {
                Schema::table('announcements', function (Blueprint $table) use ($existing) {
                    foreach ($existing as $column) {
                        $table->dropColumn($column);
                    }
                });
            }
        }
    }
};
