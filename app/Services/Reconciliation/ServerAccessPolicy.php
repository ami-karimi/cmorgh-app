<?php

namespace App\Services\Reconciliation;

use App\Models\Nas;
use App\Models\ReconciliationServerAccess;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Current project roles are admin/manager only. A manager with explicit
 * reconciliation_server_access rows is restricted to those servers; without
 * rows the historical "all servers" behaviour is preserved.
 */
class ServerAccessPolicy
{
    public function isReconciler(?User $user): bool
    {
        return $user !== null && in_array($user->role, ["admin", "manager"], true);
    }

    public function isRestricted(?User $user): bool
    {
        if (! $this->isReconciler($user) || $user->role === "admin") {
            return false;
        }

        if (! config("reconciliation.server_access.manager_restricted_when_mapped", true)) {
            return false;
        }

        return ReconciliationServerAccess::where("user_id", $user->id)->exists();
    }

    public function allowedServerIds(?User $user): array
    {
        if (! $this->isReconciler($user)) {
            return [];
        }

        if ($user->role === "admin" || ! config("reconciliation.server_access.manager_restricted_when_mapped", true)) {
            return Nas::query()->pluck("id")->map(fn ($id) => (int) $id)->all();
        }

        $mapped = ReconciliationServerAccess::where("user_id", $user->id)->pluck("server_id")->map(fn ($id) => (int) $id);

        if ($mapped->isEmpty()) {
            return Nas::query()->pluck("id")->map(fn ($id) => (int) $id)->all();
        }

        return $mapped->all();
    }

    public function allowedServers(?User $user): Collection
    {
        return Nas::query()->whereIn("id", $this->allowedServerIds($user))->orderBy("name")->get();
    }

    public function canManage(?User $user, int $serverId): bool
    {
        return in_array($serverId, $this->allowedServerIds($user), true);
    }

    public function authorize(?User $user, int $serverId): void
    {
        abort_unless($this->canManage($user, $serverId), 403, "شما مجوز مدیریت این سرور را ندارید.");
    }
}

