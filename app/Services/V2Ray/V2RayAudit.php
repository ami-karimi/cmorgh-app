<?php

namespace App\Services\V2Ray;

use App\Models\Accounts;
use App\Models\AuditLog;
use App\Models\User;
use App\Services\ActivityLogger;
use Illuminate\Support\Facades\Schema;

/**
 * Central audit/activity writer for every V2Ray operation. Uses the existing
 * audit_logs and users_activity tables (the same history panels render).
 */
class V2RayAudit
{
    public static function record(?User $actor, string $action, Accounts $account, array $old = [], array $new = [], ?string $summary = null): void
    {
        try {
            if (Schema::hasTable('audit_logs')) {
                AuditLog::create([
                    'user_id' => $actor?->id,
                    'action' => $action,
                    'entity' => 'v2ray_account',
                    'entity_id' => $account->id,
                    'old_value' => $old,
                    'new_value' => $new,
                    'ip' => null,
                ]);
            }
        } catch (\Throwable) {
            // Audit storage must never break the primary operation.
        }

        try {
            if (Schema::hasTable('users_activity')) {
                $actorName = $actor?->name ?: ($actor?->phone ?: 'سیستم');
                $text = $summary ?: self::defaultSummary($action, $account, $old, $new);
                ActivityLogger::log($account->id, $text . " | توسط {$actorName}", 1, 1, $actor?->id);
            }
        } catch (\Throwable) {
        }
    }

    private static function defaultSummary(string $action, Accounts $account, array $old, array $new): string
    {
        $label = match ($action) {
            'v2ray.created' => 'سرویس V2Ray ایجاد شد',
            'v2ray.renewed' => 'سرویس V2Ray تمدید شد',
            'v2ray.traffic_added' => 'ترافیک اضافه به سرویس V2Ray افزوده شد',
            'v2ray.volume_adjusted' => 'حجم سرویس V2Ray توسط مدیریت تغییر کرد',
            'v2ray.expiry_changed' => 'تاریخ انقضای سرویس V2Ray تغییر کرد',
            'v2ray.node_changed' => 'نود سرویس V2Ray تغییر کرد',
            'v2ray.status_changed' => 'وضعیت سرویس V2Ray تغییر کرد',
            'v2ray.deleted' => 'سرویس V2Ray حذف شد',
            'v2ray.renamed' => 'عنوان سرویس V2Ray تغییر کرد',
            default => 'عملیات روی سرویس V2Ray انجام شد',
        };

        return "{$label}: {$account->username}";
    }
}
