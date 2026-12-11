<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('announcement_categories')) {
            Schema::create('announcement_categories', function (Blueprint $table) {
                $table->id();
                $table->string('name', 120);
                $table->string('slug', 120)->unique();
                $table->string('color', 20)->default('#3b82f6');
                $table->string('bg_color', 20)->default('#3b82f614');
                $table->string('icon', 40)->default('bell');
                $table->string('description', 255)->nullable();
                $table->integer('sort_order')->default(0);
                $table->boolean('is_active')->default(true);
                $table->timestamps();
            });
        }

        $defaults = [
            ['name' => 'اطلاعیه عمومی', 'slug' => 'general', 'color' => '#3b82f6', 'bg_color' => '#3b82f614', 'icon' => 'bell', 'sort_order' => 10],
            ['name' => 'تبلیغات', 'slug' => 'ads', 'color' => '#8b5cf6', 'bg_color' => '#8b5cf614', 'icon' => 'sparkles', 'sort_order' => 20],
            ['name' => 'تخفیف و جشنواره', 'slug' => 'discount', 'color' => '#f59e0b', 'bg_color' => '#f59e0b14', 'icon' => 'gift', 'sort_order' => 30],
            ['name' => 'معرفی سرویس جدید', 'slug' => 'new_service', 'color' => '#10b981', 'bg_color' => '#10b98114', 'icon' => 'zap', 'sort_order' => 40],
            ['name' => 'اطلاعیه فنی', 'slug' => 'technical', 'color' => '#06b6d4', 'bg_color' => '#06b6d414', 'icon' => 'settings', 'sort_order' => 50],
            ['name' => 'اطلاعیه مهم', 'slug' => 'important', 'color' => '#ef4444', 'bg_color' => '#ef444414', 'icon' => 'alert', 'sort_order' => 60],
            ['name' => 'اطلاعیه تعمیرات', 'slug' => 'maintenance', 'color' => '#64748b', 'bg_color' => '#64748b14', 'icon' => 'settings', 'sort_order' => 70],
            ['name' => 'تمدید و پرداخت', 'slug' => 'payment', 'color' => '#22c55e', 'bg_color' => '#22c55e14', 'icon' => 'card', 'sort_order' => 80],
        ];

        foreach ($defaults as $category) {
            DB::table('announcement_categories')->updateOrInsert(
                ['slug' => $category['slug']],
                $category + ['is_active' => true, 'created_at' => now(), 'updated_at' => now()]
            );
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('announcement_categories');
    }
};
