<?php

namespace App\Modules\V2ray\Models;

use Illuminate\Database\Eloquent\Model;

class XuiInbound extends Model
{
    protected $table = 'xui_inbounds';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'settings' => 'array',
            'stream_settings' => 'array',
            'enable' => 'boolean',
            'is_saleable' => 'boolean',
            'synced_at' => 'datetime',
        ];
    }

    public function server()
    {
        return $this->belongsTo(XuiServer::class, 'xui_server_id');
    }

    public function clients()
    {
        return $this->hasMany(XuiClient::class, 'xui_inbound_id');
    }

    public function scopeSaleable($query)
    {
        return $query->where('enable', true)->where('is_saleable', true);
    }

    public function networkLabel(): string
    {
        return (string) ($this->network ?: 'tcp');
    }

    /** Human readable used traffic (up + down). */
    public function usageLabel(): string
    {
        return \App\Modules\V2ray\Support\Units::formatBytes((int) ($this->up + $this->down));
    }

    public function clientsFromSettings(): array
    {
        $settings = $this->settings;

        return is_array($settings) && isset($settings['clients']) && is_array($settings['clients'])
            ? $settings['clients']
            : [];
    }
}
