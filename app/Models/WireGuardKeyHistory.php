<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WireGuardKeyHistory extends Model
{
    protected $table = "wireguard_key_history";

    protected $guarded = ["id"];

    protected $casts = [
        "metadata" => "array",
        "replaced_at" => "datetime",
    ];

    public function account(): BelongsTo
    {
        return $this->belongsTo(Accounts::class, "account_id");
    }

    public function wireguardUser(): BelongsTo
    {
        return $this->belongsTo(WireGuardUsers::class, "wireguard_user_id");
    }
}

