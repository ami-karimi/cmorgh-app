<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('announcements') || ! Schema::hasColumn('announcements', 'status')) {
            return;
        }

        $categoryId = Schema::hasTable('announcement_categories')
            ? DB::table('announcement_categories')->where('slug', 'general')->value('id')
            : null;

        $theme = [
            'bar_bg' => '#1d4ed8', 'bar_text' => '#eff6ff', 'bar_button_bg' => '#ffffff',
            'bar_button_text' => '#1d4ed8', 'bar_icon' => 'bell', 'bar_size' => 'md',
            'bar_dismissible' => true, 'bar_show_image' => false,
            'popup_bg' => '#111c2e', 'popup_text' => '#e2e8f0', 'popup_accent' => '#3b82f6',
            'popup_width' => 680, 'popup_layout' => 'image_top', 'popup_radius' => 22,
            'popup_overlay' => true, 'popup_animation' => 'fade-up',
        ];

        $popup = ['display_mode' => 'repeat', 'cooldown_hours' => 24, 'delay_seconds' => 3, 'max_views' => 0, 'close_on_cta' => true];

        DB::table('announcements')->orderBy('id')->chunkById(100, function ($rows) use ($categoryId, $theme, $popup) {
            foreach ($rows as $row) {
                $target = $row->target ?? 'all';
                $roles = $target === 'agents' ? ['agent', 'sub_agent'] : ($target === 'customers' ? ['customer'] : ['all']);
                $plain = trim(preg_replace('/\s+/u', ' ', strip_tags((string) ($row->content ?? '')))) ?: '';

                DB::table('announcements')->where('id', $row->id)->update([
                    'category_id' => $row->category_id ?: $categoryId,
                    'short_description' => $row->short_description ?: mb_substr($plain, 0, 180),
                    'status' => $row->status ?: ((int) ($row->is_active ?? 0) === 1 ? 'published' : 'draft'),
                    'published_at' => $row->published_at ?: $row->created_at,
                    'channels' => $row->channels ?: json_encode(['center', 'card'], JSON_UNESCAPED_UNICODE),
                    'audience_roles' => $row->audience_roles ?: json_encode($roles, JSON_UNESCAPED_UNICODE),
                    'placement_pages' => $row->placement_pages ?: json_encode(['all_panel'], JSON_UNESCAPED_UNICODE),
                    'targeting' => $row->targeting ?: json_encode([], JSON_UNESCAPED_UNICODE),
                    'theme' => $row->theme ?: json_encode($theme, JSON_UNESCAPED_UNICODE),
                    'popup_settings' => $row->popup_settings ?: json_encode($popup, JSON_UNESCAPED_UNICODE),
                    'template' => $row->template ?: 'simple',
                    'content_format' => $row->content_format ?: 'html',
                    'allow_raw_html' => (bool) ($row->allow_raw_html ?? false),
                    'updated_at' => now(),
                ]);
            }
        });
    }

    public function down(): void
    {
        // Reference backfill is intentionally not reverted: it only adds
        // defaults to columns owned by the module migration.
    }
};
