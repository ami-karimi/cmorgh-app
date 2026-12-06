<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('users')) {
            Schema::create('users', function (Blueprint $table) {
                $table->id();
                $table->string('phone', 16)->nullable()->index();
                $table->unsignedInteger('creator')->default(0)->index();
                $table->enum('role', ['manager', 'admin', 'agent', 'sub_agent', 'customer'])->default('customer');
                $table->string('name');
                $table->string('email')->nullable()->unique();
                $table->string('telegram_id')->nullable()->unique();
                $table->timestamp('email_verified_at')->nullable();
                $table->string('password');
                $table->integer('is_active')->default(1);
                $table->decimal('discount_percent', 5, 2)->default(0);
                $table->decimal('sub_agent_markup', 5, 2)->default(0);
                $table->rememberToken();
                $table->string('custom_domain')->nullable()->unique();
                $table->string('brand_name')->nullable();
                $table->string('brand_logo')->nullable();
                $table->enum('domain_status', ['none', 'pending', 'approved', 'rejected'])->default('none');
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('password_reset_tokens')) {
            Schema::create('password_reset_tokens', function (Blueprint $table) {
                $table->string('email')->primary();
                $table->string('token');
                $table->timestamp('created_at')->nullable();
            });
        }

        if (! Schema::hasTable('sessions')) {
            Schema::create('sessions', function (Blueprint $table) {
                $table->string('id')->primary();
                $table->foreignId('user_id')->nullable()->index();
                $table->string('ip_address', 45)->nullable();
                $table->text('user_agent')->nullable();
                $table->longText('payload');
                $table->integer('last_activity')->index();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('sessions');
        Schema::dropIfExists('password_reset_tokens');
        Schema::dropIfExists('users');
    }
};
