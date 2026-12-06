<?php

namespace App\Observers;

use App\Enums\Reconciliation\LifecycleEventType;
use App\Models\Accounts;
use App\Models\ServiceLifecycleEvent;
use Carbon\Carbon;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Keeps the lifecycle timestamps that the cleanup rules depend on. Adding
 * them in an observer means every existing create/renew/disable path records
 * the same evidence without changing the sales flows.
 */
class ServiceLifecycleObserver
{
    public function updating(Accounts $account): void
    {
        if ($account->isDirty("is_enabled")) {
            if ((int) $account->is_enabled === 0 && ! $account->disabled_at) {
                $account->disabled_at = now();
            } elseif ((int) $account->is_enabled === 1) {
                $account->disabled_at = null;
            }
        }

        if ($account->isDirty("usage") || $account->isDirty("max_usage")) {
            $usage = (int) $account->usage;
            $max = (int) $account->max_usage;

            if ($max > 0 && $usage >= $max && ! $account->quota_exhausted_at) {
                $account->quota_exhausted_at = now();
            } elseif ($usage < $max && $account->quota_exhausted_at) {
                $account->quota_exhausted_at = null;
            }
        }
    }

    public function created(Accounts $account): void
    {
        $this->record($account, LifecycleEventType::Created, "account_created");
    }

    public function updated(Accounts $account): void
    {
        if ($account->wasChanged("is_enabled")) {
            $this->record(
                $account,
                (int) $account->is_enabled === 1 ? LifecycleEventType::Enabled : LifecycleEventType::Disabled,
                "account_status_change",
            );
        }

        if ($account->wasChanged("quota_exhausted_at") && $account->quota_exhausted_at) {
            $this->record($account, LifecycleEventType::QuotaExhausted, "quota_crossed");
        }

        $renewed = false;
        if ($account->wasChanged("expire_date")) {
            $old = $account->getOriginal("expire_date");
            $new = $account->expire_date;
            if ($new && (! $old || Carbon::parse($new)->greaterThan(Carbon::parse($old)))) {
                $renewed = true;
            }
        }
        if ($account->wasChanged("max_usage") && (int) $account->max_usage > (int) $account->getOriginal("max_usage")) {
            $renewed = true;
        }
        if ($account->wasChanged("usage") && (int) $account->usage === 0 && (int) $account->getOriginal("usage") > 0) {
            $renewed = true;
        }

        if ($renewed) {
            $this->record($account, LifecycleEventType::Renewed, "account_update");
        }
    }

    private function record(Accounts $account, LifecycleEventType $event, string $source): void
    {
        try {
            if (! Schema::hasTable("service_lifecycle_events")) {
                return;
            }

            $wg = $account->wireguardUser;

            ServiceLifecycleEvent::record(
                (int) $account->id,
                $event,
                $source,
                ["username" => $account->username, "group_id" => $account->group_id],
                $account->users()->value("users.id"),
                $wg?->id,
                $wg?->server_id ?? ($account->wg_server_id ?: null),
            );
        } catch (Throwable) {
            // Lifecycle evidence must never break a sale or a renewal.
        }
    }
}

