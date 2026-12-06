<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable("wireguard_key_history")) {
            return;
        }

        Schema::create("wireguard_key_history", function (Blueprint $table) {
            $table->bigIncrements("id");
            $table->unsignedBigInteger("account_id")->index();
            $table->unsignedBigInteger("wireguard_user_id")->index();
            $table->unsignedBigInteger("server_id")->nullable()->index();
            $table->string("public_key", 120)->index();
            $table->string("profile_name", 120)->nullable();
            $table->string("user_ip", 45)->nullable();
            $table->string("replaced_by_public_key", 120)->nullable();
            $table->unsignedBigInteger("replaced_by_server_id")->nullable();
            $table->timestamp("replaced_at")->nullable()->index();
            $table->string("source", 40)->default("server_migration");
            $table->json("metadata")->nullable();
            $table->timestamps();
            $table->index(["account_id", "replaced_at"], "wg_key_history_account_replaced");
        });
    }

    public function down(): void
    {
        // Historical key evidence is intentionally kept.
    }
};

