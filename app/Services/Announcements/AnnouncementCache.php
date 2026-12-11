<?php

namespace App\Services\Announcements;

use App\Models\Announcement;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

/**
 * Active announcements are read on every panel page, so the base list is
 * cached and invalidated through a version key. Audience evaluation still
 * happens per request on the (small) candidate list, which keeps personally
 * targeted campaigns and their read/dismiss state correct.
 */
final class AnnouncementCache
{
    private const VERSION_KEY = 'announcements:version';

    public static function version(): int
    {
        try {
            return (int) Cache::rememberForever(self::VERSION_KEY, fn () => 1);
        } catch (\Throwable) {
            return 1;
        }
    }

    public static function flush(): void
    {
        try {
            Cache::forever(self::VERSION_KEY, self::version() + 1);
        } catch (\Throwable) {
            // A cache outage must never make saving an announcement fail.
        }
    }

    /** @return Collection<int, Announcement> */
    public static function active(): Collection
    {
        if (! self::schemaReady()) {
            return collect();
        }

        $key = 'announcements:active:v' . self::version();

        try {
            return Cache::remember($key, now()->addSeconds((int) config('announcements.cache_seconds', 60)), function () {
                $query = Announcement::query()->live();

                if (Schema::hasTable('announcement_categories')) {
                    $query->with('category');
                }

                return $query
                    ->orderByDesc('priority')
                    ->orderByRaw('COALESCE(published_at, created_at) asc')
                    ->orderByDesc('id')
                    ->get();
            });
        } catch (\Throwable) {
            $query = Announcement::query()->live();
            if (Schema::hasTable('announcement_categories')) {
                $query->with('category');
            }
            return $query->orderByDesc('priority')->orderByDesc('id')->get();
        }
    }

    public static function schemaReady(): bool
    {
        try {
            return Schema::hasTable('announcements')
                && Schema::hasColumn('announcements', 'status')
                && Schema::hasColumn('announcements', 'channels');
        } catch (\Throwable) {
            return false;
        }
    }
}
