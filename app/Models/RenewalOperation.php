<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class RenewalOperation extends Model
{
    protected $table = 'renewal_operations';

    protected $guarded = ['id'];

    protected $casts = [
        'payload' => 'array',
        'from_expire_date' => 'datetime',
        'to_expire_date' => 'datetime',
        'completed_at' => 'datetime',
        'price' => 'float',
    ];

    public function account()
    {
        return $this->belongsTo(Accounts::class, 'account_id');
    }

    public function actor()
    {
        return $this->belongsTo(User::class, 'actor_id');
    }
}
