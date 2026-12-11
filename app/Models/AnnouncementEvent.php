<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AnnouncementEvent extends Model
{
    public $timestamps = false;

    protected $guarded = ['id'];

    protected $casts = [
        'occurred_at' => 'datetime',
        'occurred_on' => 'date',
        'created_at' => 'datetime',
    ];
}
