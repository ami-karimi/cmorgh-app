<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('announcements')) {
            Schema::create('announcements', function (Blueprint $table) {
                $table->id();
                $table->string('title');
                $table->text('content');
                $table->enum('target', ['all', 'agents', 'customers'])->default('all');
                $table->boolean('is_active')->default(1);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('service_statuses')) {
            Schema::create('service_statuses', function (Blueprint $table) {
                $table->id();
                $table->string('service_name');
                $table->enum('status', ['operational', 'degraded', 'outage'])->default('operational');
                $table->string('last_change_log')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('announcements');
        Schema::dropIfExists('service_statuses');
    }
};
