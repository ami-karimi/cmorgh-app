<?php

namespace App\Modules\V2ray\Models;

use Illuminate\Database\Eloquent\Model;

class XuiGroupInbound extends Model
{
    protected $table = 'xui_group_inbounds';

    protected $guarded = ['id'];

    public function inbound()
    {
        return $this->belongsTo(XuiInbound::class, 'xui_inbound_id');
    }
}
