<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Bulk operation bookkeeping for the V2Ray module.
 *
 * Every batch keeps the filter snapshot, the previewed target count and one
 * row per account with before/after values so a bulk action is auditable and
 * partially retryable.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('xui_bulk_operations')) {
            Schema::create('xui_bulk_operations', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->string('type', 32);
                $table->bigInteger('amount')->default(0);
                $table->json('filters')->nullable();
                $table->unsignedInteger('previewed_count')->default(0);
                $table->unsignedInteger('processed')->default(0);
                $table->unsignedInteger('succeeded')->default(0);
                $table->unsignedInteger('failed')->default(0);
                $table->string('status', 20)->default('pending');
                $table->unsignedBigInteger('created_by')->nullable();
                $table->timestamp('confirmed_at')->nullable();
                $table->timestamp('started_at')->nullable();
                $table->timestamp('finished_at')->nullable();
                $table->timestamps();

                $table->index(['status', 'created_at'], 'xui_bulk_status_idx');
            });
        }

        if (! Schema::hasTable('xui_bulk_items')) {
            Schema::create('xui_bulk_items', function (Blueprint $table) {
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

                $table->unique(['bulk_id', 'account_id'], 'xui_bulk_item_unique');
                $table->index(['bulk_id', 'status'], 'xui_bulk_item_status_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('xui_bulk_items');
        Schema::dropIfExists('xui_bulk_operations');
    }
};
