<?php

namespace App\Services\V2Ray;

use App\Models\Accounts;
use App\Models\Financial;
use App\Models\Group;
use App\Models\RenewalOperation;
use App\Models\User;
use App\Models\UserActivity;
use App\Services\Renewal\AccountAccessService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Scoped, server-side query layer for V2Ray accounts shared by the Telegram
 * bot views. Visibility rules mirror AccountAccessService (including the
 * reseller customer-ownership rules) so a callback can never see a service
 * outside the actor's scope.
 */
class V2RayAccountService
{
    public function __construct(
        private readonly V2RayService $v2ray = new V2RayService(),
        private readonly AccountAccessService $access = new AccountAccessService(),
    ) {
    }

    public function v2ray(): V2RayService
    {
        return $this->v2ray;
    }

    public function isStaff(User $actor): bool
    {
        return in_array($actor->role, ['admin', 'manager', 'superadmin'], true);
    }

    public function isReseller(User $actor): bool
    {
        return in_array($actor->role, ['agent', 'sub_agent'], true);
    }

    public function isCustomer(User $actor): bool
    {
        return $actor->role === 'customer';
    }

    /** Accounts of the V2Ray protocol that this actor is allowed to see. */
    public function visibleQuery(User $actor): Builder
    {
        $query = Accounts::query()
            ->with(['group', 'creatorUser', 'v2rayClient.server', 'v2raySubscription'])
            ->where('service_group', V2RayService::SERVICE_GROUP);

        if ($this->isStaff($actor)) {
            return $query;
        }

        if ($this->isReseller($actor)) {
            return $this->access->applyVisibleToReseller($query, $actor);
        }

        if ($this->isCustomer($actor)) {
            return $query->whereIn('id', DB::table('user_accounts')
                ->select('account_id')
                ->where('user_id', $actor->id));
        }

        return $query->whereRaw('1 = 0');
    }

    public function findVisible(User $actor, int $id): ?Accounts
    {
        return $this->visibleQuery($actor)->whereKey($id)->first();
    }

    public function canManage(User $actor, Accounts $account): bool
    {
        return $this->v2ray->isV2Ray($account) && $this->access->canManage($actor, $account);
    }

    /** @return array<string,string> */
    public function filterLabels(): array
    {
        return [
            'all' => 'همه',
            'active' => 'فعال',
            'near_expiry' => 'نزدیک انقضا',
            'expired' => 'منقضی',
            'quota_exhausted' => 'اتمام حجم',
            'disabled' => 'غیرفعال',
        ];
    }

    public function normalizeFilter(?string $filter): string
    {
        $filter = (string) $filter;

        return array_key_exists($filter, $this->filterLabels()) ? $filter : 'all';
    }

    /**
     * @param array{status?:string,node_id?:int,customer_id?:int,agent_id?:int,protocol?:string,search?:string} $filters
     */
    public function paginate(User $actor, array $filters = [], int $page = 1, ?int $perPage = null): LengthAwarePaginator
    {
        $perPage = max(1, min(20, $perPage ?? (int) config('v2ray.bot_per_page', 6)));
        $query = $this->applyFilters($this->visibleQuery($actor), $actor, $filters);

        return $query->orderByDesc('id')->paginate($perPage, ['*'], 'page', max(1, $page));
    }

    public function count(User $actor, array $filters = []): int
    {
        return $this->applyFilters($this->visibleQuery($actor), $actor, $filters)->count();
    }

    public function applyFilters(Builder $query, User $actor, array $filters): Builder
    {
        $status = $this->normalizeFilter($filters['status'] ?? 'all');

        switch ($status) {
            case 'active':
                $query->where('is_enabled', 1)
                    ->where(function ($q) {
                        $q->where('expired', 0)->orWhereNull('expired');
                    })
                    ->where(function ($q) {
                        $q->whereNull('expire_date')->orWhere('expire_date', '>', now());
                    })
                    ->where(function ($q) {
                        $q->where('max_usage', '<=', 0)->orWhereColumn('usage', '<', 'max_usage');
                    });
                break;
            case 'near_expiry':
                $days = (int) config('v2ray.near_expiry_days', 3);
                $query->where('is_enabled', 1)
                    ->where(function ($q) {
                        $q->where('expired', 0)->orWhereNull('expired');
                    })
                    ->whereNotNull('expire_date')
                    ->whereBetween('expire_date', [now(), now()->addDays($days)]);
                break;
            case 'expired':
                $query->where(function ($q) {
                    $q->where('expired', 1)->orWhere('expire_date', '<', now());
                });
                break;
            case 'quota_exhausted':
                $query->where('max_usage', '>', 0)->whereColumn('usage', '>=', 'max_usage');
                break;
            case 'disabled':
                $query->where('is_enabled', 0);
                break;
        }

        if (! empty($filters['node_id'])) {
            $nodeId = (int) $filters['node_id'];
            $query->whereHas('v2rayClient', fn (Builder $client) => $client->where('xui_server_id', $nodeId));
        }

        if (! empty($filters['protocol'])) {
            $query->where('protocol_v2ray', strtolower((string) $filters['protocol']));
        }

        if (! empty($filters['customer_id'])) {
            $customerId = (int) $filters['customer_id'];
            $query->where(function ($q) use ($customerId) {
                $q->where('creator', $customerId)
                    ->orWhereIn('id', DB::table('user_accounts')->select('account_id')->where('user_id', $customerId));
            });
        }

        if (! empty($filters['agent_id'])) {
            $agent = User::find((int) $filters['agent_id']);
            if (! $agent || ! $this->isReseller($agent)) {
                $query->whereRaw('1 = 0');
            } else {
                $this->access->applyVisibleToReseller($query, $agent);
            }
        }

        $term = trim((string) ($filters['search'] ?? ''));
        if ($term !== '') {
            $like = '%' . $term . '%';
            $query->where(function ($q) use ($term, $like) {
                $q->where('username', 'like', $like)
                    ->orWhere('name', 'like', $like)
                    ->orWhere('remark_v2ray', 'like', $like)
                    ->orWhere('phonenumber', 'like', $like)
                    ->orWhere('email', 'like', $like)
                    ->orWhereHas('creatorUser', function ($userQuery) use ($like) {
                        $userQuery->where('name', 'like', $like)
                            ->orWhere('phone', 'like', $like)
                            ->orWhere('email', 'like', $like)
                            ->orWhere('telegram_id', 'like', $like);
                    });

                if (ctype_digit($term)) {
                    $q->orWhere('id', (int) $term);
                }
            });
        }

        return $query;
    }

    /** @return array<string,int> */
    public function stats(User $actor): array
    {
        $base = $this->visibleQuery($actor);
        $stats = [];
        foreach (array_keys($this->filterLabels()) as $status) {
            $stats[$status] = (clone $base)->where(function ($q) use ($actor, $status) {
                $this->applyFilters($q, $actor, ['status' => $status]);
            })->count();
        }

        return $stats;
    }

    /** Customer accounts visible to an actor, for filter lists/new customer selection. */
    public function customerOptions(User $actor, string $search = ''): Collection
    {
        $query = User::query()
            ->where('role', 'customer')
            ->where('is_active', 1)
            ->orderBy('name');

        if ($this->isReseller($actor)) {
            $query->whereIn('id', $this->access->resellerNetworkIds($actor));
        } elseif ($this->isCustomer($actor)) {
            $query->whereKey($actor->id);
        } elseif (! $this->isStaff($actor)) {
            return collect();
        }

        if (trim($search) !== '') {
            $like = '%' . trim($search) . '%';
            $query->where(function ($q) use ($like) {
                $q->where('name', 'like', $like)
                    ->orWhere('phone', 'like', $like)
                    ->orWhere('email', 'like', $like)
                    ->orWhere('telegram_id', 'like', $like);
            });
        }

        return $query->limit(30)->get();
    }

    public function statsForReseller(User $reseller): array
    {
        $ids = $this->access->resellerNetworkIds($reseller);
        $base = $this->access->applyVisibleToReseller(
            Accounts::query()->where('service_group', V2RayService::SERVICE_GROUP),
            $reseller
        );

        $spent = Financial::query()
            ->where('for', $reseller->id)
            ->where('approved', 1)
            ->where('type', 'minus')
            ->sum('price');

        $renewals = 0;
        if (Schema::hasTable('renewal_operations')) {
            $accountIds = (clone $base)->pluck('id');
            $renewals = $accountIds->isEmpty() ? 0 : RenewalOperation::query()
                ->whereIn('account_id', $accountIds)
                ->where('status', 'completed')
                ->count();
        }

        return [
            'services' => (clone $base)->count(),
            'active' => (clone $base)->where('is_enabled', 1)->where(function ($q) {
                $q->where('expired', 0)->orWhereNull('expired');
            })->where(function ($q) {
                $q->whereNull('expire_date')->orWhere('expire_date', '>', now());
            })->count(),
            'expired' => (clone $base)->where(function ($q) {
                $q->where('expired', 1)->orWhere('expire_date', '<', now());
            })->count(),
            'usage' => (int) (clone $base)->sum('usage'),
            'renewals' => $renewals,
            'wallet_balance' => (int) ($reseller->balance ?? 0),
            'total_spent' => (int) $spent,
        ];
    }

    /**
     * Purchase/sale price gap per active V2Ray plan for a reseller. Uses the
     * shared Group price methods so it stays consistent with the panels.
     *
     * @return array<int,array{name:string,buy:int,sell:int,margin:int}>
     */
    public function priceMargins(User $seller): array
    {
        if (! $this->isReseller($seller)) {
            return [];
        }

        return Group::query()
            ->where('is_enabled', 1)
            ->forServiceGroup('v2ray')
            ->orderBy('sort_order')
            ->get()
            ->map(function (Group $group) use ($seller) {
                $buy = (int) round($group->getFinalPriceFor($seller));
                $sell = (int) round($group->getBaseSellingPriceFor($seller));

                return [
                    'name' => (string) $group->name,
                    'buy' => $buy,
                    'sell' => $sell,
                    'margin' => max(0, $sell - $buy),
                ];
            })
            ->values()
            ->all();
    }

    public function activeResellers(): Collection
    {
        return User::query()
            ->whereIn('role', ['agent', 'sub_agent'])
            ->where('is_active', 1)
            ->orderBy('name')
            ->get();
    }

    public function customerFor(Accounts $account): ?User
    {
        return $account->users()->first();
    }

    public function ownerLabel(Accounts $account): string
    {
        $owner = $account->creatorUser;

        if (! $owner) {
            return $account->creator ? ('کاربر #' . $account->creator) : 'سیستم';
        }

        $label = $owner->name ?: ($owner->phone ?: ('کاربر #' . $owner->id));
        $role = $owner->role;

        if (in_array($role, ['agent', 'sub_agent'], true)) {
            return $label . ' (نماینده)';
        }

        if ($role === 'customer') {
            $parent = $owner->parentAgent;
            if ($parent && in_array($parent->role, ['agent', 'sub_agent'], true)) {
                return $label . ' — نماینده: ' . ($parent->name ?: ('#' . $parent->id));
            }
        }

        return $label;
    }

    public function formatBytes(int $bytes): string
    {
        if ($bytes <= 0) {
            return '0 B';
        }

        $units = ['B', 'KB', 'MB', 'GB', 'TB'];
        $power = (int) min(count($units) - 1, floor(log($bytes, 1024)));

        return round($bytes / (1024 ** $power), 2) . ' ' . $units[$power];
    }

    public function expiryText(Accounts $account): string
    {
        if (! $account->expire_date) {
            return ((int) ($account->expire_set ?? 1) === 0) ? 'پس از اولین اتصال' : 'بدون انقضا';
        }

        $date = \Morilog\Jalali\Jalalian::fromCarbon(\Carbon\Carbon::parse($account->expire_date))->format('Y/m/d H:i');
        $minutes = \Carbon\CarbonImmutable::now()->diffInMinutes(\Carbon\CarbonImmutable::parse($account->expire_date), false);

        if ($minutes <= 0) {
            return $date . ' (منقضی شده)';
        }

        return $date . ' (' . (int) floor($minutes / 1440) . ' روز مانده)';
    }

    public function volumeText(Accounts $account): string
    {
        $max = (int) ($account->max_usage ?? 0);
        $used = (int) ($account->usage ?? 0);

        if ($max <= 0) {
            return 'نامحدود ∞ | مصرف: ' . $this->formatBytes($used);
        }

        $remaining = max(0, $max - $used);

        return "{$this->formatBytes($used)} / {$this->formatBytes($max)} | باقی‌مانده: {$this->formatBytes($remaining)} (" . $this->v2ray->usagePercent($account) . '%)';
    }

    /** @return Collection<int,array{title:string,at:mixed,actor:string,kind:string}> */
    public function history(Accounts $account, int $limit = 15): Collection
    {
        $items = collect();

        if (Schema::hasTable('users_activity')) {
            $activities = UserActivity::query()
                ->with('causer')
                ->where('user_id', $account->id)
                ->latest('id')
                ->limit($limit)
                ->get();

            foreach ($activities as $activity) {
                $items->push([
                    'title' => (string) $activity->content,
                    'at' => $activity->created_at,
                    'actor' => $activity->causer?->name ?: 'سیستم',
                    'kind' => 'activity',
                ]);
            }
        }

        if (Schema::hasTable('renewal_operations')) {
            $operations = RenewalOperation::query()
                ->with('actor')
                ->where('account_id', $account->id)
                ->latest('id')
                ->limit($limit)
                ->get();

            foreach ($operations as $operation) {
                $type = $operation->type === 'migration' ? 'تغییر نوع' : 'تمدید';
                $status = match ($operation->status) {
                    'completed' => 'موفق',
                    'failed' => 'ناموفق',
                    'rolled_back' => 'برگردانده‌شده',
                    'processing' => 'در حال پردازش',
                    default => (string) $operation->status,
                };
                $items->push([
                    'title' => "{$type} {$status} - " . number_format((float) $operation->price) . ' تومان',
                    'at' => $operation->completed_at ?: $operation->created_at,
                    'actor' => $operation->actor?->name ?: 'سیستم',
                    'kind' => 'renewal',
                ]);
            }
        }

        return $items->sortByDesc(fn ($item) => optional($item['at'])->getTimestamp() ?? 0)->take($limit)->values();
    }
}
