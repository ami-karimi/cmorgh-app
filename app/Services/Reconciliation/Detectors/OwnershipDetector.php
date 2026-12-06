<?php

namespace App\Services\Reconciliation\Detectors;

use App\Enums\Reconciliation\IssueType;
use App\Models\Accounts;
use App\Support\Reconciliation\DetectedIssue;
use App\Support\Reconciliation\DetectionContext;
use Illuminate\Support\Facades\DB;

class OwnershipDetector implements Detector
{
    public function detect(DetectionContext $context): array
    {
        $issues = [];

        foreach ($context->dbPeers as $db) {
            if ($db->accountId === null) {
                $issues[] = new DetectedIssue(
                    type: IssueType::OrphanedDatabasePeer,
                    serverId: $context->server->id,
                    identity: $db->identity() . ":deleted-account",
                    title: "رکورد WireGuard به اکانت حذف‌شده اشاره می‌کند",
                    summary: "رکورد WireGuard #{$db->wgId} به اکانتی متصل است که دیگر در دیتابیس وجود ندارد.",
                    dbState: "ORPHANED",
                    serverState: "UNKNOWN",
                    wireguardUserId: $db->wgId,
                    publicKey: $db->publicKey,
                    ip: $db->ip,
                    evidence: ["account_id" => $db->accountId, "wireguard_user_id" => $db->wgId],
                );
                continue;
            }

            if ($db->ownerId === null) {
                $issues[] = new DetectedIssue(
                    type: IssueType::OrphanedDatabasePeer,
                    serverId: $context->server->id,
                    identity: $db->identity() . ":no-owner",
                    title: "Peer مالک مشخصی در دیتابیس ندارد",
                    summary: "اکانت #{$db->accountId} هیچ کاربر متصلی ندارد؛ حذف این Peer نیازمند بررسی مدیریتی است.",
                    dbState: "NO_OWNER",
                    serverState: "UNKNOWN",
                    accountId: $db->accountId,
                    wireguardUserId: $db->wgId,
                    publicKey: $db->publicKey,
                    ip: $db->ip,
                    evidence: ["account_id" => $db->accountId, "wireguard_user_id" => $db->wgId],
                );
            }
        }

        $accountIds = collect($context->dbPeers)->pluck("accountId")->filter()->unique()->all();

        $accounts = Accounts::query()
            ->whereIn("id", $accountIds)
            ->whereDoesntHave("users")
            ->limit(500)
            ->get();

        foreach ($accounts as $account) {
            $issues[] = new DetectedIssue(
                type: IssueType::ServiceWithoutOwner,
                serverId: $context->server->id,
                identity: "service:" . $account->id,
                title: "سرویس VPN به هیچ حساب کاربری متصل نیست",
                summary: "اکانت " . ($account->username ?: "#{$account->id}") . " هیچ کاربری در جدول ارتباط کاربر و سرویس ندارد.",
                dbState: "NO_OWNER",
                serverState: "UNKNOWN",
                accountId: (int) $account->id,
                evidence: ["account_id" => $account->id, "username" => $account->username],
            );
        }

        $orphanLinks = DB::table("user_accounts")
            ->leftJoin("users", "users.id", "=", "user_accounts.user_id")
            ->whereIn("user_accounts.account_id", $accountIds)
            ->whereNull("users.id")
            ->limit(500)
            ->get(["user_accounts.account_id", "user_accounts.user_id"]);

        foreach ($orphanLinks as $link) {
            $issues[] = new DetectedIssue(
                type: IssueType::ServiceWithoutOwner,
                serverId: $context->server->id,
                identity: "service:" . $link->account_id . ":deleted-user:" . $link->user_id,
                title: "حساب کاربری مالک سرویس حذف شده است",
                summary: "ارتباط اکانت #" . $link->account_id . " به کاربر #" . $link->user_id . " باقی مانده اما آن کاربر حذف شده است.",
                dbState: "OWNER_DELETED",
                serverState: "UNKNOWN",
                accountId: (int) $link->account_id,
                evidence: ["account_id" => $link->account_id, "deleted_user_id" => $link->user_id],
            );
        }

        return $issues;
    }
}

