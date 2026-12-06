<?php

namespace App\Models;

use App\Enums\Reconciliation\IssueSeverity;
use App\Enums\Reconciliation\IssueStatus;
use App\Enums\Reconciliation\IssueType;
use App\Enums\Reconciliation\RemediationAction;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ReconciliationIssue extends Model
{
    protected $guarded = ["id"];

    protected $casts = [
        "issue_type" => IssueType::class,
        "severity" => IssueSeverity::class,
        "status" => IssueStatus::class,
        "recommended_action" => RemediationAction::class,
        "evidence" => "array",
        "server_disabled" => "boolean",
        "review_flag" => "boolean",
        "last_handshake_at" => "datetime",
        "first_detected_at" => "datetime",
        "last_detected_at" => "datetime",
        "resolved_at" => "datetime",
        "ignored_at" => "datetime",
        "note_updated_at" => "datetime",
    ];

    public function server(): BelongsTo
    {
        return $this->belongsTo(Nas::class, "server_id");
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(Accounts::class, "account_id");
    }

    public function wireguardUser(): BelongsTo
    {
        return $this->belongsTo(WireGuardUsers::class, "wireguard_user_id");
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, "owner_id");
    }

    public function resolver(): BelongsTo
    {
        return $this->belongsTo(User::class, "resolved_by");
    }

    public function actions(): HasMany
    {
        return $this->hasMany(ReconciliationAction::class, "issue_id")->latest("id");
    }

    public function scopeUnresolved($query)
    {
        return $query->whereIn("status", [IssueStatus::Open->value, IssueStatus::Acknowledged->value]);
    }

    public function scopeOpen($query)
    {
        return $query->where("status", IssueStatus::Open->value);
    }

    public function isOpen(): bool
    {
        return $this->status instanceof IssueStatus && $this->status->isOpen();
    }

    public function allowedActions(): array
    {
        return $this->issue_type->allowedActions();
    }

    public function canRun(RemediationAction $action): bool
    {
        return in_array($action, $this->allowedActions(), true);
    }

    public function actionLabels(): array
    {
        $out = [];
        foreach ($this->allowedActions() as $action) {
            $out[$action->value] = $action->label();
        }
        return $out;
    }
}

