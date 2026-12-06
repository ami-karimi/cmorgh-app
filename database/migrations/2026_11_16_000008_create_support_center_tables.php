<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        if (! Schema::hasTable('support_categories')) {
            Schema::create('support_categories', function (Blueprint $table) {
                $table->id(); $table->string('name'); $table->string('slug')->unique(); $table->string('audience')->default('all');
                $table->string('icon')->nullable(); $table->text('description')->nullable(); $table->boolean('is_active')->default(true); $table->unsignedInteger('sort_order')->default(0); $table->timestamps();
            });
        }

        if (! Schema::hasTable('support_faqs')) {
            Schema::create('support_faqs', function (Blueprint $table) {
                $table->id(); $table->foreignId('category_id')->nullable()->constrained('support_categories')->nullOnDelete();
                $table->string('question'); $table->longText('answer'); $table->string('platform')->nullable(); $table->string('protocol')->nullable();
                $table->json('keywords')->nullable(); $table->string('action_url')->nullable(); $table->boolean('is_published')->default(true); $table->unsignedInteger('sort_order')->default(0); $table->unsignedInteger('views')->default(0); $table->timestamps();
                $table->index(['is_published','category_id']);
            });
        }

        if (! Schema::hasTable('support_tickets')) {
            Schema::create('support_tickets', function (Blueprint $table) {
                $table->id();
                $table->string('number', 32)->unique();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->foreignId('category_id')->nullable()->constrained('support_categories')->nullOnDelete();
                $table->foreignId('account_id')->nullable()->constrained('accounts')->nullOnDelete();
                $table->unsignedInteger('order_id')->nullable();
                $table->string('subject');
                $table->text('initial_message');
                $table->string('status')->default('new');
                $table->string('priority')->default('normal');
                $table->timestamp('last_reply_at')->nullable();
                $table->timestamp('closed_at')->nullable();
                $table->timestamps();
                $table->index(['user_id', 'status']);
                $table->index(['status', 'priority']);
            });
        }

        if (! Schema::hasTable('support_messages')) {
            Schema::create('support_messages', function (Blueprint $table) {
                $table->id(); $table->foreignId('ticket_id')->constrained('support_tickets')->cascadeOnDelete();
                $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->text('message');
                $table->boolean('is_internal')->default(false); $table->timestamps();
                $table->index(['ticket_id','created_at']);
            });
        }

        if (! Schema::hasTable('support_attachments')) {
            Schema::create('support_attachments', function (Blueprint $table) {
                $table->id(); $table->foreignId('ticket_id')->constrained('support_tickets')->cascadeOnDelete(); $table->foreignId('message_id')->nullable()->constrained('support_messages')->cascadeOnDelete();
                $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete(); $table->string('path'); $table->string('name'); $table->string('mime')->nullable(); $table->unsignedBigInteger('size')->default(0); $table->timestamps();
            });
        }
    }

    public function down(): void {
        foreach (['support_attachments','support_messages','support_tickets','support_faqs','support_categories'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
