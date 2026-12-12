<?php

namespace App\Services\Accounts;

use App\Models\Accounts;
use App\Models\Group;
use App\Models\User;
use App\Services\Renewal\AccountAccessService;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Morilog\Jalali\Jalalian;

/**
 * The single server-side filter engine of the admin account manager.
 *
 * Every control of the page maps to exactly one key here, so the list, the
 * counters, the CSV export and "select all filtered" always agree. Only
 * capabilities the database really has are offered: there is no column for a
 * dedicated per-account IP or for scheduled actions, so those are not faked.
 */
class AccountFilters
{
    public const STATUSES = [
        'active' => 'فعال',
        'disabled' => 'غیرفعال',
        'expired' => 'منقضی‌شده',
        'blocked' => 'مسدود',
        'pending' => 'در انتظار فعال‌سازی',
        'quota' => 'حجم تمام‌شده',
        'review' => 'نیازمند بررسی',
        'archived' => 'آرشیو',
        'deleted' => 'حذف‌شده',
    ];

    public const PROTOCOLS = [
        'wireguard' => 'WireGuard',
        'l2tp_cisco' => 'L2TP',
        'openvpn' => 'OpenVPN',
        'v2ray' => 'V2Ray',
    ];

    /** Raw values that mean the same protocol in legacy rows. */
    public const PROTOCOL_ALIASES = [
        'wireguard' => ['wireguard', 'wg'],
        'l2tp_cisco' => ['l2tp_cisco', 'l2tp', 'l2tp-cisco', 'cisco', 'radius'],
        'openvpn' => ['openvpn', 'ovpn'],
        'v2ray' => ['v2ray', 'xray'],
    ];

    public const PLAN_TYPES = [
        'volume' => 'حجمی',
        'unlimited' => 'نامحدود',
        'timed' => 'زمان‌دار',
    ];

    public const TRAFFIC = [
        'remaining' => 'دارای ترافیک باقی‌مانده',
        'exhausted' => 'ترافیک تمام‌شده',
        'over50' => 'مصرف بیش از ۵۰٪',
        'over80' => 'مصرف بیش از ۸۰٪',
        'over90' => 'مصرف بیش از ۹۰٪',
        'full' => 'مصرف ۱۰۰٪',
        'unlimited' => 'بدون محدودیت حجمی',
    ];

    public const CONNECTIONS = [
        'online' => 'آنلاین',
        'offline' => 'آفلاین',
        'connected24h' => 'اتصال در ۲۴ ساعت اخیر',
        'inactive7d' => 'بدون اتصال در ۷ روز اخیر',
        'inactive30d' => 'بدون اتصال در ۳۰ روز اخیر',
        'multi' => 'چند اتصال هم‌زمان',
        'overlimit' => 'اتصال بیش از سقف مجاز',
    ];

    public const SORTABLE = [
        'id', 'username', 'name', 'phonenumber', 'service_group', 'group_id',
        'is_enabled', 'is_online', 'multi_login', 'usage', 'max_usage',
        'expire_date', 'created_at', 'updated_at',
    ];

    public const GB = 1073741824;

    public static function empty(): array
    {
        return [
            'status' => '',
            'protocols' => [],
            'plan_type' => '',
            'servers' => [],
            'server_location' => '',
            'agent' => '',
            'created_from' => '',
            'created_to' => '',
            'expire_from' => '',
            'expire_to' => '',
            'renew_from' => '',
            'renew_to' => '',
            'traffic' => '',
            'usage_min' => '',
            'usage_max' => '',
            'connection' => '',
            'has_note' => '',
            'customer_link' => '',
            'tags' => [],
            'archived' => '',
        ];
    }

    public static function rules(): array
    {
        return [
            'filters.status' => 'nullable|in:' . implode(',', array_keys(self::STATUSES)),
            'filters.protocols' => 'array',
            'filters.protocols.*' => 'in:' . implode(',', array_keys(self::PROTOCOLS)),
            'filters.plan_type' => 'nullable|in:' . implode(',', array_keys(self::PLAN_TYPES)),
            'filters.servers' => 'array',
            'filters.servers.*' => 'integer',
            'filters.agent' => 'nullable|string|max:32',
            'filters.traffic' => 'nullable|in:' . implode(',', array_keys(self::TRAFFIC)),
            'filters.connection' => 'nullable|in:' . implode(',', array_keys(self::CONNECTIONS)),
            'filters.has_note' => 'nullable|in:yes,no',
            'filters.customer_link' => 'nullable|in:linked,unlinked',
            'filters.archived' => 'nullable|in:yes,no',
            'filters.created_from' => 'nullable|string|max:20',
            'filters.created_to' => 'nullable|string|max:20',
            'filters.expire_from' => 'nullable|string|max:20',
            'filters.expire_to' => 'nullable|string|max:20',
            'filters.renew_from' => 'nullable|string|max:20',
            'filters.renew_to' => 'nullable|string|max:20',
            'filters.usage_min' => 'nullable|numeric|min:0',
            'filters.usage_max' => 'nullable|numeric|min:0',
        ];
    }

    /** Keep only known keys with the right scalar types so a crafted payload cannot break a query. */
    public static function normalize(array $input): array
    {
        $out = self::empty();

        foreach ($out as $key => $default) {
            if (! array_key_exists($key, $input)) {
                continue;
            }

            $value = $input[$key];

            if (is_array($default)) {
                $out[$key] = is_array($value)
                    ? array_values(array_filter(array_map(fn ($item) => is_scalar($item) ? (string) $item : null, $value), fn ($item) => $item !== null && $item !== ''))
                    : [];
            } elseif (is_string($value) || is_numeric($value)) {
                $out[$key] = trim((string) $value);
            }
        }

        if ($out['status'] !== '' && ! array_key_exists($out['status'], self::STATUSES)) {
            $out['status'] = '';
        }

        return $out;
    }

    /** Filters reduced to non-empty values, used for chips, signatures and saved views. */
    public static function active(array $filters): array
    {
        return array_filter($filters, function ($value) {
            return is_array($value) ? $value !== [] : $value !== '';
        });
    }

    public static function signature(array $filters, string $search): string
    {
        return sha1(json_encode([self::normalize($filters), trim($search)], JSON_UNESCAPED_UNICODE));
    }

    /**
     * Human chips for the active-filter bar; each carries the key to remove.
     *
     * @param  array<int|string, string>  $serverNames  nas id => display name
     * @param  array<int|string, string>  $agentNames   user id => display name
     */
    public static function chips(array $filters, array $serverNames = [], array $agentNames = []): array
    {
        $chips = [];

        if (($filters['status'] ?? '') !== '') {
            $chips[] = ['key' => 'status', 'index' => null, 'label' => 'وضعیت: ' . (self::STATUSES[$filters['status']] ?? $filters['status'])];
        }

        foreach ($filters['protocols'] ?? [] as $index => $protocol) {
            $chips[] = ['key' => 'protocols', 'index' => $index, 'label' => 'پروتکل: ' . (self::PROTOCOLS[$protocol] ?? $protocol)];
        }

        if (($filters['plan_type'] ?? '') !== '') {
            $chips[] = ['key' => 'plan_type', 'index' => null, 'label' => 'نوع سرویس: ' . (self::PLAN_TYPES[$filters['plan_type']] ?? $filters['plan_type'])];
        }

        foreach ($filters['servers'] ?? [] as $index => $server) {
            $chips[] = ['key' => 'servers', 'index' => $index, 'label' => 'سرور: ' . ($serverNames[$server] ?? ('#' . $server))];
        }

        if (($filters['server_location'] ?? '') !== '') {
            $chips[] = ['key' => 'server_location', 'index' => null, 'label' => 'موقعیت سرور: ' . $filters['server_location']];
        }

        if (($filters['agent'] ?? '') !== '') {
            $label = match ($filters['agent']) {
                'none' => 'بدون نماینده',
                'direct' => 'اکانت‌های مستقیم مدیر',
                default => 'نماینده: ' . ($agentNames[$filters['agent']] ?? ('#' . $filters['agent'])),
            };
            $chips[] = ['key' => 'agent', 'index' => null, 'label' => $label];
        }

        if (($filters['traffic'] ?? '') !== '') {
            $chips[] = ['key' => 'traffic', 'index' => null, 'label' => 'ترافیک: ' . (self::TRAFFIC[$filters['traffic']] ?? $filters['traffic'])];
        }

        if (($filters['usage_min'] ?? '') !== '' || ($filters['usage_max'] ?? '') !== '') {
            $chips[] = ['key' => 'usage_range', 'index' => null, 'label' => 'مصرف: ' . ($filters['usage_min'] ?: '۰') . ' تا ' . ($filters['usage_max'] ?: '∞') . ' گیگ'];
        }

        if (($filters['connection'] ?? '') !== '') {
            $chips[] = ['key' => 'connection', 'index' => null, 'label' => 'اتصال: ' . (self::CONNECTIONS[$filters['connection']] ?? $filters['connection'])];
        }

        foreach (['created', 'expire', 'renew'] as $dimension) {
            $from = $filters[$dimension . '_from'] ?? '';
            $to = $filters[$dimension . '_to'] ?? '';
            if ($from !== '' || $to !== '') {
                $labels = ['created' => 'ایجاد', 'expire' => 'انقضا', 'renew' => 'تمدید'];
                $chips[] = ['key' => $dimension . '_range', 'index' => null, 'label' => $labels[$dimension] . ': ' . ($from ?: '...') . ' → ' . ($to ?: '...')];
            }
        }

        if (($filters['customer_link'] ?? '') !== '') {
            $chips[] = [
                'key' => 'customer_link',
                'index' => null,
                'label' => $filters['customer_link'] === 'unlinked' ? 'مشتری: بدون اتصال' : 'مشتری: دارای مشتری',
            ];
        }

        if (($filters['has_note'] ?? '') !== '') {
            $chips[] = ['key' => 'has_note', 'index' => null, 'label' => $filters['has_note'] === 'yes' ? 'دارای یادداشت' : 'بدون یادداشت'];
        }

        foreach ($filters['tags'] ?? [] as $index => $tag) {
            $chips[] = ['key' => 'tags', 'index' => $index, 'label' => 'برچسب: ' . $tag];
        }

        if (($filters['archived'] ?? '') !== '') {
            $chips[] = ['key' => 'archived', 'index' => null, 'label' => $filters['archived'] === 'yes' ? 'فقط آرشیو' : 'بدون آرشیو'];
        }

        return $chips;
    }

    /** Remove one chip; range and tag shortcuts are handled here as well. */
    public static function withoutChip(array $filters, string $key, ?int $index): array
    {
        $filters = self::normalize($filters);

        if (in_array($key, ['used_range', 'usage_range'], true)) {
            $filters['usage_min'] = '';
            $filters['usage_max'] = '';
            return $filters;
        }

        if (in_array($key, ['created_range', 'expire_range', 'renew_range'], true)) {
            $dimension = str_replace('_range', '', $key);
            $filters[$dimension . '_from'] = '';
            $filters[$dimension . '_to'] = '';
            return $filters;
        }

        if ($index !== null && array_key_exists($key, $filters) && is_array($filters[$key])) {
            unset($filters[$key][$index]);
            $filters[$key] = array_values($filters[$key]);
            return $filters;
        }

        if (array_key_exists($key, $filters)) {
            $filters[$key] = is_array($filters[$key]) ? [] : '';
        }

        return $filters;
    }

    /** @param  array<string, mixed>  $filters */
    public function apply(Builder $query, array $filters, string $search = ''): Builder
    {
        $filters = self::normalize($filters);
        $search = trim($search);

        if ($filters['status'] !== 'deleted') {
            $query->whereNull('accounts.deleted_at');
        }

        // Archived rows stay out of the working list unless they are the point
        // of the current view.
        if ($filters['status'] !== 'archived' && $filters['archived'] !== 'yes') {
            $query->whereNull('accounts.archived_at');
        }

        if ($search !== '') {
            $this->applySearch($query, $search);
        }

        $this->applyStatus($query, $filters['status']);
        $this->applyProtocols($query, $filters['protocols']);
        $this->applyPlanType($query, $filters['plan_type']);
        $this->applyServers($query, $filters['servers']);
        $this->applyServerLocation($query, $filters['server_location']);
        $this->applyAgent($query, $filters['agent']);
        $this->applyDateRange($query, 'created_at', $filters['created_from'], $filters['created_to']);
        $this->applyDateRange($query, 'expire_date', $filters['expire_from'], $filters['expire_to']);
        $this->applyRenewalRange($query, $filters['renew_from'], $filters['renew_to']);
        $this->applyTraffic($query, $filters);
        $this->applyConnection($query, $filters['connection']);
        $this->applyExtras($query, $filters);

        return $query;
    }

    /**
     * The "last activity" expression of the RADIUS accounting table.
     *
     * FreeRADIUS ships acctupdatetime, but some installations (and reduced
     * test schemas) only have acctstarttime; the filter must not explode then.
     */
    public static function sessionTimestampSql(string $alias = 'radacct'): string
    {
        return Schema::hasColumn('radacct', 'acctupdatetime')
            ? 'COALESCE(' . $alias . '.acctupdatetime, ' . $alias . '.acctstarttime)'
            : $alias . '.acctstarttime';
    }

    /** The same status wording used by the table badges, the CSV and the detail drawer. */
    public static function statusLabel(Accounts $account): string
    {
        if ($account->archived_at) {
            return 'آرشیو';
        }
        if ($account->deleted_at) {
            return 'حذف‌شده';
        }
        if ((int) ($account->getAttributes()['expired'] ?? 0) === 1) {
            return 'منقضی‌شده';
        }
        if ($account->expire_date && $account->expire_date->isPast()) {
            return 'منقضی‌شده';
        }
        if ((int) $account->is_enabled !== 1) {
            return 'غیرفعال';
        }
        if ((int) $account->max_usage > 0 && (int) $account->usage >= (int) $account->max_usage) {
            return 'حجم تمام';
        }

        return 'فعال';
    }

    public function sort(Builder $query, string $column, string $direction): Builder
    {
        $column = in_array($column, self::SORTABLE, true) ? $column : 'id';
        $direction = strtolower($direction) === 'asc' ? 'asc' : 'desc';

        return $query->orderBy('accounts.' . $column, $direction);
    }

    public static function parseDate(?string $value, bool $endOfDay = false): ?CarbonInterface
    {
        $value = trim((string) $value);
        if ($value === '') {
            return null;
        }

        $value = str_replace(['۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹'], ['0', '1', '2', '3', '4', '5', '6', '7', '8', '9'], $value);
        $value = str_replace('-', '/', $value);

        try {
            $carbon = preg_match('#^\d{4}/\d{1,2}/\d{1,2}$#', $value)
                ? Jalalian::fromFormat('Y/m/d', $value)->toCarbon()
                : CarbonImmutable::parse($value);
        } catch (\Throwable) {
            return null;
        }

        return $endOfDay ? $carbon->endOfDay() : $carbon->startOfDay();
    }

    private function applySearch(Builder $query, string $search): void
    {
        $term = '%' . $search . '%';
        $numeric = ctype_digit($search) ? (int) $search : null;

        $query->where(function (Builder $q) use ($term, $numeric) {
            $q->where('accounts.username', 'like', $term)
                ->orWhere('accounts.name', 'like', $term)
                ->orWhere('accounts.phonenumber', 'like', $term)
                ->orWhere('accounts.email', 'like', $term);

            if ($numeric !== null) {
                $q->orWhere('accounts.id', $numeric)
                    ->orWhere('accounts.v2ray_id', $numeric);
            }

            $q->orWhereHas('creatorUser', fn (Builder $user) => $user->where('name', 'like', $term));

            $q->orWhereExists(function ($sub) use ($term) {
                $sub->select(DB::raw(1))->from('nas')
                    ->whereColumn('nas.id', 'accounts.wg_server_id')
                    ->where('nas.name', 'like', $term);
            });

            if (Schema::hasTable('xui_clients')) {
                $q->orWhereHas('v2rayClient.server', fn (Builder $server) => $server->where('name', 'like', $term));
            }
        });
    }

    private function applyStatus(Builder $query, string $status): void
    {
        $now = now();

        match ($status) {
            'active' => $query->where('accounts.is_enabled', 1)
                ->whereNull('accounts.archived_at')
                ->where(fn (Builder $q) => $q->whereNull('accounts.expire_date')->orWhere('accounts.expire_date', '>', $now)),
            'disabled' => $query->where('accounts.is_enabled', 0)->whereNull('accounts.archived_at'),
            'expired' => $query->whereNull('accounts.archived_at')
                ->where(fn (Builder $q) => $q->where('accounts.expired', 1)->orWhere(fn (Builder $q) => $q->whereNotNull('accounts.expire_date')->where('accounts.expire_date', '<=', $now))),
            'blocked' => $query->whereNotNull('accounts.disabled_at')->whereNull('accounts.archived_at'),
            'pending' => $query->whereNull('accounts.expire_date')->whereNull('accounts.first_login')->whereNull('accounts.archived_at'),
            'quota' => $query->whereNull('accounts.archived_at')
                ->where(fn (Builder $q) => $q->whereNotNull('accounts.quota_exhausted_at')->orWhere(fn (Builder $q) => $q->where('accounts.max_usage', '>', 0)->whereColumn('accounts.usage', '>=', 'accounts.max_usage'))),
            'review' => $this->whereHasOpenIssue($query),
            'archived' => $query->whereNotNull('accounts.archived_at'),
            'deleted' => $query->whereNotNull('accounts.deleted_at'),
            default => null,
        };
    }

    private function whereHasOpenIssue(Builder $query): void
    {
        if (! Schema::hasTable('reconciliation_issues')) {
            $query->whereRaw('1 = 0');
            return;
        }

        $query->whereExists(function ($sub) {
            $sub->select(DB::raw(1))->from('reconciliation_issues')
                ->whereColumn('reconciliation_issues.account_id', 'accounts.id')
                ->whereIn('reconciliation_issues.status', ['open', 'acknowledged']);
        });
    }

    private function applyProtocols(Builder $query, array $protocols): void
    {
        if ($protocols === []) {
            return;
        }

        $aliases = [];
        foreach ($protocols as $protocol) {
            $aliases = array_merge($aliases, self::PROTOCOL_ALIASES[$protocol] ?? [$protocol]);
        }

        $query->whereIn('accounts.service_group', array_values(array_unique($aliases)));
    }

    private function applyPlanType(Builder $query, string $planType): void
    {
        match ($planType) {
            'volume' => $query->whereHas('group', fn (Builder $g) => $g->where('group_volume', '>', 0)),
            'unlimited' => $query->whereHas('group', fn (Builder $g) => $g->where(fn (Builder $q) => $q->whereNull('group_volume')->orWhere('group_volume', '<=', 0))),
            'timed' => $query->whereHas('group', fn (Builder $g) => $g->where('expire_type', '!=', 'no_expire')),
            default => null,
        };
    }

    private function applyServers(Builder $query, array $servers): void
    {
        $servers = array_values(array_filter(array_map('intval', $servers)));
        if ($servers === []) {
            return;
        }

        $query->where(function (Builder $q) use ($servers) {
            $q->whereIn('accounts.wg_server_id', $servers);

            if (Schema::hasTable('xui_clients')) {
                $q->orWhereHas('v2rayClient', fn (Builder $client) => $client->whereIn('server_id', $servers));
            }
        });
    }

    private function applyServerLocation(Builder $query, string $location): void
    {
        if ($location === '') {
            return;
        }

        $query->whereExists(function ($sub) use ($location) {
            $sub->select(DB::raw(1))->from('nas')
                ->whereColumn('nas.id', 'accounts.wg_server_id')
                ->where('nas.server_location', $location);
        });
    }

    private function applyAgent(Builder $query, string $agent): void
    {
        if ($agent === '') {
            return;
        }

        if ($agent === 'none') {
            $query->where(function (Builder $q) {
                $q->whereNull('accounts.creator')
                    ->orWhereNotIn('accounts.creator', User::query()->whereIn('role', ['agent', 'sub_agent'])->select('id'));
            });
            return;
        }

        if ($agent === 'direct') {
            $query->whereIn('accounts.creator', User::query()->whereIn('role', ['admin', 'manager'])->select('id'));
            return;
        }

        $user = User::find((int) $agent);
        if (! $user) {
            $query->whereRaw('1 = 0');
            return;
        }

        if (in_array($user->role, ['agent', 'sub_agent'], true)) {
            app(AccountAccessService::class)->applyVisibleToReseller($query, $user);
            return;
        }

        $query->where('accounts.creator', $user->id);
    }

    private function applyDateRange(Builder $query, string $column, string $from, string $to): void
    {
        if ($from !== '' && ($date = self::parseDate($from))) {
            $query->where('accounts.' . $column, '>=', $date);
        }

        if ($to !== '' && ($date = self::parseDate($to, true))) {
            $query->where('accounts.' . $column, '<=', $date);
        }
    }

    private function applyRenewalRange(Builder $query, string $from, string $to): void
    {
        if (! Schema::hasTable('renewal_operations') || ($from === '' && $to === '')) {
            if ($from !== '' || $to !== '') {
                $query->whereRaw('1 = 0');
            }
            return;
        }

        $fromDate = $from !== '' ? self::parseDate($from) : null;
        $toDate = $to !== '' ? self::parseDate($to, true) : null;

        $query->whereExists(function ($sub) use ($fromDate, $toDate) {
            $sub->select(DB::raw(1))->from('renewal_operations')
                ->whereColumn('renewal_operations.account_id', 'accounts.id')
                ->whereNotNull('renewal_operations.completed_at');

            if ($fromDate) {
                $sub->where('renewal_operations.completed_at', '>=', $fromDate);
            }
            if ($toDate) {
                $sub->where('renewal_operations.completed_at', '<=', $toDate);
            }
        });
    }

    private function applyTraffic(Builder $query, array $filters): void
    {
        $gb = self::GB;

        switch ($filters['traffic']) {
            case 'remaining':
                $query->where('accounts.max_usage', '>', 0)->whereColumn('accounts.usage', '<', 'accounts.max_usage');
                break;
            case 'exhausted':
                $query->where(fn (Builder $q) => $q->whereNotNull('accounts.quota_exhausted_at')->orWhere(fn (Builder $q) => $q->where('accounts.max_usage', '>', 0)->whereColumn('accounts.usage', '>=', 'accounts.max_usage')));
                break;
            case 'over50':
                $query->where('accounts.max_usage', '>', 0)->whereRaw('`accounts`.`usage` * 100 >= `accounts`.`max_usage` * 50');
                break;
            case 'over80':
                $query->where('accounts.max_usage', '>', 0)->whereRaw('`accounts`.`usage` * 100 >= `accounts`.`max_usage` * 80');
                break;
            case 'over90':
                $query->where('accounts.max_usage', '>', 0)->whereRaw('`accounts`.`usage` * 100 >= `accounts`.`max_usage` * 90');
                break;
            case 'full':
                $query->where('accounts.max_usage', '>', 0)->whereColumn('accounts.usage', '>=', 'accounts.max_usage');
                break;
            case 'unlimited':
                $query->where(fn (Builder $q) => $q->whereNull('accounts.max_usage')->orWhere('accounts.max_usage', '<=', 0));
                break;
        }

        if (($filters['usage_min'] ?? '') !== '') {
            $query->where('accounts.usage', '>=', (float) $filters['usage_min'] * $gb);
        }

        if (($filters['usage_max'] ?? '') !== '') {
            $query->where('accounts.usage', '<=', (float) $filters['usage_max'] * $gb);
        }
    }

    private function applyConnection(Builder $query, string $connection): void
    {
        if ($connection === '' || ! Schema::hasTable('radacct')) {
            if ($connection !== '') {
                $query->whereRaw('1 = 0');
            }
            return;
        }

        match ($connection) {
            'online' => $query->where('accounts.is_online', 1),
            'offline' => $query->where(fn (Builder $q) => $q->where('accounts.is_online', 0)->orWhereNull('accounts.is_online')),
            'connected24h' => $this->whereSessionSince($query, now()->subDay(), true),
            'inactive7d' => $this->whereSessionSince($query, now()->subDays(7), false),
            'inactive30d' => $this->whereSessionSince($query, now()->subDays(30), false),
            'multi' => $query->whereRaw('(SELECT COUNT(*) FROM radacct WHERE radacct.username = accounts.username AND radacct.acctstoptime IS NULL) >= 2'),
            'overlimit' => $query->where('accounts.multi_login', '>', 0)
                ->whereRaw('(SELECT COUNT(*) FROM radacct WHERE radacct.username = accounts.username AND radacct.acctstoptime IS NULL) > accounts.multi_login'),
            default => null,
        };
    }

    private function whereSessionSince(Builder $query, CarbonInterface $since, bool $exists): void
    {
        $timestamp = self::sessionTimestampSql();
        $callback = function ($sub) use ($since, $timestamp) {
            $sub->select(DB::raw(1))->from('radacct')
                ->whereColumn('radacct.username', 'accounts.username')
                ->whereRaw($timestamp . ' >= ?', [$since->toDateTimeString()]);
        };

        $exists ? $query->whereExists($callback) : $query->whereNotExists($callback);
    }

    private function applyExtras(Builder $query, array $filters): void
    {
        if ($filters['customer_link'] === 'unlinked') {
            $query->whereDoesntHave('users');
        } elseif ($filters['customer_link'] === 'linked') {
            $query->whereHas('users');
        }

        if ($filters['has_note'] !== '' && Schema::hasColumn('accounts', 'admin_note')) {
            $filters['has_note'] === 'yes'
                ? $query->whereNotNull('accounts.admin_note')->where('accounts.admin_note', '!=', '')
                : $query->where(fn (Builder $q) => $q->whereNull('accounts.admin_note')->orWhere('accounts.admin_note', ''));
        }

        if ($filters['archived'] !== '') {
            $filters['archived'] === 'yes'
                ? $query->whereNotNull('accounts.archived_at')
                : $query->whereNull('accounts.archived_at');
        }

        foreach ($filters['tags'] as $tag) {
            if (Schema::hasColumn('accounts', 'admin_tags')) {
                $query->where('accounts.admin_tags', 'like', '%"' . str_replace('"', '', $tag) . '"%');
            }
        }
    }
}
