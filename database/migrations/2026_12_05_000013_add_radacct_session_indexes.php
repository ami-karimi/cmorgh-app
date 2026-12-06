<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $this->addIndex('radacct', ['username', 'acctstoptime', 'acctstarttime'], 'radacct_username_stop_start_index');
        $this->addIndex('radpostauth', ['username', 'id'], 'radpostauth_username_id_index');
    }

    public function down(): void
    {
        // Additive indexes only.
    }

    private function addIndex(string $table, array $columns, string $name): void
    {
        if (! Schema::hasTable($table)) {
            return;
        }

        $indexes = Schema::getIndexes($table);

        foreach ($indexes as $index) {
            if (array_values($index['columns']) === array_values($columns)) {
                return; // the required index already exists
            }
        }

        // Some installations already have an index with this name on other
        // columns; MySQL/MariaDB rejects a duplicate index name.
        foreach ($indexes as $index) {
            if (($index['name'] ?? '') === $name) {
                $name .= '_alt';
                break;
            }
        }

        try {
            Schema::table($table, fn (Blueprint $blueprint) => $blueprint->index($columns, $name));
        } catch (\Throwable $e) {
            Log::warning("Schema maintenance: could not add index {$name} on {$table}: " . $e->getMessage());
        }
    }
};
