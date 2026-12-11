<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AnnouncementUserState extends Model
{
    protected $guarded = ['id'];

    protected $casts = [
        'bar_dismissed_at' => 'datetime',
        'popup_dismissed_at' => 'datetime',
        'popup_last_viewed_at' => 'datetime',
        'read_at' => 'datetime',
        'clicked_at' => 'datetime',
        'popup_view_count' => 'integer',
    ];
}
