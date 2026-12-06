<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('renewal_operations')) {
            return;
        }

        Schema::create('renewal_operations', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('account_id')->index();
            $table->unsignedBigInteger('actor_id')->nullable()->index();
            $table->string('actor_role', 30)->nullable();
            $table->string('type', 20)->default('renewal')->index();       // renewal | migration
            $table->string('status', 20)->default('processing')->index();  // processing | completed | failed | rolled_back
            $table->string('request_token', 80)->nullable()->unique();
            $table->unsignedInteger('from_group_id')->nullable();
            $table->unsignedInteger('to_group_id')->nullable();
            $table->string('from_service_group', 30)->nullable();
            $table->string('to_service_group', 30)->nullable();
            $table->timestamp('from_expire_date')->nullable();
            $table->timestamp('to_expire_date')->nullable();
            $table->decimal('price', 15, 2)->default(0);
            $table->json('payload')->nullable();
            $table->text('failure_reason')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('renewal_operations');
    }
};
