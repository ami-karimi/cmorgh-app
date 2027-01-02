<?php

namespace App\Livewire\Admin;

use Livewire\Component;
use Livewire\Attributes\Title;
use Livewire\Attributes\Layout;
use App\Models\Accounts;
use App\Models\RadPostAuth;
use App\Models\Group;
use App\Models\Nas;
use App\Models\WireGuardUsers;
use App\Models\UserActivity;
use App\Models\User;
use App\Models\Financial;
use App\Services\WireguardService;
use App\Services\ActivityLogger;
use App\Services\VpnManagerService;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;
use Morilog\Jalali\Jalalian;
use Livewire\WithPagination;
#[Title('جزئیات و مانیتورینگ اکانت | همراه سیمرغ')]
#[Layout('layouts.admin')]
class AccountDetails extends Component
{
    use WithPagination;
    public $accountId;
    public $activeTab;

    // مودال‌ها
    public $isChangeServerModalOpen = false;
    public $newWgServerId = '';
    public $configToMoveId = null;
    public $configSpeedLimit = [];

    // متغیرهای فرم ویرایش اکانت
    public $isEditModalOpen = false;
    public $username,$password, $group_id,$creator;
    public $expire_type = 'days',$expire_value = 30;
    public $multi_login = 2,$service_group = 'l2tp_cisco';
    public $is_enabled = true;

    // 🔍 متغیرهای جدید برای جستجوی زنده مشتری (مالک) و ایجادکننده (نماینده)
    public $assigned_user_id = null;
    public $searchCustomer = '';
    public $selectedCustomerName = '';

    public $searchCreator = '';
    public $selectedCreatorName = '';

    // متغیرهای تغییر دستی حجم و زمان (Adjustment)
    public $isAdjustmentModalOpen = false;
    public $adjustAction = 'add_days';
    public $adjustValue = '';

    // متغیرهای شارژ و تمدید
    /** Share links fetched on demand for a V2Ray service. */
    public array $v2rayLinks = [];

    public $isRechargeModalOpen = false;
    public $recharge_group_id;
    public $pay_from_agent_wallet = false;

    public function mount($id)
    {
        $this->accountId =$id;
        $account = Accounts::findOrFail($id);
        $baseSpeed =$this->getAccountBaseSpeed();

        if ($account->service_group === 'wireguard') {
            $wgConfigs = WireGuardUsers::where('user_id',$this->accountId)->get();
            foreach ($wgConfigs as$wg) {
                $this->configSpeedLimit[$wg->id] = $wg->config_limit ?: $baseSpeed;
            }
            $this->activeTab = 'wg_configs';
        } elseif ($account->service_group === 'v2ray') {
            $this->activeTab = 'v2ray';
        } else {
            $this->activeTab = 'active_sessions';
        }

    }

    private function getAccountBaseSpeed()
    {
        $account = Accounts::with('group')->find($this->accountId);
        if ($account && $account->group &&$account->group->charge_id) {
            $charge = \App\Models\Charge::find($account->group->charge_id);
            if ($charge && str_contains($charge->name, '-')) {
                $parts = explode('-',$charge->name);
                $speedValue = trim(end($parts));
                return "{$speedValue}/{$speedValue}";
            }
        }
        return '10M/10M';
    }

    // 🔴 ۱. تغییر وضعیت اکانت با سرویس جامع
    public function toggleStatus()
    {
        $account = Accounts::findOrFail($this->accountId);
        $success = VpnManagerService::toggleAccount($account);

        if ($success) {
            session()->flash('message', 'وضعیت اکانت با موفقیت در سیستم و سرور تغییر کرد.');
        } else {
            session()->flash('error', 'خطا در ارتباط با سرور.');
        }
    }

    public function recharge()
    {
        $this->openRechargeModal();
    }

    public function openRechargeModal()
    {
        $account = Accounts::findOrFail($this->accountId);
        $available = Group::where('is_enabled', 1)->forServiceGroup($account->service_group)->orderBy('sort_order')->get();
        $this->recharge_group_id = $available->contains('id', $account->group_id)
            ? $account->group_id : $available->first()?->id;
        $this->pay_from_agent_wallet = false;
        $this->isRechargeModalOpen = true;
    }

    public function confirmRecharge()
    {
        $this->validate([
            'recharge_group_id' => ['required', \Illuminate\Validation\Rule::exists('groups', 'id')->where('is_enabled', 1)]
        ]);

        $account = Accounts::findOrFail($this->accountId);
        $group = Group::findOrFail($this->recharge_group_id);

        // فراخوانی متد یکپارچه‌ی تمدید از سرویس VpnManagerService
        $result = VpnManagerService::rechargeAccount(
            $account,
            $group,
            $this->pay_from_agent_wallet,
            auth()->id() ,
        );

        if (!$result['status']) {
            // اگر خطای مالی (مثل نبود موجودی) رخ داد
            $this->addError('wallet', $result['message']);
            return;
        }

        $this->isRechargeModalOpen = false;
        session()->flash('message', $result['message']);
    }

    // 🔴 ۲. باز کردن مودال ویرایش اکانت
    public function openEditModal()
    {
        $this->resetValidation();
        $account = Accounts::findOrFail($this->accountId);

        $this->username =$account->username;
        $this->password =$account->password;
        $this->group_id =$account->group_id;
        $this->creator =$account->creator;
        $this->expire_type =$account->expire_type ?? 'days';
        $this->expire_value =$account->expire_value ?? 30;
        $this->multi_login =$account->multi_login ?? 2;
        $this->service_group =$account->service_group;
        $this->is_enabled = (bool)$account->is_enabled;

        // واکشی کاربر متصل (مشتری) از جدول user_accounts
        $pivot = DB::table('user_accounts')->where('account_id',$account->id)->first();
        if ($pivot) {
            $customer = User::find($pivot->user_id);
            if ($customer) {
                $this->assigned_user_id =$customer->id;
                $this->selectedCustomerName = $customer->name . ' (' . ($customer->phone ?? 'بدون شماره') . ')';
            }
        } else {
            $this->assigned_user_id = null;
            $this->selectedCustomerName = '';
        }

        // واکشی ایجادکننده (نماینده/مدیر)
        $creatorUser = User::find($account->creator);
        if ($creatorUser) {$this->selectedCreatorName = $creatorUser->name . ' (' .$creatorUser->role . ')';
        } else {
            $this->selectedCreatorName = 'مدیر کل / سیستم';
        }

        $this->isEditModalOpen = true;
    }

    // انتخاب مشتری از لیست سرچ زنده
    public function selectCustomer($id, $name = null, $phone = null)
    {
        $customer = User::where('role', 'customer')->findOrFail($id);
        $this->assigned_user_id = $customer->id;
        $this->selectedCustomerName = $customer->name . ' (' . ($customer->phone ?? 'بدون شماره') . ')';
        $this->searchCustomer = '';
    }

    // انتخاب ایجادکننده از لیست سرچ زنده
    public function selectCreator($id, $name = null, $role = null)
    {
        $creator = User::whereIn('role', ['admin', 'manager', 'agent', 'sub_agent'])->findOrFail($id);
        $this->creator = $creator->id;
        $this->selectedCreatorName = $creator->name . ' (' . $creator->role . ')';
        $this->searchCreator = '';
    }

    // 🔴 ۳. ذخیره ویرایشات اکانت
    public function save()
    {
        $this->validate([
            'username' => 'required|string|max:20|unique:accounts,username,' . $this->accountId,
            'password' => 'required|string|max:255',
            'group_id' => 'required|integer|exists:groups,id',
            'creator'  => 'required|integer|exists:users,id',
        ], [
            'creator.required' => 'تعیین ایجادکننده الزامی است.',
            'group_id.required' => 'انتخاب گروه الزامی است.',
        ]);

        if ($this->assigned_user_id && ! User::whereKey($this->assigned_user_id)->exists()) {
            $this->addError('assigned_user_id', 'کاربر انتخاب‌شده معتبر نیست.');
            return;
        }

        $account = Accounts::findOrFail($this->accountId);
        $group = Group::find($this->group_id);

        if (! $group || ((int) $group->is_enabled !== 1 && (int) $this->group_id !== (int) $account->group_id)) {
            $this->addError('group_id', 'گروه انتخاب‌شده فعال نیست.');
            return;
        }

        // A protocol change is a migration, not an edit. It must go through
        // the dedicated renewal page with feasibility checks and confirmation.
        if ($group->resolvedServiceGroup() !== Group::normalizeServiceGroup($account->service_group)) {
            $this->addError('group_id', 'نوع سرویس گروه انتخاب‌شده با سرویس فعلی متفاوت است. از صفحه «تمدید و مدیریت سرویس» برای تغییر نوع سرویس استفاده کنید.');
            return;
        }

        // بروزرسانی اکانت اصلی
        $account->update([
            'username' => $this->username,
            'password' => $this->password,
            'group_id' => $this->group_id,
            'creator'  => $this->creator,
            'is_enabled' => $this->is_enabled ? 1 : 0,
            'expire_type' => $this->expire_type,
            'expire_value' => $this->expire_value,
            'multi_login' => $this->multi_login,
        ]);

        // بروزرسانی یا تخصیص کاربر (مشتری) در جدول user_accounts
        if ($this->assigned_user_id) {
            $exists = DB::table('user_accounts')->where('account_id', $account->id)->exists();
            if ($exists) {
                DB::table('user_accounts')->where('account_id', $account->id)->update([
                    'user_id' => $this->assigned_user_id,
                    'updated_at' => now(),
                ]);
            } else {
                DB::table('user_accounts')->insert([
                    'account_id' => $account->id,
                    'user_id' => $this->assigned_user_id,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        } else {
            // در صورت حذف تخصیص کاربر
            DB::table('user_accounts')->where('account_id', $account->id)->delete();
        }

        ActivityLogger::log($account->id, "مشخصات اکانت توسط ادمین ویرایش شد.");
        $this->isEditModalOpen = false;
        session()->flash('message', 'مشخصات اکانت با موفقیت بروزرسانی شد.');
    }

    public function submitAdjustment()
    {
        $this->validate([
            'adjustAction' => 'required|in:add_days,reduce_days,add_volume,reduce_volume',
            'adjustValue' => 'required|numeric|min:0.1'
        ]);

        $account = Accounts::findOrFail($this->accountId);
        $val = (float)$this->adjustValue;
        $logText = "";
        $GB_IN_BYTES = 1073741824;

        switch ($this->adjustAction) {
            case 'add_days':
                $currentExpire =$account->expire_date ? Carbon::parse($account->expire_date) : now();$account->update(['expire_date' => $currentExpire->addDays((int)$val), 'expired' => 0]);
                $logText = "افزایش دستی {$val} روز";
                break;
            case 'reduce_days':
                if ($account->expire_date) {$newExpire = Carbon::parse($account->expire_date)->subDays((int)$val);
                    $account->update(['expire_date' =>$newExpire, 'expired' => $newExpire->isPast() ? 1 :$account->expired]);
                    $logText = "کسر دستی {$val} روز";
                }
                break;
            case 'add_volume':
                $account->update(['max_usage' =>$account->max_usage + ($val * $GB_IN_BYTES)]);
                $logText = "افزایش دستی {$val} گیگابایت";
                break;
            case 'reduce_volume':
                $account->update(['max_usage' => max(0,$account->max_usage - ($val * $GB_IN_BYTES))]);
                $logText = "کسر دستی {$val} گیگابایت";
                break;
        }

        if ($logText) ActivityLogger::log($account->id, $logText);$this->reset(['isAdjustmentModalOpen', 'adjustValue']);
        session()->flash('message', $logText);
    }

    public function toggleWgConfig($configId)
    {
        $wgUser = WireGuardUsers::where('id', $configId)
            ->where('user_id', $this->accountId)
            ->firstOrFail();

        $server = Nas::find($wgUser->server_id);
        if (! $server) {
            session()->flash('error', 'سرور این کانفیگ یافت نشد.');
            return;
        }

        $enable = ! $wgUser->is_enabled;
        $result = (new \App\Services\WireguardService($server))
            ->toggleClientStatus($wgUser->public_key, $enable);

        if ($result['status']) {
            $wgUser->update(['is_enabled' => $enable ? 1 : 0]);
            session()->flash('message', $enable ? 'کانفیگ فعال شد.' : 'کانفیگ غیرفعال شد.');
        } else {
            session()->flash('error', $result['message'] ?? 'خطا در ارتباط با سرور.');
        }
    }

    public function createWgConfig(): void
    {
        try {
            $this->validate(['newWgServerId' => 'required|exists:nas,id'], ['newWgServerId.required' => 'ابتدا سرور WireGuard را انتخاب کنید.']);
        } catch (\Illuminate\Validation\ValidationException $e) {
            $this->dispatch('toast', type: 'error', title: 'انتخاب سرور لازم است', message: collect($e->errors())->flatten()->first());
            throw $e;
        }
        $account = Accounts::findOrFail($this->accountId);
        $server = Nas::where('is_enabled', 1)->supportsProtocol('wireguard')->findOrFail($this->newWgServerId);
        $service = new WireguardService($server);

        // «ساخت کانفیگ» همیشه یک Peer/کلید/IP جدید روی سرور انتخابی می‌سازد.
        // ریبیلد فقط از دکمه rebuildWgConfig استفاده می‌کند.
        $response = $service->createClient($account->username);
        if ($response['status']) {
            WireGuardUsers::create([
                'profile_name' => $response['data']['config_file'], 'user_id' => $account->id,
                'server_id' => $server->id, 'public_key' => $response['data']['client_public_key'],
                'client_private_key' => $response['data']['client_private_key'], 'user_ip' => $response['data']['ip_address'],
                'rx' => 0, 'tx' => 0, 'is_enabled' => 1,
            ]);
            $this->toast('success', 'یک کانفیگ جدید روی سرور انتخاب‌شده ساخته شد.');
        } else {
            $this->toast('error', $response['message'] ?? 'ساخت کانفیگ انجام نشد.');
        }
    }

    public function rebuildWgConfig($configId): void
    {
        $wgUser = WireGuardUsers::where('id', $configId)->where('user_id', $this->accountId)->firstOrFail();
        $server = Nas::findOrFail($wgUser->server_id);
        $response = (new WireguardService($server))->rebuildClient($wgUser);
        $this->toast($response['status'] ? 'success' : 'error', $response['message']);
    }

    private function toast(string $type, string $message): void
    {
        $this->dispatch('toast', type: $type, title: $type === 'success' ? 'انجام شد' : 'خطا', message: $message);
        session()->flash($type === 'success' ? 'message' : 'error', $message);
    }

    public function deleteWgConfig($configId)
    {
        $wgUser = WireGuardUsers::where('id', $configId)->where('user_id', $this->accountId)->firstOrFail();
        $server = Nas::findOrFail($wgUser->server_id);
        $response = (new WireguardService($server))->removeClient($wgUser->public_key);
        if ($response['status']) {$wgUser->delete();
            session()->flash('message', 'کانفیگ حذف شد.');
        } else {
            session()->flash('error', $response['message']);
        }
    }

    public function openChangeServerModal($configId)
    {
        WireGuardUsers::where('id', $configId)->where('user_id', $this->accountId)->firstOrFail();
        $this->configToMoveId = $configId;
        $this->isChangeServerModalOpen = true;
    }




    public function changeWgServer()
    {
        $this->validate([
            "configToMoveId" => "required|exists:wireguard_users,id",
            "newWgServerId" => "required|exists:nas,id",
        ]);

        $account = Accounts::findOrFail($this->accountId);

        $result = VpnManagerService::changeWireguardServer(
            $account,
            $this->configToMoveId,
            $this->newWgServerId
        );

        if ($result['status']) {
            $this->configSpeedLimit = [];
            $baseSpeed = $this->getAccountBaseSpeed();
            foreach (WireGuardUsers::where("user_id", $this->accountId)->get() as $movedWg) {
                $this->configSpeedLimit[$movedWg->id] = $movedWg->config_limit ?: $baseSpeed;
            }
            session()->flash('message', $result['message']);
            $this->isChangeServerModalOpen = false;
            $this->reset(['configToMoveId', 'newWgServerId']);
        } else {
            session()->flash('error', $result['message']);
        }
        $this->isChangeServerModalOpen = false;
    }

    public function updateConfigSpeed($configId)
    {
        $wgUser = WireGuardUsers::where('id', $configId)->where('user_id', $this->accountId)->firstOrFail();
        $newSpeed = trim((string) ($this->configSpeedLimit[$configId] ?? ''));
        if (! preg_match('/^\d{1,4}[MG]\/\d{1,4}[MG]$/', $newSpeed)) {
            session()->flash('error', 'فرمت سرعت معتبر نیست (مثال: 10M/10M).');
            return;
        }
        $server = Nas::findOrFail($wgUser->server_id);$response = (new WireguardService($server))->updateClientSpeed($wgUser->user_ip, $wgUser->profile_name,$newSpeed);
        if ($response['status']) {
            $wgUser->update(['config_limit' =>$newSpeed]);
            session()->flash('success_' . $configId,$response['message']);
        }
    }

    /* ------------------------------------------------------------------ */
    /* V2Ray (3x-ui) service tab                                          */
    /* ------------------------------------------------------------------ */

    public function syncV2ray(): void
    {
        $account = Accounts::findOrFail($this->accountId);
        $mapping = $account->v2rayClient;

        if (! $mapping) {
            session()->flash('error', 'این سرویس هنوز به هیچ پنل 3x-ui متصل نیست.');
            return;
        }

        $result = app(\App\Modules\V2ray\Services\Provisioner::class)->refresh($mapping);

        session()->flash($result->ok ? 'message' : 'error', $result->ok ? 'مصرف و وضعیت از پنل به‌روزرسانی شد.' : $result->message);
    }

    public function resetV2rayUsage(): void
    {
        $account = Accounts::findOrFail($this->accountId);
        $result = app(\App\Modules\V2ray\Services\Provisioner::class)->resetUsage($account);

        if ($result->ok) {
            $account->forceFill(['usage' => 0, 'upload_usage' => 0, 'download_usage' => 0])->save();
            session()->flash('message', 'مصرف سرویس روی پنل و آرتا صفر شد.');
        } else {
            session()->flash('error', $result->message);
        }
    }

    public function rotateV2rayLink(): void
    {
        $account = Accounts::findOrFail($this->accountId);
        $subscription = $account->v2raySubscription;

        if ($subscription) {
            $subscription->rotate();
            session()->flash('message', 'لینک اشتراک جدید ساخته شد و لینک قبلی باطل شد.');
        } else {
            \App\Modules\V2ray\Models\XuiSubscription::issue($account, auth()->id());
            session()->flash('message', 'لینک اشتراک برای این سرویس ساخته شد.');
        }
    }

    public function loadV2rayLinks(): void
    {
        $account = Accounts::findOrFail($this->accountId);
        $this->v2rayLinks = app(\App\Modules\V2ray\Services\SubscriptionService::class)->links($account);

        if ($this->v2rayLinks === []) {
            session()->flash('error', 'لینک اتصالی از پنل دریافت نشد. ابتدا همگام‌سازی کنید.');
        }
    }

    public function updatedActiveTab()
    {
        $this->resetPage();
    }

    public function killSession($sessionId)
    {
        $username = Accounts::whereKey($this->accountId)->value('username');
        DB::table('radacct')
            ->where('radacctid', $sessionId)
            ->where('username', $username)
            ->update(['acctstoptime' => now(), 'acctterminatecause' => 'Admin-Kill']);
        session()->flash('message', 'نشست قطع شد.');
    }

    public function render()
    {
        $account = Accounts::with('group')->findOrFail($this->accountId);
        $activities = UserActivity::with('causer')->where('user_id', $account->id)->latest('id')->take(15)->get();
        $groups = Group::where(function ($query) use ($account) {
            $query->where('id', $account->group_id)
                ->orWhere(function ($compatible) use ($account) {
                    $compatible->where('is_enabled', 1)
                        ->forServiceGroup($account->service_group);
                });
        })->get();
        $creators = User::whereIn('role', ['admin', 'manager', 'agent', 'sub_agent'])->get();

        // 🔍 سرچ زنده برای یافتن مشتری (کاربر متصل)
        $searchedCustomers = [];
        if (strlen($this->searchCustomer) >= 2) {
            $searchedCustomers = User::where('role', 'customer')
                ->where(function($q) {
                    $q->where('name', 'like', '%' . $this->searchCustomer . '%')
                        ->orWhere('phone', 'like', '%' . $this->searchCustomer . '%');
                })->take(7)->get();
        }

        // 🔍 سرچ زنده برای یافتن ایجادکننده (نماینده/مدیر)
        $searchedCreators = [];
        if (strlen($this->searchCreator) >= 2) {
            $searchedCreators = User::whereIn('role', ['admin', 'manager', 'agent', 'sub_agent'])
                ->where(function($q) {
                    $q->where('name', 'like', '%' . $this->searchCreator . '%')
                        ->orWhere('phone', 'like', '%' . $this->searchCreator . '%');
                })->take(7)->get();
        }

        $daysRemaining = 0;
        $expireDateFormatted = 'بدون انقضا';
        if ($account->expire_date) {
            $daysRemaining = max(0, ceil(now()->diffInDays(Carbon::parse($account->expire_date), false)));
            $expireDateFormatted = Jalalian::forge($account->expire_date)->format('Y-m-d H:i:s');
        }

        $loginLogs = [];
        if ($this->activeTab === 'login_logs') {
            $loginLogs = RadPostAuth::
                where('username', $account->username)
                ->orderBy('id', 'desc')
                ->paginate(10);
        }

        $data = [
            'account'             => $account,
            'daysRemaining'       => $daysRemaining,
            'expireDateFormatted' => $expireDateFormatted,
            'activities'          => $activities,
            'groups'              => $groups,
            'creators'            => $creators,
            'searchedCustomers'   => $searchedCustomers,
            'searchedCreators'    => $searchedCreators,
            'activeSessions'      => collect(),
            'sessionHistory'      => collect(),
            'loginLogs'           => $loginLogs,
            'totalConnections'    => 0,
            'todayConnections'    => 0,
            'lastOnlineFormatted' => 'ثبت نشده',
            'lastServerIp'        => '0.0.0.0',
            'lastServerName'      => 'نامشخص',
            'wgConfigs'           => collect(),
            'allWgServers'        => collect(),
        ];



        if ($account->service_group === 'wireguard') {
            $data['wgConfigs'] = WireGuardUsers::where('user_id', $account->id)->get();
            $data['allWgServers'] = Nas::where('is_enabled', 1)->supportsProtocol('wireguard')->get();
        } else {
            $data['totalConnections'] = DB::table('radacct')->where('username', $account->username)->count();
            $data['todayConnections'] = DB::table('radacct')
                ->where('username', $account->username)
                ->whereBetween('acctstarttime', [Carbon::today(), Carbon::tomorrow()])
                ->count();
            $lastSession = DB::table('radacct')->where('username', $account->username)->latest('acctstarttime')->first();
            $data['lastOnlineFormatted'] = $lastSession ? Jalalian::forge($lastSession->acctstarttime)->format('Y-m-d H:i:s') : 'ثبت نشده';
            $data['lastServerIp'] = $lastSession->nasipaddress ?? '0.0.0.0';
            $data['activeSessions'] = DB::table('radacct')
                ->where('username', $account->username)
                ->whereNull('acctstoptime')
                ->orderByDesc('acctstarttime')
                ->limit(100)
                ->get();
            $data['sessionHistory'] = $this->activeTab === 'session_history'
                ? DB::table('radacct')->where('username', $account->username)->whereNotNull('acctstoptime')->orderByDesc('acctstarttime')->limit(15)->get()
                : collect();
            $data['loginLogs'] = $this->activeTab === 'login_logs'
                ? DB::table('radpostauth')->where('username', $account->username)->orderByDesc('id')->limit(15)->get()
                : collect();
            $server = DB::table('nas')->where('ipaddress', $data['lastServerIp'])->orWhere('l2tp_address', $data['lastServerIp'])->first();
            $data['lastServerName'] = $server->name ?? 'سرور رادیوس';
        }

        if ($account->service_group === 'v2ray') {
            $data['v2rayClient'] = $account->v2rayClient()->with(['server', 'inbound'])->first();
            $data['v2raySubscription'] = $account->v2raySubscription;
            $data['v2raySubscriptionUrl'] = $account->v2raySubscription?->enabled
                ? $account->v2raySubscription->url()
                : null;
            $data['v2rayLinks'] = $this->v2rayLinks;
        }

        return view('livewire.admin.account-details', $data);
    }
}
