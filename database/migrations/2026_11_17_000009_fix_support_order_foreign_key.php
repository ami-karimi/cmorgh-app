<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void
    {
        // information_schema is MySQL-only; other drivers get the column from
        // the support center migration.
        if (DB::connection()->getDriverName() !== 'mysql') {
            return;
        }

        if (!Schema::hasTable('support_tickets') || !Schema::hasTable('store_orders') || !Schema::hasColumn('support_tickets', 'order_id')) return;

        $orderColumn = DB::selectOne("SELECT COLUMN_TYPE AS type FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'store_orders' AND COLUMN_NAME = 'id'");
        $orderType = strtolower((string) ($orderColumn->type ?? 'int unsigned'));

        $existing = DB::select("SELECT CONSTRAINT_NAME FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'support_tickets' AND COLUMN_NAME = 'order_id' AND REFERENCED_TABLE_NAME IS NOT NULL");
        foreach ($existing as $foreign) {
            Schema::table('support_tickets', function (Blueprint $table) use ($foreign) { $table->dropForeign($foreign->CONSTRAINT_NAME); });
        }

        // Match the exact legacy type of store_orders.id (including signedness).
        $unsigned = str_contains($orderType, 'unsigned') ? ' UNSIGNED' : '';
        $base = str_contains($orderType, 'bigint') ? 'BIGINT' : 'INT';
        DB::statement('ALTER TABLE `support_tickets` MODIFY `order_id` ' . $base . $unsigned . ' NULL');

        Schema::table('support_tickets', function (Blueprint $table) {
            $table->foreign('order_id', 'support_tickets_order_id_foreign')->references('id')->on('store_orders')->nullOnDelete();
        });
    }
    public function down(): void
    {
        if (Schema::hasTable('support_tickets')) {
            $existing = DB::select("SELECT CONSTRAINT_NAME FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'support_tickets' AND COLUMN_NAME = 'order_id' AND REFERENCED_TABLE_NAME IS NOT NULL");
            foreach ($existing as $foreign) {
                Schema::table('support_tickets', function (Blueprint $table) use ($foreign) { $table->dropForeign($foreign->CONSTRAINT_NAME); });
            }
        }
    }
};
