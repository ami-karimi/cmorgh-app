<?php

namespace App\Services\V2Ray;

use App\Models\Accounts;
use App\Models\Group;
use App\Models\User;
use App\Modules\V2ray\Models\XuiClient;
use App\Modules\V2ray\Services\Provisioner;
use App\Services\Renewal\AccountAccessService;
use App\Services\Renewal\RenewalService;
use App\Services\VpnManagerService;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Privileged/V2Ray management operations used by the Telegram bot. Every
 * method enforces permissions server-side and re-reads the account under a
 * row lock. Volume/expiry changes are also pushed to the 3x-ui panel through
 * the existing Provisioner so the panel and bot always agree.
 */
class V2RayManagementService
{
    public function __construct(
        private readonly V2RayService $v2ray = new V2RayService(),
        private readonly AccountAccessService $access = new AccountAccessService(),
    ) {
    }

    public function isAdmin(User $actor): bool
    {
        return in_array($actor->role, ['admin', 'manager', 'superadmin'], true);
    }

    private function guard(Accounts $account, User $actor, bool $adminOnly = false): ?array
    {
        if (! $this->v2ray->isV2Ray($account)) {
            return ['status' => false, 'message' => 'این سرویس از نوع V2Ray نیست.'];
        }

        if (! $this->access->canManage($actor, $account)) {
            return ['status' => false, 'message' => 'شما به این سرویس دسترسی ندارید.'];
        }

        if ($adminOnly && ! $this->isAdmin($actor)) {
            return ['status' => false, 'message' => 'این عملیات فقط توسط مدیر کل مجاز است.'];
        }

        return null;
    }

    /** Push the account's volume/expiry/enable state to its 3x-ui client. */
    private function syncPlan(Accounts $account): void
    {
        $group = $account->group ?: Group::find($account->group_id);
        if (! $group) {
            throw new RuntimeException('پلن سرویس یافت نشد.');
        }

        $result = app(Provisioner::class)->applyPlan($account, $group);
        if (! $result->ok) {
            throw new RuntimeException($result->message ?: 'همگام‌سازی با پنل V2Ray ناموفق بود.');
        }
    }

    /**
     * Manual (administrative) volume adjustment. Paid add-ons go through
     * V2RayAddonService instead.
     */
    public function adjustVolume(Accounts $account, float $gb, string $mode, User $actor): array
    {
        if ($denied = $this->guard($account, $actor, true)) {
            return $denied;
        }

        if (! in_array($mode, ['add', 'reduce'], true)) {
            return ['status' => false, 'message' => 'نوع تغییر حجم معتبر نیست.'];
        }

        if (! is_finite($gb) || $gb <= 0 || $gb > 100000) {
            return ['status' => false, 'message' => 'مقدار حجم باید بین ۰ تا ۱۰۰۰۰۰ گیگابایت باشد.'];
        }

        try {
            return DB::transaction(function () use ($account, $gb, $mode, $actor) {
                /** @var Accounts $locked */
                $locked = Accounts::query()->whereKey($account->id)->lockForUpdate()->firstOrFail();
                if ($denied = $this->guard($locked, $actor, true)) {
                    return $denied;
                }

                $oldMax = (int) $locked->max_usage;
                if ($oldMax <= 0) {
                    return ['status' => false, 'message' => 'این سرویس نامحدود است و حجم قابل تغییر نیست.'];
                }

                $bytes = V2RayService::gbToBytes($gb);
                if ($mode === 'add') {
                    $newMax = $oldMax + $bytes;
                } else {
                    $newMax = $oldMax - $bytes;
                    if ($newMax < (int) $locked->usage) {
                        return ['status' => false, 'message' => 'حجم جدید نمی‌تواند کمتر از ترافیک مصرف‌شده باشد.'];
                    }
                    if ($newMax <= 0) {
                        return ['status' => false, 'message' => 'حجم جدید باید بیشتر از صفر باشد.'];
                    }
                }

                $locked->max_usage = $newMax;
                $locked->save();
                $this->syncPlan($locked);

                $verb = $mode === 'add' ? 'افزایش' : 'کاهش';
                V2RayAudit::record($actor, 'v2ray.volume_adjusted', $locked, ['max_usage' => $oldMax], ['max_usage' => $newMax], "{$verb} حجم سرویس V2Ray {$locked->username} به مقدار {$gb} گیگابایت");

                return ['status' => true, 'message' => "حجم سرویس با موفقیت {$verb} یافت.", 'account' => $locked->fresh(), 'old' => $oldMax, 'new' => $newMax];
            });
        } catch (\Throwable $e) {
            return ['status' => false, 'message' => 'خطا در تغییر حجم: ' . $e->getMessage()];
        }
    }

    public function setExpiry(Accounts $account, CarbonInterface $date, User $actor): array
    {
        if ($denied = $this->guard($account, $actor, true)) {
            return $denied;
        }

        try {
            return DB::transaction(function () use ($account, $date, $actor) {
                /** @var Accounts $locked */
                $locked = Accounts::query()->whereKey($account->id)->lockForUpdate()->firstOrFail();
                if ($denied = $this->guard($locked, $actor, true)) {
                    return $denied;
                }

                $old = $locked->expire_date ? CarbonImmutable::parse($locked->expire_date)->toDateTimeString() : null;
                $newDate = CarbonImmutable::instance($date);

                $locked->expire_date = $newDate;
                $locked->expire_set = 1;
                $locked->expired = $newDate->isPast() ? 1 : 0;
                if (! $locked->first_login) {
                    $locked->first_login = now();
                }
                $locked->save();
                $this->syncPlan($locked);

                V2RayAudit::record($actor, 'v2ray.expiry_changed', $locked, ['expire_date' => $old], ['expire_date' => $newDate->toDateTimeString()], "تاریخ انقضای سرویس V2Ray {$locked->username} تغییر کرد");

                return ['status' => true, 'message' => 'تاریخ انقضا با موفقیت تغییر کرد.', 'account' => $locked->fresh(), 'old' => $old, 'new' => $newDate->toDateTimeString()];
            });
        } catch (\Throwable $e) {
            return ['status' => false, 'message' => 'خطا در تغییر تاریخ انقضا: ' . $e->getMessage()];
        }
    }

    public function addDays(Accounts $account, int $days, User $actor): array
    {
        if ($days === 0) {
            return ['status' => false, 'message' => 'تعداد روز باید غیر از صفر باشد.'];
        }

        $base = $account->expire_date ? CarbonImmutable::parse($account->expire_date) : CarbonImmutable::now();
        $target = $days > 0 ? $base->addDays($days) : $base->subDays(abs($days));

        return $this->setExpiry($account, $target, $actor);
    }

    /**
     * Move a V2Ray service to another server allowed for its plan via the
     * module's safe migrate() (new client first, old deleted, compensated if
     * the old deletion fails).
     */
    public function changeNode(Accounts $account, int $serverId, User $actor): array
    {
        if ($denied = $this->guard($account, $actor, true)) {
            return $denied;
        }

        try {
            return DB::transaction(function () use ($account, $serverId, $actor) {
                /** @var Accounts $locked */
                $locked = Accounts::query()->whereKey($account->id)->lockForUpdate()->firstOrFail();
                if ($denied = $this->guard($locked, $actor, true)) {
                    return $denied;
                }

                $group = $locked->group;
                if (! $group) {
                    return ['status' => false, 'message' => 'پلن سرویس یافت نشد.'];
                }

                $server = $this->v2ray->findServerForPlan($group, $serverId);
                if (! $server) {
                    return ['status' => false, 'message' => 'سرور انتخاب‌شده برای این پلن مجاز یا فعال نیست.'];
                }

                $inbound = $this->v2ray->inboundForServer($group, (int) $server->id);
                if (! $inbound) {
                    return ['status' => false, 'message' => 'Inbound قابل فروشی روی سرور انتخاب‌شده برای این پلن وجود ندارد.'];
                }

                $mapping = XuiClient::with(['server', 'inbound'])->where('account_id', $locked->id)->first();
                if (! $mapping || $mapping->sync_state !== 'active') {
                    return ['status' => false, 'message' => 'این سرویس روی پنل V2Ray فعال نیست و امکان تغییر سرور ندارد.'];
                }

                if ((int) $mapping->xui_inbound_id === (int) $inbound->id) {
                    return ['status' => false, 'message' => 'سرویس هم‌اکنون روی همین سرور قرار دارد.'];
                }

                $oldNodeName = $mapping->server?->name ?: 'نامشخص';
                $oldServerId = (int) $mapping->xui_server_id;

                $result = app(Provisioner::class)->migrate($locked, $inbound);
                if (! $result->ok) {
                    return ['status' => false, 'message' => $result->message ?: 'تغییر سرور ناموفق بود.'];
                }

                $locked->refresh();
                V2RayAudit::record(
                    $actor,
                    'v2ray.node_changed',
                    $locked,
                    ['server_id' => $oldServerId],
                    ['server_id' => (int) $server->id, 'inbound_id' => (int) $inbound->id],
                    "سرور سرویس V2Ray {$locked->username} از {$oldNodeName} به {$server->name} تغییر کرد"
                );

                return ['status' => true, 'message' => 'سرور سرویس با موفقیت تغییر کرد و کانفیگ جدید روی سرور مقصد ساخته شد.', 'account' => $locked->fresh()];
            });
        } catch (\Throwable $e) {
            return ['status' => false, 'message' => 'خطا در تغییر سرور: ' . $e->getMessage()];
        }
    }

    public function setStatus(Accounts $account, bool $enabled, User $actor): array
    {
        if ($actor->role === 'customer') {
            return ['status' => false, 'message' => 'این عملیات برای کاربر نهایی مجاز نیست.'];
        }

        if ($denied = $this->guard($account, $actor, false)) {
            return $denied;
        }

        try {
            return DB::transaction(function () use ($account, $enabled, $actor) {
                /** @var Accounts $locked */
                $locked = Accounts::query()->whereKey($account->id)->lockForUpdate()->firstOrFail();
                if ($denied = $this->guard($locked, $actor, false)) {
                    return $denied;
                }

                if ((bool) $locked->is_enabled === $enabled) {
                    return ['status' => true, 'message' => $enabled ? 'سرویس هم‌اکنون فعال است.' : 'سرویس هم‌اکنون غیرفعال است.', 'account' => $locked];
                }

                $old = (bool) $locked->is_enabled;
                $success = VpnManagerService::toggleAccount($locked, $enabled);
                if (! $success) {
                    return ['status' => false, 'message' => 'تغییر وضعیت سرویس روی سرور ناموفق بود.'];
                }

                $locked->refresh();
                V2RayAudit::record($actor, 'v2ray.status_changed', $locked, ['is_enabled' => $old], ['is_enabled' => $enabled], ($enabled ? 'فعال‌سازی' : 'غیرفعال‌سازی') . " سرویس V2Ray {$locked->username}");

                return ['status' => true, 'message' => $enabled ? 'سرویس با موفقیت فعال شد.' : 'سرویس با موفقیت غیرفعال شد.', 'account' => $locked];
            });
        } catch (\Throwable $e) {
            return ['status' => false, 'message' => 'خطا در تغییر وضعیت سرویس: ' . $e->getMessage()];
        }
    }

    public function deleteAccount(Accounts $account, User $actor): array
    {
        if ($denied = $this->guard($account, $actor, true)) {
            return $denied;
        }

        try {
            $username = (string) $account->username;
            $old = ['id' => $account->id, 'username' => $username, 'service_group' => $account->service_group];

            // VpnManagerService::deleteAccount removes the 3x-ui client through
            // Provisioner and refuses on remote failure, then deletes the row.
            $result = VpnManagerService::deleteAccount($account, false);
            if (! ($result['status'] ?? false)) {
                return ['status' => false, 'message' => $result['message'] ?? 'حذف سرویس ناموفق بود.'];
            }

            if (\Illuminate\Support\Facades\Schema::hasTable('audit_logs')) {
                \App\Models\AuditLog::create([
                    'user_id' => $actor->id,
                    'action' => 'v2ray.deleted',
                    'entity' => 'v2ray_account',
                    'entity_id' => $account->id,
                    'old_value' => $old,
                    'new_value' => [],
                ]);
            }

            try {
                if (\Illuminate\Support\Facades\Schema::hasTable('users_activity')) {
                    \App\Services\ActivityLogger::log((int) $account->id, "سرویس V2Ray {$username} حذف شد | توسط " . ($actor->name ?: 'مدیر'), 1, 1, $actor->id);
                }
            } catch (\Throwable) {
            }

            return ['status' => true, 'message' => "سرویس {$username} با موفقیت حذف شد."];
        } catch (\Throwable $e) {
            return ['status' => false, 'message' => 'خطا در حذف سرویس: ' . $e->getMessage()];
        }
    }

    public function renameLabel(Accounts $account, string $remark, User $actor): array
    {
        if ($actor->role === 'customer') {
            return ['status' => false, 'message' => 'این عملیات برای کاربر نهایی مجاز نیست.'];
        }

        if ($denied = $this->guard($account, $actor, false)) {
            return $denied;
        }

        $remark = trim($remark);
        if ($remark === '' || mb_strlen($remark) > 60) {
            return ['status' => false, 'message' => 'عنوان سرویس باید بین ۱ تا ۶۰ کاراکتر باشد.'];
        }

        try {
            return DB::transaction(function () use ($account, $remark, $actor) {
                /** @var Accounts $locked */
                $locked = Accounts::query()->whereKey($account->id)->lockForUpdate()->firstOrFail();
                if ($denied = $this->guard($locked, $actor, false)) {
                    return $denied;
                }

                $old = (string) $locked->remark_v2ray;
                $locked->remark_v2ray = $remark;
                $locked->save();

                V2RayAudit::record($actor, 'v2ray.renamed', $locked, ['remark' => $old], ['remark' => $remark], "عنوان سرویس V2Ray {$locked->username} تغییر کرد");

                return ['status' => true, 'message' => 'عنوان سرویس با موفقیت تغییر کرد.', 'account' => $locked->fresh()];
            });
        } catch (\Throwable $e) {
            return ['status' => false, 'message' => 'خطا در تغییر عنوان: ' . $e->getMessage()];
        }
    }

    /**
     * Renew a V2Ray service through the shared RenewalService. Payment flags
     * are derived from the actor's role, not from the client; VpnManagerService
     * pushes the new volume/expiry to the 3x-ui panel via Provisioner.
     */
    public function renew(Accounts $account, Group $group, User $actor, string $requestToken): array
    {
        if ($denied = $this->guard($account, $actor, false)) {
            return $denied;
        }

        if (! $group || (int) $group->is_enabled !== 1) {
            return ['status' => false, 'message' => 'پلن انتخاب‌شده فعال یا قابل فروش نیست.'];
        }

        if ($group->resolvedServiceGroup() !== V2RayService::SERVICE_GROUP) {
            return ['status' => false, 'message' => 'فقط پلن‌های V2Ray برای تمدید این سرویس مجاز هستند.'];
        }

        if (! $this->v2ray->v2rayResellerChainEnabled($actor)) {
            return ['status' => false, 'message' => 'فروش و تمدید سرویس V2Ray برای حساب شما توسط مدیر غیرفعال شده است.'];
        }

        $role = $this->access->roleKey($actor);
        $options = [
            'source' => 'telegram',
            'request_token' => $requestToken,
            'pay_from_user_wallet' => false,
            'pay_from_agent_wallet' => $role === 'reseller',
        ];

        $result = app(RenewalService::class)->execute($account, $group, $actor, $options);

        if (($result['status'] ?? false) && ! ($result['idempotent'] ?? false)) {
            $fresh = $result['account'] ?? $account->fresh();
            V2RayAudit::record($actor, 'v2ray.renewed', $fresh, [], [
                'group_id' => $group->id,
                'request_token' => $requestToken,
                'expire_date' => $fresh->expire_date?->toDateTimeString(),
            ], "تمدید سرویس V2Ray {$fresh->username} با پلن {$group->name}");
        }

        return $result;
    }
}
