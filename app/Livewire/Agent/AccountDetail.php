<?php

namespace App\Livewire\Agent;

use App\Models\WireGuardUsers;
use Livewire\Component;
use Livewire\Attributes\Title;
use Livewire\Attributes\Layout;
use App\Models\Accounts;
use App\Models\User;
use App\Models\Group;
use App\Models\Nas;
use App\Models\Radacct;
use App\Services\AccountAuditLogger;
use App\Services\VpnManagerService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;

#[Title('مدیریت و مشاهده سرویس | پنل نمایندگی')]
#[Layout('layouts.agent')]
class AccountDetail extends Component
{
    public Accounts $account;

    public $activeTab = 'active_sessions';

    // متغیرهای ویرایش اکانت
    public $isEditModalOpen = false;
    public $username, $password, $name, $phonenumber, $creator, $service_group, $multi_login;

    // متغیرهای اتصال مشتری به اکانت
    public $assigned_user_id;
    public $searchCustomer = '';
    public $selectedCustomerName = '';

    public $showQrModal = false;
    // متغیرهای پرداخت و مالی
    public $pay_from_user_wallet = true;
    public $pay_from_agent_wallet = true;

    // متغیرهای وایرگارد
    public $isChangeServerModalOpen = false;
    public $newWgServerId;
    public $selectedWgConfigId;
    public $configSpeedLimit = [];

    // متغیرهای شارژ
    public $isRechargeModalOpen = false;
    public $selectedGroupId;

    public function mount($id)
    {
        $currentAgentId = Auth::id();

        // شامل نماینده، زیرنماینده‌ها و مشتریان همان‌ها
        $this->account = Accounts::findOrFail($id);
        if (! in_array((int) $this->account->creator, $this->allowedUserIds(), true)) {
            abort(403, 'شما دسترسی غیرمجاز دارید. این اکانت متعلق به شبکه فروش شما نیست.');
        }

        if ($this->account->service_group === 'wireguard') {
            $baseSpeed = $this->getAccountBaseSpeed();
            $wgConfigs = WireGuardUsers::where('user_id', $this->account->id)->get();
            foreach ($wgConfigs as $wg) {
                $this->configSpeedLimit[$wg->id] = $wg->config_limit ?: $baseSpeed;
            }
            $this->activeTab = 'wg_configs';
        }
    }

    private function allowedUserIds(): array
    {
        $agentId = (int) Auth::id();
        $directIds = User::where('creator', $agentId)->pluck('id')->map(fn ($id) => (int) $id)->toArray();
        $secondLevel = $directIds
            ? User::whereIn('creator', $directIds)->pluck('id')->map(fn ($id) => (int) $id)->toArray()
            : [];

        return array_values(array_unique(array_merge([$agentId], $directIds, $secondLevel)));
    }

    public function toggleStatus()
    {
        $success = VpnManagerService::toggleAccount($this->account);

        if ($success) {
            session()->flash('message', 'وضعیت اکانت با موفقیت در سیستم و سرور تغییر کرد.');
        } else {
            session()->flash('error', 'خطا در ارتباط با سرور.');
        }
    }

    public function openRechargeModal()
    {
        $this->selectedGroupId = $this->account->group_id;
        $this->resetErrorBag();
        $this->isRechargeModalOpen = true;
    }

    public function confirmRecharge()
    {
        $this->validate([
            'selectedGroupId' => 'required|exists:groups,id',
        ]);

        $group = Group::where('is_enabled', 1)->findOrFail($this->selectedGroupId);

        // فراخوانی سرویس مالی یکپارچه تمدید
        $result = VpnManagerService::rechargeAccount(
            $this->account,
            $group,
            $this->pay_from_agent_wallet,
            auth()->id(),
            $this->pay_from_user_wallet
        );

        if (!$result['status']) {
            $this->addError('wallet', $result['message']);
            return;
        }

        $this->account->refresh();

        $this->isRechargeModalOpen = false;
        session()->flash('message', $result['message']);
    }

    public function openEditModal()
    {
        $this->username = $this->account->username;
        $this->password = $this->account->password;
        $this->name = $this->account->name;
        $this->phonenumber = $this->account->phonenumber;
        $this->creator = $this->account->creator;
        $this->service_group = $this->account->service_group;
        $this->multi_login = $this->account->multi_login;

        // واکشی مشتری متصل به اکانت از طریق رابطه Eloquent
        $customer = $this->account->customer;
        $this->assigned_user_id = $customer ? $customer->id : null;
        $this->selectedCustomerName = $customer ? ($customer->name . ' (' . ($customer->phone ?? 'بدون شماره') . ')') : '';
        $this->searchCustomer = '';

        $this->resetValidation();
        $this->isEditModalOpen = true;
    }

    public function selectCustomer($id, $name = null, $phone = null)
    {
        // Name/phone come from the client; ignore them and resolve from the DB.
        $customer = User::whereIn('id', $this->allowedUserIds())
            ->where('role', 'customer')
            ->findOrFail($id);

        $this->assigned_user_id = $customer->id;
        $this->selectedCustomerName = $customer->name . ' (' . ($customer->phone ?? 'بدون شماره') . ')';
        $this->searchCustomer = '';
    }

    public function save()
    {
        $this->validate([
            'username'    => 'required|string|max:20|alpha_dash|unique:accounts,username,' . $this->account->id,
            'password'    => 'required|string|max:255',
            'name'        => 'nullable|string',
            'phonenumber' => 'nullable|string',
            'creator'     => 'required|exists:users,id',
            'multi_login' => 'nullable|numeric|min:1',
        ]);

        if (! in_array((int) $this->creator, $this->allowedUserIds(), true)) {
            $this->addError('creator', 'شما فقط می‌توانید اکانت را به زیرمجموعه‌های خود منتقل کنید.');
            return;
        }

        $before = $this->account->only(['username', 'name', 'phonenumber', 'creator', 'multi_login']);
        $passwordChanged = (string) $this->account->password !== (string) $this->password;

        // بروزرسانی مشخصات اکانت
        $this->account->update([
            'username'    => $this->username,
            'password'    => $this->password,
            'name'        => $this->name,
            'phonenumber' => $this->phonenumber,
            'creator'     => $this->creator,
            'multi_login' => $this->multi_login,
        ]);

        app(AccountAuditLogger::class)->updated(
            $this->account->fresh(),
            auth()->user(),
            $before,
            $this->account->fresh()->only(['username', 'name', 'phonenumber', 'creator', 'multi_login']),
            $passwordChanged,
            'reseller'
        );

        // ذخیره/ارتباط تک‌کاربره در جدول واسط user_accounts با متد sync
        if ($this->assigned_user_id) {
            $assigned = User::whereIn('id', $this->allowedUserIds())
                ->where('role', 'customer')
                ->findOrFail($this->assigned_user_id);
            $this->account->users()->sync([$assigned->id]);
        } else {
            $this->account->users()->detach();
        }

        $this->isEditModalOpen = false;
        session()->flash('message', 'مشخصات حساب کاربری با موفقیت بروزرسانی شد.');
    }

    // ----------------------------------------------------
    // متدهای وایرگارد
    // ----------------------------------------------------
    public function toggleWgConfig($configId)
    {
        $wgUser = WireGuardUsers::where('id', $configId)
            ->where('user_id', $this->account->id)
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

    public function rebuildWgConfig($configId): void
    {
        $wgUser = WireGuardUsers::where('id', $configId)->where('user_id', $this->account->id)->firstOrFail();
        abort_unless((int) $wgUser->server_id === (int) ($this->account->wg_server_id ?? $wgUser->server_id), 403);
        $server = Nas::findOrFail($wgUser->server_id);
        $response = (new \App\Services\WireguardService($server))->rebuildClient($wgUser);
        $this->dispatch('toast', type: $response['status'] ? 'success' : 'error', title: $response['status'] ? 'انجام شد' : 'خطا', message: $response['message']);
        session()->flash($response['status'] ? 'message' : 'error', $response['message']);
    }

    public function openChangeServerModal($configId)
    {
        $this->selectedWgConfigId = $configId;
        $this->newWgServerId = '';
        $this->isChangeServerModalOpen = true;
    }

    public function changeWgServer()
    {
        $this->validate([
            'newWgServerId' => 'required|exists:nas,id',
            'selectedWgConfigId' => 'required|exists:wireguard_users,id'
        ]);

        // پاس دادن هر سه پارامتر به سرویس
        $result = VpnManagerService::changeWireguardServer(
            $this->account,
            $this->selectedWgConfigId,
            $this->newWgServerId
        );

        if ($result['status']) {
            $this->account->refresh();
            $this->configSpeedLimit = [];
            $baseSpeed = $this->getAccountBaseSpeed();
            foreach (WireGuardUsers::where("user_id", $this->account->id)->get() as $wg) {
                $this->configSpeedLimit[$wg->id] = $wg->config_limit ?: $baseSpeed;
            }
            session()->flash('message', $result['message']);
            $this->isChangeServerModalOpen = false;
            $this->reset(['selectedWgConfigId', 'newWgServerId']);
        } else {
            session()->flash('error', $result['message']);
        }
    }

    public function getAccountBaseSpeed()
    {
        $group = Group::find($this->account->group_id);
        return $group ? ($group->speed_limit ?? 'نامحدود') : 'نامحدود';
    }

    public function killSession($radacctid)
    {
        $username = $this->account->username;
        $updated = DB::table('radacct')
            ->where('radacctid', $radacctid)
            ->where('username', $username)
            ->whereNull('acctstoptime')
            ->update([
                'acctstoptime' => now(),
                'acctupdatetime' => now(),
                'acctterminatecause' => 'Agent-Kill',
            ]);

        session()->flash(
            $updated ? 'message' : 'error',
            $updated ? 'نشست انتخاب‌شده قطع شد.' : 'نشست یافت نشد یا قبلاً بسته شده است.'
        );
    }

    public function render()
    {
        // 1. سرچ زنده مشتریان جهت انتخاب در مودال ویرایش
        $searchedCustomers = [];
        if (strlen($this->searchCustomer) >= 2) {
            $searchedCustomers = User::where('role', 'customer')
                ->where(function($q) {
                    $q->where('name', 'like', '%' . $this->searchCustomer . '%')
                        ->orWhere('phone', 'like', '%' . $this->searchCustomer . '%');
                })->take(7)->get();
        }

        // 2. دریافت مستقیم مشتری متصل از طریق رابطه Eloquent
        $customer = $this->account->customer;

        // 3. محاسبه زمان و تاریخ انقضا
        $daysRemaining = 0;
        $expireDateFormatted = 'نامحدود';
        if ($this->account->expire_date) {
            $expireDate = Carbon::parse($this->account->expire_date);
            $daysRemaining = max(0, now()->diffInDays($expireDate, false));
            $expireDateFormatted = \Morilog\Jalali\Jalalian::fromCarbon($expireDate)->format('Y/m/d');
        }

        // 4. دریافت رخدادها
        $activities = class_exists('\App\Models\UserActivity')
            ? \App\Models\UserActivity::with('causer')->where('user_id', $this->account->id)->latest('id')->take(15)->get()
            : collect();

        $isOnline = $this->account->is_online ?? false;

        $isExpired = $this->account->expire_date && \Carbon\Carbon::parse($this->account->expire_date)->isPast();
        $isFirstLogin = is_null($this->account->expire_date);

        // متغیرهای حجم
        $maxUsage = $this->account->max_usage ?? 0;
        $usage = $this->account->usage ?? 0;

        // تابع تبدیل بایت
        $formatBytes = function($bytes) {
            if ($bytes == 0) return '0 B';
            $k = 1024;
            $sizes = ['B', 'KB', 'MB', 'GB', 'TB'];
            $i = floor(log($bytes) / log($k));
            return round($bytes / pow($k, $i), 2) . ' ' . $sizes[$i];
        };

        $maxUsageStr = ($maxUsage == 0) ? 'نامحدود' : $formatBytes($maxUsage);
        $usageStr = $formatBytes($usage);
        $remainingBytes = ($maxUsage == 0) ? 0 : max(0, $maxUsage - $usage);
        $remainingStr = ($maxUsage == 0) ? 'نامحدود' : $formatBytes($remainingBytes);
        $usagePercent = ($maxUsage > 0) ? min(100, round(($usage / $maxUsage) * 100)) : 0;

        $data = [
            'isOnline' => $isOnline,
            'isExpired' => $isExpired,
            'isFirstLogin' => $isFirstLogin,
            'maxUsageStr' => $maxUsageStr,
            'maxUsage' => $maxUsage,
            'usageStr' => $usageStr,
            'remainingStr' => $remainingStr,
            'usagePercent' => $usagePercent,
            'customer'            => $customer,
            'searchedCustomers'   => $searchedCustomers,
            'account'             => $this->account,
            'daysRemaining'       => intval($daysRemaining),
            'expireDateFormatted' => $expireDateFormatted,
            'activeSessions'      => collect(),
            'sessionHistory'      => collect(),
            'todayConnections'    => 0,
            'totalConnections'    => 0,
            'lastServerIp'        => '-',
            'lastServerName'      => 'نامشخص',
            'lastOnlineFormatted' => '-',
            'loginLogs'           => collect(),
            'activities'          => $activities,
            'wgConfigs'           => collect(),
            'allWgServers'        => collect(),
        ];

        // ۵. لیست زیرنمایندگان مجاز
        $currentAgentId = Auth::id();
        $subAgentIds = User::where('creator', $currentAgentId)->pluck('id')->toArray();
        $allowedCreators = array_merge([$currentAgentId], $subAgentIds);

        $data['creators'] = User::whereIn('id', $allowedCreators)->get();

        // ۷. واکشی اطلاعات سرویس بر اساس نوع پروتکل
        if ($this->account->service_group === 'wireguard') {
            $data['wgConfigs'] = WireGuardUsers::where('user_id', $this->account->id)->get();
            $data['allWgServers'] = Nas::where('is_enabled', 1)->supportsProtocol('wireguard')->get();
        } else {
            $data['activeSessions'] = $this->activeTab === 'active_sessions'
                ? Radacct::where('username', $this->account->username)
                    ->whereNull('acctstoptime')
                    ->orderByDesc('acctstarttime')
                    ->take(50)
                    ->get()
                : collect();

            $data['sessionHistory'] = $this->activeTab === 'session_history'
                ? Radacct::where('username', $this->account->username)
                    ->whereNotNull('acctstoptime')
                    ->orderByDesc('acctstarttime')
                    ->take(20)
                    ->get()
                : collect();

            $data['todayConnections'] = Radacct::where('username', $this->account->username)
                ->whereBetween('acctstarttime', [Carbon::today(), Carbon::tomorrow()])
                ->count();

            $data['totalConnections'] = Radacct::where('username', $this->account->username)->count();

            $lastSession = Radacct::where('username', $this->account->username)->orderByDesc('acctstarttime')->first();
            $data['lastServerIp'] = $lastSession ? $lastSession->nasipaddress : '-';
            $lastNas = Nas::where('ipaddress', $data['lastServerIp'])->first();
            $data['lastServerName'] = $lastNas ? $lastNas->name : 'نامشخص';
            $data['lastOnlineFormatted'] = $lastSession ? \Morilog\Jalali\Jalalian::fromCarbon(Carbon::parse($lastSession->acctstarttime))->format('Y/m/d H:i') : '-';
            $data['loginLogs'] = $this->activeTab === 'login_logs'
                ? DB::table('radpostauth')->where('username', $this->account->username)->orderByDesc('id')->take(20)->get()
                : collect();
        }

        return view('livewire.agent.account-detail', $data);
    }
}
