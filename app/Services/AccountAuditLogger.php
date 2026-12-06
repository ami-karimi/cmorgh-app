<?php

namespace App\Services;

use App\Models\Accounts;
use App\Models\AuditLog;
use App\Models\Group;
use App\Models\User;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Durable account audit trail. Account edits and renewals are written to the
 * general audit_logs table, and edits are also mirrored to users_activity so
 * they are visible in the account activity timeline.
 */
class AccountAuditLogger
{
    /** @var array<string,string> */
    private const ACCOUNT_FIELDS = [
        'username' => 'نام کاربری',
        'name' => 'نام',
        'phonenumber' => 'شماره تماس',
        'creator' => 'مالک / نماینده',
        'multi_login' => 'تعداد کاربران مجاز',
    ];

    /**
     * @param array<string,mixed> $old
     * @param array<string,mixed> $new
     */
    public function updated(Accounts $account, ?User $actor, array $old, array $new, bool $passwordChanged, string $source = 'panel'): void
    {
        $changes = [];

        foreach (self::ACCOUNT_FIELDS as $field => $label) {
            $before = $old[$field] ?? null;
            $after = $new[$field] ?? null;

            if ((string) $before !== (string) $after) {
                $changes[$field] = [
                    'label' => $label,
                    'old' => $before,
                    'new' => $after,
                ];
            }
        }

        if ($passwordChanged) {
            $changes['password'] = [
                'label' => 'رمز عبور',
                'old' => '***',
                'new' => 'تغییر کرد',
            ];
        }

        if ($changes === []) {
            return;
        }

        $parts = [];
        foreach ($changes as $change) {
            $oldText = $change['old'] === null || $change['old'] === '' ? 'خالی' : (string) $change['old'];
            $newText = $change['new'] === null || $change['new'] === '' ? 'خالی' : (string) $change['new'];
            $parts[] = "{$change['label']}: {$oldText} ← {$newText}";
        }

        ActivityLogger::log(
            $account->id,
            "ویرایش مشخصات اکانت توسط " . $this->actorLabel($actor) . ' — ' . implode(' | ', $parts),
            1,
            1
        );

        $this->write(
            $actor,
            'account.update',
            $account->id,
            ['fields' => array_keys($changes), 'values' => array_map(fn ($change) => $change['old'], $changes)],
            ['fields' => array_keys($changes), 'values' => array_map(fn ($change) => $change['new'], $changes), 'source' => $source]
        );
    }

    /**
     * @param array<string,mixed> $from
     * @param array<string,mixed> $to
     */
    public function renewal(Accounts $account, ?User $actor, string $operation, array $from, array $to, float $price, string $source = 'panel'): void
    {
        $action = $operation === 'migration' ? 'account.migration' : 'account.renewal';

        $this->write(
            $actor,
            $action,
            $account->id,
            [
                'group_id' => $from['group_id'] ?? null,
                'group_name' => $from['group_name'] ?? null,
                'service_group' => $from['service_group'] ?? null,
                'expire_date' => $from['expire_date'] ?? null,
            ],
            [
                'group_id' => $to['group_id'] ?? null,
                'group_name' => $to['name'] ?? null,
                'service_group' => $to['service_group'] ?? null,
                'price' => $price,
                'expire_date' => $account->expire_date?->toDateTimeString(),
                'source' => $source,
            ]
        );
    }

    /** @param array<string,mixed> $old @param array<string,mixed> $new */
    public function write(?User $actor, string $action, int $accountId, array $old, array $new): void
    {
        if (! Schema::hasTable('audit_logs')) {
            return;
        }

        try {
            AuditLog::create([
                'user_id' => $actor?->id,
                'action' => $action,
                'entity' => 'account',
                'entity_id' => $accountId,
                'old_value' => $old,
                'new_value' => $new,
                'ip' => request()?->ip(),
            ]);
        } catch (Throwable $e) {
            // An audit outage must never hide or break the business operation.
            Log::error("Account audit write failed ({$action}, account {$accountId}): " . $e->getMessage());
        }
    }

    private function actorLabel(?User $actor): string
    {
        if (! $actor) {
            return 'سیستم';
        }

        return (string) ($actor->name ?: ($actor->phone ?: ('کاربر #' . $actor->id)));
    }
}
