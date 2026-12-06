<?php

namespace App\Dashboard;

use Closure;
use Illuminate\Support\Facades\Cache;

/**
 * Small cache layer for the dashboard payloads.
 *
 * Every aggregate is expensive enough that recomputing it on each Livewire
 * round-trip is wasteful, but stale operations data is worse than no cache. A
 * single monotonically increasing version key is bumped by observers whenever
 * orders, tickets, accounts, wallets or servers change; all dashboard entries
 * embed that version, so a change invalidates every entry at once without
 * needing a taggable cache store (the app uses the database store).
 */
final class DashboardCache
{
    private const VERSION_KEY = 'dashboard:data-version';

    private const TTL_SECONDS = 60;

    public static function version(): int
    {
        return (int) Cache::get(self::VERSION_KEY, 1);
    }

    public static function bump(): void
    {
        try {
            Cache::forever(self::VERSION_KEY, self::version() + 1);
        } catch (\Throwable) {
            // A cache failure must never break a write that already succeeded.
        }
    }

    /**
     * @param  Closure(): array<string, mixed>  $callback
     * @return array<string, mixed>
     */
    public static function remember(DashboardScope $scope, Period $period, Closure $callback): array
    {
        $key = 'dashboard:v' . self::version() . ':' . $scope->cacheSegment() . ':' . $period->cacheKey();

        try {
            return Cache::remember($key, self::TTL_SECONDS, $callback);
        } catch (\Throwable) {
            return $callback();
        }
    }

    public static function forget(DashboardScope $scope, Period $period): void
    {
        $key = 'dashboard:v' . self::version() . ':' . $scope->cacheSegment() . ':' . $period->cacheKey();

        try {
            Cache::forget($key);
        } catch (\Throwable) {
            //
        }
    }
}
