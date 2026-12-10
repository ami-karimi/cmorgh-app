<?php

namespace App\Modules\V2ray\Models;

use Illuminate\Database\Eloquent\Model;

class XuiServerMetric extends Model
{
    protected $table = 'xui_server_metrics';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['captured_at' => 'datetime'];
    }

    public function server()
    {
        return $this->belongsTo(XuiServer::class, 'xui_server_id');
    }
}
