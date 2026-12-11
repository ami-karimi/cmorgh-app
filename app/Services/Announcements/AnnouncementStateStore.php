<?php

namespace App\Services\Announcements;

use App\Models\Announcement;
use App\Models\AnnouncementUserState;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\Schema;

/**
 * Read/dismiss state for signed-in users (database) and guests (cookie).
 * Livewire component state is deliberately not used: closing a popup must
 * survive a browser refresh, a new device and a new session.
 */
final class AnnouncementStateStore
{
    public const GUEST_COOKIE = 'ann_gs';

    /** @return array<int, array<string, mixed>> keyed by announcement id */
    public function forUser(?User $user, array $announcementIds): array
    {
        if ($user === null || $announcementIds === []) {
            return [];
        }

        if (! Schema::hasTable('announcement_user_states')) {
            return [];
        }

        return AnnouncementUserState::query()
            ->where('user_id', $user->id)
            ->whereIn('announcement_id', $announcementIds)
            ->get()
            ->keyBy('announcement_id')
            ->map(fn (AnnouncementUserState $state) => $this->normalize($state))
            ->all();
    }

    /** @return array<int, array<string, mixed>> */
    public function guest(): array
    {
        $raw = (string) request()->cookie(self::GUEST_COOKIE, '');
        if ($raw === '') {
            return [];
        }

        $decoded = json_decode($raw, true);
        if (! is_array($decoded)) {
            return [];
        }

        $states = [];
        foreach ($decoded as $id => $state) {
            if (! is_numeric($id) || ! is_array($state)) {
                continue;
            }
            $states[(int) $id] = $this->normalize($state);
        }

        return $states;
    }

    public function barSuppressed(Announcement $announcement, array $state): bool
    {
        return $state['bar_at'] !== null;
    }

    public function popupSuppressed(Announcement $announcement, array $state): bool
    {
        $settings = array_merge((array) config('announcements.popup_defaults', []), (array) ($announcement->popup_settings ?? []));
        $views = (int) ($state['views'] ?? 0);
        $maxViews = (int) ($settings['max_views'] ?? 0);

        if ($maxViews > 0 && $views >= $maxViews) {
            return true;
        }

        $mode = $settings['display_mode'] ?? 'repeat';

        if ($mode === 'every_login') {
            return session()->has('ann.popup.shown.' . $announcement->id);
        }

        $dismissed = $state['popup_at'] ?? null;
        $lastViewed = $state['popup_last'] ?? null;

        if ($mode === 'once') {
            return $dismissed !== null || $views > 0 || $lastViewed !== null;
        }

        $cooldown = max(0, (int) ($settings['cooldown_hours'] ?? 24));
        $last = $dismissed ?: $lastViewed;

        if (! $last) {
            return false;
        }

        return Carbon::parse($last)->addHours($cooldown)->isFuture();
    }

    public function markPopupShownThisSession(Announcement $announcement): void
    {
        try {
            session()->put('ann.popup.shown.' . $announcement->id, true);
        } catch (\Throwable) {
            // CLI / stateless contexts do not have a session.
        }
    }

    public function isRead(?User $user, Announcement $announcement, array $state): bool
    {
        if ($user === null) {
            return $state['read_at'] !== null;
        }

        return $state['read_at'] !== null;
    }

    /** @return array<string, mixed> */
    private function normalize(array|AnnouncementUserState $state): array
    {
        if ($state instanceof AnnouncementUserState) {
            return [
                'bar_at' => $state->bar_dismissed_at, 
                'popup_at' => $state->popup_dismissed_at,
                'popup_last' => $state->popup_last_viewed_at,
                'views' => (int) $state->popup_view_count,
                'read_at' => $state->read_at,
                'clicked_at' => $state->clicked_at,
            ];
        }

        return [
            'bar_at' => $this->toDate($state['bar'] ?? null),
            'popup_at' => $this->toDate($state['popup'] ?? null),
            'popup_last' => $this->toDate($state['popup_last'] ?? null),
            'views' => (int) ($state['views'] ?? 0),
            'read_at' => $this->toDate($state['read'] ?? null),
            'clicked_at' => $this->toDate($state['click'] ?? null),
        ];
    }

    private function toDate(mixed $value): ?Carbon
    {
        if (is_numeric($value)) {
            return Carbon::createFromTimestamp((int) $value);
        }

        if (is_string($value) && $value !== '') {
            try {
                return Carbon::parse($value);
            } catch (\Throwable) {
                return null;
            }
        }

        return null;
    }
}
