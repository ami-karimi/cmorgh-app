<?php

namespace App\Livewire\Agent;

use App\Livewire\Concerns\ManagesAccountCreation;
use App\Models\Accounts;
use App\Models\Group;
use App\Models\Nas;
use App\Models\User;
use App\Services\AccountProvisioningService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Title('صدور اکانت جدید | پنل نمایندگی')]
#[Layout('layouts.agent')]
class AccountCreate extends Component
{
    use ManagesAccountCreation;

    protected string $panel = 'agent';

    public $creationType = 'single';

    public $group_id = '';

    public $service_group = '';

    public $username = '';

    public $password = '';

    public $customer_id = 'new';

    public $newCustomerName = '';

    public $newCustomerPhone = '';

    public $newCustomerEmail = '';

    public $bulkCount = 5;

    public $prefix = '';

    public $wg_server_id = 'auto';

    public function mount($customer_id = null): void
    {
        if ($customer_id) {
            $this->customer_id = $customer_id;
            $this->creationType = 'single';
        } else {
            $this->customer_id = 'new';
        }

        $this->activeStep = $this->firstIncompleteStep();
    }

    public function updated($propertyName): void
    {
        $this->resetValidation($propertyName);

        if ($propertyName === 'username' && $this->creationType === 'single' && filled($this->username)) {
            $this->validateOnly('username', ['username' => 'required|string|max:20|alpha_dash|unique:accounts,username']);
        }

        if ($propertyName === 'password' && $this->creationType === 'single' && filled($this->password)) {
            $this->validateOnly('password', ['password' => 'required|string|min:4']);
        }

        if ($propertyName === 'newCustomerEmail' && filled($this->newCustomerEmail)) {
            $this->validateOnly('newCustomerEmail', ['newCustomerEmail' => 'nullable|email|max:255']);
        }
    }

    public function submitAccount(): void
    {
        $this->createAccounts();
    }

    public function createAccounts(): void
    {
        if ($this->isSubmitting) {
            return;
        }

        $agent = auth()->user();
        $customerId = $this->creationType === 'bulk' ? 'me' : $this->customer_id;

        $this->isErrorModalOpen = false;
        $this->errorMessage = '';
        $this->errorDetails = null;

        $rules = [
            'group_id' => 'required|exists:groups,id',
            'service_group' => 'required|in:wireguard,l2tp_cisco,openvpn,v2ray',
        ];

        $messages = [
            'group_id.required' => 'انتخاب تعرفه الزامی است.',
            'service_group.required' => 'انتخاب پروتکل الزامی است.',
            'service_group.in' => 'پروتکل انتخاب‌شده معتبر نیست.',
            'newCustomerName.required' => 'وارد کردن نام مشتری الزامی است.',
            'newCustomerEmail.email' => 'فرمت ایمیل صحیح نیست.',
            'username.required' => 'وارد کردن نام کاربری الزامی است.',
            'username.unique' => 'این نام کاربری قبلاً ثبت شده است.',
            'username.alpha_dash' => 'نام کاربری فقط می‌تواند شامل حروف انگلیسی، عدد، خط تیره و زیرخط باشد.',
            'username.max' => 'نام کاربری حداکثر ۲۰ کاراکتر است.',
            'password.required' => 'وارد کردن کلمه عبور الزامی است.',
            'password.min' => 'کلمه عبور حداقل ۴ کاراکتر باشد.',
            'customer_id.required' => 'لطفاً یک مشتری انتخاب کنید.',
            'bulkCount.required' => 'وارد کردن تعداد الزامی است.',
            'bulkCount.min' => 'حداقل تعداد صدور باید ۲ باشد.',
            'bulkCount.max' => 'حداکثر تعداد صدور ۱۰۰ اکانت است.',
        ];

        if ($customerId === 'new') {
            $rules['newCustomerName'] = 'required|string|max:255';
            $rules['newCustomerPhone'] = 'nullable|string|max:20';
            $rules['newCustomerEmail'] = 'nullable|email|max:255';
        }

        if ($this->creationType === 'single') {
            $rules['username'] = 'required|string|max:20|alpha_dash|unique:accounts,username';
            $rules['password'] = 'required|string|min:4';
            $rules['customer_id'] = 'required';
        } else {
            $rules['bulkCount'] = 'required|integer|min:2|max:100';
            $rules['prefix'] = 'nullable|string|max:10';
        }

        try {
            $this->validate($rules, $messages);
        } catch (ValidationException $exception) {
            $this->openFirstErrorStep();
            $this->dispatch('scroll-to-first-error');

            throw $exception;
        }

        $flagMap = [
            'wireguard' => 'CREATE_WG_ACCOUNT',
            'l2tp_cisco' => 'CREATE_OP_ACCOUNT',
            'openvpn' => 'CREATE_OP_ACCOUNT',
            'v2ray' => 'CREATE_V2_ACCOUNT',
        ];
        $flag = $flagMap[$this->service_group] ?? null;
        if ($flag && ! (bool) setting($flag, 1)) {
            $this->addError('service_group', 'ساخت این نوع سرویس توسط مدیریت غیرفعال شده است.');

            return;
        }

        $group = Group::where('is_enabled', 1)->find($this->group_id);

        if (! $group || DB::table('agent_hidden_groups')->where('agent_id', $agent->id)->where('group_id', $group->id)->exists()) {
            $this->addError('group_id', 'این تعرفه برای فروشگاه شما مجاز نیست.');

            return;
        }

        $agentCostPerAccount = (float) $group->getFinalPriceFor($agent);
        $totalAccountsToCreate = $this->creationType === 'bulk' ? max(1, (int) $this->bulkCount) : 1;
        $totalCost = $agentCostPerAccount * $totalAccountsToCreate;

        if ((float) $agent->balance < $totalCost) {
            $this->failWithMessage('موجودی کیف پول شما برای این عملیات کافی نیست. لطفاً ابتدا حساب خود را شارژ کنید.');

            return;
        }

        $this->isSubmitting = true;

        DB::beginTransaction();
        try {
            app(\App\Services\AccountInventory::class)->assertAvailable($totalAccountsToCreate, true);
            $provisioningService = app(AccountProvisioningService::class);
            $targetUser = null;
            $existingUserId = null;

            if ($customerId === 'me') {
                $targetUser = User::firstOrCreate(
                    ['creator' => $agent->id, 'role' => 'customer', 'email' => 'archive_' . $agent->id . '@local.system'],
                    ['name' => '🗂️ آرشیو اکانت‌های من', 'password' => Hash::make(Str::random(16)), 'is_active' => 1]
                );
                $existingUserId = $targetUser->id;
            } elseif (is_numeric($customerId)) {
                $targetUser = User::where('creator', $agent->id)->where('role', 'customer')->findOrFail($customerId);
                $existingUserId = $targetUser->id;
            } elseif ($customerId === 'new') {
                $targetUser = new User([
                    'name' => $this->newCustomerName,
                    'email' => $this->newCustomerEmail ?: null,
                    'phone' => $this->newCustomerPhone,
                ]);
            }

            $createdList = [];

            if ($this->creationType === 'single') {
                $overrides = [
                    'username' => strtolower($this->username),
                    'password' => $this->password,
                    'service_group' => $this->service_group,
                ];

                if ($this->service_group === 'wireguard' && $this->wg_server_id !== 'auto') {
                    $overrides['wg_server_id'] = $this->wg_server_id;
                }

                $preparedData = $provisioningService->prepareAccountData($group, $targetUser, $this->newCustomerPhone ?? null, $overrides);

                $result = $provisioningService->createFullAccount(
                    $preparedData['userData'], $preparedData['configData'], $existingUserId, true, false
                );

                if (is_array($result) && isset($result['status']) && ! $result['status']) {
                    throw new \RuntimeException($result['message'] ?? 'ساخت اکانت ناموفق بود.');
                }

                $account = $result instanceof Accounts ? $result : ($result['account'] ?? null);
                if ($account) {
                    $createdList[] = $this->buildResultAccount($account, $group, $this->password, true);
                }
            } else {
                $defaultWgServerId = $this->service_group === 'wireguard' && $this->wg_server_id !== 'auto'
                    ? $this->wg_server_id
                    : null;

                for ($i = 0; $i < (int) $this->bulkCount; $i++) {
                    do {
                        $randUser = strtolower($this->prefix . Str::random(5) . random_int(10, 99));
                    } while (Accounts::where('username', $randUser)->exists());

                    $randPass = (string) random_int(100000, 999999);

                    $overrides = [
                        'username' => $randUser,
                        'password' => $randPass,
                        'service_group' => $this->service_group,
                        'wg_server_id' => $defaultWgServerId,
                    ];

                    $preparedData = $provisioningService->prepareAccountData($group, $targetUser, null, $overrides);

                    $result = $provisioningService->createFullAccount(
                        $preparedData['userData'], $preparedData['configData'], $existingUserId, true, false
                    );

                    if (is_array($result) && isset($result['status']) && ! $result['status']) {
                        throw new \RuntimeException('خطا در ساخت اکانت گروهی: ' . ($result['message'] ?? ''));
                    }

                    $account = $result instanceof Accounts ? $result : ($result['account'] ?? null);
                    if ($account) {
                        $createdList[] = $this->buildResultAccount($account, $group, $randPass, false);
                    }
                }
            }

            DB::commit();

            $this->showCreatedResult($createdList);
            $this->resetFormAfterSuccess();
        } catch (\Throwable $exception) {
            DB::rollBack();
            report($exception);
            $this->failWithException($exception);
        } finally {
            $this->isSubmitting = false;
        }
    }

    protected function fieldValidationRules(): array
    {
        return [
            'username' => 'required|string|max:20|alpha_dash|unique:accounts,username',
            'password' => 'required|string|min:4',
            'newCustomerName' => 'required|string|max:255',
            'newCustomerPhone' => 'nullable|string|max:20',
            'newCustomerEmail' => 'nullable|email|max:255',
            'group_id' => 'required|exists:groups,id',
            'bulkCount' => 'required|integer|min:2|max:100',
            'prefix' => 'nullable|string|max:10',
        ];
    }

    protected function resetFormAfterSuccess(): void
    {
        $this->reset(['username', 'password', 'group_id', 'newCustomerName', 'newCustomerPhone', 'newCustomerEmail', 'searchPlan', 'customerSearch']);
        $this->customer_id = 'new';
        $this->prefix = '';
        $this->planTab = 'volume';
        $this->resetValidation();
        $this->editingStep = false;
        $this->activeStep = $this->firstIncompleteStep();
    }

    public function render()
    {
        $agent = auth()->user();
        $balance = (int) $agent->balance;

        $hiddenGroups = DB::table('agent_hidden_groups')->where('agent_id', $agent->id)->pluck('group_id')->toArray();

        $allGroups = collect();
        $planTabCounts = ['volume' => 0, 'unlimited' => 0];

        if (filled($this->service_group)) {
            $groupsQuery = Group::where('is_enabled', 1)
                ->whereNotIn('id', $hiddenGroups)
                ->orderBy('sort_order', 'asc');
            $this->scopePlansForProtocol($groupsQuery, $this->service_group);
            $allGroups = $groupsQuery->get();
            $planTabCounts['volume'] = $allGroups->filter(fn (Group $group) => (int) $group->group_volume > 0)->count();
            $planTabCounts['unlimited'] = $allGroups->count() - $planTabCounts['volume'];
        }

        $visibleGroups = $allGroups->filter(function (Group $group) {
            $isVolume = (int) $group->group_volume > 0;

            return $this->planTab === 'volume' ? $isVolume : ! $isVolume;
        });

        if (filled($this->searchPlan)) {
            $term = mb_strtolower(trim($this->searchPlan));
            $visibleGroups = $visibleGroups
                ->filter(fn (Group $group) => str_contains(mb_strtolower((string) $group->name), $term))
                ->values();
        }

        $customerQuery = User::query()
            ->where('creator', $agent->id)
            ->where('role', 'customer')
            ->where(function ($query) {
                $query->whereNull('email')->orWhere('email', 'not like', 'archive_%@local.system');
            });

        if (filled($this->customerSearch)) {
            $term = trim($this->customerSearch);
            $customerQuery->where(function ($query) use ($term) {
                $query->where('name', 'like', '%' . $term . '%')
                    ->orWhere('phone', 'like', '%' . $term . '%')
                    ->orWhere('email', 'like', '%' . $term . '%');
            });
            $customers = $customerQuery->orderByDesc('id')->limit(20)->get();
        } else {
            $customers = $customerQuery->orderByDesc('id')->limit(5)->get();
        }

        $wgServersCollection = $this->service_group === 'wireguard'
            ? Nas::where('is_enabled', 1)->supportsProtocol('wireguard')->get()
            : collect();
        $servers = $this->serverCards($wgServersCollection);
        $selectedServer = collect($servers)->firstWhere('id', (int) $this->wg_server_id);

        $selectedGroup = $allGroups->firstWhere('id', (int) $this->group_id)
            ?: ($this->group_id ? Group::find($this->group_id) : null);

        $steps = $this->stepStates($this->service_group === 'wireguard' ? $wgServersCollection->isNotEmpty() : true);

        if ($this->activeStep > $this->firstIncompleteStep($steps)) {
            $this->activeStep = $this->firstIncompleteStep($steps);
        }

        $progress = $this->progressData($steps);
        $customerLabel = $this->selectedCustomerLabel($customers);
        $customerOptions = $this->customerOptions($customers);

        $radiusHosts = in_array($this->service_group, ['l2tp_cisco', 'openvpn'], true)
            ? $this->radiusHosts(['l2tp', 'openvpn'])
            : [];

        $summary = $this->buildSummary($selectedGroup, $selectedServer, $customerLabel, $progress, $agent, $balance);

        return view('livewire.agent.account-create', [
            'role' => 'agent',
            'protocolOptions' => $this->protocolDefinitions(),
            'planCards' => $this->planCards($visibleGroups, $agent),
            'planTab' => $this->planTab,
            'planTabCounts' => $planTabCounts,
            'servers' => $servers,
            'customerOptions' => $customerOptions,
            'customerLabel' => $customerLabel,
            'customerSearch' => $this->customerSearch,
            'customerLimit' => filled($this->customerSearch) ? 20 : 5,
            'radiusHosts' => $radiusHosts,
            'steps' => $steps,
            'progress' => $progress,
            'summary' => $summary,
            'activeStep' => $this->activeStep,
            'balance' => $balance,
            'showWallet' => true,
            'submitLabel' => 'ساخت اکانت و کسر هزینه',
            'backRoute' => 'reseller.accounts.index',
            'backLabel' => 'لیست اکانت‌ها',
            'listRoute' => 'reseller.accounts.index',
            'detailRoute' => 'reseller.accounts.show',
            'subtitle' => 'در یک صفحه، سرویس را انتخاب و اکانت را برای مشتری‌تان بسازید.',
        ]);
    }

    protected function buildSummary(?Group $group, ?array $server, string $customerLabel, array $progress, User $agent, int $balance): array
    {
        $meta = $this->protocolMeta($this->service_group);
        $protocol = filled($this->service_group) ? $meta : null;
        $count = $this->creationType === 'bulk' ? max(1, (int) $this->bulkCount) : 1;
        $costPerAccount = $group ? (float) $group->getFinalPriceFor($agent) : 0.0;
        $total = $costPerAccount * $count;

        if ($this->creationType === 'bulk') {
            $target = 'آرشیو اکانت‌های من';
        } elseif ((string) $this->customer_id === 'new') {
            $target = filled($this->newCustomerName) ? 'مشتری جدید: ' . $this->newCustomerName : 'مشتری جدید';
        } else {
            $target = $customerLabel;
        }

        $rows = [];
        if ($group) {
            $base = (float) ($group->price_reseler ?? 0);
            $discount = (float) ($agent->discount_percent ?? 0);
            $rows[] = ['label' => 'قیمت پایه تعرفه', 'value' => number_format($base) . ' تومان'];
            if ($discount > 0) {
                $rows[] = ['label' => 'تخفیف شما', 'value' => '٪' . $discount];
            }
            $rows[] = ['label' => 'هزینه هر اکانت', 'value' => number_format($costPerAccount) . ' تومان'];
            if ($count > 1) {
                $rows[] = ['label' => 'تعداد اکانت', 'value' => number_format($count) . ' عدد'];
            }
        }

        return [
            'protocol' => $protocol,
            'username' => (string) $this->username,
            'server' => ! $protocol
                ? null
                : ($meta['needs_server']
                    ? ($this->wg_server_id === 'auto' ? 'انتخاب هوشمند (کم‌بارترین)' : ($server['name'] ?? 'انتخاب نشده'))
                    : 'شبکه رادیوس (خودکار)'),
            'plan' => $group?->name,
            'target' => $target,
            'mode' => $this->creationType,
            'count' => $count,
            'rows' => $rows,
            'total' => $total,
            'total_label' => 'کسر از کیف پول شما',
            'has_quote' => (bool) $group,
            'balance' => $balance,
            'balance_after' => $balance - (int) round($total),
            'sufficient' => $balance >= $total,
            'missing' => $this->missingRequirements(),
            'ready' => (bool) ($progress['ready'] ?? false),
        ];
    }
}
