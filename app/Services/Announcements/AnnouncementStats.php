<?php

namespace App\Services\Announcements;

use App\Models\Announcement;
use App\Models\AnnouncementUserState;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Event ingestion and reporting.
 *
 * Every event passes through a dedupe key that is unique at the database
 * level, so a Livewire re-render, a double click or two parallel tabs cannot
 * inflate impressions. Daily aggregates keep dashboards fast on a table with
 * millions of rows.
 */
final class AnnouncementStats
{
    public function __construct(private readonly AnnouncementAudience $audience)
    {
    }

    public function record(Announcement $announcement, string $event, ?User $user, ?string $guestKey = null, ?string $routeName = null, bool $fromCenter = false): bool
    {
        if (! array_key_exists($event, (array) config('announcements.events', []))) {
            return false;
        }

        if (! $this->schemaReady()) {
            return false;
        }

        // Page placement is a display rule, not an access rule: telemetry is
        // accepted only for a visitor who passes role and targeting checks.
        // This also makes reads from the permanent center possible for a
        // campaign that is normally shown on one specific page.
        $allowed = $this->audience->matchesRole($user, $announcement)
            && $this->audience->matchesTargeting($user, $announcement);

        if (! $allowed) {
            return false;
        }

        $userKey = $user ? 'u:' . $user->id : 'g:' . ($guestKey ?: substr(hash('sha256', session()->getId()), 0, 32));
        $role = $user?->role ?? 'guest';
        $day = now()->toDateString();
        $scope = in_array($event, ['content_read', 'bar_dismiss', 'popup_dismiss'], true) ? 'once' : $day;
        $dedupe = hash('sha256', implode('|', [$announcement->id, $event, $userKey, $scope]));

        $alreadySeen = $event === 'impression'
            ? DB::table('announcement_events')->where('announcement_id', $announcement->id)->where('event', 'impression')->where('user_key', $userKey)->exists()
            : false;

        try {
            $inserted = DB::table('announcement_events')->insertOrIgnore([
                'announcement_id' => $announcement->id,
                'user_id' => $user?->id,
                'user_key' => $userKey,
                'role' => $role,
                'event' => $event,
                'occurred_at' => now(),
                'occurred_on' => $day,
                'dedupe_key' => $dedupe,
                'created_at' => now(),
            ]);
        } catch (\Throwable) {
            return false;
        }

        if ((int) $inserted === 0) {
            return false;
        }

        $this->bumpDaily($announcement, $event, $role, $day);
        $this->bumpCounters($announcement, $event, $user, $userKey, $alreadySeen);
        $this->writeUserState($announcement, $event, $user);

        return true;
    }

    /** @return array<string, mixed> */
    public function summary(Announcement $announcement, int $days = 30): array
    {
        $announcement->refresh();
        $days = max(1, min(180, $days));
        $start = now()->subDays($days - 1)->startOfDay();

        $rows = Schema::hasTable('announcement_daily_stats')
            ? DB::table('announcement_daily_stats')->where('announcement_id', $announcement->id)->where('stat_date', '>=', $start->toDateString())->get()
            : collect();

        $totals = [];
        $roles = [];
        foreach ($rows as $row) {
            $totals[$row->event] = ($totals[$row->event] ?? 0) + (int) $row->total;
            $roles[$row->role][$row->event] = ($roles[$row->role][$row->event] ?? 0) + (int) $row->total;
        }

        $series = [];
        for ($i = $days - 1; $i >= 0; $i--) {
            $date = now()->subDays($i)->toDateString();
            $series[$date] = ['impressions' => 0, 'clicks' => 0, 'cta' => 0];
        }

        foreach ($rows as $row) {
            $date = $row->stat_date instanceof \DateTimeInterface ? $row->stat_date->format('Y-m-d') : (string) $row->stat_date;
            if (! isset($series[$date])) {
                continue;
            }
            if ($row->event === 'impression') {
                $series[$date]['impressions'] += (int) $row->total;
            }
            if ($row->event === 'banner_click') {
                $series[$date]['clicks'] += (int) $row->total;
            }
            if ($row->event === 'cta_click') {
                $series[$date]['cta'] += (int) $row->total;
            }
        }

        $unique = Schema::hasTable('announcement_events')
            ? DB::table('announcement_events')->where('announcement_id', $announcement->id)->where('event', 'impression')->distinct()->count('user_key')
            : 0;

        return [
            'announcement' => $announcement,
            'totals' => $totals,
            'unique_viewers' => (int) $unique,
            'ctr' => $announcement->ctr,
            'series' => $series,
            'roles' => $roles,
            'counters' => [
                'impressions' => (int) $announcement->impressions_count,
                'banner_clicks' => (int) $announcement->banner_clicks_count,
                'cta_clicks' => (int) $announcement->cta_clicks_count,
                'dismissals' => (int) $announcement->dismissals_count,
                'reads' => (int) $announcement->reads_count,
                'unique' => (int) $announcement->unique_viewers_count,
            ],
        ];
    }

    /** @return array<string, mixed> */
    public function dashboard(): array
    {
        if (! AnnouncementCache::schemaReady()) {
            return $this->emptyDashboard();
        }

        $now = now();
        $base = Announcement::query();

        $counts = [
            'total' => (clone $base)->count(),
            'active' => (clone $base)->live()->count(),
            'draft' => (clone $base)->where('status', 'draft')->count(),
            'scheduled' => (clone $base)->where('status', 'published')->whereNotNull('starts_at')->where('starts_at', '>', $now)->count(),
            'expired' => (clone $base)->where('status', 'published')->whereNotNull('ends_at')->where('ends_at', '<=', $now)->count(),
            'archived' => (clone $base)->where('status', 'archived')->count(),
        ];

        $impressions = (int) (clone $base)->sum('impressions_count');
        $bannerClicks = (int) (clone $base)->sum('banner_clicks_count');
        $ctaClicks = (int) (clone $base)->sum('cta_clicks_count');
        $dismissals = (int) (clone $base)->sum('dismissals_count');
        $reads = (int) (clone $base)->sum('reads_count');

        $unique = Schema::hasTable('announcement_events')
            ? (int) DB::table('announcement_events')->where('event', 'impression')->distinct()->count('user_key')
            : 0;

        $start = now()->subDays(13)->startOfDay();
        $rows = Schema::hasTable('announcement_daily_stats')
            ? DB::table('announcement_daily_stats')->where('stat_date', '>=', $start->toDateString())->get()
            : collect();

        $series = [];
        for ($i = 13; $i >= 0; $i--) {
            $date = now()->subDays($i)->toDateString();
            $series[$date] = ['impressions' => 0, 'clicks' => 0];
        }

        foreach ($rows as $row) {
            $date = $row->stat_date instanceof \DateTimeInterface ? $row->stat_date->format('Y-m-d') : (string) $row->stat_date;
            if (! isset($series[$date])) {
                continue;
            }
            if ($row->event === 'impression') {
                $series[$date]['impressions'] += (int) $row->total;
            }
            if (in_array($row->event, ['banner_click', 'cta_click'], true)) {
                $series[$date]['clicks'] += (int) $row->total;
            }
        }

        return [
            'counts' => $counts,
            'totals' => [
                'impressions' => $impressions,
                'unique' => $unique,
                'banner_clicks' => $bannerClicks,
                'cta_clicks' => $ctaClicks,
                'dismissals' => $dismissals,
                'reads' => $reads,
                'ctr' => $impressions > 0 ? round((($bannerClicks + $ctaClicks) / $impressions) * 100, 1) : 0.0,
            ],
            'series' => $series,
            'recent' => Announcement::query()->with('category')->latest('id')->limit(6)->get(),
            'top' => Announcement::query()->with('category')->orderByDesc('impressions_count')->limit(5)->get(),
        ];
    }

    /** @return array<string, mixed> */
    private function emptyDashboard(): array
    {
        return [
            'counts' => ['total' => 0, 'active' => 0, 'draft' => 0, 'scheduled' => 0, 'expired' => 0, 'archived' => 0],
            'totals' => ['impressions' => 0, 'unique' => 0, 'banner_clicks' => 0, 'cta_clicks' => 0, 'dismissals' => 0, 'reads' => 0, 'ctr' => 0.0],
            'series' => [],
            'recent' => collect(),
            'top' => collect(),
        ];
    }

    private function bumpDaily(Announcement $announcement, string $event, string $role, string $day): void
    {
        if (! Schema::hasTable('announcement_daily_stats')) {
            return;
        }

        DB::table('announcement_daily_stats')->insertOrIgnore([
            'announcement_id' => $announcement->id,
            'stat_date' => $day,
            'event' => $event,
            'role' => $role,
            'total' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('announcement_daily_stats')
            ->where('announcement_id', $announcement->id)
            ->where('stat_date', $day)
            ->where('event', $event)
            ->where('role', $role)
            ->increment('total');
    }

    private function bumpCounters(Announcement $announcement, string $event, ?User $user, string $userKey, bool $alreadySeen): void
    {
        $column = match ($event) {
            'impression' => 'impressions_count',
            'banner_click' => 'banner_clicks_count',
            'cta_click' => 'cta_clicks_count',
            'popup_dismiss', 'bar_dismiss' => 'dismissals_count',
            'content_read' => 'reads_count',
            default => null,
        };

        if ($column !== null) {
            DB::table('announcements')->where('id', $announcement->id)->increment($column);
        }

        if ($event === 'impression' && ! $alreadySeen) {
            DB::table('announcements')->where('id', $announcement->id)->increment('unique_viewers_count');
        }
    }

    private function writeUserState(Announcement $announcement, string $event, ?User $user): void
    {
        if ($user === null || ! Schema::hasTable('announcement_user_states')) {
            return;
        }

        $state = AnnouncementUserState::firstOrCreate([
            'announcement_id' => $announcement->id,
            'user_id' => $user->id,
        ]);

        $changes = [];

        if ($event === 'bar_dismiss') {
            $changes['bar_dismissed_at'] = now();
        }
        if ($event === 'popup_dismiss') {
            $changes['popup_dismissed_at'] = now();
        }
        if ($event === 'popup_view') {
            $changes['popup_last_viewed_at'] = now();
            $changes['popup_view_count'] = (int) $state->popup_view_count + 1;
        }
        if ($event === 'content_read' && $state->read_at === null) {
            $changes['read_at'] = now();
        }
        if (in_array($event, ['banner_click', 'cta_click'], true)) {
            $changes['clicked_at'] = now();
        }

        if ($changes !== []) {
            $state->update($changes);
        }
    }

    private function schemaReady(): bool
    {
        try {
            return Schema::hasTable('announcement_events') && Schema::hasTable('announcement_daily_stats');
        } catch (\Throwable) {
            return false;
        }
    }
}
