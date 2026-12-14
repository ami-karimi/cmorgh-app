<?php

namespace App\Services\V2Ray;

use Illuminate\Support\Facades\Cache;

/**
 * Small cache-based idempotency gate for sensitive bot operations. A single
 * token can only produce one successful result; concurrent duplicate clicks
 * are rejected by the cache lock and replays return the stored result.
 */
class V2RayIdempotency
{
    /**
     * @param callable():array $callback
     * @return array<string,mixed>
     */
    public function run(string $key, callable $callback, int $ttlSeconds = 3600): array
    {
        $cacheKey = 'v2ray:idem:' . $key;
        $stored = Cache::get($cacheKey);
        if (is_array($stored)) {
            return $stored + ['idempotent' => true];
        }

        $lock = Cache::lock($cacheKey . ':lock', 30);
        if (! $lock->get()) {
            return ['status' => false, 'message' => 'این عملیات در حال پردازش است؛ لطفاً چند لحظه بعد دوباره تلاش کنید.'];
        }

        try {
            $stored = Cache::get($cacheKey);
            if (is_array($stored)) {
                return $stored + ['idempotent' => true];
            }

            $result = $callback();
            if (($result['status'] ?? false) === true) {
                Cache::put($cacheKey, $result, $ttlSeconds);
            }

            return $result;
        } finally {
            $lock->release();
        }
    }
}
