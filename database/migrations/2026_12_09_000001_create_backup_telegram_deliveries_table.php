<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('backup_telegram_deliveries')) {
            Schema::create('backup_telegram_deliveries', function (Blueprint $table) {
                $table->id();

                $table->foreignId('backup_id')
                    ->constrained('backups')
                    ->cascadeOnDelete();

                // One row per destination chat; the pair is the idempotency key.
                $table->string('chat_id', 64);
                $table->string('recipient_name')->nullable();

                // pending | sending | sent | failed | too_large | skipped
                $table->string('status', 16)->default('pending');

                $table->unsignedInteger('attempts')->default(0);
                $table->string('file_name');
                $table->unsignedBigInteger('file_size')->default(0);

                // Local copy kept until every delivery for the backup finishes.
                $table->string('staged_path')->nullable();

                $table->string('parse_mode', 16)->default('HTML');
                $table->text('message')->nullable();
                $table->text('error')->nullable();
                $table->unsignedBigInteger('telegram_message_id')->nullable();

                $table->timestamp('last_attempt_at')->nullable();
                $table->timestamp('sent_at')->nullable();

                $table->timestamps();

                $table->unique(['backup_id', 'chat_id'], 'backup_telegram_delivery_unique');
                $table->index(['status', 'created_at'], 'backup_telegram_delivery_status_index');
            });
        }

        if (! Schema::hasTable('backup_settings')) {
            return;
        }

        $columns = [
            'telegram_backup_types' => fn (Blueprint $table) => $table->json('telegram_backup_types')->nullable()->after('notify_on_success'),
            'telegram_backup_max_size_mb' => fn (Blueprint $table) => $table->unsignedInteger('telegram_backup_max_size_mb')->default(45)->after('telegram_backup_types'),
            'telegram_backup_notify_status' => fn (Blueprint $table) => $table->boolean('telegram_backup_notify_status')->default(true)->after('telegram_backup_max_size_mb'),
        ];

        foreach ($columns as $column => $callback) {
            if (! Schema::hasColumn('backup_settings', $column)) {
                Schema::table('backup_settings', $callback);
            }
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('backup_settings')) {
            foreach (['telegram_backup_types', 'telegram_backup_max_size_mb', 'telegram_backup_notify_status'] as $column) {
                if (Schema::hasColumn('backup_settings', $column)) {
                    Schema::table('backup_settings', fn (Blueprint $table) => $table->dropColumn($column));
                }
            }
        }

        Schema::dropIfExists('backup_telegram_deliveries');
    }
};
