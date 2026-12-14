<?php

namespace App\Services\V2Ray;

use App\Models\Accounts;
use App\Models\Group;
use App\Models\User;
use App\Modules\V2ray\Models\XuiClient;
use App\Modules\V2ray\Models\XuiInbound;
use App\Modules\V2ray\Models\XuiServer;
use App\Modules\V2ray\Models\XuiSubscription;
use App\Modules\V2ray\Services\PlanCatalog;
use App\Modules\V2ray\Services\SubscriptionService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Log;

/**
 * Backend facade the Telegram bot uses to read V2Ray state.
 *
 * The real remote integration (3x-ui panels, inbounds, clients, usage sync,
 * subscriptions) is the existing App\Modules\V2ray module. This service only
 * adapts that module's commercial account rows to the bot and never builds a
 * parallel config or talks to a panel directly, except through the module's
 * SubscriptionService / PlanCatalog helpers.
 */
class V2RayService
{
    public const SERVICE_GROUP = 'v2ray';

    /* ------------------------------------------------------------------ */
    /* Catalogue / access                                                 */
    /* ------------------------------------------------------------------ */

    public function isV2Ray(Accounts $account): bool
    {
        return Group::normalizeServiceGroup($account->service_group) === self::SERVICE_GROUP;
    }

    public function creationEnabled(): bool
    {
        return (bool) setting('CREATE_V2_ACCOUNT', 1);
    }

    /**
     * Global V2Ray creation flag + per-reseller restrictions inherited by all
     * downstream sub-resellers and customers.
     */
    public function v2rayAccessEnabled(User $user): bool
    {
        if (! $this->creationEnabled()) {
            return false;
        }

        return $this->v2rayResellerChainEnabled($user);
    }

    /**
     * Per-reseller V2Ray restriction (without the global creation flag).
     * Staff are never blocked. A disabled upstream reseller blocks all
     * sub-resellers and customers below them (sales, renewals and add-ons).
     */
    public function v2rayResellerChainEnabled(User $user): bool
    {
        if (in_array($user->role, ['admin', 'manager', 'superadmin'], true)) {
            return true;
        }

        $cursor = $user;
        $guard = 0;
        while ($cursor && $guard++ < 10) {
            if (in_array($cursor->role, ['agent', 'sub_agent'], true)) {
                $flag = $cursor->getAttribute('v2ray_enabled');
                if ($flag !== null && (int) $flag === 0) {
                    return false;
                }
            }

            if ((int) $cursor->creator <= 0 || (int) $cursor->creator === (int) $cursor->id) {
                break;
            }
            $cursor = User::find((int) $cursor->creator);
        }

        return true;
    }

    public function protocolLabel(?string $protocol): string
    {
        $protocol = strtolower(trim((string) $protocol));

        return match ($protocol) {
            'vless' => 'VLESS',
            'vmess' => 'VMess',
            'trojan' => 'Trojan',
            'shadowsocks', 'ss' => 'Shadowsocks',
            'hysteria', 'hysteria2' => strtoupper($protocol),
            default => $protocol !== '' ? strtoupper($protocol) : '—',
        };
    }

    /* ------------------------------------------------------------------ */
    /* Servers / plan catalogue (3x-ui module)                            */
    /* ------------------------------------------------------------------ */

    /** @return Collection<int,XuiServer> */
    public function saleableServers(): Collection
    {
        return XuiServer::query()
            ->where('is_enabled', true)
            ->where('is_saleable', true)
            ->orderBy('priority')
            ->orderBy('name')
            ->get();
    }

    /** @return Collection<int,XuiServer> */
    public function allServers(): Collection
    {
        return XuiServer::withTrashed()
            ->orderByDesc('is_enabled')
            ->orderBy('name')
            ->get();
    }

    /** Servers that can serve a specific V2Ray plan (through allowed inbounds). */
    public function serversForPlan(Group $group): Collection
    {
        return PlanCatalog::serversFor($group);
    }

    public function serversForAccount(Accounts $account): Collection
    {
        $group = $account->group;

        return $group ? PlanCatalog::serversFor($group) : collect();
    }

    public function inboundForServer(Group $group, ?int $serverId = null): ?XuiInbound
    {
        return PlanCatalog::choose($group, $serverId ?: null, null);
    }

    public function findServerForPlan(Group $group, int $serverId): ?XuiServer
    {
        return PlanCatalog::serversFor($group)->firstWhere('id', $serverId);
    }

    public function mapping(Accounts $account): ?XuiClient
    {
        return $account->relationLoaded('v2rayClient')
            ? $account->v2rayClient
            : XuiClient::with(['server', 'inbound'])->where('account_id', $account->id)->first();
    }

    public function subscription(Accounts $account): ?XuiSubscription
    {
        return $account->relationLoaded('v2raySubscription')
            ? $account->v2raySubscription
            : XuiSubscription::where('account_id', $account->id)->first();
    }

    public function nodeName(Accounts $account): string
    {
        $mapping = $this->mapping($account);

        return $mapping?->server?->name ?: 'بدون سرور';
    }

    public function nodeLocation(Accounts $account): string
    {
        $mapping = $this->mapping($account);

        return (string) ($mapping?->server?->region ?: 'نامشخص');
    }

    /* ------------------------------------------------------------------ */
    /* Connection / subscription / QR                                     */
    /* ------------------------------------------------------------------ */

    /**
     * Connection payload backed by the account's 3x-ui mapping and public
     * subscription link. Returns an error instead of inventing a config when
     * the service has not been provisioned on a panel.
     *
     * @return array{status:bool,message?:string,connection?:array}
     */
    public function connection(Accounts $account): array
    {
        if (! $this->isV2Ray($account)) {
            return ['status' => false, 'message' => 'این سرویس از نوع V2Ray نیست.'];
        }

        $mapping = XuiClient::with(['server', 'inbound'])->where('account_id', $account->id)->first();

        if (! $mapping || ! $mapping->server) {
            return ['status' => false, 'message' => 'این سرویس هنوز روی پنل V2Ray ساخته نشده است.'];
        }

        if ($mapping->sync_state === 'deleted') {
            return ['status' => false, 'message' => 'کلاینت این سرویس از پنل V2Ray حذف شده است.'];
        }

        $subscription = XuiSubscription::where('account_id', $account->id)->first();
        if ($subscription && ! $subscription->enabled) {
            return ['status' => false, 'message' => 'لینک اشتراک این سرویس توسط مدیریت غیرفعال شده است.'];
        }

        if (! $subscription) {
            $subscription = XuiSubscription::issue($account, null);
        }

        $server = $mapping->server;
        $protocol = strtolower((string) ($mapping->protocol ?: ($account->protocol_v2ray ?: 'vless')));

        $connection = [
            'status' => true,
            'account_id' => (int) $account->id,
            'username' => (string) $account->username,
            'protocol' => $protocol,
            'protocol_label' => $this->protocolLabel($protocol),
            'remark' => (string) ($account->remark_v2ray ?: ($account->name ?: $account->username)),
            'uri' => $subscription->url(),
            'subscription_url' => $subscription->url(),
            'status_url' => $subscription->statusUrl(),
            'sync_state' => (string) $mapping->sync_state,
            'client_email' => (string) $mapping->email,
            'node' => [
                'id' => (int) $server->id,
                'name' => (string) ($server->name ?: ('سرور #' . $server->id)),
                'location' => (string) ($server->region ?? ''),
                'enabled' => (bool) $server->is_enabled,
            ],
        ];

        return ['status' => true, 'connection' => $connection];
    }

    /**
     * Best-effort direct share links fetched from the panel via the existing
     * module. Never throws and returns [] when the panel is unavailable.
     *
     * @return array<int,string>
     */
    public function directLinks(Accounts $account, int $limit = 3): array
    {
        try {
            $links = app(SubscriptionService::class)->links($account);
        } catch (\Throwable $e) {
            Log::warning('V2Ray direct links unavailable for account ' . $account->id . ': ' . $e->getMessage());

            return [];
        }

        return array_slice(array_values(array_filter(array_map('strval', $links))), 0, $limit);
    }

    /**
     * Render the subscription link as a PNG QR using the backend config,
     * never a user-supplied payload.
     *
     * @return array{status:bool,bytes?:string,message?:string}
     */
    public function qrPng(Accounts $account, int $size = 320): array
    {
        $result = $this->connection($account);

        if (! ($result['status'] ?? false)) {
            return ['status' => false, 'message' => $result['message'] ?? 'کانفیگ در دسترس نیست.'];
        }

        try {
            $builder = \Endroid\QrCode\Builder\Builder::create()
                ->writer(new \Endroid\QrCode\Writer\PngWriter())
                ->data((string) $result['connection']['uri'])
                ->encoding(new \Endroid\QrCode\Encoding\Encoding('UTF-8'))
                ->errorCorrectionLevel(\Endroid\QrCode\ErrorCorrectionLevel::Medium)
                ->size($size)
                ->margin(16);

            $png = $builder->build()->getString();
            if ($png === '') {
                throw new \RuntimeException('QR image is empty.');
            }

            return ['status' => true, 'bytes' => $png];
        } catch (\Throwable $e) {
            Log::warning('V2Ray QR generation failed: ' . $e->getMessage());

            return ['status' => false, 'message' => 'تولید QR Code با خطا مواجه شد.'];
        }
    }

    /* ------------------------------------------------------------------ */
    /* Status and limits                                                  */
    /* ------------------------------------------------------------------ */

    /** @return array{key:string,label:string,icon:string} */
    public function status(Accounts $account): array
    {
        if (! (int) $account->is_enabled) {
            return ['key' => 'disabled', 'label' => 'غیرفعال', 'icon' => '🔴'];
        }

        if ((int) ($account->max_usage ?? 0) > 0 && (int) ($account->usage ?? 0) >= (int) $account->max_usage) {
            return ['key' => 'quota_exhausted', 'label' => 'اتمام حجم', 'icon' => '🟠'];
        }

        if ($this->isExpired($account)) {
            return ['key' => 'expired', 'label' => 'منقضی‌شده', 'icon' => '⚫'];
        }

        if ((int) ($account->expire_set ?? 1) === 0 && ! $account->expire_date) {
            return ['key' => 'pending', 'label' => 'در انتظار اولین اتصال', 'icon' => '🟡'];
        }

        $mapping = $this->mapping($account);
        if (! $mapping) {
            return ['key' => 'pending', 'label' => 'در انتظار ساخت روی سرور', 'icon' => '🟡'];
        }

        if ($mapping->sync_state === 'error') {
            return ['key' => 'sync_error', 'label' => 'خطای همگام‌سازی', 'icon' => '⚠️'];
        }

        if ($mapping->sync_state !== 'active') {
            return ['key' => 'pending', 'label' => 'در انتظار فعال‌سازی', 'icon' => '🟡'];
        }

        if ($this->isNearExpiry($account)) {
            return ['key' => 'near_expiry', 'label' => 'نزدیک به انقضا', 'icon' => '🟡'];
        }

        return ['key' => 'active', 'label' => 'فعال', 'icon' => '🟢'];
    }

    public function isExpired(Accounts $account): bool
    {
        if ((int) ($account->expired ?? 0) === 1) {
            return true;
        }

        return $account->expire_date && CarbonImmutable::parse($account->expire_date)->isPast();
    }

    public function isNearExpiry(Accounts $account): bool
    {
        if (! $account->expire_date || $this->isExpired($account)) {
            return false;
        }

        $days = (int) config('v2ray.near_expiry_days', 3);

        return CarbonImmutable::now()->diffInMinutes(CarbonImmutable::parse($account->expire_date), false) <= $days * 1440;
    }

    public function isQuotaExhausted(Accounts $account): bool
    {
        return (int) ($account->max_usage ?? 0) > 0 && (int) ($account->usage ?? 0) >= (int) $account->max_usage;
    }

    public function isLowVolume(Accounts $account): bool
    {
        $max = (int) ($account->max_usage ?? 0);
        if ($max <= 0) {
            return false;
        }

        $ratio = (float) config('v2ray.low_volume_ratio', 0.1);

        return max(0, $max - (int) ($account->usage ?? 0)) <= $max * $ratio;
    }

    /** Remaining bytes, or null for unlimited plans. */
    public function remainingBytes(Accounts $account): ?int
    {
        $max = (int) ($account->max_usage ?? 0);

        return $max > 0 ? max(0, $max - (int) ($account->usage ?? 0)) : null;
    }

    public function usagePercent(Accounts $account): float
    {
        $max = (int) ($account->max_usage ?? 0);

        return $max > 0 ? min(100, round(((int) ($account->usage ?? 0) / $max) * 100, 1)) : 0.0;
    }

    /* ------------------------------------------------------------------ */
    /* Extra traffic pricing                                              */
    /* ------------------------------------------------------------------ */

    public function extraTrafficPricePerGb(): int
    {
        $configured = setting('V2RAY_EXTRA_TRAFFIC_PRICE_PER_GB', null);

        if ($configured !== null && $configured !== '') {
            return max(0, (int) $configured);
        }

        return max(0, (int) config('v2ray.extra_traffic_price_per_gb', 0));
    }

    public static function gbToBytes(float $gb): int
    {
        return (int) round($gb * 1024 * 1024 * 1024);
    }
}
