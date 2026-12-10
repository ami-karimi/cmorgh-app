<?php

namespace App\Mobile;

use App\Models\Accounts;
use App\Models\Backup;
use App\Models\StoreOrder;
use App\Models\SupportTicket;
use App\Models\TopupRequest;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Real attention counters for the mobile navigation.
 *
 * They are computed once per request and cached for a few seconds so a burst
 * of Livewire navigations does not run the same aggregates repeatedly. No
 * client polling is involved: the badges travel with the rendered layout.
 */
final class MobileNavigationBadges
{
    private const TTL_SECONDS = 20;

    /** @return array<string, int> */
    public static function for(?User $user): array
    {
        if (! $user) {
            return [];
        }

        $key = 'mobile-nav-badges:v2:' . $user->id . ':' . $user->role;

        try {
            return Cache::remember($key, self::TTL_SECONDS, fn () => self::compute($user));
        } catch (\Throwable) {
            return self::compute($user);
        }
    }

    /** @return array<string, int> */
    private static function compute(User $user): array
    {
        $role = MobileNavigation::roleFor($user);

        return match ($role) {
            MobileNavigation::ROLE_ADMIN => self::admin(),
            MobileNavigation::ROLE_RESELLER => self::reseller($user),
            MobileNavigation::ROLE_CUSTOMER => self::customer($user),
            default => [],
        };
    }

    /** @return array<string, int> */
    private static function admin(): array
    {
        $tickets = self::count(fn () => SupportTicket::whereIn('status', ['new', 'in_progress'])->count());
        $orders = self::count(fn () => self::pendingOrdersQuery()->count());
        $topups = self::count(fn () => TopupRequest::whereIn('status', ['pending', 'paid'])->count());
        $backups = self::count(fn () => Schema::hasTable('backups') ? Backup::where('status', 'failed')->count() : 0);
        $v2ray = self::count(fn () => Schema::hasTable('xui_alerts')
            ? DB::table('xui_alerts')->whereNull('resolved_at')->count()
            : 0);

        return [
            'tickets' => $tickets,
            'orders' => $orders,
            'topups' => $topups,
            'backups' => $backups,
            'v2ray' => $v2ray,
            'attention' => $orders + $topups + $v2ray,
        ];
    }

    /** @return array<string, int> */
    private static function reseller(User $user): array
    {
        $tickets = self::count(fn () => SupportTicket::where('user_id', $user->id)->where('status', 'answered')->count());
        $orders = self::count(fn () => self::pendingOrdersQuery($user->id)->count());
        $services = self::count(fn () => self::expiringServicesQuery(self::downlineIds($user))->count());

        return [
            'tickets' => $tickets,
            'orders' => $orders,
            'services' => $services,
            'attention' => $tickets + $orders,
        ];
    }

    /** @return array<string, int> */
    private static function customer(User $user): array
    {
        $tickets = self::count(fn () => SupportTicket::where('user_id', $user->id)->where('status', 'answered')->count());
        $orders = self::count(fn () => StoreOrder::where('user_id', $user->id)->where('status', 'pending')->count());
        $services = self::count(fn () => $user->vpnAccounts()
            ->where('is_enabled', 1)
            ->whereNotNull('expire_date')
            ->whereBetween('expire_date', [now(), now()->addDays(3)])
            ->count());

        return [
            'tickets' => $tickets,
            'orders' => $orders,
            'services' => $services,
            'attention' => $orders,
        ];
    }

    private static function count(callable $callback): int
    {
        try {
            return max(0, (int) $callback());
        } catch (\Throwable) {
            // A missing legacy table must never break the shell.
            return 0;
        }
    }

    private static function pendingOrdersQuery(?int $agentId = null)
    {
        return StoreOrder::query()
            ->when($agentId, fn ($query) => $query->where('agent_id', $agentId))
            ->where(function ($query) {
                $query->where('status', 'pending')
                    ->orWhere(function ($paid) {
                        $paid->where('status', 'paid')
                            ->whereIn('fulfillment_state', ['failed', 'requires_review']);
                    });
            });
    }

    /** @param array<int, int> $creatorIds */
    private static function expiringServicesQuery(array $creatorIds)
    {
        return Accounts::query()
            ->whereIn('creator', $creatorIds)
            ->where('is_enabled', 1)
            ->whereNotNull('expire_date')
            ->whereBetween('expire_date', [now(), now()->addDays(3)]);
    }

    /** @return array<int, int> */
    private static function downlineIds(User $user): array
    {
        try {
            if (! Schema::hasTable('users')) {
                return [(int) $user->id];
            }

            $direct = User::where('creator', $user->id)->pluck('id')->map(fn ($id) => (int) $id)->all();
            $subAgents = User::whereIn('creator', $direct)->where('role', 'sub_agent')->pluck('id')->map(fn ($id) => (int) $id)->all();
            $subCustomers = $subAgents ? User::whereIn('creator', $subAgents)->pluck('id')->map(fn ($id) => (int) $id)->all() : [];

            return array_values(array_unique(array_merge([(int) $user->id], $direct, $subAgents, $subCustomers)));
        } catch (\Throwable) {
            return [(int) $user->id];
        }
    }
}