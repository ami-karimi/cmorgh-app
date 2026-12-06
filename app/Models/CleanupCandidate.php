<?php

namespace App\Models;

use App\Enums\Reconciliation\CleanupReason;
use App\Enums\Reconciliation\CleanupStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CleanupCandidate extends Model
{
    protected $guarded = ["id"];

    protected $casts = [
        "reason" => CleanupReason::class,
        "status" => CleanupStatus::class,
        "requires_review" => "boolean",
        "eligibility" => "array",
        "evidence" => "array",
        "cleanup_result" => "array",
        "expire_date" => "datetime",
        "exhausted_at" => "datetime",
        "disabled_at" => "datetime",
        "anchor_at" => "datetime",
        "last_renewal_at" => "datetime",
        "detected_at" => "datetime",
        "last_checked_at" => "datetime",
        "approved_at" => "datetime",
        "processed_at" => "datetime",
        "ignored_at" => "datetime",
    ];

    public function account(): BelongsTo
    {
        return $this->belongsTo(Accounts::class, "account_id");
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, "user_id");
    }

    public function server(): BelongsTo
    {
        return $this->belongsTo(Nas::class, "server_id");
    }

    public function wireguardUser(): BelongsTo
    {
        return $this->belongsTo(WireGuardUsers::class, "wireguard_user_id");
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, "approved_by");
    }

    public function processor(): BelongsTo
    {
        return $this->belongsTo(User::class, "processed_by");
    }

    public function scopeActive($query)
    {
        return $query->whereIn("status", [
            CleanupStatus::Pending->value,
            CleanupStatus::Approved->value,
            CleanupStatus::RequiresReview->value,
        ]);
    }

    public function isActive(): bool
    {
        return $this->status instanceof CleanupStatus && $this->status->isActive();
    }
}

