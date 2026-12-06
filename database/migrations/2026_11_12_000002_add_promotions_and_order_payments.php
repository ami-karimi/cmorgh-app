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

        $addColumn = function (string $table, string $column, callable $callback) use ($hasIndex): void {
            if (Schema::hasTable($table) && ! Schema::hasColumn($table, $column)) {
                Schema::table($table, $callback);
            }
        };

        if (! Schema::hasTable('promotions')) {
            Schema::create('promotions', function (Blueprint $t) {
                $t->id(); $t->string('name'); $t->string('code', 64)->nullable()->unique();
                $t->string('kind', 20); $t->string('audience', 20)->default('all');
                $t->string('value_type', 10); $t->unsignedInteger('value');
                $t->unsignedInteger('min_amount')->default(0); $t->unsignedInteger('max_discount')->nullable();
                $t->json('group_ids')->nullable(); $t->json('user_ids')->nullable();
                $t->timestamp('starts_at')->nullable(); $t->timestamp('ends_at')->nullable();
                $t->unsignedInteger('usage_limit')->nullable(); $t->unsignedInteger('per_user_limit')->nullable();
                $t->boolean('is_active')->default(true); $t->unsignedBigInteger('created_by')->nullable(); $t->timestamps();
            });
        }

        if (! Schema::hasTable('promotion_redemptions')) {
            Schema::create('promotion_redemptions', function (Blueprint $t) {
                $t->id(); $t->unsignedBigInteger('promotion_id'); $t->unsignedBigInteger('user_id');
                $t->string('context', 20); $t->unsignedBigInteger('reference_id'); $t->unsignedInteger('amount');
                $t->timestamp('reserved_until')->nullable(); $t->timestamp('redeemed_at')->nullable(); $t->timestamps();
                $t->unique(['promotion_id', 'context', 'reference_id']);
                $t->index(['promotion_id', 'user_id']);
            });
        }

        if (Schema::hasTable('store_orders')) {
            Schema::table('store_orders', function (Blueprint $t) {
                $t->string('status', 30)->default('pending')->change();
                $t->string('phone', 20)->nullable()->change();
                $t->string('email', 255)->nullable()->change();
            });

            $addColumn('store_orders', 'payment_method', fn (Blueprint $t) => $t->string('payment_method', 20)->default('receipt'));
            $addColumn('store_orders', 'original_price', fn (Blueprint $t) => $t->unsignedInteger('original_price')->nullable());
            $addColumn('store_orders', 'discount_amount', fn (Blueprint $t) => $t->unsignedInteger('discount_amount')->default(0));
            $addColumn('store_orders', 'promotion_id', fn (Blueprint $t) => $t->unsignedBigInteger('promotion_id')->nullable());
            $addColumn('store_orders', 'paid_at', fn (Blueprint $t) => $t->timestamp('paid_at')->nullable());
            $addColumn('store_orders', 'agent_costs', fn (Blueprint $t) => $t->json('agent_costs')->nullable());
            $addColumn('store_orders', 'fulfillment_state', fn (Blueprint $t) => $t->string('fulfillment_state', 30)->default('waiting'));
            $addColumn('store_orders', 'fulfillment_error', fn (Blueprint $t) => $t->text('fulfillment_error')->nullable());
            $addColumn('store_orders', 'fulfillment_started_at', fn (Blueprint $t) => $t->timestamp('fulfillment_started_at')->nullable());
            $addColumn('store_orders', 'checkout_key', fn (Blueprint $t) => $t->string('checkout_key', 64)->nullable()->unique());
        }

        if (Schema::hasTable('topup_requests')) {
            $addColumn('topup_requests', 'purpose', fn (Blueprint $t) => $t->string('purpose', 20)->default('wallet'));
            $addColumn('topup_requests', 'store_order_id', fn (Blueprint $t) => $t->unsignedBigInteger('store_order_id')->nullable()->unique());
            $addColumn('topup_requests', 'bonus_amount', fn (Blueprint $t) => $t->unsignedInteger('bonus_amount')->default(0));
            $addColumn('topup_requests', 'bonus_promotion_id', fn (Blueprint $t) => $t->unsignedBigInteger('bonus_promotion_id')->nullable());
            $addColumn('topup_requests', 'expected_account_number', fn (Blueprint $t) => $t->string('expected_account_number', 50)->nullable());
        }

        if (Schema::hasTable('financial')) {
            $addColumn('financial', 'store_order_id', fn (Blueprint $t) => $t->unsignedBigInteger('store_order_id')->nullable());
            $addColumn('financial', 'entry_kind', fn (Blueprint $t) => $t->string('entry_kind', 30)->nullable());
            $addColumn('financial', 'bonus_topup_id', fn (Blueprint $t) => $t->unsignedBigInteger('bonus_topup_id')->nullable());

            if (! $hasIndex('financial', ['store_order_id', 'for', 'entry_kind'], true)) {
                Schema::table('financial', fn (Blueprint $t) => $t->unique(['store_order_id', 'for', 'entry_kind'], 'financial_order_entry_unique'));
            }
            if (! $hasIndex('financial', ['bonus_topup_id'], true)) {
                Schema::table('financial', fn (Blueprint $t) => $t->unique('bonus_topup_id'));
            }
        }

        $addColumn('agent_bank_accounts', 'account_number', fn (Blueprint $t) => $t->string('account_number', 50)->nullable());
    }

    public function down(): void
    {
        // Additive payment/promotion schema; not reversed on production data.
    }
};
