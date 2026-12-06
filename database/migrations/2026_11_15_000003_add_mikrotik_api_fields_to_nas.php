<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('nas')) {
            return;
        }

        Schema::table('nas', function (Blueprint $table) {
            if (!Schema::hasColumn('nas', 'mikrotik_domain')) {
                $table->string('mikrotik_domain')->nullable();
            }
            if (!Schema::hasColumn('nas', 'mikrotik_port')) {
                $table->unsignedInteger('mikrotik_port')->default(443);
            }
            if (!Schema::hasColumn('nas', 'mikrotik_username')) {
                $table->string('mikrotik_username')->nullable();
            }
            if (!Schema::hasColumn('nas', 'mikrotik_password')) {
                $table->text('mikrotik_password')->nullable();
            }
        });
    }

    public function down(): void
    {
        // اطلاعات اتصال ممکن است از قبل در نصب‌های legacy وجود داشته باشد؛ حذف خودکار امن نیست.
    }
};
