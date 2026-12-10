<?php

namespace App\Modules\V2ray\Models;

use App\Models\Accounts;
use Illuminate\Database\Eloquent\Model;

class XuiClient extends Model
{
    protected $table = 'xui_clients';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'remote_enable' => 'boolean',
            'last_online_at' => 'datetime',
            'provisioned_at' => 'datetime',
            'last_synced_at' => 'datetime',
        ];
    }

    public function account()
    {
        return $this->belongsTo(Accounts::class, 'account_id');
    }

    public function server()
    {
        return $this->belongsTo(XuiServer::class, 'xui_server_id');
    }

    public function inbound()
    {
        return $this->belongsTo(XuiInbound::class, 'xui_inbound_id');
    }

    public function isActive(): bool
    {
        return $this->sync_state === 'active';
    }

    /** Upload including counters carried over from a previous panel. */
    public function totalUp(): int
    {
        return (int) $this->carried_up + (int) $this->last_up;
    }

    public function totalDown(): int
    {
        return (int) $this->carried_down + (int) $this->last_down;
    }
}
