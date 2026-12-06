<?php

namespace App\Services\Reconciliation\Cleanup;

use App\Models\Accounts;

class ReplacementServiceResolver
{
    /** Another active, non-expired service owned by the same user blocks cleanup. */
    public function activeReplacement(Accounts $account): ?Accounts
    {
        $ownerIds = $account->users()->pluck("users.id")->all();
        if ($ownerIds === []) {
            return null;
        }

        return Accounts::query()
            ->join("user_accounts", "accounts.id", "=", "user_accounts.account_id")
            ->whereIn("user_accounts.user_id", $ownerIds)
            ->where("accounts.id", "!=", $account->id)
            ->where("accounts.is_enabled", 1)
            ->whereNull("accounts.archived_at")
            ->whereNull("accounts.deleted_at")
            ->where(function ($query) {
                $query->whereNull("accounts.expire_date")
                    ->orWhere("accounts.expire_date", ">", now());
            })
            ->where(function ($query) {
                $query->where("accounts.max_usage", 0)
                    ->orWhereColumn("accounts.usage", "<", "accounts.max_usage");
            })
            ->select("accounts.*")
            ->orderByDesc("accounts.id")
            ->first();
    }
}

