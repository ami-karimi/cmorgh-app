<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // This file sorts before create_users_table; on a fresh install the
        // baseline migration creates these tables later. Guard everything.
        if (! Schema::hasTable('users')) {
            return;
        }

        foreach ([
            'custom_domain' => fn (Blueprint $t) => $t->string('custom_domain')->nullable()->unique(),
            'brand_name' => fn (Blueprint $t) => $t->string('brand_name')->nullable(),
            'brand_logo' => fn (Blueprint $t) => $t->string('brand_logo')->nullable(),
            'domain_status' => fn (Blueprint $t) => $t->enum('domain_status', ['none', 'pending', 'approved', 'rejected'])->default('none'),
        ] as $column => $callback) {
            if (! Schema::hasColumn('users', $column)) {
                Schema::table('users', $callback);
            }
        }

        if (! Schema::hasTable('agent_bank_accounts')) {
            Schema::create('agent_bank_accounts', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->enum('type', ['crypto', 'card'])->default('card');
                $table->string('bank_name');
                $table->string('account_name');
                $table->string('card_number', 2000);
                $table->string('sheba_number', 50)->nullable();
                $table->integer('is_show')->default(1);
                $table->string('account_number', 50)->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('agent_stores')) {
            Schema::create('agent_stores', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->boolean('is_active')->default(false);
                $table->string('title')->nullable();
                $table->string('support_id')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('agent_stores');
        Schema::dropIfExists('agent_bank_accounts');
    }
};
