<?php

namespace App\Support\Reconciliation;

use App\Enums\Reconciliation\IssueSeverity;
use App\Enums\Reconciliation\IssueType;
use App\Enums\Reconciliation\RemediationAction;

/** One discrepancy found by a detector. Persistence is handled by the engine. */
final class DetectedIssue
{
    /** @param array<string, mixed> $evidence */
    public function __construct(
        public readonly IssueType $type,
        public readonly int $serverId,
        public readonly string $identity,
        public readonly string $title,
        public readonly string $summary,
        public readonly string $dbState,
        public readonly string $serverState,
        public readonly ?int $accountId = null,
        public readonly ?int $wireguardUserId = null,
        public readonly ?int $ownerId = null,
        public readonly ?string $publicKey = null,
        public readonly ?string $ip = null,
        public readonly ?string $serverPeerId = null,
        public readonly ?string $interface = null,
        public readonly ?string $lastHandshakeAt = null,
        public readonly ?int $lastHandshakeSeconds = null,
        public readonly ?int $serverRx = null,
        public readonly ?int $serverTx = null,
        public readonly ?bool $serverDisabled = null,
        public readonly array $evidence = [],
        public readonly ?RemediationAction $recommendedAction = null,
    ) {}

    public function severity(): IssueSeverity
    {
        return $this->type->severity();
    }

    public function recommendation(): RemediationAction
    {
        return $this->recommendedAction ?? $this->type->recommendedAction();
    }

    public function fingerprint(): string
    {
        return hash("sha256", implode("|", [
            "wireguard",
            $this->serverId,
            $this->type->value,
            $this->identity,
        ]));
    }
}

