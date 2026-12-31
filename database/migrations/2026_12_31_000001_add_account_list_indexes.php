<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const INDEXES = [
        'accounts' => ['account_list_scope_idx' => ['deleted_at', 'archived_at', 'id']],
        'user_accounts' => ['account_list_customer_idx' => ['account_id', 'user_id']],
        'reconciliation_issues' => ['account_list_issue_idx' => ['account_id', 'status']],
    ];

    public function up(): void
    {
        foreach (self::INDEXES as $table => $definitions) {
            if (! Schema::hasTable($table)) {
                continue;
            }
            foreach ($definitions as $name => $columns) {
                if (! Schema::hasColumns($table, $columns)) {
                    continue;
                }
                foreach (Schema::getIndexes($table) as $index) {
                    if ($index['name'] === $name || array_slice($index['columns'], 0, count($columns)) === $columns) {
                        continue 2;
                    }
                }
                Schema::table($table, fn (Blueprint $blueprint) => $blueprint->index($columns, $name));
            }
        }
    }

    public function down(): void
    {
        foreach (self::INDEXES as $table => $definitions) {
            if (! Schema::hasTable($table)) {
                continue;
            }
            foreach ($definitions as $name => $columns) {
                if (Schema::hasIndex($table, $name)) {
                    Schema::table($table, fn (Blueprint $blueprint) => $blueprint->dropIndex($name));
                }
            }
        }
    }
};
