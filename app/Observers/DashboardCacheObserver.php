<?php

namespace App\Observers;

use App\Dashboard\DashboardCache;

/**
 * Any write that can change a dashboard number bumps the dashboard data
 * version, so the next request recomputes instead of serving a stale card.
 *
 * Bulk operations (imports, sync commands) touch thousands of rows in one
 * process, so bumps are throttled to at most once every two seconds. That
 * keeps invalidation effectively immediate for user actions while avoiding a
 * cache write per row.
 */
class DashboardCacheObserver
{
    private static float $lastBump = 0.0;

    public function saved($model): void
    {
        $this->bump();
    }

    public function deleted($model): void
    {
        $this->bump();
    }

    private function bump(): void
    {
        $now = microtime(true);
        $throttle = (float) config('dashboard.cache_bump_throttle', 2);

        if ($now - self::$lastBump < $throttle) {
            return;
        }

        self::$lastBump = $now;

        DashboardCache::bump();
    }
}
