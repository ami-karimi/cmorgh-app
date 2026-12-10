<?php

namespace App\Modules\V2ray\Console\Commands;

use App\Modules\V2ray\Integration\XuiPanelClient;
use App\Modules\V2ray\Models\XuiClient;
use App\Modules\V2ray\Models\XuiInbound;
use App\Modules\V2ray\Models\XuiServer;
use App\Modules\V2ray\Models\XuiUsageSnapshot;
use App\Modules\V2ray\Support\Units;
use Illuminate\Console\Command;

/**
 * Mirrors 3x-ui traffic counters into the Arta accounts.
 *
 * The panel is the technical counter (per inbound clientStats); Arta remains
 * the commercial source of truth, so only usage/online/enabled state is copied.
 */
class SyncXuiUsage extends Command
{
    protected $signature = 'vpn:xui-sync {--server= : Only this xui_servers id}';

    protected $description = 'Sync V2Ray usage and client state from 3x-ui panels';

    public function handle(): int
    {
        $query = XuiServer::query()->where('is_enabled', true);
        if ($this->option('server')) {
            $query->whereKey((int) $this->option('server'));
        }

        $servers = $query->get();
        if ($servers->isEmpty()) {
            $this->info('No enabled V2Ray servers.');
            return self::SUCCESS;
        }

        foreach ($servers as $server) {
            $this->syncServer($server);
        }

        return self::SUCCESS;
    }

    private function syncServer(XuiServer $server): void
    {
        $client = new XuiPanelClient($server);
        $result = $client->inbounds();

        if (! $result->ok) {
            $server->markError($result->message);
            $this->error('[' . $server->name . '] ' . $result->message);

            return;
        }

        $synced = 0;
        $emails = [];

        foreach ((array) $result->data as $inbound) {
            if (! is_array($inbound) || ! isset($inbound['id'])) {
                continue;
            }

            $remoteId = (int) $inbound['id'];
            $local = XuiInbound::where('xui_server_id', $server->id)->where('remote_id', $remoteId)->first();
            if ($local) {
                $local->forceFill([
                    'up' => (int) ($inbound['up'] ?? 0),
                    'down' => (int) ($inbound['down'] ?? 0),
                    'total' => (int) ($inbound['total'] ?? 0),
                    'enable' => (bool) ($inbound['enable'] ?? true),
                    'synced_at' => now(),
                ])->save();
            }

            foreach ((array) ($inbound['clientStats'] ?? []) as $stat) {
                if (! is_array($stat) || empty($stat['email'])) {
                    continue;
                }

                $emails[] = (string) $stat['email'];
                $mapping = XuiClient::where('email', $stat['email'])->first();
                if (! $mapping) {
                    continue;
                }

                $up = (int) ($stat['up'] ?? 0);
                $down = (int) ($stat['down'] ?? 0);
                $lastOnline = (int) ($stat['lastOnline'] ?? 0);

                $mapping->forceFill([
                    'last_up' => $up,
                    'last_down' => $down,
                    'remote_enable' => (bool) ($stat['enable'] ?? true),
                    'last_online_at' => Units::expiryFromMs($lastOnline) ?: $mapping->last_online_at,
                    'last_synced_at' => now(),
                    'sync_error' => null,
                ])->save();

                $account = $mapping->account;
                if ($account) {
                    $account->forceFill([
                        'usage' => $up + $down,
                        'upload_usage' => $up,
                        'download_usage' => $down,
                    ])->saveQuietly();

                    // First-login plans start their clock on the first real
                    // connection. 3x-ui exposes that moment as lastOnline.
                    $this->activateFirstLoginIfNeeded($account, $lastOnline, $mapping);

                    XuiUsageSnapshot::updateOrCreate(
                        ['account_id' => $account->id, 'date' => now()->toDateString()],
                        ['xui_server_id' => $server->id, 'up' => $up, 'down' => $down]
                    );
                }

                $synced++;
            }
        }

        // Clients deleted on the panel become visible as errors instead of
        // silently keeping a sold account alive.
        XuiClient::query()
            ->where('xui_server_id', $server->id)
            ->where('sync_state', 'active')
            ->when($emails !== [], fn ($q) => $q->whereNotIn('email', $emails))
            ->update(['sync_state' => 'error', 'sync_error' => 'کلاینت روی پنل یافت نشد.']);

        $server->forceFill(['last_synced_at' => now()])->saveQuietly();
        $server->markOk();

        $this->info('[' . $server->name . '] synced ' . $synced . ' clients.');
    }

    /**
     * A first-login plan has no expiry until the customer actually connects.
     * The panel reports that connection, so we start the clock exactly once
     * and push the resulting expiry back to the panel.
     */
    private function activateFirstLoginIfNeeded(\App\Models\Accounts $account, int $lastOnlineMs, \App\Modules\V2ray\Models\XuiClient $mapping): void
    {
        if ($lastOnlineMs <= 0 || (int) $account->expire_set === 1 || $account->expire_date !== null) {
            return;
        }

        $group = $account->group;
        if (! $group) {
            return;
        }

        $policy = app(\App\Services\Renewal\ExpirationPolicy::class);
        if (! $policy->isFirstLoginGroup($group)) {
            return;
        }

        $minutes = $policy->durationMinutes($group);
        if ($minutes <= 0) {
            return;
        }

        $account->forceFill([
            'expire_date' => now()->addMinutes($minutes),
            'expire_set' => 1,
            'first_login' => now(),
            'exp_val_minute' => $minutes,
        ])->saveQuietly();

        $result = app(\App\Modules\V2ray\Services\Provisioner::class)->applyPlan($account, $group);
        if (! $result->ok) {
            $mapping->forceFill(['sync_error' => mb_substr('فعال‌سازی اولین اتصال: ' . $result->message, 0, 1000)])->save();
        }
    }
}
