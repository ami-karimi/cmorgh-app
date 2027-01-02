<?php

namespace App\Services;

use App\Models\Group;
use App\Models\User;
use App\Models\Accounts;
use App\Models\WireGuardUsers;
use App\Models\Nas;
use App\Services\VpnManagerService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Exception;
use App\Services\ActivityLogger;
use Illuminate\Support\Str;

class AccountProvisioningService
{


    public function prepareAccountData($group, $user, $phone = null, $overrides = [])
    {
        // اگر در overrides یوزر و پسورد پاس داده شده بود از آن استفاده کن، در غیر این صورت رندوم بساز
        $vpnUsername = (string) ($overrides['username'] ?? 'usr_' . strtolower(Str::random(6)));
        if (! preg_match('/^[A-Za-z0-9_-]{1,20}$/', $vpnUsername)) {
            throw new \InvalidArgumentException('نام کاربری VPN فقط می‌تواند شامل حروف انگلیسی، عدد، خط تیره و زیرخط باشد (حداکثر ۲۰ کاراکتر).');
        }
        $vpnPassword = $overrides['password'] ?? Str::random(8);

        // The group carries the authoritative protocol. Name matching is only
        // the legacy fallback inside Group::resolvedServiceGroup().
        $serviceGroup = \App\Models\Group::normalizeServiceGroup(
            $overrides['service_group'] ?? $group->resolvedServiceGroup()
        );

        $finalWgServerId = null;
        if ($serviceGroup === 'wireguard') {
            // اگر نماینده سرور خاصی را انتخاب کرده بود
            if (isset($overrides['wg_server_id'])) {
                $server = \App\Models\Nas::whereKey($overrides['wg_server_id'])
                    ->where('is_enabled', 1)
                    ->supportsProtocol('wireguard')
                    ->first();
                if (! $server) {
                    throw new \Exception('سرور وایرگارد انتخاب‌شده معتبر یا فعال نیست.');
                }
                $finalWgServerId = $server->id;
            } else {
                // یافتن خلوت‌ترین سرور به صورت خودکار
                $finalWgServerId = \App\Models\Nas::where('is_enabled', 1)
                    ->supportsProtocol('wireguard')
                    ->addSelect(['users_count' => \App\Models\WireGuardUsers::selectRaw('count(*)')
                        ->whereColumn('server_id', 'nas.id')
                    ])
                    ->orderBy('users_count', 'asc')
                    ->value('id');

                if (!$finalWgServerId) {
                    throw new \Exception('هیچ سرور وایرگارد فعالی جهت تخصیص یافت نشد.');
                }
            }
        }

        // ۴. حجم و تاریخ انقضا از سرویس مرکزی سیاست اعتبار
        $maxUsageBytes = ($group->group_volume > 0) ? ($group->group_volume * 1024 * 1024 * 1024) : 0;
        $expiry = app(\App\Services\Renewal\ExpirationPolicy::class)->newAccountValues($group);

        // ۵. آماده‌سازی خروجی
        $configData = [
            'username'      => $vpnUsername,
            'password'      => $vpnPassword,
            'name'          => $user->name ?? $vpnUsername, // جلوگیری از خطا اگر نام خالی بود
            'phonenumber'   => $phone ?? $user->phone ?? null,
            'group_id'      => $group->id,
            'service_group' => $serviceGroup,
            'multi_login'   => $group->multi_login ?? 1,
            'expire_type'   => $group->expire_type ?? 'month',
            'expire_value'  => $group->expire_value ?? 1,
            'expire_date'   => $expiry['expire_date'],
            'first_login'   => $expiry['first_login'],
            'expire_set'    => $expiry['expire_set'],
            'is_enabled'    => 1,
            'exp_val_minute'=> $expiry['exp_val_minute'],
            'max_usage'     => $maxUsageBytes,
            'speed_limit'   => $group->mikrotik_speed ?? null,
            'wg_server_id'  => $finalWgServerId ?? 0,
        ];

        $userData = [
            'name'     => $user->name ?? $vpnUsername,
            'email'    => $user->email ?? (($user->phone ?: $vpnUsername) . '@cmorgh.com'),
            'phone'    => $user->phone ?? null,
            'password' => $vpnPassword,
        ];
        // برگرداندن هر دو آرایه
        return [
            'configData' => $configData,
            'userData'   => $userData,
        ];
    }

    /**
     * ایجاد یکپارچه یوزر لاگین و اکانت VPN
     */
    public function createFullAccount(array $userData, array $configData, $existingUserId = null, $payFromAgentWallet = true, $payFromUserWallet = true, ?int $customerPriceOverride = null, ?int $v2rayInboundId = null)
    {
        return DB::transaction(function () use ($userData, $configData, $existingUserId, $payFromAgentWallet, $payFromUserWallet, $customerPriceOverride, $v2rayInboundId) {


            app(AccountInventory::class)->consume();

            if ($existingUserId) {
                $user = User::findOrFail($existingUserId);
            } else {
                $fallbackEmail = ($userData['phone'] ?? Str::random(8)) . '@cmorgh.com';
                $user = User::create([
                    'name'     => $userData['name'] ?: ($userData['phone'] ?? 'customer'),
                    'email'    => $userData['email'] ?? $fallbackEmail,
                    'phone'    => $userData['phone'] ?? null,
                    'password' => Hash::make($userData['password']),
                    'role'     => 'customer',
                    'creator'  => (isset($userData['custom_creator']) ? $userData['custom_creator'] : auth()->id()),
                ]);
                $existingUserId = $user->id;
            }


            if (isset($configData['user_id'])) {
                unset($configData['user_id']);
            }
            // speed_limit is provisioning metadata, NOT a column of the accounts table.
            $speedLimit = $configData['speed_limit'] ?? null;
            $accountAttributes = $configData;
            unset($accountAttributes['speed_limit']);
            $accountAttributes['creator'] = $user->id;
            $account = Accounts::create($accountAttributes);

            DB::table('user_accounts')->insert([
                'user_id'    => $user->id,
                'account_id' => $account->id,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $find_group = Group::where('id',$configData['group_id'])->first();

            if ($payFromAgentWallet && $user->creator > 0) {
                $account_user = Accounts::where('id',$account->id)->first();
                $paymentResult = VpnManagerService::processCascadePayment($account_user, $find_group, $existingUserId, $payFromUserWallet, $customerPriceOverride);
                if (!$paymentResult['status']) {
                    DB::rollBack();
                    return $paymentResult;
                }
            }



            if ($configData['service_group'] === 'wireguard') {
                $this->provisionWireguard($account, $configData['wg_server_id'] ?? null, $speedLimit);
            }

            // V2Ray: create the client on the selected 3x-ui panel and store the
            // technical mapping. A failure here throws, so the surrounding
            // transaction rolls the account and the wallet entries back.
            if ($configData['service_group'] === 'v2ray') {
                $inbound = null;
                if ($v2rayInboundId) {
                    $inbound = \App\Modules\V2ray\Models\XuiInbound::with('server')->find($v2rayInboundId);
                    if (! $inbound || ! \App\Modules\V2ray\Services\PlanCatalog::allowedInbounds($find_group)->contains('id', $inbound->id)) {
                        throw new \RuntimeException('Inbound انتخاب‌شده برای این پلن V2Ray مجاز نیست.');
                    }
                }

                app(\App\Modules\V2ray\Services\Provisioner::class)->provision($account, $find_group, $inbound);
            }

            ActivityLogger::log($account->id, "اکانت VPN و دسترسی ورود به پنل برای {$account->username} با موفقیت صادر شد.");

            return $account;
        });
    }

    /**
     * متد ایزوله برای ساخت کانفیگ وایرگارد
     */
    public function provisionWireguard(Accounts $account, $serverId, ?string $speedLimit = null): WireGuardUsers
    {
        $speedLimit = $speedLimit ?: '10M/10M';
        $server = Nas::findOrFail($serverId);
        $wgService = new WireguardService($server);

        $response = $wgService->createClient($account->username, $speedLimit);

        if (! ($response['status'] ?? false)) {
            throw new Exception('خطا در ساخت کانفیگ روی سرور میکروتیک: ' . ($response['message'] ?? 'خطای نامشخص'));
        }

        try {
            return WireGuardUsers::create([
                'profile_name'       => $response['data']['config_file'],
                'user_id'            => $account->id,
                'server_id'          => $server->id,
                'public_key'         => $response['data']['client_public_key'],
                'client_private_key' => $response['data']['client_private_key'],
                'user_ip'            => $response['data']['ip_address'],
                'config_limit'       => $speedLimit,
                'rx'                 => 0,
                'tx'                 => 0,
                'is_enabled'         => 1
            ]);
        } catch (\Throwable $e) {
            // Never leave an orphan peer when the DB write fails.
            try {
                $wgService->removeClient((string) ($response['data']['client_public_key'] ?? ''));
            } catch (\Throwable) {
            }

            throw $e;
        }
    }

    /**
     * Provision a WireGuard config for an existing account during a safe
     * L2TP -> WireGuard migration. The account row is updated by the caller.
     */
    public function provisionWireguardForAccount(Accounts $account, int $serverId, ?string $speedLimit = null): WireGuardUsers
    {
        return $this->provisionWireguard($account, $serverId, $speedLimit);
    }
}
