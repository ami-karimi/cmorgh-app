<?php

namespace App\Modules\V2ray\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Cache;

class XuiServer extends Model
{
    use SoftDeletes;

    protected $table = 'xui_servers';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'username' => 'encrypted',
            'password' => 'encrypted',
            'api_token' => 'encrypted',
            'verify_tls' => 'boolean',
            'is_enabled' => 'boolean',
            'is_saleable' => 'boolean',
            'capabilities' => 'array',
            'last_ok_at' => 'datetime',
            'last_error_at' => 'datetime',
            'last_synced_at' => 'datetime',
        ];
    }

    public function inbounds()
    {
        return $this->hasMany(XuiInbound::class, 'xui_server_id');
    }

    public function clients()
    {
        return $this->hasMany(XuiClient::class, 'xui_server_id');
    }

    public function metrics()
    {
        return $this->hasMany(XuiServerMetric::class, 'xui_server_id');
    }

    public function scopeSaleable($query)
    {
        return $query->where('is_enabled', true)->where('is_saleable', true)->orderBy('priority');
    }

    /** Base URL of the panel without a trailing slash, including the panel path. */
    public function apiBaseUrl(): string
    {
        $root = rtrim((string) $this->base_url, '/');
        $path = trim((string) ($this->panel_path ?? ''), '/');

        return $path === '' ? $root : $root . '/' . $path;
    }

    public function isTokenMode(): bool
    {
        return (string) $this->auth_mode === 'token' && ! empty($this->api_token);
    }

    public function hasCapacity(): bool
    {
        $capacity = (int) $this->capacity;
        if ($capacity <= 0) {
            return true;
        }

        $active = Cache::remember('xui:capacity:' . $this->id, 60, fn () => $this->clients()
            ->whereIn('sync_state', ['active', 'pending'])
            ->count());

        return $active < $capacity;
    }

    public function markOk(?string $version = null): void
    {
        $atts = ['last_ok_at' => now(), 'last_error' => null, 'last_error_at' => null];
        if ($version !== null && $version !== '') {
            $atts['version'] = $version;
        }
        $this->forceFill($atts)->saveQuietly();
    }

    public function markError(string $message): void
    {
        $this->forceFill([
            'last_error_at' => now(),
            'last_error' => mb_substr($message, 0, 2000),
        ])->saveQuietly();
    }

    public function forgetCapacityCache(): void
    {
        Cache::forget('xui:capacity:' . $this->id);
    }
}
