<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ReconciliationServerAccess extends Model
{
    protected $table = "reconciliation_server_access";

    protected $guarded = ["id"];

    public function user()
    {
        return $this->belongsTo(User::class, "user_id");
    }

    public function server()
    {
        return $this->belongsTo(Nas::class, "server_id");
    }
}

