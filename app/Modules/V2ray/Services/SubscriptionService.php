<?php

namespace App\Modules\V2ray\Services;

use App\Models\Accounts;
use App\Modules\V2ray\Integration\XuiPanelClient;
use App\Modules\V2ray\Models\XuiClient;
use App\Modules\V2ray\Models\XuiServer;
use App\Modules\V2ray\Models\XuiSubscription;
use App\Modules\V2ray\Support\Units;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * Builds the customer facing subscription: configs, usage headers and the
 * public status page data.
 *
 * Source of truth for limits/expiry is the Arta account. Usage is refreshed
 * from the exact 3x-ui client of that account (never another server) and
 * mirrored into the account, but at most once per
 * v2ray.subscription_refresh_seconds so a polling client cannot hammer panels.
 */
class SubscriptionService
{
    public function resolve(string $token): ?XuiSubscription
    {
        $token = trim($token);
        if ($token === '' || strlen($token) < 32) {
            return null;
        }

        return XuiSubscription::query()
            ->where('token', $token)
            ->where('enabled', true)
            ->whereNull('revoked_at')
            ->first();
    }

    /**
     * Complete subscription state, in bytes and unix seconds.
     *
     * @return array<string, mixed>
     */
    public function snapshot(XuiSubscription $subscription): array
    {
        $account = $subscription->account;
        $mapping = $account ? XuiClient::where('account_id', $account->id)->first() : null;

        if (! $account) {
            return $this->emptySnapshot();
        }

        if ($mapping && $mapping->sync_state === 'active' && $mapping->server) {
            $this->refreshUsage($mapping);
            $account->refresh();
        }

        $upload = (int) ($mapping ? $mapping->totalUp() : $account->upload_usage);
        $download = (int) ($mapping ? $mapping->totalDown() : $account->download_usage);
        $used = $upload + $download;
        $total = max(0, (int) $account->max_usage);

        $expiresAt = $account->expire_date?->getTimestamp();
        $startedAt = ($account->first_login ?? $account->created_at)?->getTimestamp();

        $status = $this->resolveStatus($account, $mapping, $used, $total);

        $remaining = $total > 0 ? max(0, $total - $used) : 0;
        $usedPercent = $total > 0 ? min(100, round(($used / $total) * 100, 2)) : 0.0;
        $remainingPercent = $total > 0 ? max(0, round(100 - $usedPercent, 2)) : 100.0;

        $secondsLeft = 0;
        $daysLeft = 0;
        $timePercent = 0.0;

        if ($expiresAt !== null) {
            $secondsLeft = max(0, $expiresAt - now()->getTimestamp());
            $daysLeft = (int) ceil($secondsLeft / 86400);

            if ($startedAt !== null && $expiresAt > $startedAt) {
                $elapsed = now()->getTimestamp() - $startedAt;
                $timePercent = (float) min(100, max(0, round(($elapsed / ($expiresAt - $startedAt)) * 100, 2)));
            }
        }

        $group = $account->group;

        return [
            'status' => $status,
            'status_label' => $this->statusLabel($status),
            'upload' => $upload,
            'download' => $download,
            'used' => $used,
            'total' => $total,
            'remaining' => $remaining,
            'used_percent' => (float) $usedPercent,
            'remaining_percent' => (float) $remainingPercent,
            'unlimited' => $total === 0,
            'expire' => $expiresAt ?: 0,
            'expires_at' => $account->expire_date,
            'started_at' => $startedAt ? \Illuminate\Support\Carbon::createFromTimestamp($startedAt) : null,
            'seconds_left' => $secondsLeft,
            'days_left' => $daysLeft,
            'time_percent' => $timePercent,
            'no_expiry' => $expiresAt === null,
            'service_name' => $group?->name ?? 'سرویس V2Ray',
            'server_name' => $mapping?->server?->name,
            'protocol' => $mapping?->protocol,
            'last_online_at' => $mapping?->last_online_at,
            'is_online' => $mapping?->last_online_at !== null && $mapping->last_online_at->greaterThan(now()->subMinutes(10)),
            'upload_label' => Units::formatBytes($upload),
            'download_label' => Units::formatBytes($download),
            'used_label' => Units::formatBytes($used),
            'total_label' => $total > 0 ? Units::formatBytes($total) : 'نامحدود',
            'remaining_label' => $total > 0 ? Units::formatBytes($remaining) : 'نامحدود',
            'days_left_label' => $expiresAt === null ? 'بدون انقضا' : ($daysLeft > 0 ? $daysLeft . ' روز' : 'امروز منقضی می‌شود'),
        ];
    }

    private function resolveStatus(Accounts $account, ?XuiClient $mapping, int $used, int $total): string
    {
        if (! $account->is_enabled) {
            return 'disabled';
        }

        if ($account->expire_date !== null && $account->expire_date->isPast()) {
            return 'expired';
        }

        if ($total > 0 && $used >= $total) {
            return 'exhausted';
        }

        if (! $mapping || $mapping->sync_state !== 'active') {
            return 'pending';
        }

        return 'active';
    }

    private function statusLabel(string $status): string
    {
        return match ($status) {
            'active' => 'فعال',
            'expired' => 'منقضی شده',
            'exhausted' => 'حجم تمام شده',
            'disabled' => 'تعلیق‌شده',
            default => 'در انتظار فعال‌سازی',
        };
    }

    /** @return array{status:int, body:string, content_type:string, headers:array<string,string>} */
    public function payload(XuiSubscription $subscription): array
    {
        $state = $this->snapshot($subscription);
        $headers = $this->headersFor($state);

        if ($state['status'] !== 'active') {
            // Headers stay accurate (usage/expiry) but no config is delivered
            // for a suspended, expired or exhausted service.
            return [
                'status' => 200,
                'body' => '',
                'content_type' => 'text/plain; charset=utf-8',
                'headers' => $headers,
            ];
        }

        $mapping = XuiClient::where('account_id', $subscription->account_id)->first();
        if (! $mapping || ! $mapping->server) {
            return $this->notFound($headers);
        }

        $base = $this->subscriptionBase($mapping->server);
        $remote = $base !== null ? $this->fetchRemote($mapping->server, $base, (string) $mapping->sub_id) : null;

        if ($remote !== null) {
            // Keep the panel's presentation headers, but our usage header wins.
            $merged = array_merge($remote['headers'], $headers);

            return [
                'status' => 200,
                'body' => $remote['body'],
                'content_type' => $remote['content_type'],
                'headers' => $merged,
            ];
        }

        $built = $this->buildFromLinks($mapping->server, $mapping, $state);
        if ($built === null) {
            return $this->notFound($headers);
        }

        return [
            'status' => 200,
            'body' => $built,
            'content_type' => 'text/plain; charset=utf-8',
            'headers' => $headers,
        ];
    }

    /** @param array<string, mixed> $state */
    private function headersFor(array $state): array
    {
        $title = 'base64:' . base64_encode((string) $state['service_name']);

        return [
            'Subscription-Userinfo' => 'upload=' . $state['upload']
                . '; download=' . $state['download']
                . '; total=' . $state['total']
                . '; expire=' . $state['expire'],
            'Profile-Update-Interval' => (string) (int) config('v2ray.profile_update_interval', 12),
            'Profile-Title' => $title,
            'Cache-Control' => 'no-store, no-cache',
            'X-Content-Type-Options' => 'nosniff',
            'X-Robots-Tag' => 'noindex',
        ];
    }

    /** @return array{status:int, body:string, content_type:string, headers:array<string,string>} */
    private function notFound(array $headers): array
    {
        return [
            'status' => 404,
            'body' => '',
            'content_type' => 'text/plain; charset=utf-8',
            'headers' => $headers,
        ];
    }

    /** Refresh this account's counters from its own panel, at most once per TTL. */
    private function refreshUsage(XuiClient $mapping): void
    {
        $key = 'xui:traffic:' . $mapping->id;
        $ttl = max(10, (int) config('v2ray.subscription_refresh_seconds', 30));

        // add() doubles as a mutex: a burst of refreshes hits the panel once.
        if (! Cache::add($key, 1, $ttl)) {
            return;
        }

        $result = (new XuiPanelClient($mapping->server))->traffic((string) $mapping->email);
        if (! $result->ok || ! is_array($result->data)) {
            Cache::forget($key);

            return;
        }

        $traffic = $result->data;
        $up = max(0, (int) ($traffic['up'] ?? 0));
        $down = max(0, (int) ($traffic['down'] ?? 0));
        $lastOnline = (int) ($traffic['lastOnline'] ?? 0);

        $mapping->forceFill([
            'last_up' => $up,
            'last_down' => $down,
            'remote_enable' => (bool) ($traffic['enable'] ?? true),
            'last_online_at' => Units::expiryFromMs($lastOnline) ?: $mapping->last_online_at,
            'last_synced_at' => now(),
            'sync_error' => null,
        ])->saveQuietly();

        $account = $mapping->account;
        if ($account) {
            $account->forceFill([
                'usage' => $mapping->totalUp() + $mapping->totalDown(),
                'upload_usage' => $mapping->totalUp(),
                'download_usage' => $mapping->totalDown(),
            ])->saveQuietly();
        }
    }

    /** @return array{status:int, body:string, content_type:string, headers:array<string,string>}|null */
    private function fetchRemote(XuiServer $server, string $base, string $subId): ?array
    {
        $url = rtrim($base, '/') . '/' . rawurlencode($subId);

        try {
            $response = Http::withOptions(['verify' => (bool) $server->verify_tls])
                ->connectTimeout((int) config('v2ray.connect_timeout', 3))
                ->timeout(max(3, (int) ($server->timeout ?: 8)))
                ->get($url);
        } catch (\Throwable) {
            return null;
        }

        if ($response->status() !== 200 || trim($response->body()) === '') {
            return null;
        }

        $headers = [];
        foreach (['Profile-Title', 'Profile-Update-Interval', 'Support-Url', 'Profile-Web-Page-Url', 'Announce'] as $name) {
            $value = $response->header($name);
            if (is_string($value) && $value !== '') {
                $headers[$name] = $value;
            }
        }

        return [
            'body' => $response->body(),
            'content_type' => $response->header('Content-Type') ?: 'text/plain; charset=utf-8',
            'headers' => $headers,
        ];
    }

    private function buildFromLinks(XuiServer $server, XuiClient $mapping, array $state): ?string
    {
        $links = (new XuiPanelClient($server))->links((string) $mapping->email);
        if (! $links->ok || ! is_array($links->data) || $links->data === []) {
            return null;
        }

        return base64_encode(implode("\n", array_map('strval', $links->data)));
    }

    /** Base URL of the panel subscription listener, or null when disabled. */
    public function subscriptionBase(XuiServer $server): ?string
    {
        $capabilities = (array) ($server->capabilities ?? []);

        if (array_key_exists('sub_enabled', $capabilities) && ! $capabilities['sub_enabled']) {
            return null;
        }
        if (! empty($capabilities['sub_uri'])) {
            return (string) $capabilities['sub_uri'];
        }

        $settings = (new XuiPanelClient($server))->request('POST', '/panel/api/setting/defaultSettings');
        if (! $settings->ok || ! is_array($settings->data)) {
            return null;
        }

        $uri = $settings->data['subURI'] ?? null;
        $capabilities['sub_enabled'] = (bool) ($settings->data['subEnable'] ?? false);
        $capabilities['sub_uri'] = is_string($uri) && $uri !== '' ? $uri : null;
        $server->forceFill(['capabilities' => $capabilities])->saveQuietly();

        return $capabilities['sub_enabled'] && $capabilities['sub_uri'] ? (string) $capabilities['sub_uri'] : null;
    }

    /** Share links for the UI (QR / copy). */
    public function links(Accounts $account): array
    {
        $mapping = XuiClient::where('account_id', $account->id)->first();
        if (! $mapping || ! $mapping->server) {
            return [];
        }

        $result = (new XuiPanelClient($mapping->server))->links((string) $mapping->email);

        return $result->ok && is_array($result->data) ? array_values(array_map('strval', $result->data)) : [];
    }

    public function touch(XuiSubscription $subscription): void
    {
        if (! Cache::add('xui:sub:hit:' . $subscription->id, 1, 60)) {
            return;
        }

        $subscription->forceFill([
            'last_access_at' => now(),
            'access_count' => (int) $subscription->access_count + 1,
        ])->saveQuietly();
    }

    /** @return array<string, mixed> */
    private function emptySnapshot(): array
    {
        return [
            'status' => 'pending',
            'status_label' => 'در انتظار فعال‌سازی',
            'upload' => 0,
            'download' => 0,
            'used' => 0,
            'total' => 0,
            'remaining' => 0,
            'used_percent' => 0.0,
            'remaining_percent' => 100.0,
            'unlimited' => true,
            'expire' => 0,
            'expires_at' => null,
            'started_at' => null,
            'seconds_left' => 0,
            'days_left' => 0,
            'time_percent' => 0.0,
            'no_expiry' => true,
            'service_name' => 'سرویس V2Ray',
            'server_name' => null,
            'protocol' => null,
            'last_online_at' => null,
            'is_online' => false,
            'upload_label' => '0 B',
            'download_label' => '0 B',
            'used_label' => '0 B',
            'total_label' => 'نامحدود',
            'remaining_label' => 'نامحدود',
            'days_left_label' => 'بدون انقضا',
        ];
    }
}
