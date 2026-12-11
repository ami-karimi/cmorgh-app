<?php

namespace App\Services\Announcements;

use App\Models\Accounts;
use App\Models\Announcement;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/** Single source of truth for "who may see this announcement and where". */
final class AnnouncementAudience
{
    private array $serviceCache = [];
    private array $balanceCache = [];
    private ?array $panelPages = null;

    public function canSee(?User $user, Announcement $announcement, ?string $routeName = null): bool
    {
        if (! $announcement->isLiveNow()) {
            return false;
        }

        if (! $this->matchesRole($user, $announcement)) {
            return false;
        }

        if (! $this->matchesPage($announcement, $routeName)) {
            return false;
        }

        return $this->matchesTargeting($user, $announcement);
    }

    public function matchesRole(?User $user, Announcement $announcement): bool
    {
        $roles = $announcement->roleList();

        if ($user === null) {
            return in_array('guest', $roles, true);
        }

        if (in_array('all', $roles, true)) {
            return true;
        }

        return in_array($user->role, $roles, true);
    }

    public function matchesPage(Announcement $announcement, ?string $routeName = null): bool
    {
        $pages = $announcement->pageList();
        if ($pages === []) {
            $pages = ['all_panel'];
        }

        if (in_array('all', $pages, true)) {
            return true;
        }

        $routeName ??= request()->route()?->getName();
        if (! $routeName) {
            return false;
        }

        foreach ($pages as $page) {
            if ($page === 'all_panel') {
                if ($this->isPanelRoute($routeName)) {
                    return true;
                }
                continue;
            }

            if (Str::is($page, $routeName)) {
                return true;
            }
        }

        return false;
    }

    public function matchesTargeting(?User $user, Announcement $announcement): bool
    {
        $targeting = array_merge((array) config('announcements.targeting_defaults', []), (array) ($announcement->targeting ?? []));

        $hasFilter = $this->hasAudienceFilter($targeting);

        if ($user === null) {
            return ! $hasFilter;
        }

        $ids = fn (string $key): array => array_values(array_filter(array_map('intval', (array) ($targeting[$key] ?? []))));

        $parentAgents = $ids('parent_agent_ids');
        if ($parentAgents !== [] && ! in_array((int) $user->creator, $parentAgents, true)) {
            return false;
        }

        $agents = $ids('agent_ids');
        if ($agents !== [] && ! ($user->role === 'agent' && in_array((int) $user->id, $agents, true))) {
            return false;
        }

        $subAgents = $ids('sub_agent_ids');
        if ($subAgents !== []) {
            $isSubAgent = $user->role === 'sub_agent' && in_array((int) $user->id, $subAgents, true);
            $isCustomerOfSubAgent = in_array($user->role, ['customer', 'sub_agent'], true)
                && in_array((int) $user->creator, $subAgents, true);
            if (! $isSubAgent && ! $isCustomerOfSubAgent) {
                return false;
            }
        }

        $users = $ids('user_ids');
        if ($users !== [] && ! in_array((int) $user->id, $users, true)) {
            return false;
        }

        $hasActive = ! empty($targeting['has_active_service']);
        $hasNone = ! empty($targeting['has_no_service']);
        if ($hasActive || $hasNone) {
            $active = $this->hasActiveService($user);
            if ($hasActive && ! $active) {
                return false;
            }
            if ($hasNone && $active) {
                return false;
            }
        }

        if (($targeting['wallet_min'] ?? null) !== null || ($targeting['wallet_max'] ?? null) !== null) {
            $balance = $this->balance($user);
            if (($targeting['wallet_min'] ?? null) !== null && $balance < (int) $targeting['wallet_min']) {
                return false;
            }
            if (($targeting['wallet_max'] ?? null) !== null && $balance > (int) $targeting['wallet_max']) {
                return false;
            }
        }

        if (! empty($targeting['joined_from'])) {
            $from = Carbon::parse($targeting['joined_from'])->startOfDay();
            if ($user->created_at && $user->created_at->lt($from)) {
                return false;
            }
        }

        if (! empty($targeting['joined_to'])) {
            $to = Carbon::parse($targeting['joined_to'])->endOfDay();
            if ($user->created_at && $user->created_at->gt($to)) {
                return false;
            }
        }

        return true;
    }

    public function hasAudienceFilter(array $targeting): bool
    {
        foreach (['parent_agent_ids', 'agent_ids', 'sub_agent_ids', 'user_ids'] as $key) {
            if (! empty($targeting[$key])) {
                return true;
            }
        }

        return ! empty($targeting['has_active_service'])
            || ! empty($targeting['has_no_service'])
            || ($targeting['wallet_min'] ?? null) !== null
            || ($targeting['wallet_max'] ?? null) !== null
            || ! empty($targeting['joined_from'])
            || ! empty($targeting['joined_to']);
    }

    public function hasActiveService(User $user): bool
    {
        $key = (int) $user->id;
        if (array_key_exists($key, $this->serviceCache)) {
            return $this->serviceCache[$key];
        }

        try {
            if (! Schema::hasTable('accounts')) {
                return $this->serviceCache[$key] = false;
            }

            $accountIds = Schema::hasTable('user_accounts')
                ? DB::table('user_accounts')->where('user_id', $user->id)->pluck('account_id')->all()
                : [];

            $query = Accounts::query()
                ->where('is_enabled', 1)
                ->where(fn ($q) => $q->whereNull('expire_date')->orWhere('expire_date', '>', now()));

            if (Schema::hasColumn('accounts', 'archived_at')) {
                $query->whereNull('archived_at');
            }

            if ($accountIds !== []) {
                $query->whereIn('id', $accountIds);
            } else {
                $query->where('creator', $user->id);
            }

            return $this->serviceCache[$key] = $query->exists();
        } catch (\Throwable) {
            return $this->serviceCache[$key] = false;
        }
    }

    public function balance(User $user): int
    {
        $key = (int) $user->id;
        if (! array_key_exists($key, $this->balanceCache)) {
            try {
                $this->balanceCache[$key] = (int) $user->balance;
            } catch (\Throwable) {
                $this->balanceCache[$key] = 0;
            }
        }

        return $this->balanceCache[$key];
    }

    public function estimate(array $roles, array $targeting): int
    {
        if (! Schema::hasTable('users')) {
            return 0;
        }

        if (in_array('guest', $roles, true) && count($roles) === 1) {
            return 0;
        }

        try {
            $query = User::query()->where('is_active', 1);

            if (! in_array('all', $roles, true)) {
                $query->whereIn('role', array_values(array_diff($roles, ['guest', 'all'])));
            }

            if (! empty($targeting['user_ids'])) {
                $query->whereIn('id', array_map('intval', (array) $targeting['user_ids']));
            }

            if (! empty($targeting['agent_ids'])) {
                $query->where('role', 'agent')->whereIn('id', array_map('intval', (array) $targeting['agent_ids']));
            }

            if (! empty($targeting['parent_agent_ids'])) {
                $query->whereIn('creator', array_map('intval', (array) $targeting['parent_agent_ids']));
            }

            if (! empty($targeting['sub_agent_ids'])) {
                $query->where(fn ($q) => $q->where(fn ($sub) => $sub->where('role', 'sub_agent')->whereIn('id', array_map('intval', (array) $targeting['sub_agent_ids'])))
                    ->orWhere(fn ($customer) => $customer->whereIn('role', ['customer', 'sub_agent'])->whereIn('creator', array_map('intval', (array) $targeting['sub_agent_ids']))));
            }

            if (! empty($targeting['joined_from'])) {
                $query->where('created_at', '>=', Carbon::parse($targeting['joined_from'])->startOfDay());
            }

            if (! empty($targeting['joined_to'])) {
                $query->where('created_at', '<=', Carbon::parse($targeting['joined_to'])->endOfDay());
            }

            return (int) $query->count();
        } catch (\Throwable) {
            return 0;
        }
    }

    public function isPanelRoute(?string $routeName): bool
    {
        if (! $routeName) {
            return false;
        }

        return in_array($routeName, $this->panelPages(), true);
    }

    private function panelPages(): array
    {
        if ($this->panelPages !== null) {
            return $this->panelPages;
        }

        $pages = config('announcements.pages', []);
        $panel = [];

        foreach ($pages as $key => $page) {
            if (in_array($page['group'] ?? '', ['کاربر', 'نماینده', 'مدیر'], true)) {
                $panel[] = $key;
            }
        }

        foreach (['support.index', 'announcements.center'] as $shared) {
            if (isset($pages[$shared])) {
                $panel[] = $shared;
            }
        }

        return $this->panelPages = array_values(array_unique($panel));
    }
}
