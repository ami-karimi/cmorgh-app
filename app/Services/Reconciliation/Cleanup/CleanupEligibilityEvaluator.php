<?php

namespace App\Services\Reconciliation\Cleanup;

use App\Enums\Reconciliation\CleanupReason;
use App\Enums\Reconciliation\LifecycleEventType;
use App\Models\Accounts;
use App\Models\ServiceLifecycleEvent;
use App\Models\WireGuardUsers;
use App\Support\Reconciliation\CleanupEligibility;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

class CleanupEligibilityEvaluator
{
    public function __construct(
        private readonly RenewalHistoryResolver $renewals,
        private readonly ReplacementServiceResolver $replacements,
    ) {}

    /**
     * Returns null when the account is not a cleanup candidate at all.
     * Orphaned services are eligible but always require management review.
     */
    public function evaluate(Accounts $account, ?CarbonInterface $now = null): ?CleanupEligibility
    {
        $now = $now ? Carbon::instance($now) : now();

        if (! in_array((string) $account->service_group, (array) config("reconciliation.cleanup.protocols", ["wireguard"]), true)) {
            return null;
        }

        if ($account->archived_at || $account->deleted_at) {
            return null;
        }

        $wireguardRows = WireGuardUsers::where("user_id", $account->id)->get();
        $peerStatus = "MISSING";
        $peerPublicKey = null;
        $peerIp = null;
        $serverId = $account->wg_server_id ?: null;

        foreach ($wireguardRows as $wg) {
            $peerPublicKey = $peerPublicKey ?: $wg->public_key;
            $peerIp = $peerIp ?: $wg->user_ip;
            $serverId = $serverId ?: $wg->server_id;
            if ((int) $wg->is_enabled === 1) {
                $peerStatus = "ACTIVE";
            } elseif ($peerStatus === "MISSING") {
                $peerStatus = "DISABLED";
            }
        }

        $ownerIds = $account->users()->pluck("users.id")->all();
        $linkCount = DB::table("user_accounts")->where("account_id", $account->id)->count();

        $evidence = [
            "account_id" => (int) $account->id,
            "username" => $account->username,
            "service_group" => $account->service_group,
            "expire_date" => $account->expire_date,
            "is_enabled" => (bool) $account->is_enabled,
            "usage" => (int) $account->usage,
            "max_usage" => (int) $account->max_usage,
            "peer_status" => $peerStatus,
            "wireguard_user_ids" => $wireguardRows->pluck("id")->all(),
            "owner_ids" => $ownerIds,
            "owner_links" => $linkCount,
            "server_id" => $serverId,
            "source" => "database",
        ];

        if ($ownerIds === []) {
            $reason = $linkCount > 0 ? CleanupReason::OrphanedOwnerDeleted : CleanupReason::OrphanedNoOwner;

            return new CleanupEligibility(
                eligible: true,
                reason: $reason,
                requiresReview: true,
                confidence: "low",
                peerStatus: $peerStatus,
                peerPublicKey: $peerPublicKey,
                peerIp: $peerIp,
                evidence: $evidence,
                note: $linkCount > 0 ? "ارتباط سرویس به کاربر حذف‌شده باقی مانده است." : "هیچ ارتباط معتبری بین سرویس و حساب کاربری وجود ندارد.",
            );
        }

        $replacement = $this->replacements->activeReplacement($account);
        if ($replacement) {
            return CleanupEligibility::skip(
                CleanupReason::ExpiredNotRenewed,
                "کاربر سرویس فعال جایگزین دارد؛ این سرویس نباید با پاکسازی حذف شود.",
                $evidence + ["replacement_account_id" => $replacement->id],
            );
        }

        if ($wireguardRows->isEmpty() && ((int) $account->is_enabled === 0 || $this->isExpired($account, $now))) {
            return new CleanupEligibility(
                eligible: true,
                reason: CleanupReason::OrphanedNoOperationalState,
                requiresReview: true,
                confidence: "low",
                peerStatus: "MISSING",
                evidence: $evidence,
                note: "سرویس در دیتابیس وجود دارد اما هیچ رکورد Peer و وضعیت عملیاتی معتبری ندارد.",
            );
        }

        $thresholds = [
            "expired" => (int) config("reconciliation.cleanup.thresholds.expired_days", 30),
            "quota" => (int) config("reconciliation.cleanup.thresholds.quota_days", 30),
            "inactive" => (int) config("reconciliation.cleanup.thresholds.inactive_days", 30),
        ];

        $reason = null;
        $anchor = null;
        $requiresReview = false;
        $confidence = "high";
        $note = null;

        if ($this->isExpired($account, $now)) {
            $expiredAt = $this->safeDate($account->expire_date);
            if (! $expiredAt) {
                return null;
            }
            if ($expiredAt->lessThanOrEqualTo($now->copy()->subDays($thresholds["expired"]))) {
                $reason = CleanupReason::ExpiredNotRenewed;
                $anchor = $expiredAt;
            }
        }

        $quotaExhausted = (int) $account->max_usage > 0 && (int) $account->usage >= (int) $account->max_usage;
        if (! $reason && $quotaExhausted) {
            $anchor = $this->safeDate($account->quota_exhausted_at) ?: $this->quotaEventAt($account);
            $reason = CleanupReason::QuotaExhaustedNotRenewed;
            if (! $anchor) {
                $requiresReview = true;
                $confidence = "low";
                $note = "تاریخ دقیق اتمام حجم ثبت نشده است؛ برای پاکسازی نیازمند بررسی مدیریتی است.";
            } elseif ($anchor->greaterThan($now->copy()->subDays($thresholds["quota"]))) {
                $reason = null;
                $anchor = null;
            }
        }

        if (! $reason && (int) $account->is_enabled === 0) {
            $anchor = $this->safeDate($account->disabled_at)
                ?: $this->safeDate($account->updated_at ?? $account->created_at) ?: $now->copy();

            if ($anchor->lessThanOrEqualTo($now->copy()->subDays($thresholds["inactive"]))) {
                $reason = CleanupReason::InactiveOldService;
                if (! $account->disabled_at) {
                    $requiresReview = true;
                    $confidence = "low";
                    $note = "تاریخ غیرفعال‌سازی ثبت نشده و آخرین تغییر رکورد به عنوان تخمین استفاده شده است.";
                }
            } else {
                $anchor = null;
            }
        }

        if (! $reason) {
            return null;
        }

        if (! $anchor && $reason !== CleanupReason::QuotaExhaustedNotRenewed) {
            return null;
        }

        $renewalSince = $anchor ?? $now->copy()->subDays($thresholds["quota"]);
        $lastRenewal = $this->renewals->lastSuccessfulRenewal($account, $renewalSince);

        if ($lastRenewal) {
            return CleanupEligibility::skip(
                $reason,
                "برای این سرویس تمدید موفق بعد از تاریخ مرجع ثبت شده است.",
                $evidence + ["last_renewal" => $lastRenewal["at"]->toDateTimeString(), "last_renewal_source" => $lastRenewal["source"]],
            );
        }

        $daysPast = $anchor ? max(0, (int) $anchor->diffInDays($now)) : 0;
        $lastRenewalEver = $this->renewals->lastSuccessfulRenewal($account, null);

        return new CleanupEligibility(
            eligible: true,
            reason: $reason,
            anchorAt: $anchor,
            daysPast: $daysPast,
            lastRenewalAt: $lastRenewalEver["at"] ?? null,
            lastRenewalSource: $lastRenewalEver["source"] ?? null,
            requiresReview: $requiresReview,
            confidence: $confidence,
            peerStatus: $peerStatus,
            peerPublicKey: $peerPublicKey,
            peerIp: $peerIp,
            evidence: $evidence + [
                "anchor_at" => $anchor?->toDateTimeString(),
                "days_past" => $daysPast,
                "thresholds" => $thresholds,
            ],
            note: $note,
        );
    }

    private function isExpired(Accounts $account, CarbonInterface $now): bool
    {
        $expire = $this->safeDate($account->expire_date);

        return $expire !== null && $expire->lessThanOrEqualTo($now);
    }

    private function safeDate(mixed $value): ?Carbon
    {
        if (! $value) {
            return null;
        }

        try {
            return Carbon::parse($value);
        } catch (\Throwable) {
            return null;
        }
    }

    private function quotaEventAt(Accounts $account): ?Carbon
    {
        $event = ServiceLifecycleEvent::query()
            ->where("account_id", $account->id)
            ->where("event", LifecycleEventType::QuotaExhausted->value)
            ->latest("occurred_at")
            ->first();

        return $event?->occurred_at ? Carbon::parse($event->occurred_at) : null;
    }
}

