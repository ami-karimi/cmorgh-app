<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('system_health_checks')) {
            Schema::create('system_health_checks', function (Blueprint $table) {
                $table->id();
                $table->string('service')->index();
                $table->string('status')->default('pending');
                $table->json('summary')->nullable();
                $table->timestamp('started_at')->nullable();
                $table->timestamp('completed_at')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('system_health_issues')) {
            Schema::create('system_health_issues', function (Blueprint $table) {
                $table->id();
                $table->foreignId('check_id')->nullable()->constrained('system_health_checks')->nullOnDelete();
                $table->string('service');
                $table->string('server_id')->nullable();
                $table->unsignedBigInteger('user_id')->nullable();
                $table->string('username');
                $table->string('issue_type');
                $table->string('severity')->default('warning');
                $table->text('details')->nullable();
                $table->string('status')->default('open');
                $table->timestamp('detected_at')->nullable();
                $table->timestamp('resolved_at')->nullable();
                $table->unsignedBigInteger('resolved_by')->nullable();
                $table->timestamps();

                $table->foreign('user_id')->references('id')->on('users')->nullOnDelete();
                $table->foreign('resolved_by')->references('id')->on('users')->nullOnDelete();
            });
        }

        if (! Schema::hasTable('system_maintenance_logs')) {
            Schema::create('system_maintenance_logs', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('admin_id');
                $table->string('action');
                $table->string('service')->nullable();
                $table->string('target')->nullable();
                $table->string('status');
                $table->text('message')->nullable();
                $table->text('error')->nullable();
                $table->timestamp('started_at')->nullable();
                $table->timestamp('finished_at')->nullable();
                $table->timestamps();

                $table->foreign('admin_id')->references('id')->on('users');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('system_maintenance_logs');
        Schema::dropIfExists('system_health_issues');
        Schema::dropIfExists('system_health_checks');
    }
};
