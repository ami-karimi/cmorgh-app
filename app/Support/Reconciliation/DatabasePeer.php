<?php

namespace App\Support\Reconciliation;

use App\Models\Accounts;
use App\Models\WireGuardUsers;
use Carbon\Carbon;
use Carbon\CarbonInterface;

/** Normalised database view of a WireGuard peer plus its service and owner. */
final class DatabasePeer
{
    public function __construct(
        public readonly int $wgId,
        public readonly ?int $accountId,
        public readonly ?int $ownerId,
        public readonly ?string $ownerName,
        public readonly string $profileName,
        public readonly ?string $publicKey,
        public readonly ?string $ip,
        public readonly bool $enabled,
        public readonly ?bool $accountEnabled,
        public readonly bool $accountArchived,
        public readonly ?string $serviceGroup,
        public readonly ?int $groupId,
        public readonly ?string $groupSpeed,
        public readonly ?Carbon $expireDate,
        public readonly int $maxUsage,
        public readonly int $usage,
        public readonly int $uploadUsage,
        public readonly int $downloadUsage,
        public readonly string $configLimit,
        public readonly int $rx,
        public readonly int $tx,
        public readonly int $lastRx,
        public readonly int $lastTx,
        public readonly int $serverId,
    ) {}

    public static function fromModel(WireGuardUsers $wg): self
    {
        /** @var Accounts|null $account */
        $account = $wg->account;
        $owner = $account?->relationLoaded("users")
            ? $account->users->first()
            : $account?->users()->first();
        $group = $account?->relationLoaded("group") ? $account->group : $account?->group;

        $expireDate = null;
        if ($account?->expire_date) {
            try {
                $expireDate = Carbon::parse($account->expire_date);
            } catch (\Throwable) {
                $expireDate = null;
            }
        }

        return new self(
            wgId: (int) $wg->id,
            accountId: $account?->id,
            ownerId: $owner?->id,
            ownerName: $owner?->name,
            profileName: (string) ($wg->profile_name ?? ""),
            publicKey: filled($wg->public_key) ? (string) $wg->public_key : null,
            ip: filled($wg->user_ip) ? trim((string) $wg->user_ip) : null,
            enabled: (bool) $wg->is_enabled,
            accountEnabled: $account ? (bool) $account->is_enabled : null,
            accountArchived: $account ? $account->archived_at !== null : false,
            serviceGroup: $account?->service_group,
            groupId: $account?->group_id,
            groupSpeed: $group?->mikrotik_speed,
            expireDate: $expireDate,
            maxUsage: (int) ($account?->max_usage ?? 0),
            usage: (int) ($account?->usage ?? 0),
            uploadUsage: (int) ($account?->upload_usage ?? 0),
            downloadUsage: (int) ($account?->download_usage ?? 0),
            configLimit: (string) ($wg->config_limit ?? ""),
            rx: (int) ($wg->rx ?? 0),
            tx: (int) ($wg->tx ?? 0),
            lastRx: (int) ($wg->last_rx ?? 0),
            lastTx: (int) ($wg->last_tx ?? 0),
            serverId: (int) $wg->server_id,
        );
    }

    public function identity(): string
    {
        return "wg:" . $this->wgId;
    }

    public function hasOwner(): bool
    {
        return $this->accountId !== null && $this->ownerId !== null;
    }

    public function isExpired(?CarbonInterface $now = null): bool
    {
        return $this->expireDate !== null && $this->expireDate->lessThanOrEqualTo($now ?? now());
    }

    public function isQuotaExhausted(): bool
    {
        return $this->maxUsage > 0 && $this->usage >= $this->maxUsage;
    }

    public function hasUsableQuota(): bool
    {
        return $this->maxUsage === 0 || $this->usage < $this->maxUsage;
    }

    public function remainingBytes(): int
    {
        return $this->maxUsage === 0 ? 0 : max(0, $this->maxUsage - $this->usage);
    }

    public function expectedSpeed(): string
    {
        return (string) ($this->groupSpeed ?: $this->configLimit ?: "");
    }

    public function dbState(): string
    {
        if ($this->accountId === null) {
            return "ORPHANED";
        }
        if ($this->accountArchived) {
            return "ARCHIVED";
        }

        return $this->enabled && $this->accountEnabled ? "ACTIVE" : "DISABLED";
    }
}

