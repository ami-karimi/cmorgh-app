<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Idempotent, additive schema fixes for the live database and fresh installs.
 * No data is deleted or rewritten.
 */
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

        $addIndex = function (string $table, array $columns, ?string $name = null, bool $unique = false) use ($hasIndex): void {
            if (! Schema::hasTable($table) || $hasIndex($table, $columns, $unique)) {
                return;
            }
            $name = $name ?: $table . '_' . implode('_', $columns) . ($unique ? '_unique' : '_index');

            // Another index may already use this name on a different column
            // set; MySQL rejects duplicate index names.
            foreach (Schema::getIndexes($table) as $index) {
                if (($index['name'] ?? '') === $name) {
                    $name .= '_alt';
                    break;
                }
            }

            try {
                Schema::table($table, function (Blueprint $t) use ($columns, $name, $unique) {
                    $unique ? $t->unique($columns, $name) : $t->index($columns, $name);
                });
            } catch (\Throwable $e) {
                Log::warning("Schema maintenance: could not add index {$name} on {$table}: " . $e->getMessage());
            }
        };

        if (Schema::hasTable('users')) {
            $addIndex('users', ['phone'], 'users_phone_index');
            $addIndex('users', ['creator'], 'users_creator_index');
        }

        if (Schema::hasTable('accounts')) {
            $addIndex('accounts', ['creator'], 'accounts_creator_index');
            $addIndex('accounts', ['group_id'], 'accounts_group_id_index');
            $addIndex('accounts', ['expire_date'], 'accounts_expire_date_index');
            $addIndex('accounts', ['username'], 'accounts_username_index');
        }

        if (Schema::hasTable('financial')) {
            $addIndex('financial', ['for', 'approved'], 'financial_for_approved_index');
        }

        if (Schema::hasTable('store_orders')) {
            $addIndex('store_orders', ['user_id'], 'store_orders_user_id_index');
            $addIndex('store_orders', ['agent_id'], 'store_orders_agent_id_index');
            $addIndex('store_orders', ['status'], 'store_orders_status_index');
        }

        if (Schema::hasTable('users_activity')) {
            $addIndex('users_activity', ['user_id'], 'users_activity_user_id_index');
        }

        if (Schema::hasTable('wireguard_users')) {
            $addIndex('wireguard_users', ['user_id'], 'wireguard_users_user_id_index');
            $addIndex('wireguard_users', ['server_id', 'user_ip'], 'wireguard_users_server_ip_index');
        }

        if (Schema::hasTable('tutorials') && ! Schema::hasColumn('tutorials', 'attachments')) {
            Schema::table('tutorials', fn (Blueprint $t) => $t->json('attachments')->nullable());
        }

        if (Schema::hasTable('radacct') && ! Schema::hasColumn('radacct', 'saved')) {
            Schema::table('radacct', fn (Blueprint $t) => $t->integer('saved')->default(0));
        }

        if (Schema::hasTable('agent_bank_accounts')) {
            if (! Schema::hasColumn('agent_bank_accounts', 'type')) {
                Schema::table('agent_bank_accounts', fn (Blueprint $t) => $t->enum('type', ['crypto', 'card'])->default('card'));
            }
            if (! Schema::hasColumn('agent_bank_accounts', 'is_show')) {
                Schema::table('agent_bank_accounts', fn (Blueprint $t) => $t->integer('is_show')->default(1));
            }
            if (! Schema::hasColumn('agent_bank_accounts', 'account_number')) {
                Schema::table('agent_bank_accounts', fn (Blueprint $t) => $t->string('account_number', 50)->nullable());
            }
        }

        if (Schema::hasTable('topup_requests')) {
            // The enum only allowed pending/completed/expired; the code also uses paid/rejected.
            Schema::table('topup_requests', fn (Blueprint $t) => $t->string('status', 20)->default('pending')->change());

            foreach (['settled_at', 'matched_at'] as $column) {
                if (! Schema::hasColumn('topup_requests', $column)) {
                    Schema::table('topup_requests', fn (Blueprint $t) => $t->timestamp($column)->nullable());
                }
            }
            foreach (['match_type', 'rejection_reason'] as $column) {
                if (! Schema::hasColumn('topup_requests', $column)) {
                    Schema::table('topup_requests', fn (Blueprint $t) => $t->string($column)->nullable());
                }
            }

            foreach (Schema::getIndexes('topup_requests') as $index) {
                if (($index['name'] ?? '') === 'topup_requests_payable_amount_status_unique') {
                    Schema::table('topup_requests', fn (Blueprint $t) => $t->dropUnique('topup_requests_payable_amount_status_unique'));
                }
            }
            $addIndex('topup_requests', ['status', 'payable_amount'], 'topup_requests_status_payable_amount_index');
            $addIndex('topup_requests', ['settled_at'], 'topup_requests_settled_at_index');
            $addIndex('topup_requests', ['matched_bank_message_id'], 'topup_requests_matched_bank_message_id_index');
        }

        if (Schema::hasTable('financial') && ! Schema::hasColumn('financial', 'top_up_request_id')) {
            Schema::table('financial', function (Blueprint $t) {
                $t->unsignedBigInteger('top_up_request_id')->nullable()->unique();
            });
        }

        if (Schema::hasTable('bank_messages')) {
            if (! Schema::hasColumn('bank_messages', 'deduplication_key')) {
                Schema::table('bank_messages', fn (Blueprint $t) => $t->string('deduplication_key', 64)->nullable()->unique());
            }
            if (! Schema::hasColumn('bank_messages', 'processing_error')) {
                Schema::table('bank_messages', fn (Blueprint $t) => $t->text('processing_error')->nullable());
            }
        }
    }

    public function down(): void
    {
        // Additive fixes are intentionally not reversed.
    }
};
