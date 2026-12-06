<?php

namespace App\Services\Renewal;

use App\Models\Accounts;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

class AccountAccessService
{
    public function isAdmin(?User $user): bool
    {
        return $user && in_array($user->role, ['admin', 'manager', 'superadmin'], true);
    }

    public function isReseller(?User $user): bool
    {
        return $user && in_array($user->role, ['agent', 'sub_agent'], true);
    }

    public function isCustomer(?User $user): bool
    {
        return $user && $user->role === 'customer';
    }

    public function roleKey(?User $user): string
    {
        return $this->isAdmin($user) ? 'admin' : ($this->isReseller($user) ? 'reseller' : 'customer');
    }

    public function canManage(?User $actor, Accounts $account): bool
    {
        if (! $actor) {
            return false;
        }

        if ($this->isAdmin($actor)) {
            return true;
        }

        if ($this->isReseller($actor)) {
            return in_array((int) $account->creator, $this->resellerNetworkIds($actor), true);
        }

        if ($this->isCustomer($actor)) {
            return $actor->vpnAccounts()->whereKey($account->id)->exists();
        }

        return false;
    }

    public function assertCanManage(?User $actor, Accounts $account): void
    {
        if (! $this->canManage($actor, $account)) {
            throw new AuthorizationException('شما به این سرویس دسترسی ندارید.');
        }
    }

    /**
     * The account creator can be the agent, a direct customer, a direct
     * sub-agent or a second-level customer. Mirrors the existing panel rules.
     *
     * @return int[]
     */
    public function resellerNetworkIds(User $agent): array
    {
        $direct = User::where('creator', $agent->id)->pluck('id')->map(fn ($id) => (int) $id)->toArray();
        $second = $direct
            ? User::whereIn('creator', $direct)->pluck('id')->map(fn ($id) => (int) $id)->toArray()
            : [];

        return array_values(array_unique(array_merge([(int) $agent->id], $direct, $second)));
    }

    /** The seller whose price list applies to a customer account. */
    public function sellerForCustomer(User $customer): ?User
    {
        if ((int) $customer->creator <= 0) {
            return null;
        }

        return User::find((int) $customer->creator);
    }

    /** Groups hidden by the relevant seller. */
    public function hiddenGroupIds(?User $actor, Accounts $account): array
    {
        $sellerId = null;

        if ($this->isReseller($actor)) {
            $sellerId = (int) $actor->id;
        } elseif ($this->isCustomer($actor)) {
            $sellerId = (int) ($this->sellerForCustomer($actor)?->id ?? 0);
        }

        if (! $sellerId || ! DB::getSchemaBuilder()->hasTable('agent_hidden_groups')) {
            return [];
        }

        return DB::table('agent_hidden_groups')
            ->where('agent_id', $sellerId)
            ->pluck('group_id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }
}
