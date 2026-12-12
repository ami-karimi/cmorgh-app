<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Storage for the enterprise account manager.
 *
 * Bulk operations keep an immutable filter snapshot plus one row per target
 * account (before/after), so a batch stays auditable and partially retryable
 * after it finishes. Saved views and table settings are per-manager, and the
 * optional note/tag columns power the "extra" filters and bulk metadata edits.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('account_bulk_operations')) {
            Schema::create('account_bulk_operations', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->string('type', 40);
                $table->json('payload')->nullable();
                $table->json('filters')->nullable();
                $table->string('selection_mode', 12)->default('ids');
                $table->json('selection_ids')->nullable();
                $table->unsignedInteger('previewed_count')->default(0);
                $table->unsignedInteger('processed')->default(0);
                $table->unsignedInteger('succeeded')->default(0);
                $table->unsignedInteger('failed')->default(0);
                $table->unsignedInteger('skipped')->default(0);
                $table->string('status', 20)->default('pending');
                $table->unsignedBigInteger('created_by')->nullable();
                $table->text('error')->nullable();
                $table->timestamp('confirmed_at')->nullable();
                $table->timestamp('started_at')->nullable();
                $table->timestamp('finished_at')->nullable();
                $table->timestamps();

                $table->index(['status', 'created_at'], 'account_bulk_status_idx');
                $table->index('created_by', 'account_bulk_creator_idx');
            });
        }

        if (! Schema::hasTable('account_bulk_items')) {
            Schema::create('account_bulk_items', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->unsignedBigInteger('bulk_id');
                $table->unsignedBigInteger('account_id');
                $table->json('before')->nullable();
                $table->json('after')->nullable();
                $table->string('status', 20)->default('pending');
                $table->text('error')->nullable();
                $table->unsignedInteger('attempts')->default(0);
                $table->timestamp('processed_at')->nullable();
                $table->timestamps();

                $table->unique(['bulk_id', 'account_id'], 'account_bulk_item_unique');
                $table->index(['bulk_id', 'status'], 'account_bulk_item_status_idx');
            });
        }

        if (! Schema::hasTable('account_saved_views')) {
            Schema::create('account_saved_views', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->unsignedBigInteger('user_id');
                $table->string('name', 80);
                $table->json('filters')->nullable();
                $table->json('layout')->nullable();
                $table->boolean('is_default')->default(false);
                $table->timestamps();

                $table->unique(['user_id', 'name'], 'account_saved_view_unique');
                $table->index('user_id', 'account_saved_view_user_idx');
            });
        }

        if (! Schema::hasTable('account_table_settings')) {
            Schema::create('account_table_settings', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->unsignedBigInteger('user_id')->unique();
                $table->json('columns')->nullable();
                $table->json('column_order')->nullable();
                $table->unsignedSmallInteger('per_page')->default(25);
                $table->json('cards')->nullable();
                $table->timestamps();
            });
        }

        if (Schema::hasTable('accounts')) {
            Schema::table('accounts', function (Blueprint $table) {
                if (! Schema::hasColumn('accounts', 'admin_note')) {
                    $table->text('admin_note')->nullable();
                }
                if (! Schema::hasColumn('accounts', 'admin_tags')) {
                    $table->json('admin_tags')->nullable();
                }
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('account_table_settings');
        Schema::dropIfExists('account_saved_views');
        Schema::dropIfExists('account_bulk_items');
        Schema::dropIfExists('account_bulk_operations');
    }
};
