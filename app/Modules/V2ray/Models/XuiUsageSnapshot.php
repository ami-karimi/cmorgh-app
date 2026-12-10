<?php

namespace App\Modules\V2ray\Models;

use Illuminate\Database\Eloquent\Model;

class XuiUsageSnapshot extends Model
{
    protected $table = 'xui_usage_snapshots';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['date' => 'date'];
    }
}
