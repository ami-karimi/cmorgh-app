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
        // کدهای اتصال به پنل سنایی / X-UI برای enable/disable کردن client
        return true;
    }

    private static function toggleRadius(Accounts $account, bool $status): bool
    {
        // کدهای مربوط به تغییر وضعیت در دیتابیس Radius (مثلاً radcheck)
        return true;
    }


    private static function applyRechargeToServer(Accounts $account, Group $group)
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
        try {
            DB::beginTransaction();

            $executorId = $executedByUserId ?? auth()->id();

            if ($payFromAgentWallet && $account->creator > 0) {
                $paymentResult = self::processCascadePayment($account, $group, $executorId, $payFromUserWallet, $customerPriceOverride);
                if (!$paymentResult['status']) {
                    DB::rollBack();
                    return $paymentResult;
                }
            }

            // -------------------------------------------------------------
            // محاسبه دقیق اعتبار باقی‌مانده (بر اساس دقیقه، نه روز کامل)
            // -------------------------------------------------------------
            $remainingMinutes = 0;
            if ($account->expire_date && Carbon::parse($account->expire_date)->isFuture()) {
                $remainingMinutes = (int) floor(now()->diffInMinutes(Carbon::parse($account->expire_date)));
            }

            // rollover حداکثر ۳ روز = ۴۳۲۰ دقیقه
            $rolloverMinutes = min(3 * 24 * 60, $remainingMinutes);
            $rolloverDays = (int) floor($rolloverMinutes / (24 * 60));

            $expType = $group->expire_type ?? 'days';
            $expVal  = (int) ($group->expire_value ?? 30);

            // -------------------------------------------------------------
            // محاسبه دقیقه پایه بر اساس نوع پلن
            // -------------------------------------------------------------
            $baseMinutes = match ($expType) {
                'minutes' => $expVal,
                'hours'   => $expVal * 60,
                'days'    => $expVal * 24 * 60,
                'months'   => $expVal * 30 * 24 * 60,
                'month'   => $expVal * 30 * 24 * 60,
                'year'    => $expVal * 365 * 24 * 60,
                default   => 0,
            };

            // مجموع دقیقه = پایه + rollover
            $totalMinutes = $baseMinutes + $rolloverMinutes;

            // -------------------------------------------------------------
            // تاریخ انقضا هم باید با totalMinutes هماهنگ باشد
            // -------------------------------------------------------------
            $expireDate = null;
            if (!$group->first_login) {
                $expireDate = now()->addMinutes($totalMinutes);
            }

            // -------------------------------------------------------------
            // به‌روزرسانی اکانت
            // -------------------------------------------------------------
            $account->group_id       = $group->id;
            $account->upload_usage   = 0;
            $account->download_usage = 0;
            $account->usage          = 0;
            $account->max_usage      = ($group->group_volume > 0)
                ? ($group->group_volume * 1024 * 1024 * 1024)
                : 0;

            $account->exp_val_minute = $totalMinutes;

            if (isset($group->expire_type)) {
                $account->expire_type  = $group->expire_type;
                $account->expire_value = $group->expire_value;
            }

            // اگر first_login == 0 تاریخ ست می‌شود (شامل rollover)، در غیر این صورت null
            $account->expire_date = $expireDate;

            $account->first_login = null;
            $account->expire_set = (int) ($group->first_login ? 0 : 1);
            $account->expired = 0;
            $account->multi_login = $group->multi_login;
            $account->is_enabled  = 1;
            $account->limited     = 0;
            $account->save();

            self::applyRechargeToServer($account, $group);
            self::toggleAccount($account, true);

            DB::commit();

            // -------------------------------------------------------------
            // ثبت لاگ سیستم
            // -------------------------------------------------------------
            $logMsg = "اکانت با بسته {$group->name} تمدید/ایجاد شد.";
            if ($rolloverMinutes > 0) {
                $logMsg .= " ({$rolloverDays} روز اعتبار قبلی منتقل شد).";
            }
            ActivityLogger::log($account->id, $logMsg, 1, 1);

            return ['status' => true, 'message' => $logMsg];

        } catch (\Exception $e) {
            DB::rollBack();
            Log::error("خطا در تمدید/ایجاد اکانت {$account->username}: " . $e->getMessage());
            return ['status' => false, 'message' => 'خطای سیستمی: ' . $e->getMessage()];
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
        // در این بخش باید متدهای ارتباط با V2Ray را پیاده کنید. مثلاً:
        // ۱. دریافت کانکشن V2Ray
        // ۲. ارسال درخواست POST به /xui/API/inbounds/updateClient
        // ۳. ست کردن up:0 و down:0
        // ۴. تبدیل گیگابایت به بایت برای totalGB
        // ۵. تبدیل تاریخ انقضا به timestamp (میلی‌ثانیه) برای expiryTime
    }


    /**
     * تغییر سرور یک کانفیگ مشخص وایرگارد
     *
     * @param Accounts $account اکانت اصلی
     * @param int $wgConfigId آیدی کانفیگ در جدول wire_guard_users
     * @param int $newServerId آی‌دی سرور جدید
     * @return array
     */
    public static function changeWireguardServer(Accounts $account, int $wgConfigId, int $newServerId): array
    {
        try {
            if ($account->service_group !== 'wireguard') {
                return ['status' => false, 'message' => 'این اکانت از نوع وایرگارد نیست.'];
            }

            $wgUser = WireGuardUsers::where('id', $wgConfigId)
                ->where('user_id', $account->id)
                ->first();

            if (!$wgUser) {
                return ['status' => false, 'message' => 'کانفیگ وایرگارد مورد نظر یافت نشد یا متعلق به این اکانت نیست.'];
            }

            $newServer = Nas::where('id', $newServerId)->where('is_enabled', 1)->supportsProtocol('wireguard')->first();
            if (!$newServer) {
                return ['status' => false, 'message' => 'سرور جدید یافت نشد یا از نوع وایرگارد نیست.'];
            }

            if ($wgUser->server_id == $newServerId) {
                return ['status' => false, 'message' => 'این کانفیگ در حال حاضر روی همین سرور قرار دارد.'];
            }

            $oldServer = Nas::find($wgUser->server_id);


            if ($oldServer) {
                try {
                    $oldWgService = new WireguardService($oldServer);
                    // 🔴 در اینجا باید متد حذف کلاینت خودتان را صدا بزنید
                    // فرض کردیم متدی به نام removeClient دارید که نام فایل/Queue یا پابلیک‌کی را می‌گیرد
                    if (method_exists($oldWgService, 'removeClient')) {
                        // removeClient targets a WireGuard public key, not the config profile name.
                        $oldWgService->removeClient((string) $wgUser->public_key);
                    }
                } catch (\Exception $e) {
                    Log::error("خطا در حذف پیر وایرگارد از سرور قدیم: " . $e->getMessage());
                }
            }

            // ==========================================
            // مرحله ۲: ساخت کانفیگ فرش و جدید روی سرور جدید
            // ==========================================
            $newWgService = new WireguardService($newServer);
            $mikrotikSpeed = $account->group?->mikrotik_speed ?? '80M/10M';

            // 🔴 استفاده از متد قدرتمند خودتان!
            $createRes = $newWgService->createClient($account->username, $mikrotikSpeed);

            if (!isset($createRes['status']) || !$createRes['status']) {
                return [
                    'status' => false,
                    'message' => 'خطا در ایجاد کانفیگ روی سرور جدید: ' . ($createRes['message'] ?? 'نامشخص')
                ];
            }

            $newData = $createRes['data'];

            $wgUser->server_id = $newServer->id;
            $wgUser->user_ip = $newData['ip_address'];
            $wgUser->public_key = $newData['client_public_key'];
            $wgUser->profile_name = $newData['config_file'];

            $wgUser->client_private_key = $newData['client_private_key'];

            $wgUser->save();

            // ==========================================
            // مرحله ۴: ثبت لاگ
            // ==========================================
            $operatorName = auth()->check() ? (auth()->user()->name ?? auth()->user()->phone ?? auth()->user()->email) : 'سیستم';
            $oldServerName = $oldServer->name ?? "سرور قبلی";
            $newServerName = $newServer->name ?? "سرور جدید";

            $logMsg = "سرور یکی از کانفیگ‌های وایرگارد اکانت {$account->username} توسط {$operatorName} از [{$oldServerName}] به [{$newServerName}] منتقل شد.";
            ActivityLogger::log($account->id, $logMsg, 1, 1);

            return [
                'status' => true,
                'message' => "انتقال با موفقیت انجام شد. مشتری باید QR کد/فایل جدید را دانلود کند."
            ];

        } catch (\Exception $e) {
            Log::error("خطا در متد changeWireguardServer: " . $e->getMessage());
            return ['status' => false, 'message' => 'خطای سیستمی: ' . $e->getMessage()];
        }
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
