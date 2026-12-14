<?php

namespace App\Console\Commands;

use App\Models\Accounts;
use App\Services\V2Ray\V2RayNotifier;
use App\Services\V2Ray\V2RayService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

/**
 * Scheduled alerts for V2Ray services: near expiry, quota exhausted and low
 * remaining volume. Uses the existing notification services (per-user in-app,
 * admin Telegram events, and best-effort Telegram DM for linked users).
 * Cache keys prevent duplicate alerts for the same account/event/day.
 */
class NotifyV2RayAlertsCommand extends Command
{
    protected $signature = 'v2ray:notify-alerts';

    protected $description = 'Send V2Ray expiry and traffic alerts to users, agents and admins';

    public function handle(V2RayNotifier $notifier, V2RayService $v2ray): int
    {
        if (! Schema::hasTable('accounts')) {
            return self::SUCCESS;
        }

        $base = Accounts::query()
            ->where('service_group', 'v2ray')
            ->where('is_enabled', 1)
            ->whereHas('v2rayClient', fn ($q) => $q->where('sync_state', 'active'));

        $today = now()->toDateString();
        $days = max(1, (int) config('v2ray.near_expiry_days', 3));
        $sent = 0;

        $expiring = (clone $base)
            ->where(function ($q) {
                $q->where('expired', 0)->orWhereNull('expired');
            })
            ->whereNotNull('expire_date')
            ->whereBetween('expire_date', [now(), now()->addDays($days)])
            ->get();

        foreach ($expiring as $account) {
            if (! Cache::add("v2ray:alert:expiry:{$account->id}:{$today}", 1, now()->addHours(20))) {
                continue;
            }
            $daysLeft = max(1, (int) ceil(now()->diffInHours($account->expire_date, false) / 24));
            $notifier->serviceExpiring($account, $daysLeft);
            $sent++;
        }

        $quotaFull = (clone $base)
            ->where('max_usage', '>', 0)
            ->whereColumn('usage', '>=', 'max_usage')
            ->get();

        foreach ($quotaFull as $account) {
            if (! Cache::add("v2ray:alert:quota_full:{$account->id}:{$today}", 1, now()->addHours(20))) {
                continue;
            }
            $notifier->quotaExhausted($account, false);
            $sent++;
        }

        $low = (clone $base)
            ->where('max_usage', '>', 0)
            ->whereColumn('usage', '<', 'max_usage')
            ->get()
            ->filter(fn (Accounts $account) => $v2ray->isLowVolume($account));

        foreach ($low as $account) {
            if (! Cache::add("v2ray:alert:quota_low:{$account->id}:{$today}", 1, now()->addHours(20))) {
                continue;
            }
            $notifier->quotaExhausted($account, true);
            $sent++;
        }

        $this->info("V2Ray alerts sent: {$sent}");

        return self::SUCCESS;
    }
}
