<?php

namespace App\Services;

use App\Models\Accounts;
use App\Models\WireGuardUsers;
use App\Models\Nas;
use App\Models\Charge;
use App\Services\ActivityLogger;
use Illuminate\Support\Facades\Log;
use App\Models\User;
use App\Models\Financial;
use App\Models\Group;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;

class VpnManagerService
{
    /**
     * فعال یا غیرفعال کردن اکانت در سرور و دیتابیس همراه با ثبت لاگ
     *
     * @param Accounts $account
     * @param bool|null $status وضعیت درخواستی (null برای معکوس کردن وضعیت فعلی)
     * @return bool
     */
    public static function toggleAccount(Accounts $account, ?bool $status = null)
    {
        try {
            $newStatus = is_null($status) ? !$account->is_enabled : $status;

            $serverSuccess = match ($account->service_group) {
                'wireguard' => self::toggleWireguard($account, $newStatus),
                'v2ray' => self::toggleV2Ray($account, $newStatus),
                'l2tp', 'openvpn' => self::toggleRadius($account, $newStatus),
                default => true,
            };

            if (! $serverSuccess) {
                Log::warning("تغییر وضعیت روی سرور برای اکانت {$account->username} با شکست مواجه شد.");
                return false;
            }

            $account->is_enabled = $newStatus ? 1 : 0;
            $account->save();

            $statusText = $newStatus ? 'فعال' : 'غیرفعال';
            $operatorName = auth()->check() ? auth()->user()->name ?? auth()->user()->phone ?? auth()->user()->email : 'سیستم/کرون‌جاب';

            $logContent = "اکانت {$account->username} توسط {$operatorName} {$statusText} شد.";

            ActivityLogger::log(
                $account->id,
                $logContent,
                1,
                1
            );

            return true;

        } catch (\Exception $e) {
            Log::error("خطا در پروسه تغییر وضعیت اکانت {$account->username}: " . $e->getMessage());
            return false;
        }
    }

    /**
     * متدهای اختصاصی ارتباط با API سرورها
     */
    private static function toggleWireguard(Accounts $account, bool $status): bool
    {
        try {
            // ۱. پیدا کردن کاربر وایرگارد مرتبط با اکانت
            $wgUser = WireGuardUsers::where('user_id', $account->id)->first();

            if (!$wgUser) {
                Log::warning("کاربر وایرگارد با نام کاربری {$account->username} در جدول wire_guard_users یافت نشد.");
                return false;
            }

            // ۲. پیدا کردن سرور مربوطه
            $server = Nas::find($wgUser->server_id);

            if ($server) {
                $wgService = new WireguardService($server);
                $res = $wgService->toggleClientStatus($wgUser->public_key, $status);

                if (!($res['status'] ?? false)) {
                    Log::error("خطا در تغییر وضعیت پیر وایرگارد در میکروتیک: " . ($res['message'] ?? 'ناشناخته'));
                }
            } else {
                Log::warning("سرور متعلق به کاربر وایرگارد #{$wgUser->id} یافت نشد.");
            }

            $wgUser->is_enabled = $status ? 1 : 0;
            $account->is_enabled = $status ? 1 : 0;
            $wgUser->save();

            return true;

        } catch (\Exception $e) {
            Log::error("خطا در متد toggleWireguard برای اکانت {$account->username}: " . $e->getMessage());
            return false;
        }
    }

    private static function toggleV2Ray(Accounts $account, bool $status): bool
    {
        $result = app(\App\Modules\V2ray\Services\Provisioner::class)->setEnabled($account, $status);

        if (! $result->ok) {
            Log::error("تغییر وضعیت کلاینت V2Ray اکانت {$account->username} ناموفق بود: " . $result->message);

            return false;
        }

        return true;
    }

    private static function toggleRadius(Accounts $account, bool $status): bool
    {
        // کدهای مربوط به تغییر وضعیت در دیتابیس Radius (مثلاً radcheck)
        return true;
    }


    public static function applyRechargeToServer(Accounts $account, Group $group)
    {
        match ($account->service_group) {
            'wireguard' => self::rechargeWireguard($account, $group),
            'v2ray' => self::rechargeV2Ray($account, $group),
            'l2tp', 'l2tp_cisco', 'openvpn' => self::rechargeRadius($account, $group),
            default => null,
        };
    }

    public static function rechargeAccount(Accounts $account, Group $group, bool $payFromAgentWallet = false, ?int $executedByUserId = null, $payFromUserWallet = true, ?int $customerPriceOverride = null)
    {
        $service = app(\App\Services\Renewal\RenewalService::class);

        $actor = $executedByUserId ? User::find($executedByUserId) : auth()->user();
        if (! $actor) {
            $actor = User::find((int) $account->creator);
        }
        if (! $actor) {
            return ['status' => false, 'message' => 'کاربر اجراکننده عملیات مشخص نشده است.'];
        }

        // Legacy entry points (old modals, Telegram) must never silently
        // migrate a service. A protocol change is only allowed through the
        // dedicated renewal page, after explicit confirmation.
        if ($service->isMigration($account, $group)) {
            return [
                'status' => false,
                'message' => 'نوع سرویس انتخاب‌شده با سرویس فعلی متفاوت است. برای تغییر نوع سرویس از صفحه «تمدید و مدیریت سرویس» و پس از تأیید نهایی استفاده کنید.',
                'requires_confirmation' => true,
            ];
        }

        try {
            return $service->execute($account, $group, $actor, [
                'pay_from_agent_wallet' => (bool) $payFromAgentWallet,
                'pay_from_user_wallet' => (bool) $payFromUserWallet,
                'customer_price_override' => $customerPriceOverride,
                'source' => 'legacy',
            ]);
        } catch (\Throwable $e) {
            Log::error('Legacy recharge failed for account ' . $account->id . ': ' . $e->getMessage());

            return ['status' => false, 'message' => $e->getMessage() ?: 'خطای سیستمی در تمدید سرویس.'];
        }
    }

    public static function processCascadePayment(
        Accounts $account,
        Group    $group,
        int      $executorId,
        bool     $payFromUserWallet = true,
        ?int     $customerPriceOverride = null
    ): array
    {

        // -------------------------------------------------------------
        // ۰. کیف پول مشتری و زنجیره نمایندگان
        // -------------------------------------------------------------
        $customerToDeduct = null;
        $customer = null;
        if ($payFromUserWallet) {
            $customer = $account->customer;

            if (!$customer) {
                return [
                    'status' => false,
                    'message' => 'این اکانت به هیچ مشتری متصل نیست. لطفا ابتدا یک مشتری برای آن انتخاب کنید یا تیک کسر از کاربر را بردارید.'
                ];
            }

            $creatorUser = User::find($customer->creator);
            $customerPrice = $group->price;

            if ($creatorUser && !in_array($creatorUser->role, ['admin', 'manager'])) {
                $agentSellPrice = $group->getSellingPriceFor($creatorUser);
                if (!is_null($agentSellPrice)) {
                    $customerPrice = $agentSellPrice;
                }
            }

            if ($customerPriceOverride !== null) {
                $customerPrice = max(0, $customerPriceOverride);
            }

            $customerToDeduct = [
                'user' => $customer,
                'price' => $customerPrice
            ];
        }

        $agentsChain = [];
        if ($account->creator > 0) {
            $currentAgent = User::find($account->creator);
            $guard = 0;

            while ($currentAgent && $guard++ < 10) {
                if (!in_array($currentAgent->role, ['customer', 'user'])) {
                    $agentsChain[] = [
                        'agent' => $currentAgent,
                        'price' => $group->getFinalPriceFor($currentAgent),
                    ];
                }

                if ((int) $currentAgent->creator === (int) $currentAgent->id) {
                    break;
                }
                $currentAgent = $currentAgent->parentAgent;
            }
        }

        // Lock every wallet in a deterministic order before reading balances.
        $lockIds = array_values(array_filter(array_unique(array_merge(
            [$customer?->id],
            array_map(fn ($item) => $item['agent']->id, $agentsChain)
        ))));
        sort($lockIds);
        if ($lockIds) {
            User::whereIn('id', $lockIds)->orderBy('id')->lockForUpdate()->get();
        }

        if ($customerToDeduct) {
            $balance = Financial::lockedBalance($customerToDeduct['user']->id);
            if ($balance < $customerToDeduct['price']) {
                return [
                    'status' => false,
                    'message' => "موجودی کیف پول مشتری ({$customerToDeduct['user']->name}) کافی نیست. (موجودی: " . number_format($balance) . " تومان | نیاز: " . number_format($customerToDeduct['price']) . " تومان)"
                ];
            }
        }

        foreach ($agentsChain as $item) {
            $balance = Financial::lockedBalance($item['agent']->id);
            if ($balance < $item['price']) {
                return [
                    'status' => false,
                    'message' => "موجودی کیف پول نماینده ({$item['agent']->name}) برای تمدید/ایجاد این بسته کافی نیست. (موجودی: " . number_format($balance) . " تومان | نیاز: " . number_format($item['price']) . " تومان)"
                ];
            }
        }

        // =============================================================
        // انجام کسر موجودی‌ها و ثبت رکوردهای مالی در دیتابیس
        // =============================================================

        // ۲. کسر موجودی از مشتری نهایی (با قیمت فروش نماینده یا قیمت سیستم)
        if ($customerToDeduct) {
            Financial::create([
                'creator' => $executorId,
                'for' => $customerToDeduct['user']->id,
                'type' => 'minus',
                'price' => $customerToDeduct['price'], // قیمت داینامیک مشتری
                'approved' => 1,
                'description' => "تمدید/ایجاد اکانت {$account->username} با بسته {$group->name}",
                'created_at' => now(),
                'updated_at' => now()
            ]);
        }

        // ۳. کسر موجودی پلکانی از نمایندگان (با قیمت عمده/خرید)
        foreach ($agentsChain as $index => $item) {
            $agent = $item['agent'];
            $price = $item['price'];

            $description = ($index === 0)
                ? "کسر هزینه عمده تمدید/ایجاد اکانت {$account->username} با سرویس {$group->name}"
                : "کسر پلکانی هزینه تمدید/ایجاد اکانت {$account->username} (مربوط به زیرمجموعه)";

            Financial::create([
                'creator' => $executorId,
                'for' => $agent->id,
                'type' => 'minus',
                'price' => $price,
                'approved' => 1,
                'description' => $description,
                'created_at' => now(),
                'updated_at' => now()
            ]);
        }

        return ['status' => true];
    }

    /**
     * روتر مرکزی: تفکیک منطق تمدید بر اساس نوع پروتکل
     */


    /**
     * تمدید وایرگارد: ریست مصرف لوکال + آپدیت لیمیت سرعت در میکروتیک
     */
    private static function rechargeWireguard(Accounts $account, Group $group)
    {
        $wgUsers = WireGuardUsers::where('user_id', $account->id)->get();

        // استخراج سرعت گروه جدید
        $mikrotikSpeed = '10M/10M';
        if ($group->mikrotik_speed) {
            $mikrotikSpeed = $group->mikrotik_speed;
        }

        foreach ($wgUsers as $wg) {
            $wg->rx = 0;
            $wg->tx = 0;
            $wg->config_limit = $mikrotikSpeed;
            $wg->save();

            $server = Nas::find($wg->server_id);
            if ($server) {
                $wgService = new WireguardService($server);
                $wgService->updateClientSpeed($wg->user_ip, $wg->profile_name, $mikrotikSpeed);
            }
        }
    }

    /**
     * تمدید رادیوس (L2TP/OpenVPN): تغییر گروه در رادیوس
     */
    private static function rechargeRadius(Accounts $account, Group $group)
    {

    }

    /**
     * تمدید V2Ray: اتصال به API پنل سنایی / X-UI
     */
    private static function rechargeV2Ray(Accounts $account, Group $group)
    {
        $provisioner = app(\App\Modules\V2ray\Services\Provisioner::class);

        $result = $provisioner->applyPlan($account, $group);
        if (! $result->ok) {
            throw new \RuntimeException('همگام‌سازی تمدید با پنل 3x-ui ناموفق بود: ' . $result->message);
        }

        // ریست مصرف پس از شارژ، مطابق رفتار سایر پروتکل‌ها.
        $reset = $provisioner->resetUsage($account);
        if (! $reset->ok) {
            Log::warning("ریست مصرف V2Ray برای {$account->username} ناموفق بود: " . $reset->message);
        }

        $account->forceFill(['usage' => 0, 'upload_usage' => 0, 'download_usage' => 0])->save();
    }


    /**
     * تغییر سرور یک کانفیگ مشخص وایرگارد
     *
     * @param Accounts $account اکانت اصلی
     * @param int $wgConfigId آیدی کانفیگ در جدول wire_guard_users
     * @param int $newServerId آی‌دی سرور جدید
     * @return array
     */
    /**
     * Move one WireGuard config to another server through the safe migration service.
     */
    public static function changeWireguardServer(Accounts $account, int $wgConfigId, int $newServerId): array
    {
        return app(WireGuardServerMigrationService::class)->migrate(
            $account,
            $wgConfigId,
            $newServerId,
            auth()->user(),
        );
    }

    /**
     * حذف کامل یک اکانت (به همراه کانفیگ‌های وایرگارد از سرور و دیتابیس)
     *
     * @param Accounts $account
     * @return array ['status' => bool, 'message' => string]
     */
    /**
     * حذف کامل یک اکانت به همراه کاربر مرتبط (creator)
     *
     * @param Accounts $account
     * @param bool $deleteUserAlso آیا کاربر مرتبط نیز حذف شود؟ (پیش‌فرض true)
     * @return array ['status' => bool, 'message' => string]
     */
    /**
     * حذف کامل یک اکانت به همراه کاربر مرتبط (در صورت درخواست)
     *
     * @param Accounts $account
     * @param bool $deleteUserAlso آیا کاربر مرتبط نیز حذف شود؟ (پیش‌فرض true)
     * @return array ['status' => bool, 'message' => string]
     */
    /**
     * حذف کامل یک اکانت به همراه کاربران متصل (مشتریان) در صورت عدم وجود اکانت دیگر
     *
     * @param Accounts $account
     * @param bool $deleteUserAlso آیا کاربران متصل نیز حذف شوند؟ (پیش‌فرض true)
     * @return array ['status' => bool, 'message' => string]
     */
    public static function deleteAccount(Accounts $account, bool $deleteUserAlso = true): array
    {
        // ------------------------------------------------
        // مرحله ۱: بررسی و حذف از سرورهای خارجی (فقط WireGuard)
        // ------------------------------------------------
        $serverErrors = [];

        if ($account->service_group === 'wireguard') {
            $wgUsers = WireGuardUsers::where('user_id', $account->id)->get();

            if ($wgUsers->isEmpty()) {
                Log::info("اکانت {$account->username} وایرگارد است اما هیچ کانفیگی در جدول wireguard_users یافت نشد.");
            }

            foreach ($wgUsers as $wgUser) {
                $server = Nas::find($wgUser->server_id);
                if (!$server) {
                    $serverErrors[] = "سرور با شناسه {$wgUser->server_id} برای کانفیگ {$wgUser->profile_name} یافت نشد.";
                    continue;
                }

                try {
                    $wgService = new WireguardService($server);
                    $result = $wgService->removeClient($wgUser->public_key);

                    if (!$result['status']) {
                        $serverErrors[] = "حذف Peer از سرور {$server->name} برای کاربر {$wgUser->profile_name} ناموفق: " . ($result['message'] ?? 'خطای ناشناخته');
                    }
                } catch (\Exception $e) {
                    $serverErrors[] = "خطا در ارتباط با سرور {$server->name} برای حذف Peer {$wgUser->profile_name}: " . $e->getMessage();
                }
            }

            if (!empty($serverErrors)) {
                $errorMsg = implode(' | ', $serverErrors);
                Log::error("حذف اکانت {$account->username} از سرور با خطا مواجه شد: " . $errorMsg);
                return ['status' => false, 'message' => "خطا در حذف از سرور: {$errorMsg}"];
            }
        } elseif ($account->service_group === 'v2ray') {
            try {
                $result = app(\App\Modules\V2ray\Services\Provisioner::class)->delete($account);

                if (! $result->ok) {
                    $serverErrors[] = 'حذف کلاینت از پنل 3x-ui ناموفق بود: ' . $result->message;
                }
            } catch (\Throwable $e) {
                $serverErrors[] = 'خطا در حذف کلاینت 3x-ui: ' . $e->getMessage();
            }

            if (! empty($serverErrors)) {
                $errorMsg = implode(' | ', $serverErrors);
                Log::error("حذف اکانت {$account->username} از پنل 3x-ui با خطا مواجه شد: " . $errorMsg);

                return ['status' => false, 'message' => "خطا در حذف از سرور: {$errorMsg}"];
            }
        } else {
            Log::warning("حذف اکانت با پروتکل غیر وایرگارد ({$account->service_group}) فقط از دیتابیس انجام می‌شود.");
        }


        $userIds = DB::table('user_accounts')
            ->where('account_id', $account->id)
            ->pluck('user_id')
            ->toArray();

        $users = User::whereIn('id', $userIds)->get();


        try {
            DB::transaction(function () use ($account, $users, $deleteUserAlso) {
                WireGuardUsers::where('user_id', $account->id)->delete();

                // ۳-۲. حذف خود اکانت
                $account->delete();

                // ۳-۳. حذف رکوردهای user_accounts (بعد از حذف اکانت)
                DB::table('user_accounts')->where('account_id', $account->id)->delete();

                // ۳-۴. حذف کاربران (اگر درخواست شده باشد)
                if ($deleteUserAlso) {
                    foreach ($users as $user) {
                        // بررسی کنید که کاربر اکانت دیگری نداشته باشد
                        $otherAccounts = DB::table('user_accounts')
                            ->where('user_id', $user->id)
                            ->count();

                        if ($otherAccounts > 0) {
                            Log::warning("کاربر {$user->name} (ID: {$user->id}) دارای {$otherAccounts} اکانت دیگر است و حذف نشد.");
                            continue;
                        }

                        // حذف کاربر
                        $user->delete();
                        Log::info("کاربر {$user->name} (ID: {$user->id}) به دلیل عدم وجود اکانت دیگر حذف شد.");
                    }
                }
            });

        } catch (\Exception $e) {
            Log::error("خطا در حذف دیتابیس برای اکانت {$account->username}: " . $e->getMessage());
            return ['status' => false, 'message' => 'خطا در حذف دیتابیس: ' . $e->getMessage()];
        }


        $operatorName = auth()->check() ? (auth()->user()->name ?? auth()->user()->phone ?? auth()->user()->email) : 'سیستم';
        $logMsg = "اکانت {$account->username} حذف شد.";

        if ($deleteUserAlso) {
            $deletedUserNames = $users->pluck('name')->implode('، ');
            if (!empty($deletedUserNames)) {
                $logMsg .= " کاربران متصل ({$deletedUserNames}) نیز در صورت نداشتن اکانت دیگر حذف شدند.";
            }
        }

        ActivityLogger::log($account->id, $logMsg . " توسط {$operatorName}", 1, 1);

        return ['status' => true, 'message' => $logMsg];
    }

}