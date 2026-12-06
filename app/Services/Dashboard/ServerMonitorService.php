<?php

namespace App\Services\Dashboard;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Read-only RouterOS monitoring for NAS nodes.
 *
 * The application already stores MikroTik REST credentials per node, so the
 * dashboard can report *real* CPU / RAM / disk / uptime instead of inventing
 * numbers. Requests run concurrently and the result is cached, which keeps a
 * dashboard render to a single cache read in the common case.
 *
 * Nodes without API credentials, or with an unreachable API, are reported as
 * "unknown"/"offline" - never as healthy.
 */
final class ServerMonitorService
{
    public const STATUS_ONLINE = 'online';

    public const STATUS_OFFLINE = 'offline';

    public const STATUS_UNKNOWN = 'unknown';

    /**
     * @return array{
     *     collected_at: ?\Carbon\CarbonImmutable,
     *     duration_ms: int,
     *     nodes: array<int, array<string, mixed>>
     * }
     */
    public function snapshot(bool $force = false): array
    {
        $nodes = $this->nodes();

        if (app()->runningUnitTests() || ! config('dashboard.server_monitoring', true) || $nodes->isEmpty()) {
            return ['collected_at' => null, 'duration_ms' => 0, 'nodes' => []];
        }

        $signature = $this->signature($nodes);
        $cached = Cache::get('dashboard:server-monitor');

        if (! $force
            && is_array($cached)
            && ($cached['signature'] ?? null) === $signature
            && ($cached['collected_at'] ?? null) instanceof \Carbon\CarbonInterface
            && $cached['collected_at']->gt(now()->subSeconds((int) config('dashboard.server_monitor_ttl', 180)))
        ) {
            return [
                'collected_at' => \Carbon\CarbonImmutable::instance($cached['collected_at']),
                'duration_ms' => (int) ($cached['duration_ms'] ?? 0),
                'nodes' => $cached['nodes'] ?? [],
            ];
        }

        $result = $this->collect($nodes);
        $result['signature'] = $signature;

        try {
            Cache::put('dashboard:server-monitor', $result, (int) config('dashboard.server_monitor_ttl', 180));
        } catch (Throwable) {
            //
        }

        return [
            'collected_at' => $result['collected_at'],
            'duration_ms' => $result['duration_ms'],
            'nodes' => $result['nodes'],
        ];
    }

    public function flush(): void
    {
        try {
            Cache::forget('dashboard:server-monitor');
        } catch (Throwable) {
            //
        }
    }

    /** @return \Illuminate\Support\Collection<int, object> */
    private function nodes()
    {
        return DB::table('nas')
            ->where('is_enabled', 1)
            ->where('mikrotik_server', 1)
            ->whereNotNull('mikrotik_domain')
            ->where('mikrotik_domain', '!=', '')
            ->orderBy('name')
            ->get(['id', 'name', 'mikrotik_domain', 'mikrotik_port', 'mikrotik_username', 'mikrotik_password', 'updated_at']);
    }

    /** @param \Illuminate\Support\Collection<int, object> $nodes */
    private function signature($nodes): string
    {
        return md5($nodes->map(fn ($n) => implode('|', [
            $n->id, $n->mikrotik_domain, $n->mikrotik_port, $n->mikrotik_username, (string) $n->updated_at,
        ]))->implode(';'));
    }

    /**
     * @param  \Illuminate\Support\Collection<int, object>  $nodes
     * @return array{collected_at: \Carbon\CarbonImmutable, duration_ms: int, nodes: array<int, array<string, mixed>>}
     */
    private function collect($nodes): array
    {
        $timeout = max(1, (int) config('dashboard.server_monitor_timeout', 3));
        $started = microtime(true);

        try {
            $responses = Http::pool(function ($pool) use ($nodes, $timeout) {
                $requests = [];

                foreach ($nodes as $node) {
                    $requests[] = $pool->as((string) $node->id)
                        ->withBasicAuth((string) $node->mikrotik_username, (string) $node->mikrotik_password)
                        ->withoutVerifying()
                        ->acceptJson()
                        ->connectTimeout(min(2, $timeout))
                        ->timeout($timeout)
                        ->get($this->url($node, '/rest/system/resource'));
                }

                return $requests;
            });
        } catch (Throwable $e) {
            return [
                'collected_at' => \Carbon\CarbonImmutable::now(),
                'duration_ms' => (int) round((microtime(true) - $started) * 1000),
                'nodes' => $nodes->mapWithKeys(fn ($node) => [(int) $node->id => [
                    'status' => self::STATUS_OFFLINE,
                    'error' => 'اتصال به API برقرار نشد.',
                    'checked_at' => \Carbon\CarbonImmutable::now()->toIso8601String(),
                ]])->all(),
            ];
        }

        $durationMs = (int) round((microtime(true) - $started) * 1000);
        $out = [];

        foreach ($nodes as $node) {
            $out[(int) $node->id] = $this->parseResponse($responses[(string) $node->id] ?? null);
        }

        return [
            'collected_at' => \Carbon\CarbonImmutable::now(),
            'duration_ms' => $durationMs,
            'nodes' => $out,
        ];
    }

    private function parseResponse(mixed $response): array
    {
        $checkedAt = \Carbon\CarbonImmutable::now()->toIso8601String();

        if ($response instanceof Throwable) {
            return ['status' => self::STATUS_OFFLINE, 'error' => 'پاسخی از سرور دریافت نشد.', 'checked_at' => $checkedAt];
        }

        if (! $response || ! method_exists($response, 'status')) {
            return ['status' => self::STATUS_UNKNOWN, 'error' => 'نتیجه بررسی در دسترس نیست.', 'checked_at' => $checkedAt];
        }

        $status = (int) $response->status();

        if ($status === 401 || $status === 403) {
            return ['status' => self::STATUS_UNKNOWN, 'error' => 'خطای احراز هویت API (نام کاربری یا رمز عبور).', 'code' => 'auth', 'checked_at' => $checkedAt];
        }

        if ($status === 404) {
            return ['status' => self::STATUS_UNKNOWN, 'error' => 'سرویس REST روی این سرور فعال نیست.', 'code' => 'rest', 'checked_at' => $checkedAt];
        }

        if ($status < 200 || $status >= 300) {
            return ['status' => self::STATUS_OFFLINE, 'error' => 'پاسخ ناموفق از سرور (کد ' . $status . ').', 'code' => 'http', 'checked_at' => $checkedAt];
        }

        $data = $response->json();

        if (! is_array($data) || ! array_key_exists('cpu-load', $data)) {
            return ['status' => self::STATUS_UNKNOWN, 'error' => 'ساختار پاسخ API قابل خواندن نبود.', 'code' => 'payload', 'checked_at' => $checkedAt];
        }

        return [
            'status' => self::STATUS_ONLINE,
            'cpu' => (int) $data['cpu-load'],
            'memory' => $this->ratio($data['total-memory'] ?? 0, $data['free-memory'] ?? 0),
            'memory_total' => (int) ($data['total-memory'] ?? 0),
            'memory_used' => max(0, (int) ($data['total-memory'] ?? 0) - (int) ($data['free-memory'] ?? 0)),
            'disk' => $this->ratio($data['total-hdd-space'] ?? 0, $data['free-hdd-space'] ?? 0),
            'uptime' => (string) ($data['uptime'] ?? ''),
            'version' => (string) ($data['version'] ?? ''),
            'board' => (string) ($data['board-name'] ?? ''),
            'checked_at' => $checkedAt,
        ];
    }

    private function ratio(mixed $total, mixed $free): ?int
    {
        $total = (int) $total;
        $free = (int) $free;

        if ($total <= 0) {
            return null;
        }

        return (int) min(100, max(0, round((1 - ($free / $total)) * 100)));
    }

    private function url(object $node, string $path): string
    {
        $host = (string) $node->mikrotik_domain;
        $port = (int) ($node->mikrotik_port ?: 443);
        $scheme = $port === 80 ? 'http' : 'https';

        return $scheme . '://' . $host . ':' . $port . $path;
    }
}
