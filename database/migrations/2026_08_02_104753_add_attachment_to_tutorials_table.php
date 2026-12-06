<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('tutorials') && ! Schema::hasColumn('tutorials', 'attachment')) {
            Schema::table('tutorials', fn (Blueprint $table) => $table->string('attachment')->nullable()->after('content'));
        }
    }

    public function down(): void
    {
        // Additive only.
    }
};
