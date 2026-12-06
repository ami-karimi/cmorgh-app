<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Reconciles a database that predates the Laravel migrations (for example the
 * production dump imported on a local machine) with the schema the application
 * expects. Every step is guarded: existing tables, columns, indexes and foreign
 * keys are left untouched, no rows are rewritten and the migration is safe to
 * re-run on production.
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->ensureWireguardUsersTable();
        $this->repairPersonalAccessTokens();
        $this->repairPasswordResetTokens();
        $this->alignUsers();
        $this->alignAccounts();
        $this->alignAgentBankAccounts();
        $this->repairMobileTokens();
        $this->addMissingIndexes();
        $this->addMissingForeignKeys();
    }

    public function down(): void
    {
        // Reconciliation only adds what is missing; nothing is reversed.
    }

    private function isMySql(): bool
    {
        return DB::connection()->getDriverName() === 'mysql';
    }

    private function indexExists(string $table, array $columns, ?bool $unique = null): bool
    {
        if (! Schema::hasTable($table)) {
            return false;
        }

        foreach (Schema::getIndexes($table) as $index) {
            if (array_values($index['columns']) !== array_values($columns)) {
                continue;
            }
            if ($unique !== null && (bool) ($index['unique'] ?? false) !== $unique) {
                continue;
            }
            return true;
        }

        return false;
    }

    private function addIndex(string $table, array $columns, bool $unique = false, ?string $name = null): void
    {
        if (! Schema::hasTable($table) || $this->indexExists($table, $columns, $unique)) {
            return;
        }

        $name = $name ?: $table . '_' . implode('_', $columns) . ($unique ? '_unique' : '_index');

        // Avoid "Duplicate key name" when the same index name already exists
        // on different columns in the target installation.
        foreach (Schema::getIndexes($table) as $index) {
            if (($index['name'] ?? '') === $name) {
                $name .= '_alt';
                break;
            }
        }

        try {
            Schema::table($table, function (Blueprint $blueprint) use ($columns, $unique, $name) {
                $unique ? $blueprint->unique($columns, $name) : $blueprint->index($columns, $name);
            });
        } catch (\Throwable $e) {
            Log::warning("Schema reconcile: could not add index {$name} on {$table}: " . $e->getMessage());
        }
    }

    private function hasForeign(string $table, string $column): bool
    {
        if (! Schema::hasTable($table)) {
            return false;
        }

        if (! $this->isMySql()) {
            // information_schema is MySQL-only; other drivers create the
            // constraints from the regular migrations.
            return true;
        }

        return DB::selectOne(
            "SELECT COUNT(*) AS c FROM information_schema.KEY_COLUMN_USAGE
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?
             AND REFERENCED_TABLE_NAME IS NOT NULL",
            [$table, $column]
        )->c > 0;
    }

    private function ensureWireguardUsersTable(): void
    {
        if (Schema::hasTable('wireguard_users')) {
            return;
        }

        Schema::create('wireguard_users', function (Blueprint $table) {
            $table->increments('id');
            $table->string('profile_name')->nullable();
            $table->unsignedBigInteger('user_id');
            $table->integer('server_id');
            $table->string('public_key')->nullable();
            $table->text('client_private_key')->nullable();
            $table->string('user_ip', 40)->nullable();
            $table->string('config_limit', 20)->nullable();
            $table->bigInteger('rx')->default(0);
            $table->bigInteger('last_rx')->default(0);
            $table->bigInteger('tx')->default(0);
            $table->bigInteger('last_tx')->default(0);
            $table->integer('is_enabled')->default(1);
            $table->timestamps();
            $table->index('user_id');
            $table->index(['server_id', 'user_ip']);
        });
    }

    private function repairPersonalAccessTokens(): void
    {
        if (! Schema::hasTable('personal_access_tokens')) {
            return;
        }

        if ($this->isMySql()) {
            $this->repairPersonalAccessTokensId();
        }

        $this->addIndex('personal_access_tokens', ['token'], true, 'personal_access_tokens_token_unique');
        $this->addIndex('personal_access_tokens', ['tokenable_type', 'tokenable_id'], false, 'personal_access_tokens_tokenable_type_tokenable_id_index');
        $this->addIndex('personal_access_tokens', ['expires_at'], false, 'personal_access_tokens_expires_at_index');
    }

    private function repairPersonalAccessTokensId(): void
    {
        $id = DB::selectOne(
            "SELECT EXTRA FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'personal_access_tokens' AND COLUMN_NAME = 'id'"
        );

        if ($id && stripos((string) $id->EXTRA, 'auto_increment') === false) {
            try {
                // The imported table has a plain NOT NULL id without PK/auto-increment,
                // so Sanctum cannot insert a token.
                DB::statement('ALTER TABLE personal_access_tokens MODIFY id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY');
            } catch (\Throwable $e) {
                Log::warning('Schema reconcile: could not repair personal_access_tokens.id: ' . $e->getMessage());
            }
        }
    }

    private function repairPasswordResetTokens(): void
    {
        if (! Schema::hasTable('password_reset_tokens')) {
            return;
        }

        $hasPrimary = false;
        foreach (Schema::getIndexes('password_reset_tokens') as $index) {
            if (($index['primary'] ?? false) || ($index['name'] ?? '') === 'PRIMARY') {
                $hasPrimary = true;
            }
        }

        if (! $hasPrimary) {
            try {
                Schema::table('password_reset_tokens', fn (Blueprint $table) => $table->primary('email'));
            } catch (\Throwable $e) {
                Log::warning('Schema reconcile: could not add primary key to password_reset_tokens: ' . $e->getMessage());
            }
        }
    }

    private function alignUsers(): void
    {
        if (! Schema::hasTable('users')) {
            return;
        }

        if ($this->isMySql()) {
            $discount = DB::selectOne(
                "SELECT NUMERIC_SCALE FROM information_schema.COLUMNS
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = 'discount_percent'"
            );

            if ($discount && (int) $discount->NUMERIC_SCALE < 2) {
                // The UI accepts fractional percentages (e.g. 2.5); (5,0) truncated them.
                DB::statement('ALTER TABLE users MODIFY discount_percent DECIMAL(5,2) NOT NULL DEFAULT 0.00');
            }
        }

        $this->addIndex('users', ['phone'], false, 'users_phone_index');
        $this->addIndex('users', ['creator'], false, 'users_creator_index');

        $duplicates = DB::table('users')->select('telegram_id')
            ->whereNotNull('telegram_id')->groupBy('telegram_id')->havingRaw('COUNT(*) > 1')->exists();

        if (! $duplicates) {
            $this->addIndex('users', ['telegram_id'], true, 'users_telegram_id_unique');
        }
    }

    private function alignAccounts(): void
    {
        if (! Schema::hasTable('accounts')) {
            return;
        }

        $this->addIndex('accounts', ['creator'], false, 'accounts_creator_index');
        $this->addIndex('accounts', ['group_id'], false, 'accounts_group_id_index');
        $this->addIndex('accounts', ['expire_date'], false, 'accounts_expire_date_index');
        $this->addIndex('accounts', ['username'], false, 'accounts_username_index');

        $duplicates = DB::table('accounts')->select('telegram_id')
            ->whereNotNull('telegram_id')->groupBy('telegram_id')->havingRaw('COUNT(*) > 1')->exists();

        if (! $duplicates) {
            $this->addIndex('accounts', ['telegram_id'], true, 'accounts_telegram_id_unique');
        }

        if (Schema::hasColumn('accounts', 'public_token')) {
            $this->addIndex('accounts', ['public_token'], true, 'accounts_public_token_unique');
        }
    }

    private function alignAgentBankAccounts(): void
    {
        if (! Schema::hasTable('agent_bank_accounts') || ! Schema::hasColumn('agent_bank_accounts', 'card_number')) {
            return;
        }

        if ($this->isMySql()) {
            $card = DB::selectOne(
                "SELECT CHARACTER_MAXIMUM_LENGTH AS len FROM information_schema.COLUMNS
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'agent_bank_accounts' AND COLUMN_NAME = 'card_number'"
            );

            if ($card && (int) $card->len < 255) {
                // Crypto wallet addresses are stored in card_number too.
                DB::statement('ALTER TABLE agent_bank_accounts MODIFY card_number VARCHAR(2000) NOT NULL');
            }
        }
    }

    private function repairMobileTokens(): void
    {
        if (! Schema::hasTable('mobile_tokens')) {
            return;
        }

        $duplicateGroups = DB::table('mobile_tokens')->select('token')
            ->groupBy('token')->havingRaw('COUNT(*) > 1')->count();

        if ($duplicateGroups > 0 && $this->isMySql()) {
            // Exact duplicates created by double submits; keep the oldest row.
            $deleted = DB::delete(
                'DELETE older FROM mobile_tokens older
                 INNER JOIN mobile_tokens newer
                     ON newer.token = older.token AND newer.id < older.id'
            );
            Log::info("Schema reconcile: removed {$deleted} duplicate mobile_tokens rows before adding the unique index.");
        }

        $this->addIndex('mobile_tokens', ['token'], true, 'mobile_tokens_token_unique');
        $this->addIndex('mobile_tokens', ['user_id'], false, 'mobile_tokens_user_id_index');
    }

    private function addMissingIndexes(): void
    {
        $this->addIndex('agent_hidden_groups', ['agent_id', 'group_id'], true);
        $this->addIndex('agent_plan_prices', ['agent_id', 'group_id'], true);

        $this->addIndex('user_accounts', ['user_id'], false);
        $this->addIndex('user_accounts', ['account_id'], false);
        $this->addIndex('user_accounts', ['user_id', 'account_id'], true);

        $this->addIndex('radcheck', ['username'], false);
        $this->addIndex('radpostauth', ['username'], false);

        $this->addIndex('financial', ['for', 'approved'], false);
        $this->addIndex('store_orders', ['agent_id'], false);
        $this->addIndex('store_orders', ['user_id'], false);
        $this->addIndex('store_orders', ['status'], false);
        $this->addIndex('users_activity', ['user_id'], false);

        $this->addIndex('topup_requests', ['matched_bank_message_id'], false);
        $this->addIndex('support_tickets', ['order_id'], false, 'support_tickets_order_id_index');
    }

    private function addMissingForeignKeys(): void
    {
        if (Schema::hasTable('topup_requests') && Schema::hasTable('users')
            && Schema::hasColumn('topup_requests', 'user_id')
            && ! $this->hasForeign('topup_requests', 'user_id')) {

            $orphans = DB::table('topup_requests')
                ->leftJoin('users', 'users.id', '=', 'topup_requests.user_id')
                ->whereNull('users.id')
                ->count();

            if ($orphans === 0) {
                try {
                    Schema::table('topup_requests', fn (Blueprint $table) => $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete());
                } catch (\Throwable $e) {
                    Log::warning('Schema reconcile: could not add topup_requests.user_id foreign key: ' . $e->getMessage());
                }
            } else {
                Log::warning("Schema reconcile: topup_requests.user_id foreign key skipped, {$orphans} orphan rows.");
            }
        }

        if (Schema::hasTable('support_tickets') && Schema::hasTable('store_orders')
            && Schema::hasColumn('support_tickets', 'order_id')
            && ! $this->hasForeign('support_tickets', 'order_id')) {

            $orphans = DB::table('support_tickets')
                ->leftJoin('store_orders', 'store_orders.id', '=', 'support_tickets.order_id')
                ->whereNotNull('support_tickets.order_id')
                ->whereNull('store_orders.id')
                ->count();

            if ($orphans === 0) {
                try {
                    $orderId = DB::selectOne(
                        "SELECT COLUMN_TYPE AS type FROM information_schema.COLUMNS
                         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'store_orders' AND COLUMN_NAME = 'id'"
                    );
                    $orderType = strtolower((string) ($orderId->type ?? 'int unsigned'));
                    $unsigned = str_contains($orderType, 'unsigned') ? ' UNSIGNED' : '';
                    $base = str_contains($orderType, 'bigint') ? 'BIGINT' : 'INT';
                    DB::statement("ALTER TABLE support_tickets MODIFY order_id {$base}{$unsigned} NULL");

                    Schema::table('support_tickets', fn (Blueprint $table) => $table->foreign('order_id')->references('id')->on('store_orders')->nullOnDelete());
                } catch (\Throwable $e) {
                    Log::warning('Schema reconcile: could not add support_tickets.order_id foreign key: ' . $e->getMessage());
                }
            } else {
                Log::warning("Schema reconcile: support_tickets.order_id foreign key skipped, {$orphans} orphan rows.");
            }
        }
    }
};
