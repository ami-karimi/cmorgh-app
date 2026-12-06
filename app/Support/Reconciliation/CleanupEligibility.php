<?php

namespace App\Support\Reconciliation;

use App\Enums\Reconciliation\CleanupReason;
use Carbon\CarbonInterface;

final class CleanupEligibility
{
    /** @param array<string, mixed> $evidence */
    public function __construct(
        public readonly bool $eligible,
        public readonly CleanupReason $reason,
        public readonly ?CarbonInterface $anchorAt = null,
        public readonly int $daysPast = 0,
        public readonly ?CarbonInterface $lastRenewalAt = null,
        public readonly ?string $lastRenewalSource = null,
        public readonly bool $requiresReview = false,
        public readonly string $confidence = "high",
        public readonly string $peerStatus = "UNKNOWN",
        public readonly ?string $peerPublicKey = null,
        public readonly ?string $peerIp = null,
        public readonly array $evidence = [],
        public readonly ?string $note = null,
    ) {}

    public static function skip(CleanupReason $reason, string $note, array $evidence = []): self
    {
        return new self(false, $reason, null, 0, null, null, false, "high", "UNKNOWN", null, null, $evidence, $note);
    }

    public function requiresReviewFlag(): bool
    {
        return $this->requiresReview || $this->reason->requiresReview();
    }

    public function fingerprint(): string
    {
        return hash("sha256", implode("|", [
            "cleanup",
            $this->reason->value,
            $this->evidence["account_id"] ?? "",
        ]));
    }
}

