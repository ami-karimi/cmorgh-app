<?php

namespace App\Models;

use App\Enums\Reconciliation\RunStatus;
use App\Enums\Reconciliation\RunType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ReconciliationRun extends Model
{
    protected $guarded = ["id"];

    protected $casts = [
        "type" => RunType::class,
        "status" => RunStatus::class,
        "server_ids" => "array",
        "stats" => "array",
        "errors" => "array",
        "started_at" => "datetime",
        "finished_at" => "datetime",
    ];

    public function initiator(): BelongsTo
    {
        return $this->belongsTo(User::class, "initiated_by");
    }

    public function scans(): HasMany
    {
        return $this->hasMany(ReconciliationServerScan::class, "run_id");
    }

    public function issues(): HasMany
    {
        return $this->hasMany(ReconciliationIssue::class, "last_run_id");
    }

    public function actions(): HasMany
    {
        return $this->hasMany(ReconciliationAction::class, "run_id");
    }

    public function progressPercent(): int
    {
        if ($this->status === RunStatus::Completed) {
            return 100;
        }
        if ($this->total_servers <= 0) {
            return $this->status === RunStatus::Running ? 5 : 0;
        }

        return (int) min(100, max(0, round(($this->processed_servers / $this->total_servers) * 100)));
    }

    public function stat(string $key, int $default = 0): int
    {
        return (int) ($this->stats[$key] ?? $default);
    }

    public function scopeLatestFirst($query)
    {
        return $query->orderByDesc("id");
    }

    public function scopeInProgress($query)
    {
        return $query->whereIn("status", [RunStatus::Pending->value, RunStatus::Running->value]);
    }
}

