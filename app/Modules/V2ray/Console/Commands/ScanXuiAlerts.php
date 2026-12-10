<?php

namespace App\Modules\V2ray\Console\Commands;

use App\Models\Accounts;
use App\Modules\V2ray\Models\XuiClient;
use App\Modules\V2ray\Models\XuiServer;
use App\Modules\V2ray\Models\XuiServerMetric;
use App\Modules\V2ray\Support\Units;
use App\Services\NotificationService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;

/**
 * Periodically turns V2Ray/3x-ui health signals into durable xui_alerts rows.
 *
 * The command is intentionally idempotent: while an unresolved alert of the
 * same (type, server/account) exists it is left untouched; once the condition
 * disappears the alert is resolved automatically. In-app notifications go
 * through NotificationService; Telegram is deliberately never used here.
 */
class ScanXuiAlerts extends Command
{
    public const TYPE_SERVER_OFFLINE = 'server_offline';

    public const TYPE_API_ERROR = 'api_error';

    public const TYPE_CPU_HIGH = 'cpu_high';

    public const TYPE_RAM_HIGH = 'ram_high';

    public const TYPE_DISK_HIGH = 'disk_high';

    public const TYPE_QUOTA_NEAR = 'quota_near';

    public const TYPE_EXPIRY_NEAR = 'expiry_near';

    public const TYPE_SYNC_ERROR = 'sync_error';

    public const TYPE_USAGE_ANOMALY = 'usage_anomaly';

    /** Every alert type owned (and therefore auto-resolved) by this command. */
    public const TYPES = [
        self::TYPE_SERVER_OFFLINE,
        self::TYPE_API_ERROR,
        self::TYPE_CPU_HIGH,
        self::TYPE_RAM_HIGH,
        self::TYPE_DISK_HIGH,
        self::TYPE_QUOTA_NEAR,
        self::TYPE_EXPIRY_NEAR,
        self::TYPE_SYNC_ERROR,
        self::TYPE_USAGE_ANOMALY,
    ];

    protected $signature = 'vpn:xui-alerts';

    protected $description = 'Scan V2Ray (3x-ui) servers and clients and raise/resolve monitoring alerts';

    /** @var array<string, true> Keys of conditions that are still true in this run. */
    private array $active = [];

    public function handle(): int
    {
        $this->active = [];

        $servers = XuiServer::query()->where('is_enabled', true)->get();
        foreach ($servers as $server) {
            $this->scanServer($server);
            $this->scanServerMetrics($server);
        }

        $this->scanClients();

        $resolved = $this->resolveClearedAlerts();

        $this->info(sprintf(
            'V2Ray alerts: %d active condition(s), %d resolved.',
            count($this->active),
            $resolved
        ));

        return self::SUCCESS;
    }

    private function scanServer(XuiServer $server): void
    {
        $pollMinutes = max(1, (int) config('v2ray.poll_minutes', 2));
        $threshold = now()->subMinutes($pollMinutes * 3);
        $stale = $server->last_ok_at === null || $server->last_ok_at->lt($threshold);
        $lastError = trim((string) ($server->last_error ?? ''));
        $hasError = $lastError !== '';

        if ($stale || $hasError) {
            $message = $server->last_ok_at === null
                ? 'هنوز هیچ اتصال موفقی به این سرور ثبت نشده است.'
                : 'آخرین اتصال موفق '.$server->last_ok_at->diffForHumans().' بوده است.';
            if ($hasError) {
                $message .= ' آخرین خطا: '.$lastError;
            }

            $this->raise(
                self::TYPE_SERVER_OFFLINE,
                (int) $server->id,
                null,
                'critical',
                'سرور V2Ray در دسترس نیست — '.$server->name,
                $message,
                [
                    'server_id' => (int) $server->id,
                    'last_ok_at' => $server->last_ok_at?->toIso8601String(),
                    'last_error' => $lastError !== '' ? $lastError : null,
                    'expected_max_age_minutes' => $pollMinutes * 3,
                ]
            );
        }

        // A failed API call is reported separately from a silent timeout so an
        // operator can see whether the panel answered with an error.
        if ($hasError) {
            $this->raise(
                self::TYPE_API_ERROR,
                (int) $server->id,
                null,
                'critical',
                'خطای API پنل 3x-ui — '.$server->name,
                'آخرین فراخوانی API این سرور ناموفق بود: '.$lastError,
                [
                    'server_id' => (int) $server->id,
                    'error' => $lastError,
                    'last_error_at' => $server->last_error_at?->toIso8601String(),
                ]
            );
        }
    }

    private function scanServerMetrics(XuiServer $server): void
    {
        $metric = XuiServerMetric::query()
            ->where('xui_server_id', $server->id)
            ->orderByDesc('captured_at')
            ->orderByDesc('id')
            ->first();

        if (! $metric) {
            return;
        }

        if ($metric->cpu !== null) {
            $cpu = (float) $metric->cpu;
            if ($cpu > 90) {
                $this->raise(
                    self::TYPE_CPU_HIGH,
                    (int) $server->id,
                    null,
                    $cpu >= 95 ? 'critical' : 'warning',
                    'مصرف CPU بالای حد مجاز — '.$server->name,
                    'میانگین CPU در آخرین نمونه‌گیری '.$this->formatPercent($cpu).' است.',
                    ['server_id' => (int) $server->id, 'cpu' => $cpu, 'captured_at' => $metric->captured_at?->toIso8601String()]
                );
            }
        }

        $ram = $this->percentage($metric->mem_used, $metric->mem_total);
        if ($ram !== null && $ram > 90) {
            $this->raise(
                self::TYPE_RAM_HIGH,
                (int) $server->id,
                null,
                $ram >= 95 ? 'critical' : 'warning',
                'مصرف RAM بالای حد مجاز — '.$server->name,
                'حافظه مصرفی '.$this->formatPercent($ram).' از کل است.',
                [
                    'server_id' => (int) $server->id,
                    'mem_used' => (int) $metric->mem_used,
                    'mem_total' => (int) $metric->mem_total,
                    'percent' => $ram,
                ]
            );
        }

        $disk = $this->percentage($metric->disk_used, $metric->disk_total);
        if ($disk !== null && $disk > 90) {
            $this->raise(
                self::TYPE_DISK_HIGH,
                (int) $server->id,
                null,
                $disk >= 95 ? 'critical' : 'warning',
                'فضای دیسک در حال پر شدن — '.$server->name,
                'فضای مصرفی دیسک '.$this->formatPercent($disk).' از کل است.',
                [
                    'server_id' => (int) $server->id,
                    'disk_used' => (int) $metric->disk_used,
                    'disk_total' => (int) $metric->disk_total,
                    'percent' => $disk,
                ]
            );
        }
    }

    private function scanClients(): void
    {
        XuiClient::query()
            ->with('account')
            ->chunkById(500, function ($clients): void {
                foreach ($clients as $client) {
                    $account = $client->account;
                    if (! $account) {
                        continue;
                    }

                    $this->scanClientState($client, $account);
                }
            });

        $this->scanUsageAnomalies();
    }

    private function scanClientState(XuiClient $client, Accounts $account): void
    {
        $serverId = $client->xui_server_id !== null ? (int) $client->xui_server_id : null;
        $accountId = (int) $account->id;

        if ($client->sync_state === 'error') {
            $this->raise(
                self::TYPE_SYNC_ERROR,
                $serverId,
                $accountId,
                'warning',
                'خطای همگام‌سازی کلاینت V2Ray — '.($account->username ?? ('#'.$accountId)),
                trim('کلاینت «'.$client->email.'» با پنل همگام نیست. '.(string) ($client->sync_error ?? '')),
                [
                    'account_id' => $accountId,
                    'server_id' => $serverId,
                    'email' => $client->email,
                    'sync_state' => $client->sync_state,
                    'sync_error' => $client->sync_error,
                ]
            );
        }

        // Quota/expiry only make sense for a live mapping; an error mapping is
        // already covered by the sync_error alert above.
        if ($client->sync_state !== 'active' || ! (bool) $account->is_enabled) {
            return;
        }

        $maxUsage = (int) ($account->max_usage ?? 0);
        $usage = (int) ($account->usage ?? 0);
        if ($maxUsage > 0) {
            $percent = min(100, round(($usage / $maxUsage) * 100, 1));
            if ($percent >= 90) {
                $this->raise(
                    self::TYPE_QUOTA_NEAR,
                    null,
                    $accountId,
                    'warning',
                    'مصرف نزدیک به سقف حجم — '.($account->username ?? ('#'.$accountId)),
                    'اکانت '.$this->formatPercent($percent).' از حجم مجاز را مصرف کرده است ('
                        .Units::formatBytes($usage).' از '.Units::formatBytes($maxUsage).').',
                    ['account_id' => $accountId, 'usage' => $usage, 'max_usage' => $maxUsage, 'percent' => $percent]
                );
            }
        }

        $expireAt = $account->expire_date;
        if ($expireAt !== null) {
            $hoursLeft = now()->diffInHours($expireAt, false);
            if ($hoursLeft >= 0 && $hoursLeft <= 72) {
                $daysLeft = max(0, (int) ceil($hoursLeft / 24));
                $when = $daysLeft === 0 ? 'کمتر از یک روز' : $daysLeft.' روز';
                $this->raise(
                    self::TYPE_EXPIRY_NEAR,
                    null,
                    $accountId,
                    'warning',
                    'انقضای نزدیک — '.($account->username ?? ('#'.$accountId)),
                    'تنها '.$when.' تا انقضای این اکانت باقی مانده است.',
                    ['account_id' => $accountId, 'expire_date' => $expireAt->toIso8601String(), 'days_left' => $daysLeft]
                );
            }
        }
    }

    /** Flags an account whose current-day snapshot is more than 2x its 7-day average. */
    private function scanUsageAnomalies(): void
    {
        $today = now()->toDateString();
        $historyFrom = now()->subDays(7)->toDateString();
        $historyTo = now()->subDay()->toDateString();

        // The date column is stored through Eloquent's date cast (with a time
        // component), so compare by day rather than by exact string value.
        $history = DB::table('xui_usage_snapshots')
            ->whereNotNull('account_id')
            ->whereDate('date', '>=', $historyFrom)
            ->whereDate('date', '<=', $historyTo)
            ->selectRaw('account_id, COUNT(*) as days, SUM(up + down) as total_usage')
            ->groupBy('account_id')
            ->get()
            ->keyBy('account_id');

        $todayRows = DB::table('xui_usage_snapshots')
            ->whereNotNull('account_id')
            ->whereDate('date', $today)
            ->get();

        foreach ($todayRows as $row) {
            $accountId = (int) $row->account_id;
            $days = (int) ($history->get($accountId)->days ?? 0);
            $average = $days > 0 ? ((int) $history->get($accountId)->total_usage / $days) : 0;
            $todayUsage = (int) $row->up + (int) $row->down;

            if ($average <= 0 || $todayUsage <= ($average * 2)) {
                continue;
            }

            $account = Accounts::find($accountId);
            if (! $account) {
                continue;
            }

            $this->raise(
                self::TYPE_USAGE_ANOMALY,
                null,
                $accountId,
                'warning',
                'مصرف غیرعادی روزانه — '.($account->username ?? ('#'.$accountId)),
                'مصرف امروز ('.Units::formatBytes($todayUsage).') بیش از دو برابر میانگین هفت روز گذشته ('
                    .Units::formatBytes((int) $average).') است.',
                [
                    'account_id' => $accountId,
                    'today_usage' => $todayUsage,
                    'average_usage' => (int) $average,
                    'history_days' => $days,
                ]
            );
        }
    }

    /**
     * Insert an alert only when no unresolved alert of the same key exists,
     * and remember the key so resolveClearedAlerts() can close it later.
     */
    private function raise(
        string $type,
        ?int $serverId,
        ?int $accountId,
        string $severity,
        string $title,
        string $message,
        array $data = []
    ): void {
        $key = $this->key($type, $serverId, $accountId);
        $this->active[$key] = true;

        $open = DB::table('xui_alerts')
            ->whereNull('resolved_at')
            ->where('type', $type)
            ->when(
                $serverId === null,
                fn ($query) => $query->whereNull('xui_server_id'),
                fn ($query) => $query->where('xui_server_id', $serverId)
            )
            ->when(
                $accountId === null,
                fn ($query) => $query->whereNull('account_id'),
                fn ($query) => $query->where('account_id', $accountId)
            )
            ->exists();

        if ($open) {
            return;
        }

        $now = now();
        $id = DB::table('xui_alerts')->insertGetId([
            'xui_server_id' => $serverId,
            'account_id' => $accountId,
            'type' => $type,
            'severity' => $severity,
            'title' => mb_substr($title, 0, 190),
            'message' => $message,
            'data' => json_encode($data, JSON_UNESCAPED_UNICODE),
            'resolved_at' => null,
            'notified_at' => null,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        Log::warning('V2Ray alert raised', [
            'alert_id' => $id,
            'type' => $type,
            'severity' => $severity,
            'server_id' => $serverId,
            'account_id' => $accountId,
        ]);

        if ($this->notify($type, $severity, $title, $message, $serverId, $accountId, $data)) {
            DB::table('xui_alerts')->where('id', $id)->update(['notified_at' => now(), 'updated_at' => now()]);
        }
    }

    private function notify(
        string $type,
        string $severity,
        string $title,
        string $message,
        ?int $serverId,
        ?int $accountId,
        array $data
    ): bool {
        if (! Schema::hasTable('user_notifications')) {
            Log::warning('V2Ray alert notification skipped: user_notifications table is missing', [
                'type' => $type,
                'server_id' => $serverId,
                'account_id' => $accountId,
            ]);

            return false;
        }

        $url = Route::has('admin.v2ray.dashboard') ? route('admin.v2ray.dashboard') : null;

        try {
            // A null user means the admins audience: no Telegram, only in-app.
            NotificationService::event(null, $title, $message, 'v2ray_alert', $url, [
                'type' => $type,
                'severity' => $severity,
                'server_id' => $serverId,
                'account_id' => $accountId,
                'context' => $data,
            ]);

            return true;
        } catch (\Throwable $e) {
            Log::warning('V2Ray alert notification failed', [
                'type' => $type,
                'server_id' => $serverId,
                'account_id' => $accountId,
                'error' => $e->getMessage(),
            ]);

            return false;
        }
    }

    private function resolveClearedAlerts(): int
    {
        $open = DB::table('xui_alerts')
            ->whereNull('resolved_at')
            ->whereIn('type', self::TYPES)
            ->get(['id', 'type', 'xui_server_id', 'account_id']);

        $resolved = 0;
        foreach ($open as $alert) {
            $key = $this->key(
                (string) $alert->type,
                $alert->xui_server_id !== null ? (int) $alert->xui_server_id : null,
                $alert->account_id !== null ? (int) $alert->account_id : null
            );

            if (isset($this->active[$key])) {
                continue;
            }

            DB::table('xui_alerts')->where('id', $alert->id)->update([
                'resolved_at' => now(),
                'updated_at' => now(),
            ]);
            $resolved++;

            Log::info('V2Ray alert resolved', [
                'alert_id' => $alert->id,
                'type' => $alert->type,
                'server_id' => $alert->xui_server_id,
                'account_id' => $alert->account_id,
            ]);
        }

        return $resolved;
    }

    private function key(string $type, ?int $serverId, ?int $accountId): string
    {
        return $type.'|'.($serverId ?? 0).'|'.($accountId ?? 0);
    }

    private function percentage(int|float|string|null $used, int|float|string|null $total): ?float
    {
        if ($used === null || $total === null) {
            return null;
        }

        $total = (float) $total;
        if ($total <= 0) {
            return null;
        }

        return round(min(100, max(0, ((float) $used / $total) * 100)), 1);
    }

    private function formatPercent(float $value): string
    {
        return rtrim(rtrim(number_format($value, 1, '.', ''), '0'), '.').'٪';
    }
}
