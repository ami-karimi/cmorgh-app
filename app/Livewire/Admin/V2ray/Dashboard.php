<?php

namespace App\Livewire\Admin\V2ray;

use App\Modules\V2ray\Models\XuiServer;
use App\Modules\V2ray\Models\XuiServerMetric;
use App\Modules\V2ray\Support\Units;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Morilog\Jalali\Jalalian;

#[Title('داشبورد مانیتورینگ V2Ray | همراه سیمرغ')]
#[Layout('layouts.admin')]
class Dashboard extends Component
{
    public function mount(): void
    {
        Gate::authorize('v2ray.reports.view');
    }

    public function refreshData(): void
    {
        $this->dispatch('toast', type: 'success', message: 'داده‌های داشبورد بازخوانی شد.');
    }

    public function render()
    {
        $now = now();
        $pollMinutes = max(1, (int) config('v2ray.poll_minutes', 2));
        $onlineThreshold = $now->copy()->subMinutes($pollMinutes * 3);

        $servers = XuiServer::query()
            ->withCount(['inbounds', 'clients'])
            ->orderBy('priority')
            ->orderBy('name')
            ->get();

        $latestMetrics = XuiServerMetric::query()
            ->whereIn('xui_server_id', $servers->pluck('id')->all())
            ->orderByDesc('captured_at')
            ->orderByDesc('id')
            ->get()
            ->unique('xui_server_id')
            ->keyBy('xui_server_id');

        $health = $servers->map(function (XuiServer $server) use ($latestMetrics, $onlineThreshold): array {
            $metric = $latestMetrics->get($server->id);
            $online = $server->last_ok_at !== null
                && $server->last_ok_at->greaterThanOrEqualTo($onlineThreshold)
                && trim((string) ($server->last_error ?? '')) === '';

            return [
                'id' => (int) $server->id,
                'name' => (string) $server->name,
                'region' => $server->region,
                'enabled' => (bool) $server->is_enabled,
                'online' => $online,
                'cpu' => $metric?->cpu !== null ? (float) $metric->cpu : null,
                'ram' => $this->percentage($metric?->mem_used, $metric?->mem_total),
                'disk' => $this->percentage($metric?->disk_used, $metric?->disk_total),
                'uptime' => $this->formatUptime($metric?->uptime),
                'xray_state' => $metric?->xray_state ?: null,
                'inbounds' => (int) $server->inbounds_count,
                'clients' => (int) $server->clients_count,
                'last_sync' => $server->last_synced_at,
                'last_ok_at' => $server->last_ok_at,
                'last_error' => $server->last_error,
                'metric_at' => $metric?->captured_at,
            ];
        });

        $enabled = $health->where('enabled', true);
        $onlineServers = $enabled->where('online', true)->count();

        $v2rayAccounts = DB::table('accounts')->where('service_group', 'v2ray');
        $totalAccounts = (clone $v2rayAccounts)->count();
        $totalTraffic = (int) ((clone $v2rayAccounts)->sum('usage') ?? 0);
        $totalCapacity = (int) ((clone $v2rayAccounts)->sum('max_usage') ?? 0);

        $expiredAccounts = (clone $v2rayAccounts)
            ->whereNotNull('expire_date')
            ->where('expire_date', '<=', $now)
            ->count();

        $suspendedAccounts = (clone $v2rayAccounts)
            ->where('is_enabled', 0)
            ->where(fn ($query) => $query->whereNull('expire_date')->orWhere('expire_date', '>', $now))
            ->count();

        $activeAccounts = DB::table('accounts as a')
            ->join('xui_clients as c', 'c.account_id', '=', 'a.id')
            ->where('a.service_group', 'v2ray')
            ->where('a.is_enabled', 1)
            ->where('c.sync_state', 'active')
            ->where(fn ($query) => $query->whereNull('a.expire_date')->orWhere('a.expire_date', '>', $now))
            ->where(fn ($query) => $query->where('a.max_usage', '<=', 0)->orWhereColumn('a.usage', '<', 'a.max_usage'))
            ->distinct()
            ->count('a.id');

        $pendingFailedAccounts = DB::table('xui_clients')
            ->whereIn('sync_state', ['pending', 'error'])
            ->distinct()
            ->count('account_id');

        // financial has no account_id; the fulfilled store order is the only
        // durable link from a wallet debit to the V2Ray account it paid for.
        $sales = fn () => DB::table('financial as f')
            ->join('store_orders as o', 'o.id', '=', 'f.store_order_id')
            ->join('accounts as a', 'a.id', '=', 'o.account_id')
            ->where('a.service_group', 'v2ray')
            ->whereIn('f.type', ['minus', 'minus_amn'])
            ->where('f.approved', 1);

        $todaySales = (int) ($sales()
            ->whereBetween('f.created_at', [$now->copy()->startOfDay(), $now->copy()->endOfDay()])
            ->sum('f.price') ?? 0);

        $monthSales = (int) ($sales()
            ->whereBetween('f.created_at', [$now->copy()->startOfMonth(), $now->copy()])
            ->sum('f.price') ?? 0);

        $openAlertsCount = DB::table('xui_alerts')->whereNull('resolved_at')->count();
        $openAlerts = DB::table('xui_alerts as al')
            ->leftJoin('xui_servers as s', 's.id', '=', 'al.xui_server_id')
            ->leftJoin('accounts as a', 'a.id', '=', 'al.account_id')
            ->whereNull('al.resolved_at')
            ->orderByRaw("CASE al.severity WHEN 'critical' THEN 0 ELSE 1 END")
            ->orderByDesc('al.created_at')
            ->limit(10)
            ->get([
                'al.id',
                'al.type',
                'al.severity',
                'al.title',
                'al.message',
                'al.xui_server_id',
                'al.account_id',
                'al.created_at',
                's.name as server_name',
                'a.username as account_username',
            ]);

        $usageSeries = $this->usageSeries($now);

        return view('livewire.admin.v2ray.dashboard', [
            'health' => $health,
            'totalServers' => $servers->count(),
            'onlineServers' => $onlineServers,
            'offlineServers' => $enabled->count() - $onlineServers,
            'totalAccounts' => $totalAccounts,
            'activeAccounts' => $activeAccounts,
            'expiredAccounts' => $expiredAccounts,
            'suspendedAccounts' => $suspendedAccounts,
            'pendingFailedAccounts' => $pendingFailedAccounts,
            'totalTraffic' => $totalTraffic,
            'totalCapacity' => $totalCapacity,
            'todaySales' => $todaySales,
            'monthSales' => $monthSales,
            'openAlerts' => $openAlerts,
            'openAlertsCount' => $openAlertsCount,
            'usageSeries' => $usageSeries,
            'statusSeries' => [
                'labels' => ['فعال', 'منقضی', 'مسدود', 'در انتظار / خطا'],
                'values' => [$activeAccounts, $expiredAccounts, $suspendedAccounts, $pendingFailedAccounts],
            ],
        ]);
    }

    /** @return array<int, array{label:string, gb:float, bytes:int}> */
    private function usageSeries($now): array
    {
        $from = $now->copy()->subDays(13)->startOfDay();
        $rows = DB::table('xui_usage_snapshots')
            ->whereDate('date', '>=', $from->toDateString())
            ->selectRaw('DATE(date) as day, SUM(up + down) as total_usage')
            ->groupBy('day')
            ->get()
            ->keyBy('day');

        $series = [];
        for ($i = 0; $i < 14; $i++) {
            $day = $from->copy()->addDays($i);
            $key = $day->toDateString();
            $bytes = (int) ($rows->get($key)->total_usage ?? 0);
            $series[] = [
                'label' => Jalalian::fromCarbon($day)->format('m/d'),
                'gb' => round($bytes / Units::BYTES_PER_GB, 2),
                'bytes' => $bytes,
            ];
        }

        return $series;
    }

    private function percentage(int|float|string|null $used, int|float|string|null $total): ?float
    {
        if ($used === null || $total === null || (float) $total <= 0) {
            return null;
        }

        return round(min(100, max(0, ((float) $used / (float) $total) * 100)), 1);
    }

    private function formatUptime(int|string|null $seconds): ?string
    {
        if ($seconds === null) {
            return null;
        }

        $seconds = (int) $seconds;
        if ($seconds <= 0) {
            return null; // 3x-ui reports 0 when the metric is unavailable.
        }

        if ($seconds < 3600) {
            return intdiv($seconds, 60).' دقیقه';
        }

        if ($seconds < 86400) {
            return intdiv($seconds, 3600).' ساعت '.intdiv($seconds % 3600, 60).' دقیقه';
        }

        return intdiv($seconds, 86400).' روز '.intdiv($seconds % 86400, 3600).' ساعت';
    }
}
