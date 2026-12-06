<?php

namespace App\Services\Reconciliation\Cleanup;

use App\Enums\Reconciliation\LifecycleEventType;
use App\Models\Accounts;
use App\Models\Financial;
use App\Models\ServiceLifecycleEvent;
use App\Models\StoreOrder;
use App\Models\UserActivity;
use Carbon\Carbon;
use Carbon\CarbonInterface;

/**
 * Renewal evidence is gathered from every durable history the project already
 * has: lifecycle events, paid store orders, wallet debits and account activity.
 * One weak signal never deletes a service; it only blocks an incorrect cleanup.
 */
class RenewalHistoryResolver
{
    /** @return array{at: Carbon, source: string}|null */
    public function lastSuccessfulRenewal(Accounts $account, ?CarbonInterface $after = null): ?array
    {
        $since = $after ? Carbon::instance($after) : now()->subYears(20);
        $candidates = [];

        try {
            $event = ServiceLifecycleEvent::query()
                ->where("account_id", $account->id)
                ->where("event", LifecycleEventType::Renewed->value)
                ->where("occurred_at", ">=", $since)
                ->latest("occurred_at")
                ->first();
            if ($event?->occurred_at) {
                $candidates[] = ["at" => $event->occurred_at, "source" => "lifecycle_event"];
            }
        } catch (\Throwable) {
            // Optional table during upgrades.
        }

        $ownerIds = $account->users()->pluck("users.id")->all();

        try {
            $order = StoreOrder::query()
                ->where(function ($query) use ($account, $ownerIds) {
                    $query->where("account_id", $account->id);
                    if ($ownerIds !== []) {
                        $query->orWhereIn("user_id", $ownerIds);
                    }
                })
                ->whereIn("status", ["paid", "approved"])
                ->where(function ($query) use ($since) {
                    $query->where("paid_at", ">=", $since)
                        ->orWhere(function ($inner) use ($since) {
                            $inner->whereNull("paid_at")->where("created_at", ">=", $since);
                        });
                })
                ->latest("id")
                ->first();

            if ($order) {
                $at = $order->paid_at ?: $order->created_at;
                if ($at && $at->greaterThanOrEqualTo($since)) {
                    $candidates[] = ["at" => $at, "source" => "store_order"];
                }
            }
        } catch (\Throwable) {
            // Optional table during upgrades.
        }

        if ($ownerIds !== []) {
            try {
                $debit = Financial::query()
                    ->whereIn("for", $ownerIds)
                    ->where("type", "minus")
                    ->where("approved", 1)
                    ->where("created_at", ">=", $since)
                    ->where("description", "like", "%" . $account->username . "%")
                    ->latest("id")
                    ->first();

                if ($debit?->created_at) {
                    $candidates[] = ["at" => $debit->created_at, "source" => "financial_description"];
                }
            } catch (\Throwable) {
                // Optional table during upgrades.
            }
        }

        try {
            $activity = UserActivity::query()
                ->where("user_id", $account->id)
                ->where("created_at", ">=", $since)
                ->where(function ($query) {
                    $query->where("content", "like", "%تمدید/ایجاد%")
                        ->orWhere("content", "like", "%تمدید شد%")
                        ->orWhere("content", "like", "%تمدید موفق%");
                })
                ->latest("id")
                ->first();

            if ($activity?->created_at) {
                $candidates[] = ["at" => $activity->created_at, "source" => "activity_log"];
            }
        } catch (\Throwable) {
            // Optional table during upgrades.
        }

        if ($candidates === []) {
            return null;
        }

        usort($candidates, fn (array $a, array $b) => $b["at"]->getTimestamp() <=> $a["at"]->getTimestamp());

        return $candidates[0];
    }
}

