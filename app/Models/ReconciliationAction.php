<?php

namespace App\Models;

use App\Enums\Reconciliation\ActionStatus;
use App\Enums\Reconciliation\RemediationAction;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ReconciliationAction extends Model
{
    protected $guarded = ["id"];

    protected $casts = [
        "action" => RemediationAction::class,
        "status" => ActionStatus::class,
        "dry_run" => "boolean",
        "before_state" => "array",
        "after_state" => "array",
        "response_summary" => "array",
    ];

    public function issue(): BelongsTo
    {
        return $this->belongsTo(ReconciliationIssue::class, "issue_id");
    }

    public function cleanupCandidate(): BelongsTo
    {
        return $this->belongsTo(CleanupCandidate::class, "cleanup_candidate_id");
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, "actor_id");
    }

    public function run(): BelongsTo
    {
        return $this->belongsTo(ReconciliationRun::class, "run_id");
    }
}

