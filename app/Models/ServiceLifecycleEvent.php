<?php

namespace App\Models;

use App\Enums\Reconciliation\LifecycleEventType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ServiceLifecycleEvent extends Model
{
    protected $guarded = ["id"];

    protected $casts = [
        "event" => LifecycleEventType::class,
        "metadata" => "array",
        "occurred_at" => "datetime",
    ];

    public function account(): BelongsTo
    {
        return $this->belongsTo(Accounts::class, "account_id");
    }

    public static function record(int $accountId, LifecycleEventType $event, string $source = "system", array $metadata = [], ?int $userId = null, ?int $wgId = null, ?int $serverId = null): self
    {
        return static::create([
            "account_id" => $accountId,
            "user_id" => $userId,
            "wireguard_user_id" => $wgId,
            "server_id" => $serverId,
            "event" => $event,
            "source" => $source,
            "metadata" => $metadata,
            "occurred_at" => now(),
        ]);
    }
}

