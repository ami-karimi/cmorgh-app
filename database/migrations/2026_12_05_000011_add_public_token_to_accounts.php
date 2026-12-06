<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('accounts')) {
            return;
        }

        if (! Schema::hasColumn('accounts', 'public_token')) {
            Schema::table('accounts', fn (Blueprint $table) => $table->string('public_token', 64)->nullable()->unique());
        }

        // Backfill only empty values; stable random tokens for shared /sub links.
        DB::table('accounts')
            ->whereNull('public_token')
            ->orderBy('id')
            ->chunkById(500, function ($rows) {
                foreach ($rows as $row) {
                    DB::table('accounts')
                        ->where('id', $row->id)
                        ->whereNull('public_token')
                        ->update(['public_token' => bin2hex(random_bytes(20))]);
                }
            });
    }

    public function down(): void
    {
        // Additive only.
    }
};
