<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $hasIndex = function (string $table, array $columns): bool {
            if (! Schema::hasTable($table)) return false;
            foreach (Schema::getIndexes($table) as $index) {
                if (array_values($index['columns']) === array_values($columns)) return true;
            }
            return false;
        };

        if (Schema::hasTable('radacct') && ! $hasIndex('radacct', ['username', 'acctstoptime', 'acctstarttime'])) {
            Schema::table('radacct', fn (Blueprint $t) => $t->index(['username', 'acctstoptime', 'acctstarttime'], 'radacct_username_stop_start_index'));
        }

        if (Schema::hasTable('radpostauth') && ! $hasIndex('radpostauth', ['username', 'id'])) {
            Schema::table('radpostauth', fn (Blueprint $t) => $t->index(['username', 'id'], 'radpostauth_username_id_index'));
        }
    }

    public function down(): void
    {
        // Additive indexes only.
    }
};
