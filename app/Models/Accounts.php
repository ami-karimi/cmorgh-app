<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Accounts extends Model
{
    protected $table = 'accounts';
    protected $guarded = [];

    protected $casts = [
        "disabled_at" => "datetime",
        "quota_exhausted_at" => "datetime",
        "archived_at" => "datetime",
        "expire_date" => "datetime",
        "first_login" => "datetime",
        "admin_tags" => "array",
    ];


    public function group()
    {
        return $this->belongsTo(Group::class, 'group_id');
    }
    public function panelUser()
    {
        return $this->belongsTo(User::class, 'creator');
    }

    public function creatorUser()
    {
        return $this->belongsTo(User::class, 'creator');
    }

    public function wireguardUser()
    {
        return $this->hasOne(WireGuardUsers::class, 'user_id', 'id');
    }

    /** Technical mapping to the 3x-ui client (V2Ray module). */
    public function v2rayClient()
    {
        return $this->hasOne(\App\Modules\V2ray\Models\XuiClient::class, 'account_id');
    }

    /** Customer facing subscription link of a V2Ray service. */
    public function v2raySubscription()
    {
        return $this->hasOne(\App\Modules\V2ray\Models\XuiSubscription::class, 'account_id');
    }

    /** WireGuard server this service lives on (radius/V2Ray use their own links). */
    public function wgServer()
    {
        return $this->belongsTo(Nas::class, 'wg_server_id');
    }

    public function renewalOperations()
    {
        return $this->hasMany(RenewalOperation::class, 'account_id');
    }

    public function reconciliationIssues()
    {
        return $this->hasMany(ReconciliationIssue::class, 'account_id');
    }


    public function formatBytes($bytes, $precision = 2)
    {
        if ($bytes <= 0) return '0 B';

        $units = ['B', 'KB', 'MB', 'GB', 'TB'];
        $bytes = max($bytes, 0);
        $pow = floor(($bytes ? log($bytes) : 0) / log(1024));
        $pow = min($pow, count($units) - 1);

        $bytes /= pow(1024, $pow);

        return round($bytes, $precision) . ' ' . $units[$pow];
    }
    public function getUsedFormattedAttribute()
    {
        return $this->formatBytes($this->usage ?? 0);
    }
    public function getMaxFormattedAttribute()
    {
        return ($this->max_usage && $this->max_usage > 0)
            ? $this->formatBytes($this->max_usage)
            : 'نامحدود ∞';
    }
    public function getRemainingFormattedAttribute()
    {
        if (!$this->max_usage || $this->max_usage <= 0) {
            return 'نامحدود ∞';
        }

        $remainingBytes = max(0, $this->max_usage - ($this->usage ?? 0));
        return $this->formatBytes($remainingBytes);
    }
    public function getUsagePercentageAttribute()
    {
        if (!$this->max_usage || $this->max_usage <= 0) {
            return 0;
        }

        $percent = (($this->usage ?? 0) / $this->max_usage) * 100;
        return min(100, round($percent, 1));
    }


    public function users()
    {
        return $this->belongsToMany(User::class, 'user_accounts', 'account_id', 'user_id')->withTimestamps();
    }

    public function getCustomerAttribute()
    {
        return $this->users()->first();
    }


    public function getIsOnlineAttribute()
    {
        return \Illuminate\Support\Facades\DB::table('radacct')
            ->where('username', $this->username)
            ->whereNull('acctstoptime')
            ->where(function($query) {

                $query->where('acctupdatetime', '>=', now()->subMinutes(10))
                    ->orWhere('acctstarttime', '>=', now()->subMinutes(10));
            })
            ->exists();
    }

    public function getPublicHashAttribute()
    {
        if (! empty($this->public_token)) {
            return $this->public_token;
        }

        return md5($this->id . '-' . $this->username . '-' . config('app.key'));
    }

    /**
     * دریافت لینک کامل صفحه عمومی کاربر
     */
    public function getSubscriptionUrlAttribute()
    {
        return route('public.account.show', ['hash' => $this->public_hash]);
    }

}
