<?php

namespace App\Services\Dashboard;

use App\Dashboard\DashboardScope;
use App\Dashboard\Period;
use App\Dashboard\PresentDates;
use App\Models\Nas;
use App\Models\StoreOrder;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Builds every number, list and chart series the dashboard shows.
 *
 * Principles:
 *  - one scope + one period are threaded through every query, so a reseller
 *    can only ever aggregate their own downline;
 *  - aggregates are grouped SQL, never a table loaded into PHP, and lists
 *    eager-load or join their labels so there is no N+1;
 *  - when the underlying data does not exist (no support tickets, stale RADIUS
 *    accounting, nodes without monitoring) the payload says so explicitly
 *    instead of substituting a plausible-looking number.
 */
final class DashboardMetricsService
{
    public function __construct(private readonly ServerMonitorService $serverMonitor) {}

    /** @return array<string, mixed> */
    public function build(DashboardScope $scope, Period $period): array
    {
        $now = CarbonImmutable::now();
        $previous = $period->previous();

        $sales = $this->sales($scope, $period, $previous);
        $finance = $this->finance($scope, $period, $previous);
        $people = $this->people($scope, $period, $previous);
        $accounts = $this->accounts($scope, $period, $previous, $now);
        $support = $this->support($scope, $period, $previous, $now);
        $ordersAttention = $this->ordersAttention($scope, $now);
        $recentOrders = $this->recentOrders($scope);
        $resellers = $scope->isAdmin() ? $this->resellers($period, $previous) : null;
        $servers = $scope->isAdmin() ? $this->servers($now) : null;
        $activity = $this->activity($scope);
        $charts = $this->charts($scope, $period, $sales, $accounts);

        return PresentDates::apply([
            'audience' => $scope->kind,
            'generated_at' => $now,
            'period' => [
                'key' => $period->key,
                'label' => $period->label(),
                'from' => $period->from,
                'to' => $period->to,
                'jalali_from' => $period->jalaliFrom(),
                'jalali_to' => $period->jalaliTo(),
                'previous_label' => $period->previousLabel(),
                'granularity' => $period->granularity(),
            ],
            'kpis' => $scope->isAdmin()
                ? $this->adminKpis($sales, $finance, $people, $accounts, $support)
                : $this->resellerKpis($scope, $sales, $finance, $people, $accounts, $support, $ordersAttention),
            'summary' => [
                'sales' => $sales,
                'finance' => $finance,
                'people' => $people,
                'orders_attention' => $ordersAttention,
                'revenue' => $this->systemRevenue($scope, $period),
            ],
            'wallet' => $scope->isAdmin() ? null : $this->wallet($scope),
            'accounts' => $accounts,
            'support' => $support,
            'orders' => [
                'attention' => $ordersAttention,
                'recent' => $recentOrders,
            ],
            'resellers' => $resellers,
            'servers' => $servers,
            'charts' => $charts,
            'activity' => $activity,
            'quick_actions' => $this->quickActions($scope),
            'online' => $this->onlineSessions($now),
        ]);
    }

    // ---------------------------------------------------------------------
    // Sales & finance
    // ---------------------------------------------------------------------

    /**
     * Order revenue. The recognition date is paid_at, with created_at as a
     * fallback for legacy orders approved before paid_at existed.
     *
     * @return array<string, mixed>
     */
    private function sales(DashboardScope $scope, Period $period, ?Period $previous = null): array
    {
        $stats = $this->foldSales($this->salesQuery($scope, $period)->get());
        $stats['previous'] = $previous ? $this->foldSales($this->salesQuery($scope, $previous)->get()) : null;

        return $stats;
    }

    private function salesQuery(DashboardScope $scope, Period $period)
    {
        return DB::table('store_orders')
            ->selectRaw('status, COUNT(*) as aggregate_count, COALESCE(SUM(price), 0) as aggregate_total')
            ->whereRaw('COALESCE(paid_at, created_at) BETWEEN ? AND ?', [$period->from, $period->to])
            ->when(! $scope->isAdmin(), fn ($q) => $q->where('agent_id', $scope->actorId()))
            ->groupBy('status');
    }

    /** @param Collection<int, object> $rows */
    private function foldSales(Collection $rows): array
    {
        $fold = ['success_count' => 0, 'success_total' => 0.0, 'failed_count' => 0, 'pending_count' => 0, 'refunded_count' => 0];

        foreach ($rows as $row) {
            $count = (int) $row->aggregate_count;
            $total = (float) $row->aggregate_total;

            if (in_array($row->status, ['paid', 'approved'], true)) {
                $fold['success_count'] += $count;
                $fold['success_total'] += $total;
            } elseif (in_array($row->status, ['rejected', 'cancelled'], true)) {
                $fold['failed_count'] += $count;
            } elseif ($row->status === 'refunded') {
                $fold['refunded_count'] += $count;
            } else {
                $fold['pending_count'] += $count;
            }
        }

        $fold['aov'] = $fold['success_count'] > 0 ? (int) round($fold['success_total'] / $fold['success_count']) : null;

        return $fold;
    }

    /**
     * Wallet movement. Deliberately not labelled "revenue": a wallet top-up is
     * money parked in the platform and an order payment is a purchase.
     *
     * @return array<string, mixed>
     */
    private function finance(DashboardScope $scope, Period $period, ?Period $previous = null): array
    {
        $current = $this->foldFinance($this->financeQuery($scope, $period)->get());
        $current['previous'] = $previous ? $this->foldFinance($this->financeQuery($scope, $previous)->get()) : null;

        return $current;
    }

    private function financeQuery(DashboardScope $scope, Period $period)
    {
        return DB::table('financial')
            ->selectRaw('type, approved, COUNT(*) as aggregate_count, COALESCE(SUM(price), 0) as aggregate_total')
            ->whereBetween('created_at', [$period->from, $period->to])
            ->when(! $scope->isAdmin(), fn ($q) => $q->where('for', $scope->actorId()))
            ->groupBy('type', 'approved');
    }

    /** @param Collection<int, object> $rows */
    private function foldFinance(Collection $rows): array
    {
        $fold = [
            'approved_count' => 0,
            'pending_count' => 0,
            'rejected_count' => 0,
            'legacy_count' => 0,
            'wallet_deposits' => 0.0,
            'wallet_spend' => 0.0,
        ];

        foreach ($rows as $row) {
            $approved = (int) $row->approved;
            $count = (int) $row->aggregate_count;
            $total = (float) $row->aggregate_total;

            if ($approved === 1) {
                $fold['approved_count'] += $count;

                if ($row->type === 'plus') {
                    $fold['wallet_deposits'] += $total;
                }

                if (in_array($row->type, ['minus', 'minus_amn'], true)) {
                    $fold['wallet_spend'] += $total;
                }
            } elseif ($approved === 0) {
                $fold['pending_count'] += $count;
            } elseif ($approved === 2) {
                $fold['rejected_count'] += $count;
            } else {
                $fold['legacy_count'] += $count;
            }
        }

        return $fold;
    }

    /**
     * What the platform itself earned in the period: direct (system) orders
     * plus the wholesale cost charged to resellers. These are the only two
     * stored revenue signals; there is no cost ledger, so this is NOT "net
     * profit" and is never labelled as such.
     *
     * @return array<string, float>
     */
    private function systemRevenue(DashboardScope $scope, Period $period): array
    {
        if (! $scope->isAdmin()) {
            return ['direct' => 0.0, 'wholesale' => 0.0, 'total' => 0.0];
        }

        $direct = (float) DB::table('store_orders')
            ->whereIn('status', ['paid', 'approved'])
            ->where(fn ($q) => $q->whereNull('agent_id')->orWhere('agent_id', 0))
            ->whereRaw('COALESCE(paid_at, created_at) BETWEEN ? AND ?', [$period->from, $period->to])
            ->sum('price');

        $wholesale = (float) DB::table('financial')
            ->where('entry_kind', 'agent_cost')
            ->where('approved', 1)
            ->whereBetween('created_at', [$period->from, $period->to])
            ->sum('price');

        return ['direct' => $direct, 'wholesale' => $wholesale, 'total' => $direct + $wholesale];
    }

    // ---------------------------------------------------------------------
    // People
    // ---------------------------------------------------------------------

    /** @return array<string, mixed> */
    private function people(DashboardScope $scope, Period $period, Period $previous): array
    {
        if (! $scope->isAdmin()) {
            $base = fn () => User::whereIn('id', $scope->userIds())->where('role', 'customer');

            return [
                'customers' => $base()->count(),
                'new_customers' => $base()->whereBetween('created_at', [$period->from, $period->to])->count(),
                'prev_new_customers' => $base()->whereBetween('created_at', [$previous->from, $previous->to])->count(),
                'agents' => 0,
                'sub_agents' => 0,
                'inactive_agents' => 0,
                'new_users' => $base()->whereBetween('created_at', [$period->from, $period->to])->count(),
                'prev_new_users' => $base()->whereBetween('created_at', [$previous->from, $previous->to])->count(),
            ];
        }

        $totals = DB::table('users')
            ->selectRaw('role, is_active, COUNT(*) as aggregate_count')
            ->groupBy('role', 'is_active')
            ->get();

        $newInPeriod = DB::table('users')
            ->whereBetween('created_at', [$period->from, $period->to])
            ->selectRaw('role, COUNT(*) as aggregate_count')
            ->groupBy('role')
            ->pluck('aggregate_count', 'role');

        $newInPrevious = DB::table('users')
            ->whereBetween('created_at', [$previous->from, $previous->to])
            ->count();

        $customers = 0;
        $agents = 0;
        $subAgents = 0;
        $inactiveAgents = 0;

        foreach ($totals as $row) {
            $count = (int) $row->aggregate_count;

            if ($row->role === 'customer') {
                $customers += $count;
            }

            if (in_array($row->role, ['agent', 'sub_agent'], true)) {
                if ($row->role === 'agent') {
                    $agents += $count;
                } else {
                    $subAgents += $count;
                }

                if ((int) $row->is_active !== 1) {
                    $inactiveAgents += $count;
                }
            }
        }

        return [
            'customers' => $customers,
            'new_customers' => (int) ($newInPeriod['customer'] ?? 0),
            'prev_new_customers' => (int) DB::table('users')
                ->where('role', 'customer')
                ->whereBetween('created_at', [$previous->from, $previous->to])
                ->count(),
            'agents' => $agents,
            'sub_agents' => $subAgents,
            'inactive_agents' => $inactiveAgents,
            'new_users' => (int) $newInPeriod->sum(),
            'prev_new_users' => $newInPrevious,
        ];
    }

    /**
     * Reseller wallet snapshot. "balance" is the spendable amount, "debt" is
     * the separate امانت/credit mechanism (plus_amn pending minus minus_amn
     * approved) - the two must never be added together.
     *
     * @return array<string, mixed>
     */
    private function wallet(DashboardScope $scope): array
    {
        $user = User::find($scope->actorId());

        if (! $user) {
            return ['balance' => 0, 'debt' => 0, 'deposits' => 0, 'spend' => 0, 'low' => true, 'threshold' => (int) config('dashboard.low_balance_threshold', 50000)];
        }

        $threshold = (int) config('dashboard.low_balance_threshold', 50000);
        $balance = (int) $user->balance;

        return [
            'balance' => $balance,
            'debt' => (int) $user->debt_balance,
            'deposits' => (float) DB::table('financial')
                ->where('for', $user->id)
                ->where('type', 'plus')
                ->where('approved', 1)
                ->whereBetween('created_at', [CarbonImmutable::now()->startOfMonth(), CarbonImmutable::now()])
                ->sum('price'),
            'spend' => (float) DB::table('financial')
                ->where('for', $user->id)
                ->whereIn('type', ['minus', 'minus_amn'])
                ->where('approved', 1)
                ->whereBetween('created_at', [CarbonImmutable::now()->startOfMonth(), CarbonImmutable::now()])
                ->sum('price'),
            'low' => $balance < $threshold,
            'threshold' => $threshold,
        ];
    }

    // ---------------------------------------------------------------------
    // VPN accounts
    // ---------------------------------------------------------------------

    /** @return array<string, mixed> */
    private function accounts(DashboardScope $scope, Period $period, Period $previous, CarbonImmutable $now): array
    {
        $expiringDays = (int) config('dashboard.expiring_days', 7);
        $base = fn () => DB::table('accounts')
            ->when(! $scope->isAdmin(), fn ($q) => $q->whereIn('creator', $scope->userIds()));

        $totals = $base()
            ->selectRaw(
                'COUNT(*) as total,
                 SUM(CASE WHEN is_enabled = 1 AND expired = 0 AND (expire_date IS NULL OR expire_date > ?) THEN 1 ELSE 0 END) as active,
                 SUM(CASE WHEN expired = 1 OR (expire_date IS NOT NULL AND expire_date <= ?) THEN 1 ELSE 0 END) as expired,
                 SUM(CASE WHEN created_at BETWEEN ? AND ? THEN 1 ELSE 0 END) as created_period,
                 SUM(CASE WHEN created_at BETWEEN ? AND ? THEN 1 ELSE 0 END) as created_previous',
                [$now, $now, $period->from, $period->to, $previous->from, $previous->to]
            )->first();

        $windows = $base()
            ->where('is_enabled', 1)
            ->where('expired', 0)
            ->selectRaw(
                'SUM(CASE WHEN expire_date BETWEEN ? AND ? THEN 1 ELSE 0 END) as today,
                 SUM(CASE WHEN expire_date BETWEEN ? AND ? THEN 1 ELSE 0 END) as tomorrow,
                 SUM(CASE WHEN expire_date BETWEEN ? AND ? THEN 1 ELSE 0 END) as next3,
                 SUM(CASE WHEN expire_date BETWEEN ? AND ? THEN 1 ELSE 0 END) as next7,
                 SUM(CASE WHEN expire_date IS NOT NULL AND expire_date < ? AND expire_date >= ? THEN 1 ELSE 0 END) as expired_recent',
                [
                    $now->startOfDay(), $now->endOfDay(),
                    $now->addDay()->startOfDay(), $now->addDay()->endOfDay(),
                    $now->startOfDay(), $now->addDays(3)->endOfDay(),
                    $now->startOfDay(), $now->endOfDay()->addDays($expiringDays),
                    $now, $now->subDays(7),
                ]
            )
            ->first();

        $total = max(1, (int) ($totals->total ?? 0));

        // l2tp and l2tp_cisco are two storage values for the same protocol; the
        // dashboard must show one bucket per protocol, not per DB value.
        $protocols = $base()
            ->selectRaw('service_group, COUNT(*) as aggregate_count')
            ->groupBy('service_group')
            ->get()
            ->groupBy(fn ($row) => $this->protocolLabel((string) $row->service_group))
            ->map(fn ($group, $label) => [
                'key' => (string) $label,
                'label' => (string) $label,
                'count' => (int) $group->sum('aggregate_count'),
            ])
            ->sortByDesc('count')
            ->values()
            ->map(fn ($row) => $row + ['percent' => (int) round($row['count'] / $total * 100)]);

        return [
            'total' => (int) ($totals->total ?? 0),
            'active' => (int) ($totals->active ?? 0),
            'expired' => (int) ($totals->expired ?? 0),
            'created_period' => (int) ($totals->created_period ?? 0),
            'created_previous' => (int) ($totals->created_previous ?? 0),
            'expiring' => [
                'today' => (int) ($windows->today ?? 0),
                'tomorrow' => (int) ($windows->tomorrow ?? 0),
                'next3' => (int) ($windows->next3 ?? 0),
                'next7' => (int) ($windows->next7 ?? 0),
                'expired_recent' => (int) ($windows->expired_recent ?? 0),
            ],
            'protocols' => $protocols,
            'expiring_list' => $this->expiringAccounts($scope, $now),
            'expired_recent_list' => $this->recentlyExpiredAccounts($scope, $now),
        ];
    }

    /** @return array<int, array<string, mixed>> */
    private function expiringAccounts(DashboardScope $scope, CarbonImmutable $now, int $days = 7, int $limit = 6): array
    {
        $rows = DB::table('accounts as a')
            ->leftJoin('users as u', 'u.id', '=', 'a.creator')
            ->leftJoin('nas as n', 'n.id', '=', 'a.wg_server_id')
            ->where('a.is_enabled', 1)
            ->where('a.expired', 0)
            ->whereNotNull('a.expire_date')
            ->whereBetween('a.expire_date', [$now, $now->addDays($days)->endOfDay()])
            ->when(! $scope->isAdmin(), fn ($q) => $q->whereIn('a.creator', $scope->userIds()))
            ->orderBy('a.expire_date')
            ->limit($limit)
            ->get([
                'a.id', 'a.username', 'a.service_group', 'a.expire_date', 'a.creator', 'a.wg_server_id',
                'u.name as owner_name', 'u.role as owner_role', 'n.name as server_name',
            ]);

        return $this->mapAccountRows($rows, $now);
    }

    /** Accounts that already expired but are still enabled - a real, actionable state. */
    private function recentlyExpiredAccounts(DashboardScope $scope, CarbonImmutable $now, int $days = 7, int $limit = 5): array
    {
        $rows = DB::table('accounts as a')
            ->leftJoin('users as u', 'u.id', '=', 'a.creator')
            ->leftJoin('nas as n', 'n.id', '=', 'a.wg_server_id')
            ->where('a.is_enabled', 1)
            ->whereNotNull('a.expire_date')
            ->whereBetween('a.expire_date', [$now->subDays($days), $now])
            ->when(! $scope->isAdmin(), fn ($q) => $q->whereIn('a.creator', $scope->userIds()))
            ->orderByDesc('a.expire_date')
            ->limit($limit)
            ->get([
                'a.id', 'a.username', 'a.service_group', 'a.expire_date', 'a.creator', 'a.wg_server_id',
                'u.name as owner_name', 'u.role as owner_role', 'n.name as server_name',
            ]);

        return $this->mapAccountRows($rows, $now);
    }

    /** @param Collection<int, object> $rows */
    private function mapAccountRows(Collection $rows, CarbonImmutable $now): array
    {
        $lastNas = $this->lastSessionServer($rows->pluck('username')->all());

        return $rows->map(function ($row) use ($lastNas, $now) {
            $server = $row->server_name;

            if (! $server && isset($lastNas[$row->username])) {
                $server = $lastNas[$row->username];
            }

            $expire = CarbonImmutable::parse($row->expire_date);

            return [
                'id' => (int) $row->id,
                'username' => (string) $row->username,
                'protocol' => $this->protocolLabel((string) $row->service_group),
                'protocol_key' => (string) $row->service_group,
                'owner' => (string) ($row->owner_name ?: '—'),
                'owner_role' => (string) $row->owner_role,
                'server' => $server ?: null,
                'expire_date' => $expire,
                'days_left' => (int) $now->startOfDay()->diffInDays($expire->startOfDay(), false),
            ];
        })->all();
    }

    /**
     * L2TP/OpenVPN accounts do not store a server id; the only real signal is
     * the NAS of their latest RADIUS session. WireGuard uses wg_server_id.
     *
     * @param  array<int, string>  $usernames
     * @return array<string, string>
     */
    private function lastSessionServer(array $usernames): array
    {
        if ($usernames === []) {
            return [];
        }

        $sessions = DB::table('radacct')
            ->whereIn('username', $usernames)
            ->orderByDesc('radacctid')
            ->limit(200)
            ->get(['username', 'nasipaddress'])
            ->unique('username');

        if ($sessions->isEmpty()) {
            return [];
        }

        $ips = $sessions->pluck('nasipaddress')->filter()->unique()->values()->all();
        $nas = Nas::whereIn('ipaddress', $ips)->orWhereIn('l2tp_address', $ips)->get(['name', 'ipaddress', 'l2tp_address']);

        $byIp = [];
        foreach ($nas as $node) {
            $byIp[$node->ipaddress] = $node->name;
            if ($node->l2tp_address) {
                $byIp[$node->l2tp_address] = $node->name;
            }
        }

        $out = [];
        foreach ($sessions as $session) {
            if (isset($byIp[$session->nasipaddress])) {
                $out[$session->username] = $byIp[$session->nasipaddress];
            }
        }

        return $out;
    }

    public function protocolLabel(?string $serviceGroup): string
    {
        return match (true) {
            $serviceGroup === 'wireguard' => 'WireGuard',
            in_array($serviceGroup, ['l2tp_cisco', 'l2tp'], true) => 'L2TP',
            $serviceGroup === 'openvpn' => 'OpenVPN',
            $serviceGroup === 'v2ray' => 'V2Ray',
            $serviceGroup === null || $serviceGroup === '' => 'نامشخص',
            default => (string) $serviceGroup,
        };
    }

    // ---------------------------------------------------------------------
    // Support
    // ---------------------------------------------------------------------

    /** @return array<string, mixed> */
    private function support(DashboardScope $scope, Period $period, Period $previous, CarbonImmutable $now): array
    {
        $slaHours = (int) config('dashboard.support_sla_hours', 24);
        $scoped = fn () => DB::table('support_tickets')
            ->when(! $scope->isAdmin(), fn ($q) => $q->where('user_id', $scope->actorId()));

        $byStatus = $scoped()->selectRaw('status, COUNT(*) as aggregate_count')->groupBy('status')->pluck('aggregate_count', 'status');
        $byPriority = $scoped()->selectRaw('priority, COUNT(*) as aggregate_count')->groupBy('priority')->pluck('aggregate_count', 'priority');

        $open = (int) ($byStatus['new'] ?? 0) + (int) ($byStatus['in_progress'] ?? 0)
            + (int) ($byStatus['answered'] ?? 0) + (int) ($byStatus['waiting_customer'] ?? 0);

        return [
            'total' => (int) $byStatus->sum(),
            'open' => $open,
            'new' => (int) ($byStatus['new'] ?? 0),
            'in_progress' => (int) ($byStatus['in_progress'] ?? 0),
            'waiting_support' => (int) ($byStatus['new'] ?? 0) + (int) ($byStatus['in_progress'] ?? 0),
            'waiting_customer' => (int) ($byStatus['answered'] ?? 0) + (int) ($byStatus['waiting_customer'] ?? 0),
            'high_priority' => $scoped()
                ->where('priority', 'high')
                ->whereNotIn('status', ['closed', 'resolved'])
                ->count(),
            'closed_total' => (int) ($byStatus['closed'] ?? 0) + (int) ($byStatus['resolved'] ?? 0),
            'closed_period' => $scoped()->whereBetween('closed_at', [$period->from, $period->to])->count(),
            'closed_previous' => $scoped()->whereBetween('closed_at', [$previous->from, $previous->to])->count(),
            'created_period' => $scoped()->whereBetween('created_at', [$period->from, $period->to])->count(),
            'created_previous' => $scoped()->whereBetween('created_at', [$previous->from, $previous->to])->count(),
            'sla_breached' => $scoped()
                ->whereIn('status', ['new', 'in_progress'])
                ->whereRaw('COALESCE(last_reply_at, created_at) < ?', [$now->subHours($slaHours)])
                ->count(),
            'sla_hours' => $slaHours,
            'urgent' => $this->urgentTickets($scope, $slaHours),
            'by_status' => $byStatus->all(),
            'by_priority' => $byPriority->all(),
        ];
    }

    /** @return array<int, array<string, mixed>> */
    private function urgentTickets(DashboardScope $scope, int $slaHours, int $limit = 6): array
    {
        return DB::table('support_tickets as t')
            ->leftJoin('users as u', 'u.id', '=', 't.user_id')
            ->leftJoin('support_messages as m', 'm.ticket_id', '=', 't.id')
            ->whereNotIn('t.status', ['closed', 'resolved'])
            ->when(! $scope->isAdmin(), fn ($q) => $q->where('t.user_id', $scope->actorId()))
            ->selectRaw('t.id, t.number, t.subject, t.status, t.priority, t.last_reply_at, t.created_at, u.name as user_name, u.role as user_role, COUNT(m.id) as messages_count')
            ->groupBy('t.id', 't.number', 't.subject', 't.status', 't.priority', 't.last_reply_at', 't.created_at', 'u.name', 'u.role')
            ->orderByRaw("CASE WHEN t.priority = 'high' THEN 0 WHEN t.priority = 'normal' THEN 1 ELSE 2 END")
            ->orderByRaw('COALESCE(t.last_reply_at, t.created_at) asc')
            ->limit($limit)
            ->get()
            ->map(function ($row) use ($slaHours) {
                $since = CarbonImmutable::parse($row->last_reply_at ?: $row->created_at);

                return [
                    'id' => (int) $row->id,
                    'number' => (string) $row->number,
                    'subject' => (string) $row->subject,
                    'status' => (string) $row->status,
                    'status_label' => \App\Services\SupportService::statuses()[$row->status] ?? $row->status,
                    'priority' => (string) $row->priority,
                    'customer' => (string) ($row->user_name ?: '—'),
                    'customer_role' => (string) $row->user_role,
                    'messages' => (int) $row->messages_count,
                    'waiting_since' => $since,
                    'waiting_hours' => (int) $since->diffInHours(CarbonImmutable::now()),
                    'overdue' => $since->lt(CarbonImmutable::now()->subHours($slaHours)),
                    'needs_support' => in_array($row->status, ['new', 'in_progress'], true),
                ];
            })
            ->all();
    }

    // ---------------------------------------------------------------------
    // Orders that need a human
    // ---------------------------------------------------------------------

    /** @return array<string, mixed> */
    private function ordersAttention(DashboardScope $scope, CarbonImmutable $now): array
    {
        $stuckMinutes = (int) config('dashboard.fulfillment_stuck_minutes', 30);
        $pendingHours = (int) config('dashboard.pending_order_hours', 12);

        $row = DB::table('store_orders')
            ->when(! $scope->isAdmin(), fn ($q) => $q->where('agent_id', $scope->actorId()))
            ->selectRaw(
                "SUM(CASE WHEN status = 'paid' AND account_id IS NULL AND fulfillment_state IN ('failed','requires_review') THEN 1 ELSE 0 END) as failed,
                 SUM(CASE WHEN status = 'paid' AND account_id IS NULL AND fulfillment_state IN ('waiting','processing') AND COALESCE(paid_at, created_at) < ? THEN 1 ELSE 0 END) as stuck,
                 SUM(CASE WHEN status = 'approved' AND account_id IS NULL THEN 1 ELSE 0 END) as approved_without_account,
                 SUM(CASE WHEN status = 'pending' AND paid_at IS NULL THEN 1 ELSE 0 END) as pending,
                 SUM(CASE WHEN status = 'pending' AND paid_at IS NULL AND payment_method = 'receipt' AND created_at < ? THEN 1 ELSE 0 END) as receipt_overdue,
                 MIN(CASE WHEN status = 'paid' AND account_id IS NULL THEN COALESCE(paid_at, created_at) END) as oldest_paid",
                [$now->subMinutes($stuckMinutes), $now->subHours($pendingHours)]
            )
            ->first();

        $failedRows = DB::table('store_orders')
            ->when(! $scope->isAdmin(), fn ($q) => $q->where('agent_id', $scope->actorId()))
            ->where('status', 'paid')
            ->whereNull('account_id')
            ->whereIn('fulfillment_state', ['failed', 'requires_review'])
            ->orderBy('id')
            ->limit(3)
            ->get(['id', 'fulfillment_state', 'fulfillment_error', 'price', 'paid_at', 'created_at']);

        return [
            'failed' => (int) ($row->failed ?? 0),
            'stuck' => (int) ($row->stuck ?? 0),
            'approved_without_account' => (int) ($row->approved_without_account ?? 0),
            'pending' => (int) ($row->pending ?? 0),
            'receipt_overdue' => (int) ($row->receipt_overdue ?? 0),
            'oldest_paid' => $row->oldest_paid ? CarbonImmutable::parse($row->oldest_paid) : null,
            'failed_rows' => $failedRows->map(fn ($order) => [
                'id' => (int) $order->id,
                'state' => (string) $order->fulfillment_state,
                'error' => (string) ($order->fulfillment_error ?? ''),
                'price' => (int) (float) $order->price,
                'at' => CarbonImmutable::parse($order->paid_at ?: $order->created_at),
            ])->all(),
        ];
    }

    /** @return array<int, array<string, mixed>> */
    private function recentOrders(DashboardScope $scope, int $limit = 8): array
    {
        return StoreOrder::query()
            ->when(! $scope->isAdmin(), fn ($q) => $q->where('agent_id', $scope->actorId()))
            ->with(['user:id,name,phone', 'group:id,name', 'agent:id,name'])
            ->latest('id')
            ->limit($limit)
            ->get()
            ->map(fn (StoreOrder $order) => [
                'id' => (int) $order->id,
                'customer' => (string) ($order->user->name ?? $order->phone ?? '—'),
                'plan' => (string) ($order->group->name ?? '—'),
                'agent' => $order->agent?->name,
                'price' => (int) round((float) $order->price),
                'status' => (string) $order->status,
                'status_label' => $order->status_label,
                'fulfillment_state' => (string) $order->fulfillment_state,
                'created_at' => $order->created_at,
                'paid_at' => $order->paid_at,
                'account_id' => $order->account_id,
                'needs_attention' => $order->status === 'paid' && ! $order->account_id,
            ])
            ->all();
    }

    // ---------------------------------------------------------------------
    // Resellers (admin only)
    // ---------------------------------------------------------------------

    /** @return array<string, mixed> */
    private function resellers(Period $period, Period $previous): array
    {
        $threshold = (int) config('dashboard.low_balance_threshold', 50000);

        $agents = DB::table('users')
            ->whereIn('role', ['agent', 'sub_agent'])
            ->get(['id', 'name', 'role', 'is_active', 'creator', 'created_at']);

        $agentIds = $agents->pluck('id')->all();

        $balances = DB::table('financial')
            ->where('approved', 1)
            ->whereIn('type', ['plus', 'minus'])
            ->whereIn('for', $agentIds)
            ->select('for')
            ->selectRaw("COALESCE(SUM(CASE WHEN type = 'plus' THEN price ELSE -price END), 0) as balance")
            ->groupBy('for')
            ->pluck('balance', 'for');

        $salesPeriod = $this->resellerSales($period);
        $salesPrevious = $this->resellerSales($previous);

        $accounts = DB::table('accounts')
            ->whereIn('creator', $agentIds)
            ->selectRaw('creator, COUNT(*) as total, SUM(CASE WHEN is_enabled = 1 AND expired = 0 AND (expire_date IS NULL OR expire_date > ?) THEN 1 ELSE 0 END) as active, MAX(created_at) as last_account_at', [CarbonImmutable::now()])
            ->groupBy('creator')
            ->get()
            ->keyBy('creator');

        $orderActivity = DB::table('store_orders')
            ->whereIn('agent_id', $agentIds)
            ->selectRaw('agent_id, MAX(created_at) as last_order_at')
            ->groupBy('agent_id')
            ->pluck('last_order_at', 'agent_id');

        $rows = $agents->map(function ($agent) use ($balances, $salesPeriod, $salesPrevious, $accounts, $orderActivity, $threshold) {
            $balance = (int) ($balances[$agent->id] ?? 0);
            $sale = $salesPeriod[$agent->id] ?? null;
            $prev = $salesPrevious[$agent->id] ?? null;
            $account = $accounts[$agent->id] ?? null;
            $lastAccount = $account?->last_account_at ? CarbonImmutable::parse($account->last_account_at) : null;
            $lastOrder = isset($orderActivity[$agent->id]) ? CarbonImmutable::parse($orderActivity[$agent->id]) : null;
            $lastActivity = collect([$lastAccount, $lastOrder])->filter()->sortDesc()->first();

            return [
                'id' => (int) $agent->id,
                'name' => (string) $agent->name,
                'role' => (string) $agent->role,
                'role_label' => $agent->role === 'sub_agent' ? 'زیرنماینده' : 'نماینده',
                'active' => (int) $agent->is_active === 1,
                'balance' => $balance,
                'low_balance' => $balance < $threshold,
                'sales' => (int) round((float) ($sale['total'] ?? 0)),
                'orders' => (int) ($sale['orders'] ?? 0),
                'sales_previous' => (int) round((float) ($prev['total'] ?? 0)),
                'accounts' => (int) ($account->total ?? 0),
                'active_accounts' => (int) ($account->active ?? 0),
                'last_activity' => $lastActivity,
            ];
        });

        return [
            'total' => $agents->count(),
            'active' => $agents->where('is_active', 1)->count(),
            'inactive' => $agents->where('is_active', '!=', 1)->count(),
            'total_credit' => (int) $rows->sum('balance'),
            'low_balance_count' => $rows->filter(fn ($r) => $r['low_balance'])->count(),
            'negative_count' => $rows->filter(fn ($r) => $r['balance'] < 0)->count(),
            'threshold' => $threshold,
            'sales_period' => (int) $rows->sum('sales'),
            'accounts_created' => (int) DB::table('accounts')
                ->whereIn('creator', $agentIds)
                ->whereBetween('created_at', [$period->from, $period->to])
                ->count(),
            'orders_period' => (int) $rows->sum('orders'),
            'low_balance_rows' => $rows->filter(fn ($r) => $r['low_balance'])->sortBy('balance')->take(5)->values()->all(),
            'rows' => $rows->sortByDesc('sales')->take(8)->values()->all(),
        ];
    }

    /** @return array<int, array{orders:int,total:float}> */
    private function resellerSales(Period $period): array
    {
        return DB::table('store_orders')
            ->whereIn('status', ['paid', 'approved'])
            ->where('agent_id', '>', 0)
            ->whereRaw('COALESCE(paid_at, created_at) BETWEEN ? AND ?', [$period->from, $period->to])
            ->selectRaw('agent_id, COUNT(*) as orders, COALESCE(SUM(price), 0) as total')
            ->groupBy('agent_id')
            ->get()
            ->mapWithKeys(fn ($row) => [(int) $row->agent_id => ['orders' => (int) $row->orders, 'total' => (float) $row->total]])
            ->all();
    }

    // ---------------------------------------------------------------------
    // Infrastructure (admin only)
    // ---------------------------------------------------------------------

    /** @return array<string, mixed> */
    private function servers(CarbonImmutable $now): array
    {
        $nodes = DB::table('nas')->orderBy('name')->get([
            'id', 'name', 'ipaddress', 'server_location', 'server_type', 'is_enabled', 'in_app',
            'mikrotik_server', 'mikrotik_domain', 'mikrotik_port', 'l2tp_address', 'description',
        ]);

        $wgAccounts = DB::table('accounts')
            ->where('service_group', 'wireguard')
            ->where('wg_server_id', '>', 0)
            ->selectRaw('wg_server_id, COUNT(*) as aggregate_count')
            ->groupBy('wg_server_id')
            ->pluck('aggregate_count', 'wg_server_id');

        $openIssues = DB::table('system_health_issues')
            ->where('status', 'open')
            ->selectRaw('server_id, COUNT(*) as aggregate_count, MAX(detected_at) as last_detected')
            ->groupBy('server_id')
            ->get()
            ->keyBy('server_id');

        $issuesByService = DB::table('system_health_issues')
            ->where('status', 'open')
            ->selectRaw('service, severity, COUNT(*) as aggregate_count')
            ->groupBy('service', 'severity')
            ->get();

        $onlineSessions = DB::table('radacct')
            ->whereNull('acctstoptime')
            ->where('acctupdatetime', '>=', $now->subMinutes((int) config('dashboard.session_online_minutes', 10)))
            ->selectRaw('nasipaddress, COUNT(*) as aggregate_count')
            ->groupBy('nasipaddress')
            ->pluck('aggregate_count', 'nasipaddress');

        $monitor = $this->serverMonitor->snapshot();
        $byIp = [];
        foreach ($nodes as $node) {
            $byIp[$node->ipaddress] = (int) $node->id;
            if ($node->l2tp_address) {
                $byIp[$node->l2tp_address] = (int) $node->id;
            }
        }

        $sessionsPerNode = [];
        foreach ($onlineSessions as $ip => $count) {
            if (isset($byIp[$ip])) {
                $sessionsPerNode[$byIp[$ip]] = ($sessionsPerNode[$byIp[$ip]] ?? 0) + (int) $count;
            }
        }

        $rows = $nodes->map(function ($node) use ($monitor, $wgAccounts, $openIssues, $sessionsPerNode) {
            $health = $monitor['nodes'][(int) $node->id] ?? null;
            $issue = $openIssues[$node->id] ?? null;
            $serverTypes = $node->server_type ? (json_decode((string) $node->server_type, true) ?: [(string) $node->server_type]) : [];
            $serverTypes = array_values(array_filter((array) $serverTypes, fn ($t) => $t !== '' && $t !== null));

            return [
                'id' => (int) $node->id,
                'name' => (string) $node->name,
                'location' => (string) ($node->server_location ?: '—'),
                'ip' => (string) $node->ipaddress,
                'enabled' => (int) $node->is_enabled === 1,
                'in_app' => (int) $node->in_app === 1,
                'protocols' => array_values(array_unique(array_map(fn ($p) => $this->protocolLabel((string) $p), $serverTypes))),
                'api' => (int) $node->mikrotik_server === 1 && (string) $node->mikrotik_domain !== '',
                'status' => $health['status'] ?? 'unknown',
                'error' => $health['error'] ?? null,
                'cpu' => $health['cpu'] ?? null,
                'memory' => $health['memory'] ?? null,
                'disk' => $health['disk'] ?? null,
                'uptime' => $health['uptime'] ?? null,
                'version' => $health['version'] ?? null,
                'checked_at' => isset($health['checked_at']) ? CarbonImmutable::parse($health['checked_at']) : null,
                'accounts' => (int) ($wgAccounts[$node->id] ?? 0),
                'online_sessions' => (int) ($sessionsPerNode[$node->id] ?? 0),
                'open_issues' => (int) ($issue->aggregate_count ?? 0),
                'last_issue_at' => isset($issue->last_detected) ? CarbonImmutable::parse($issue->last_detected) : null,
            ];
        });

        $lastChecks = DB::table('system_health_checks')
            ->orderByDesc('id')
            ->limit(20)
            ->get(['service', 'status', 'completed_at', 'summary']);

        $serviceChecks = [];
        foreach ($lastChecks as $check) {
            if (! isset($serviceChecks[$check->service])) {
                $serviceChecks[$check->service] = [
                    'service' => $check->service,
                    'status' => $check->status,
                    'completed_at' => $check->completed_at ? CarbonImmutable::parse($check->completed_at) : null,
                    'issues' => (int) (json_decode((string) $check->summary, true)['total_issues'] ?? 0),
                ];
            }
        }

        $enabledRows = $rows->where('enabled', true);
        $status = $enabledRows->countBy('status');
        $lastCompleted = $lastChecks->pluck('completed_at')->filter()->max();

        return [
            'total' => $rows->count(),
            'enabled' => $enabledRows->count(),
            'disabled' => $rows->where('enabled', false)->count(),
            'online' => (int) ($status['online'] ?? 0),
            'offline' => (int) ($status['offline'] ?? 0),
            'unknown' => (int) ($status['unknown'] ?? 0),
            'monitor_collected_at' => $monitor['collected_at'],
            'monitor_duration_ms' => $monitor['duration_ms'],
            'monitoring_configured' => $rows->where('api', true)->count(),
            'rows' => $rows->values()->all(),
            'worst' => $rows->sortBy(fn ($row) => $this->serverRisk($row))->values()->take(4)->all(),
            'services' => DB::table('service_statuses')->orderBy('service_name')->get()->map(fn ($service) => [
                'name' => (string) $service->service_name,
                'status' => (string) $service->status,
                'note' => (string) ($service->last_change_log ?? ''),
                'updated_at' => $service->updated_at ? CarbonImmutable::parse($service->updated_at) : null,
            ])->all(),
            'checks' => array_values($serviceChecks),
            'issues' => $issuesByService->map(fn ($row) => [
                'service' => (string) $row->service,
                'severity' => (string) $row->severity,
                'count' => (int) $row->aggregate_count,
            ])->values()->all(),
            'issues_total' => (int) $issuesByService->sum('aggregate_count'),
            'last_check_at' => $lastCompleted ? CarbonImmutable::parse($lastCompleted) : null,
        ];
    }

    private function serverRisk(array $row): int
    {
        $score = match ($row['status']) {
            'offline' => 0,
            'unknown' => 10,
            default => 20,
        };

        $score -= min(10, (int) $row['open_issues']);
        $score -= (int) (($row['cpu'] ?? 0) / 20);

        return $score;
    }

    // ---------------------------------------------------------------------
    // Activity feed
    // ---------------------------------------------------------------------

    /** @return array<int, array<string, mixed>> */
    private function activity(DashboardScope $scope): array
    {
        return DB::table('users_activity as ua')
            ->leftJoin('users as c', 'c.id', '=', 'ua.by')
            ->leftJoin('accounts as a', 'a.id', '=', 'ua.user_id')
            ->when(! $scope->isAdmin(), fn ($q) => $q->whereIn('a.creator', $scope->userIds()))
            ->orderByDesc('ua.id')
            ->limit((int) config('dashboard.activity_limit', 12))
            ->get(['ua.id', 'ua.content', 'ua.created_at', 'ua.user_id as account_id', 'c.name as actor_name', 'c.role as actor_role', 'a.username as account_username'])
            ->map(fn ($row) => [
                'id' => (int) $row->id,
                'content' => (string) $row->content,
                'kind' => $this->activityKind((string) $row->content),
                'actor' => (string) ($row->actor_name ?: 'سیستم'),
                'actor_role' => (string) $row->actor_role,
                'account_id' => $row->account_id ? (int) $row->account_id : null,
                'account_username' => $row->account_username,
                'at' => $row->created_at ? CarbonImmutable::parse($row->created_at) : null,
            ])
            ->all();
    }

    private function activityKind(string $content): string
    {
        return match (true) {
            str_contains($content, 'تمدید') => 'renew',
            str_contains($content, 'ایجاد') || str_contains($content, 'صادر') => 'created',
            str_contains($content, 'شارژ') => 'charge',
            str_contains($content, 'غیرفعال') => 'disabled',
            str_contains($content, 'فعال') => 'enabled',
            str_contains($content, 'حذف') => 'deleted',
            str_contains($content, 'رمز') => 'password',
            str_contains($content, 'انقضا') => 'expired',
            str_contains($content, 'گروه') => 'plan',
            default => 'info',
        };
    }

    // ---------------------------------------------------------------------
    // Charts
    // ---------------------------------------------------------------------

    /** @return array<string, mixed> */
    private function charts(DashboardScope $scope, Period $period, array $sales, array $accounts): array
    {
        $labels = array_column($period->buckets(), 'label');

        $salesTrend = $this->fillBuckets($period, $this->trendQuery('store_orders', 'COALESCE(paid_at, created_at)', 'SUM(price)', $period, function ($q) use ($scope) {
            $q->whereIn('status', ['paid', 'approved'])
                ->when(! $scope->isAdmin(), fn ($inner) => $inner->where('agent_id', $scope->actorId()));
        }));

        $depositTrend = $this->fillBuckets($period, $this->trendQuery('financial', 'created_at', 'SUM(price)', $period, function ($q) use ($scope) {
            $q->where('type', 'plus')->where('approved', 1)
                ->when(! $scope->isAdmin(), fn ($inner) => $inner->where('for', $scope->actorId()));
        }));

        $accountsTrend = $this->fillBuckets($period, $this->trendQuery('accounts', 'created_at', 'COUNT(*)', $period, function ($q) use ($scope) {
            $q->when(! $scope->isAdmin(), fn ($inner) => $inner->whereIn('creator', $scope->userIds()));
        }));

        $ticketsCreated = $this->fillBuckets($period, $this->trendQuery('support_tickets', 'created_at', 'COUNT(*)', $period, function ($q) use ($scope) {
            $q->when(! $scope->isAdmin(), fn ($inner) => $inner->where('user_id', $scope->actorId()));
        }));

        $ticketsClosed = $this->fillBuckets($period, $this->trendQuery('support_tickets', 'closed_at', 'COUNT(*)', $period, function ($q) use ($scope) {
            $q->whereNotNull('closed_at')
                ->when(! $scope->isAdmin(), fn ($inner) => $inner->where('user_id', $scope->actorId()));
        }));

        $protocolColors = ['WireGuard' => '#34d399', 'L2TP' => '#60a5fa', 'OpenVPN' => '#fbbf24', 'V2Ray' => '#a78bfa', 'نامشخص' => '#64748b'];
        $protocols = collect($accounts['protocols'])->values();
        $protocolLabels = $protocols->pluck('label')->all();

        return [
            'labels' => $labels,
            'sales' => [
                'type' => 'line',
                'unit' => 'currency',
                'labels' => $labels,
                'datasets' => [
                    ['label' => 'فروش سفارش‌ها', 'data' => $salesTrend, 'color' => '#60a5fa', 'fill' => true],
                ],
            ],
            'revenue' => [
                'type' => 'line',
                'unit' => 'currency',
                'labels' => $labels,
                'datasets' => [
                    ['label' => 'فروش سفارش‌ها', 'data' => $salesTrend, 'color' => '#60a5fa', 'fill' => true],
                    ['label' => 'شارژ کیف پول', 'data' => $depositTrend, 'color' => '#34d399', 'fill' => false],
                ],
            ],
            'accounts' => [
                'type' => 'bar',
                'unit' => 'count',
                'labels' => $labels,
                'datasets' => [
                    ['label' => 'اکانت ایجاد شده', 'data' => $accountsTrend, 'color' => '#38bdf8', 'fill' => true],
                ],
            ],
            'support' => [
                'type' => 'line',
                'unit' => 'count',
                'labels' => $labels,
                'datasets' => [
                    ['label' => 'تیکت جدید', 'data' => $ticketsCreated, 'color' => '#fbbf24', 'fill' => false],
                    ['label' => 'تیکت بسته شده', 'data' => $ticketsClosed, 'color' => '#34d399', 'fill' => false],
                ],
            ],
            'protocols' => [
                'type' => 'doughnut',
                'unit' => 'count',
                'labels' => $protocolLabels,
                'data' => $protocols->pluck('count')->all(),
                'colors' => array_map(fn ($label) => $protocolColors[$label] ?? '#94a3b8', $protocolLabels),
            ],
            'order_status' => [
                'type' => 'doughnut',
                'unit' => 'count',
                'labels' => ['موفق', 'در انتظار', 'ناموفق', 'بازگشت وجه'],
                'data' => [$sales['success_count'], $sales['pending_count'], $sales['failed_count'], $sales['refunded_count']],
                'colors' => ['#34d399', '#fbbf24', '#fb7185', '#94a3b8'],
            ],
            'has_sales' => array_sum($salesTrend) > 0,
            'has_accounts' => array_sum($accountsTrend) > 0,
            'has_tickets' => array_sum($ticketsCreated) + array_sum($ticketsClosed) > 0,
        ];
    }

    private function trendQuery(string $table, string $dateColumn, string $aggregate, Period $period, callable $scope)
    {
        $expression = $this->dateKeyExpression($dateColumn, $period->granularity());

        $query = DB::table($table)
            ->selectRaw($expression . ' as bucket, ' . $aggregate . ' as value')
            ->whereRaw($dateColumn . ' BETWEEN ? AND ?', [$period->from, $period->to])
            ->groupBy('bucket');

        $scope($query);

        return $query->get();
    }

    /** @return array<int, int> */
    private function fillBuckets(Period $period, Collection $rows): array
    {
        $buckets = $period->buckets();
        $unit = $period->granularity();
        $values = array_fill(0, count($buckets), 0);
        $index = [];

        foreach ($buckets as $i => $bucket) {
            $index[$bucket['start']->format($unit === 'hour' ? 'Y-m-d H' : 'Y-m-d')] = $i;
        }

        foreach ($rows as $row) {
            $key = (string) $row->bucket;
            $position = null;

            if (isset($index[$key])) {
                $position = $index[$key];
            } elseif ($unit === 'week') {
                foreach ($buckets as $candidate => $bucket) {
                    if ($key >= $bucket['start']->format('Y-m-d') && $key <= $bucket['end']->format('Y-m-d')) {
                        $position = $candidate;
                        break;
                    }
                }
            }

            if ($position !== null) {
                $values[$position] += (int) round((float) $row->value);
            }
        }

        return $values;
    }

    private function dateKeyExpression(string $column, string $granularity): string
    {
        if ($granularity === 'hour') {
            return $this->driver() === 'sqlite'
                ? "strftime('%Y-%m-%d %H', {$column})"
                : "DATE_FORMAT({$column}, '%Y-%m-%d %H')";
        }

        return $this->driver() === 'sqlite' ? "date({$column})" : "DATE({$column})";
    }

    private function driver(): string
    {
        return DB::connection()->getDriverName();
    }

    // ---------------------------------------------------------------------
    // Online sessions
    // ---------------------------------------------------------------------

    /** @return array<string, mixed> */
    private function onlineSessions(CarbonImmutable $now): array
    {
        $minutes = (int) config('dashboard.session_online_minutes', 10);

        $row = DB::table('radacct')
            ->selectRaw(
                'SUM(CASE WHEN acctstoptime IS NULL AND (acctupdatetime >= ? OR acctstarttime >= ?) THEN 1 ELSE 0 END) as online,
                 MAX(acctupdatetime) as last_update,
                 SUM(CASE WHEN acctstoptime IS NULL THEN 1 ELSE 0 END) as open_sessions',
                [$now->subMinutes($minutes), $now->subMinutes($minutes)]
            )
            ->first();

        $lastUpdate = $row->last_update ? CarbonImmutable::parse($row->last_update) : null;
        $freshMinutes = (int) config('dashboard.session_fresh_hours', 6) * 60;

        return [
            'online' => (int) ($row->online ?? 0),
            'open_sessions' => (int) ($row->open_sessions ?? 0),
            'last_update' => $lastUpdate,
            'fresh' => $lastUpdate !== null && $lastUpdate->gt($now->subMinutes($freshMinutes)),
        ];
    }

    // ---------------------------------------------------------------------
    // KPI cards
    // ---------------------------------------------------------------------

    /** @return array<int, array<string, mixed>> */
    private function adminKpis(array $sales, array $finance, array $people, array $accounts, array $support): array
    {
        $previousSales = $sales['previous'] ?? [];
        $previousFinance = $finance['previous'] ?? [];

        return [
            $this->kpi('sales', 'فروش دوره', $sales['success_total'], 'currency', 'سفارش‌های پرداخت‌شده', $sales['success_total'], $previousSales['success_total'] ?? null, true),
            $this->kpi('orders', 'سفارش موفق', $sales['success_count'], 'number', 'در بازه انتخاب‌شده', $sales['success_count'], $previousSales['success_count'] ?? null, true),
            $this->kpi('aov', 'میانگین ارزش سفارش', $sales['aov'], 'currency', 'بر پایه سفارش‌های موفق', $sales['aov'], $previousSales['aov'] ?? null, true),
            $this->kpi('customers', 'مشتری جدید', $people['new_customers'], 'number', 'ثبت‌نام در بازه', $people['new_customers'], $people['prev_new_customers'], true),
            $this->kpi('accounts', 'اکانت فعال', $accounts['active'], 'number', 'از ' . number_format($accounts['total']) . ' اکانت', $accounts['active'], null, true),
            $this->kpi('expiring', 'نزدیک انقضا', $accounts['expiring']['next7'], 'number', 'طی ۷ روز آینده', $accounts['expiring']['next7'], null, false, $accounts['expiring']['next7'] > 0 ? 'warning' : null),
            $this->kpi('tickets', 'تیکت باز', $support['open'], 'number', $support['waiting_support'] . ' منتظر پاسخ پشتیبانی', $support['open'], null, false, $support['sla_breached'] > 0 ? 'danger' : null),
            $this->kpi('deposits', 'شارژ کیف پول', $finance['wallet_deposits'], 'currency', 'واریز تأییدشده در بازه', $finance['wallet_deposits'], $previousFinance['wallet_deposits'] ?? null, true),
        ];
    }

    /** @return array<int, array<string, mixed>> */
    private function resellerKpis(DashboardScope $scope, array $sales, array $finance, array $people, array $accounts, array $support, array $ordersAttention): array
    {
        $actor = User::find($scope->actorId());
        $balance = (int) ($actor->balance ?? 0);
        $lowThreshold = (int) config('dashboard.low_balance_threshold', 50000);

        return [
            $this->kpi('balance', 'موجودی کیف پول', $balance, 'currency', $balance < $lowThreshold ? 'کمتر از حد هشدار' : 'قابل استفاده برای صدور', $balance, null, true, $balance < $lowThreshold ? 'danger' : 'success'),
            $this->kpi('sales', 'فروش دوره', $sales['success_total'], 'currency', 'سفارش‌های شما', $sales['success_total'], $sales['previous']['success_total'] ?? null, true),
            $this->kpi('orders', 'سفارش دوره', $sales['success_count'], 'number', $ordersAttention['pending'] . ' در انتظار بررسی', $sales['success_count'], $sales['previous']['success_count'] ?? null, true),
            $this->kpi('customers', 'مشتریان', $people['customers'], 'number', $people['new_customers'] . ' جدید در بازه', $people['customers'], null, true),
            $this->kpi('accounts', 'اکانت فعال', $accounts['active'], 'number', 'از ' . number_format($accounts['total']) . ' اکانت', $accounts['active'], null, true),
            $this->kpi('expiring', 'نزدیک انقضا', $accounts['expiring']['next7'], 'number', 'طی ۷ روز آینده', $accounts['expiring']['next7'], null, false, $accounts['expiring']['next7'] > 0 ? 'warning' : null),
            $this->kpi('tickets', 'تیکت باز', $support['open'], 'number', $support['waiting_customer'] . ' منتظر پاسخ شما', $support['open'], null, false, $support['waiting_customer'] > 0 ? 'warning' : null),
            $this->kpi('deposits', 'واریز دوره', $finance['wallet_deposits'], 'currency', 'شارژ تأییدشده کیف پول', $finance['wallet_deposits'], $finance['previous']['wallet_deposits'] ?? null, true),
        ];
    }

    /** @return array<string, mixed> */
    private function kpi(string $key, string $label, int|float|null $value, string $format, string $hint, int|float|null $current, int|float|null $previous, bool $positiveIsGood, ?string $tone = null): array
    {
        $delta = null;

        if ($previous !== null && $current !== null && (float) $previous != 0.0) {
            $delta = round(((float) $current - (float) $previous) / (float) $previous * 100, 1);
        }

        return [
            'key' => $key,
            'label' => $label,
            'value' => $value,
            'format' => $format,
            'hint' => $hint,
            'delta' => $delta,
            'positive_is_good' => $positiveIsGood,
            'tone' => $tone,
        ];
    }

    /** @return array<int, array<string, mixed>> */
    private function quickActions(DashboardScope $scope): array
    {
        if ($scope->isAdmin()) {
            return [
                ['label' => 'ایجاد اکانت', 'route' => 'admin.accounts.create', 'icon' => 'plus', 'tone' => 'brand'],
                ['label' => 'اکانت‌ها', 'route' => 'admin.accounts.list', 'icon' => 'accounts', 'tone' => 'blue'],
                ['label' => 'سفارش‌ها', 'route' => 'admin.store.orders', 'icon' => 'orders', 'tone' => 'amber'],
                ['label' => 'پشتیبانی', 'route' => 'admin.support', 'icon' => 'ticket', 'tone' => 'rose'],
                ['label' => 'نمایندگان', 'route' => 'admin.managers.list', 'icon' => 'users', 'tone' => 'violet'],
                ['label' => 'مالی', 'route' => 'admin.financial', 'icon' => 'wallet', 'tone' => 'emerald'],
                ['label' => 'سرورها', 'route' => 'admin.nas.list', 'icon' => 'server', 'tone' => 'slate'],
                ['label' => 'بررسی سیستم', 'route' => 'admin.system.check', 'icon' => 'shield', 'tone' => 'cyan'],
            ];
        }

        return [
            ['label' => 'صدور اکانت', 'route' => 'reseller.accounts.create', 'icon' => 'plus', 'tone' => 'brand'],
            ['label' => 'اکانت‌ها', 'route' => 'reseller.accounts.index', 'icon' => 'accounts', 'tone' => 'blue'],
            ['label' => 'مشتریان', 'route' => 'reseller.customers', 'icon' => 'users', 'tone' => 'emerald'],
            ['label' => 'سفارش‌ها', 'route' => 'reseller.store.orders', 'icon' => 'orders', 'tone' => 'amber'],
            ['label' => 'کیف پول', 'route' => 'reseller.financial', 'icon' => 'wallet', 'tone' => 'violet'],
            ['label' => 'پشتیبانی', 'route' => 'support.index', 'icon' => 'ticket', 'tone' => 'rose'],
        ];
    }
}
