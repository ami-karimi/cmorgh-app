<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (! DB::table('settings')->where('key', 'ACCOUNT_STOCK_REMAINING')->exists()) {
            DB::table('settings')->insert([
                'key' => 'ACCOUNT_STOCK_REMAINING', 'value' => '',
                'group' => 'general', 'type' => 'public',
            ]);
        }
    }

    public function down(): void
    {
        // Preserve the configured inventory when rolling back application code.
    }
};
