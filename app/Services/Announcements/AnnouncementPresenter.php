<?php

namespace App\Services\Announcements;

use App\Models\Announcement;
use App\Support\PersianNumber;
use App\Support\SafeLink;
use Illuminate\Support\Str;

/** Converts a model into view-safe payloads for every display surface. */
final class AnnouncementPresenter
{
    public function bar(Announcement $announcement): array
    {
        $theme = $this->theme($announcement);
        $category = $announcement->category;

        return [
            'id' => $announcement->id,
            'title' => $announcement->title,
            'message' => $announcement->short_description ?: $announcement->excerpt,
            'icon' => $this->icon($theme['bar_icon'] ?? null, $category?->icon_name ?? 'bell'),
            'link' => $this->link($announcement),
            'cta' => $this->cta($announcement),
            'dismissible' => (bool) ($theme['bar_dismissible'] ?? true),
            'show_image' => (bool) ($theme['bar_show_image'] ?? false),
            'image' => $announcement->banner_url ?: $announcement->image_url,
            'size' => in_array($theme['bar_size'] ?? 'md', ['sm', 'md', 'lg'], true) ? $theme['bar_size'] : 'md',
            'bg' => SafeLink::color($theme['bar_bg'] ?? null, '#1d4ed8'),
            'text' => SafeLink::color($theme['bar_text'] ?? null, '#eff6ff'),
            'button_bg' => SafeLink::color($theme['bar_button_bg'] ?? null, '#ffffff'),
            'button_text' => SafeLink::color($theme['bar_button_text'] ?? null, '#1d4ed8'),
            'category' => $this->category($announcement),
            'channels' => $announcement->channelList(),
        ];
    }

    public function popup(Announcement $announcement): array
    {
        $theme = $this->theme($announcement);
        $settings = array_merge((array) config('announcements.popup_defaults', []), (array) ($announcement->popup_settings ?? []));

        return [
            'id' => $announcement->id,
            'title' => $announcement->title,
            'message' => $announcement->excerpt,
            'content' => $announcement->safe_content,
            'image' => $announcement->banner_url ?: $announcement->image_url,
            'image_alt' => $announcement->banner_alt ?: $announcement->image_alt ?: $announcement->title,
            'image_link' => SafeLink::normalize($announcement->banner_link ?: $announcement->image_link),
            'link' => $this->link($announcement),
            'cta' => $this->cta($announcement),
            'layout' => in_array($theme['popup_layout'] ?? '', ['image_top', 'image_side', 'text_only'], true) ? $theme['popup_layout'] : 'image_top',
            'width' => max(320, min(900, (int) ($theme['popup_width'] ?? 680))),
            'radius' => max(0, min(36, (int) ($theme['popup_radius'] ?? 22))),
            'bg' => SafeLink::color($theme['popup_bg'] ?? null, '#111c2e'),
            'text' => SafeLink::color($theme['popup_text'] ?? null, '#e2e8f0'),
            'accent' => SafeLink::color($theme['popup_accent'] ?? null, '#3b82f6'),
            'overlay' => (bool) ($theme['popup_overlay'] ?? true),
            'animation' => in_array($theme['popup_animation'] ?? '', ['fade-up', 'fade', 'zoom'], true) ? $theme['popup_animation'] : 'fade-up',
            'delay' => max(0, min(60, (int) ($settings['delay_seconds'] ?? 3))),
            'close_on_cta' => (bool) ($settings['close_on_cta'] ?? true),
            'mode' => in_array($settings['display_mode'] ?? '', ['once', 'repeat', 'every_login'], true) ? $settings['display_mode'] : 'repeat',
            'cooldown_hours' => max(0, min(8760, (int) ($settings['cooldown_hours'] ?? 24))),
            'max_views' => max(0, min(1000, (int) ($settings['max_views'] ?? 0))),
            'category' => $this->category($announcement),
        ];
    }

    public function card(Announcement $announcement, bool $read = false): array
    {
        return [
            'id' => $announcement->id,
            'title' => $announcement->title,
            'excerpt' => $announcement->excerpt,
            'content' => $announcement->safe_content,
            'image' => $announcement->banner_url ?: $announcement->image_url,
            'image_alt' => $announcement->banner_alt ?: $announcement->image_alt ?: $announcement->title,
            'category' => $this->category($announcement),
            'published_at' => $announcement->published_at?->toIso8601String(),
            'published_label' => \App\Support\JalaliDateTime::display($announcement->published_at ?: $announcement->created_at, 'Y/m/d'),
            'read' => $read,
            'link' => $this->link($announcement),
            'cta' => $this->cta($announcement),
            'channels' => $announcement->channelList(),
        ];
    }

    public function categoryLabel(Announcement $announcement): string
    {
        return $announcement->category?->name ?? 'اطلاعیه';
    }

    /** @return array<string, mixed> */
    private function category(Announcement $announcement): array
    {
        $category = $announcement->category;

        return [
            'name' => $category?->name ?? 'اطلاعیه عمومی',
            'color' => SafeLink::color($category?->color ?? null, '#3b82f6'),
            'bg' => SafeLink::color($category?->bg_color ?? null, '#3b82f614'),
            'icon' => $this->icon($category?->icon_name, 'bell'),
        ];
    }

    /** @return array<string, mixed> */
    private function theme(Announcement $announcement): array
    {
        return array_merge((array) config('announcements.theme_defaults', []), (array) ($announcement->theme ?? []));
    }

    private function icon(?string $icon, string $fallback): string
    {
        return is_string($icon) && array_key_exists($icon, (array) config('announcements.icons', [])) ? $icon : $fallback;
    }

    private function link(Announcement $announcement): ?string
    {
        return SafeLink::normalize($announcement->link_url);
    }

    /** @return array{text: string, url: string}|null */
    private function cta(Announcement $announcement): ?array
    {
        $url = SafeLink::normalize($announcement->link_url);
        $text = trim((string) $announcement->button_text);

        if ($url === null || $text === '') {
            return null;
        }

        return ['text' => Str::limit($text, 60, ''), 'url' => $url];
    }

    public function persianNumber(int|float|null $value, int $decimals = 0): string
    {
        return PersianNumber::format($value, $decimals);
    }
}
