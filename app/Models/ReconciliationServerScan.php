<?php

namespace App\Models;

use App\Enums\Reconciliation\ServerScanStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ReconciliationServerScan extends Model
{
    protected $guarded = ["id"];

    protected $casts = [
        "status" => ServerScanStatus::class,
        "details" => "array",
        "scanned_at" => "datetime",
    ];

    public function run(): BelongsTo
    {
        return $this->belongsTo(ReconciliationRun::class, "run_id");
    }

    public function server(): BelongsTo
    {
        return $this->belongsTo(Nas::class, "server_id");
    }
}

