<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $hasIndex = function (string $table, array $columns, bool $unique = false): bool {
            if (! Schema::hasTable($table)) {
                return false;
            }
            foreach (Schema::getIndexes($table) as $index) {
                if (array_values($index['columns']) === array_values($columns)
                    && (bool) ($index['unique'] ?? false) === $unique) {
                    return true;
                }
            }
            return false;
        };

        if (Schema::hasTable('topup_requests')) {
            // Keep historical statuses readable; new successful payments use completed.
            Schema::table('topup_requests', function (Blueprint $table) {
                $table->string('status', 20)->default('pending')->change();
            });

            foreach (Schema::getIndexes('topup_requests') as $index) {
                if (($index['unique'] ?? false) && array_values($index['columns']) === ['payable_amount', 'status']) {
                    // Terminal requests must not prevent reuse of an amount indefinitely.
                    Schema::table('topup_requests', fn (Blueprint $table) => $table->dropUnique($index['name']));
                }
            }

            if (! Schema::hasColumn('topup_requests', 'matched_bank_message_id')) {
                Schema::table('topup_requests', fn (Blueprint $table) => $table->unsignedBigInteger('matched_bank_message_id')->nullable()->index());
            }
            if (! Schema::hasColumn('topup_requests', 'matched_at')) {
                Schema::table('topup_requests', fn (Blueprint $table) => $table->timestamp('matched_at')->nullable());
            }
            if (! Schema::hasColumn('topup_requests', 'match_type')) {
                Schema::table('topup_requests', fn (Blueprint $table) => $table->string('match_type', 20)->nullable());
            }
            if (! Schema::hasColumn('topup_requests', 'settled_at')) {
                Schema::table('topup_requests', fn (Blueprint $table) => $table->timestamp('settled_at')->nullable()->index());
            }
            if (! Schema::hasColumn('topup_requests', 'rejection_reason')) {
                Schema::table('topup_requests', fn (Blueprint $table) => $table->text('rejection_reason')->nullable());
            }
            if (! $hasIndex('topup_requests', ['status', 'payable_amount'])) {
                Schema::table('topup_requests', fn (Blueprint $table) => $table->index(['status', 'payable_amount']));
            }
            if (! $hasIndex('topup_requests', ['settled_at'])) {
                Schema::table('topup_requests', fn (Blueprint $table) => $table->index('settled_at'));
            }
            if (! $hasIndex('topup_requests', ['matched_bank_message_id'])) {
                Schema::table('topup_requests', fn (Blueprint $table) => $table->index('matched_bank_message_id'));
            }
            if (! Schema::hasColumn('topup_requests', 'active_payable_amount')) {
                // Unique only for active requests, not for historical terminal rows.
                Schema::table('topup_requests', fn (Blueprint $table) => $table->unsignedBigInteger('active_payable_amount')->nullable()
                    ->virtualAs("CASE WHEN status IN ('pending', 'paid') THEN payable_amount ELSE NULL END")->unique());
            }
        }

        if (Schema::hasTable('financial') && ! Schema::hasColumn('financial', 'top_up_request_id')) {
            Schema::table('financial', fn (Blueprint $table) => $table->unsignedBigInteger('top_up_request_id')->nullable()->unique());
        }

        if (Schema::hasTable('bank_messages')) {
            if (! Schema::hasColumn('bank_messages', 'deduplication_key')) {
                Schema::table('bank_messages', fn (Blueprint $table) => $table->string('deduplication_key', 64)->nullable()->unique());
            }
            if (! Schema::hasColumn('bank_messages', 'processing_error')) {
                Schema::table('bank_messages', fn (Blueprint $table) => $table->text('processing_error')->nullable());
            }
        }
    }

    public function down(): void
    {
        // Historical payment data must stay consistent; schema is not reversed.
    }
};
