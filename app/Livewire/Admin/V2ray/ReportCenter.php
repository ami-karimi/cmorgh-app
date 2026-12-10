<?php

namespace App\Livewire\Admin\V2ray;

use App\Modules\V2ray\Models\XuiClient;
use App\Modules\V2ray\Models\XuiOperation;
use App\Modules\V2ray\Models\XuiServer;
use App\Modules\V2ray\Models\XuiUsageSnapshot;
use App\Modules\V2ray\Support\Units;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Title('گزارش‌های V2Ray | همراه سیمرغ')]
#[Layout('layouts.admin')]
class ReportCenter extends Component
{
    public string $tab = 'sales';

    public function mount(): void
    {
        Gate::authorize('v2ray.reports.view');
    }

    public function setTab(string $tab): void
    {
        if (in_array($tab, ['sales', 'usage', 'errors', 'sync'], true)) {
            $this->tab = $tab;
        }
    }

    public function render(): mixed
    {
        $data = match ($this->tab) {
            'usage' => $this->usageData(),
            'errors' => $this->errorData(),
            'sync' => $this->syncData(),
            default => $this->salesData(),
        };

        return view('livewire.admin.v2ray.report-center', array_merge($data, ['tab' => $this->tab]));
    }

    private function salesData(): array
    {
        $base = DB::table('store_orders')
            ->join('groups', 'groups.id', '=', 'store_orders.group_id')
            ->where('groups.service_group', 'v2ray');

        $today = (clone $base)->whereNotNull('store_orders.paid_at')
            ->where('store_orders.paid_at', '>=', now()->startOfDay())->sum('store_orders.price');
        $month = (clone $base)->whereNotNull('store_orders.paid_at')
            ->where('store_orders.paid_at', '>=', now()->startOfMonth())->sum('store_orders.price');

        $orders = (clone $base)
            ->select('store_orders.id', 'store_orders.price', 'store_orders.status', 'store_orders.paid_at', 'store_orders.created_at', 'groups.name as group_name')
            ->orderByDesc('store_orders.id')
            ->limit(50)
            ->get();

        $newServices = DB::table('accounts')->where('service_group', 'v2ray')
            ->where('created_at', '>=', now()->subDays(30))->count();

        return [
            'todaySales' => (int) $today,
            'monthSales' => (int) $month,
            'orders' => $orders,
            'newServices' => $newServices,
        ];
    }

    private function usageData(): array
    {
        $accounts = DB::table('accounts')
            ->where('service_group', 'v2ray')
            ->orderByDesc('usage')
            ->limit(20)
            ->get(['id', 'username', 'usage', 'max_usage'])
            ->map(fn ($row) => [
                'id' => $row->id,
                'username' => $row->username,
                'usage_label' => Units::formatBytes((int) $row->usage),
                'max_label' => (int) $row->max_usage > 0 ? Units::formatBytes((int) $row->max_usage) : 'نامحدود',
                'percent' => (int) $row->max_usage > 0 ? min(100, round(($row->usage / $row->max_usage) * 100)) : 0,
            ]);

        $series = XuiUsageSnapshot::query()
            ->where('date', '>=', now()->subDays(30)->toDateString())
            ->get()
            ->groupBy(fn (XuiUsageSnapshot $row) => $row->date->toDateString())
            ->map(fn ($rows) => (int) $rows->sum(fn ($r) => $r->up + $r->down))
            ->sortKeys();

        $max = max(1, (int) ($series->max() ?? 1));
        $total = (int) DB::table('accounts')->where('service_group', 'v2ray')->sum('usage');

        return [
            'topAccounts' => $accounts,
            'series' => $series,
            'seriesMax' => $max,
            'totalUsage' => $total,
        ];
    }

    private function errorData(): array
    {
        $operations = XuiOperation::query()
            ->where('status', 'failed')
            ->orderByDesc('id')
            ->limit(50)
            ->get();

        $brokenClients = XuiClient::query()
            ->with(['account:id,username', 'server:id,name'])
            ->whereIn('sync_state', ['error', 'deleted'])
            ->orderByDesc('last_synced_at')
            ->limit(50)
            ->get();

        return [
            'operations' => $operations,
            'brokenClients' => $brokenClients,
        ];
    }

    private function syncData(): array
    {
        $servers = XuiServer::query()
            ->withCount([
                'inbounds',
                'clients',
                'clients as active_clients' => fn ($q) => $q->where('sync_state', 'active'),
                'clients as error_clients' => fn ($q) => $q->where('sync_state', 'error'),
            ])
            ->orderBy('priority')
            ->get();

        return ['servers' => $servers];
    }
}
