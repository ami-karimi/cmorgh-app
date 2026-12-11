<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AnnouncementDailyStat extends Model
{
    protected $guarded = ['id'];

    protected $casts = [
        'stat_date' => 'date',
        'total' => 'integer',
    ];
}
