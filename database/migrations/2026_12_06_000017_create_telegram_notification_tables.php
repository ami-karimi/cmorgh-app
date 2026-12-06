<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('telegram_bot_settings')) {
            Schema::create('telegram_bot_settings', function (Blueprint $table) {
                $table->id();
                // Stored encrypted by the model; never exposed to the browser.
                $table->text('bot_token')->nullable();
                $table->string('bot_username', 120)->nullable();
                $table->string('bot_name', 190)->nullable();
                $table->boolean('enabled')->default(true);
                $table->timestamp('last_tested_at')->nullable();
                $table->boolean('last_test_ok')->nullable();
                $table->text('last_test_error')->nullable();
                $table->timestamp('last_success_at')->nullable();
                $table->text('last_error')->nullable();
                $table->timestamp('last_error_at')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('telegram_recipients')) {
            Schema::create('telegram_recipients', function (Blueprint $table) {
                $table->id();
                $table->string('name', 120);
                $table->string('chat_id', 64)->unique();
                $table->boolean('is_active')->default(true);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('telegram_notification_settings')) {
            Schema::create('telegram_notification_settings', function (Blueprint $table) {
                $table->id();
                $table->string('event', 64)->unique();
                $table->boolean('enabled')->default(true);
                $table->string('parse_mode', 16)->default('HTML');
                $table->text('template')->nullable();
                // Null means every active recipient. A JSON array limits an
                // event to explicitly selected recipients.
                $table->json('recipient_ids')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('telegram_notification_logs')) {
            Schema::create('telegram_notification_logs', function (Blueprint $table) {
                $table->id();
                $table->string('event', 64);
                $table->string('dedupe_key', 191);
                $table->string('chat_id', 64);
                $table->foreignId('recipient_id')->nullable()->constrained('telegram_recipients')->nullOnDelete();
                $table->string('status', 16)->default('pending');
                $table->unsignedInteger('attempts')->default(0);
                $table->string('parse_mode', 16)->default('HTML');
                $table->text('message');
                $table->text('error')->nullable();
                $table->timestamp('sent_at')->nullable();
                $table->timestamps();

                $table->unique(['event', 'dedupe_key', 'chat_id'], 'telegram_notification_dedupe_unique');
                $table->index(['status', 'created_at'], 'telegram_notification_status_index');
                $table->index('event', 'telegram_notification_event_index');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('telegram_notification_logs');
        Schema::dropIfExists('telegram_notification_settings');
        Schema::dropIfExists('telegram_recipients');
        Schema::dropIfExists('telegram_bot_settings');
    }
};
