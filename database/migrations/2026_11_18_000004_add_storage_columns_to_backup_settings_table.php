<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('backup_settings')) {
            return;
        }

        $columns = [
            'storage_driver' => fn (Blueprint $table) => $table->string('storage_driver')->default('sftp')->after('notify_on_success'),
            'storage_host' => fn (Blueprint $table) => $table->string('storage_host')->nullable()->after('storage_driver'),
            'storage_port' => fn (Blueprint $table) => $table->unsignedInteger('storage_port')->nullable()->after('storage_host'),
            'storage_username' => fn (Blueprint $table) => $table->string('storage_username')->nullable()->after('storage_port'),
            'storage_password' => fn (Blueprint $table) => $table->text('storage_password')->nullable()->after('storage_username'),
            'storage_private_key' => fn (Blueprint $table) => $table->text('storage_private_key')->nullable()->after('storage_password'),
            'storage_root' => fn (Blueprint $table) => $table->string('storage_root')->nullable()->after('storage_private_key'),
            'storage_folder_root' => fn (Blueprint $table) => $table->string('storage_folder_root')->nullable()->after('storage_root'),
            'storage_timeout' => fn (Blueprint $table) => $table->unsignedInteger('storage_timeout')->default(120)->after('storage_folder_root'),
        ];

        foreach ($columns as $column => $callback) {
            if (! Schema::hasColumn('backup_settings', $column)) {
                Schema::table('backup_settings', $callback);
            }
        }
    }

    public function down(): void
    {
        // Additive columns; not dropped automatically.
    }
};
