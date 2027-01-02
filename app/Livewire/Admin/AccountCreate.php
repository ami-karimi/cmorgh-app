<?php

namespace App\Livewire\Admin;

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

#[Title('صدور اکانت جدید | همراه سیمرغ')]
#[Layout('layouts.admin')]
class AccountCreate extends Component
{
    use ManagesAccountCreation;

    protected string $panel = 'admin';

    public $creationType = 'single';

    public $customer_id = 'new';

    public $newCustomerName;

    public $newCustomerPhone;

    public $newCustomerEmail;

    public $bulkCount = 10;

    public $prefix = '';

    public $payFromAgentWallet = true;

    public $payFromUserWallet = false;

    public $username;

    public $password;

    public $group_id;

    public $creator;

    public $service_group = '';

    public $wg_server_id = 'auto';

    public $protocol_v2ray = 'vmess';

    public $basePrice = 0;

    public $totalAgentPrice = 0;

    public $totalUserPrice = 0;

    public $agentDiscount = 0;

    public function mount(): void
    {
        $this->creator = auth()->id();
        $this->calculatePrices();
        $this->activeStep = $this->firstIncompleteStep();
    }

    public function updated($propertyName): void
    {
        $this->resetValidation($propertyName);

        if (in_array($propertyName, ['group_id', 'creator', 'customer_id', 'creationType', 'bulkCount', 'service_group'], true)) {
            $this->calculatePrices();
        }

        if ($propertyName === 'customer_id' && in_array((string) $this->customer_id, ['new', 'me'], true)) {
            $this->payFromUserWallet = false;
        }

        if ($propertyName === 'creationType' && $this->creationType === 'bulk') {
            $this->payFromUserWallet = false;
        }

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

    public function calculatePrices(): void
    {
        if (! $this->group_id) {
            $this->basePrice = 0;
            $this->totalAgentPrice = 0;
            $this->totalUserPrice = 0;
            $this->agentDiscount = 0;

            return;
        }

        $group = Group::find($this->group_id);
        $agent = User::find($this->creator);

        if (! $group || ! $agent) {
            return;
        }

        $count = $this->creationType === 'bulk' ? max(1, (int) $this->bulkCount) : 1;

        $this->basePrice = (float) $group->price;
        $this->agentDiscount = (float) ($agent->discount_percent ?? 0);
        $this->totalUserPrice = (float) $group->getSellingPriceFor($agent) * $count;
        $this->totalAgentPrice = (float) $group->getFinalPriceFor($agent) * $count;
    }

    public function autoGenerateUsername(): void
    {
        $this->generateRandomCredentials();
    }

    public function submitAccount(): void
    {
        $this->save();
    }

    public function save(): void
    {
        if ($this->isSubmitting) {
            return;
        }

        $this->isErrorModalOpen = false;
        $this->errorMessage = '';
        $this->errorDetails = null;

        $rules = [
            'group_id' => 'required|exists:groups,id',
            'service_group' => 'required|in:wireguard,l2tp_cisco,openvpn,v2ray',
            'creator' => 'required|exists:users,id',
        ];

        $messages = [
            'group_id.required' => 'انتخاب تعرفه الزامی است.',
            'group_id.exists' => 'تعرفه انتخاب‌شده معتبر نیست.',
            'service_group.required' => 'انتخاب نوع سرویس الزامی است.',
            'service_group.in' => 'نوع سرویس انتخاب‌شده معتبر نیست.',
            'creator.required' => 'انتخاب نماینده مالک الزامی است.',
            'username.required' => 'وارد کردن نام کاربری الزامی است.',
            'username.unique' => 'این نام کاربری قبلاً ثبت شده است.',
            'username.alpha_dash' => 'نام کاربری فقط می‌تواند شامل حروف انگلیسی، عدد، خط تیره و زیرخط باشد.',
            'username.max' => 'نام کاربری حداکثر ۲۰ کاراکتر است.',
            'password.required' => 'وارد کردن کلمه عبور الزامی است.',
            'password.min' => 'کلمه عبور حداقل ۴ کاراکتر باشد.',
            'newCustomerName.required' => 'نام مشتری جدید الزامی است.',
            'newCustomerEmail.email' => 'فرمت ایمیل صحیح نیست.',
            'bulkCount.required' => 'تعداد اکانت‌های گروهی را وارد کنید.',
            'bulkCount.min' => 'حداقل تعداد صدور گروهی ۲ است.',
            'bulkCount.max' => 'حداکثر تعداد صدور گروهی ۱۰۰ است.',
        ];

        if ($this->creationType === 'single') {
            $rules['username'] = 'required|string|max:20|alpha_dash|unique:accounts,username';
            $rules['password'] = 'required|string|min:4';
            $rules['customer_id'] = 'required';

            if ((string) $this->customer_id === 'new') {
                $rules['newCustomerName'] = 'required|string|max:255';
                $rules['newCustomerPhone'] = 'nullable|string|max:20';
                $rules['newCustomerEmail'] = 'nullable|email|max:255';
            }
        } else {
            $rules['bulkCount'] = 'required|numeric|min:2|max:100';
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

        $agent = User::find($this->creator);
        $group = Group::find($this->group_id);

        if (! $agent || ! $group) {
            $this->addError('group_id', 'تعرفه یا نماینده انتخاب‌شده معتبر نیست.');

            return;
        }

        $this->isSubmitting = true;

        $targetUser = null;
        $existingUserId = null;

        if ($this->creationType === 'single') {
            if ((string) $this->customer_id === 'me') {
                $targetUser = User::firstOrCreate(
                    ['creator' => $agent->id, 'role' => 'customer', 'email' => 'archive_' . $agent->id . '@local.system'],
                    ['name' => '🗂️ آرشیو اکانت‌های من', 'password' => Hash::make(Str::random(16)), 'is_active' => 1]
                );
                $existingUserId = $targetUser->id;
            } elseif (is_numeric($this->customer_id)) {
                $targetUser = User::find($this->customer_id);
                $existingUserId = $targetUser?->id;
            } elseif ((string) $this->customer_id === 'new') {
                $targetUser = new User([
                    'name' => $this->newCustomerName,
                    'email' => $this->newCustomerEmail,
                    'phone' => $this->newCustomerPhone,
                    'role' => 'customer',
                    'creator' => $agent->id,
                ]);
            }
        } else {
            $targetUser = User::firstOrCreate(
                ['creator' => $agent->id, 'role' => 'customer', 'email' => 'archive_' . $agent->id . '@local.system'],
                ['name' => '🗂️ آرشیو اکانت‌های من', 'password' => Hash::make(Str::random(16)), 'is_active' => 1]
            );
            $existingUserId = $targetUser->id;
        }

        if (! $targetUser) {
            $this->isSubmitting = false;
            $this->addError('customer_id', 'مشتری انتخاب‌شده معتبر نیست.');

            return;
        }

        DB::beginTransaction();
        try {
            app(\App\Services\AccountInventory::class)->assertAvailable($this->creationType === 'bulk' ? (int) $this->bulkCount : 1, true);
            $created = [];

            if ($this->creationType === 'single') {
                $overrides = [
                    'username' => strtolower((string) $this->username),
                    'password' => $this->password,
                    'service_group' => $this->service_group,
                ];

                if ($this->service_group === 'wireguard' && $this->wg_server_id !== 'auto') {
                    $overrides['wg_server_id'] = $this->wg_server_id;
                } elseif ($this->service_group === 'v2ray') {
                    $overrides['protocol_v2ray'] = $this->protocol_v2ray;
                }

                $preparedData = app(AccountProvisioningService::class)->prepareAccountData($group, $targetUser, $this->newCustomerPhone ?? null, $overrides);

                $result = app(AccountProvisioningService::class)->createFullAccount(
                    $preparedData['userData'],
                    $preparedData['configData'],
                    $existingUserId,
                    $this->payFromAgentWallet,
                    $this->payFromUserWallet
                );

                if (is_array($result) && isset($result['status']) && ! $result['status']) {
                    throw new \RuntimeException($result['message'] ?? 'ساخت اکانت ناموفق بود.');
                }

                if (! $existingUserId && is_array($result) && isset($result['user_id'])) {
                    $existingUserId = $result['user_id'];
                    $targetUser = User::find($existingUserId);
                }

                $account = $result instanceof Accounts ? $result : ($result['account'] ?? null);
                if ($account) {
                    $created[] = $this->buildResultAccount($account, $group, $this->password, true);
                }
            } else {
                $defaultWgServerId = null;
                if ($this->service_group === 'wireguard') {
                    $defaultWgServerId = $this->wg_server_id !== 'auto'
                        ? $this->wg_server_id
                        : Nas::where('is_enabled', 1)->supportsProtocol('wireguard')->value('id');
                }

                for ($i = 0; $i < (int) $this->bulkCount; $i++) {
                    do {
                        $randUser = strtolower($this->prefix . Str::random(5) . random_int(10, 99));
                    } while (Accounts::where('username', $randUser)->exists());

                    $randPass = (string) random_int(100000, 999999);

                    $overrides = [
                        'username' => $randUser,
                        'password' => $randPass,
                        'service_group' => $this->service_group,
                    ];

                    if ($this->service_group === 'wireguard' && $defaultWgServerId) {
                        $overrides['wg_server_id'] = $defaultWgServerId;
                    } elseif ($this->service_group === 'v2ray') {
                        $overrides['protocol_v2ray'] = $this->protocol_v2ray;
                    }

                    $preparedData = app(AccountProvisioningService::class)->prepareAccountData($group, $targetUser, null, $overrides);

                    $result = app(AccountProvisioningService::class)->createFullAccount(
                        $preparedData['userData'],
                        $preparedData['configData'],
                        $existingUserId,
                        $this->payFromAgentWallet,
                        $this->payFromUserWallet
                    );

                    if (is_array($result) && isset($result['status']) && ! $result['status']) {
                        throw new \RuntimeException('خطا در ساخت اکانت گروهی: ' . ($result['message'] ?? ''));
                    }

                    $account = $result instanceof Accounts ? $result : ($result['account'] ?? null);
                    if ($account) {
                        $created[] = $this->buildResultAccount($account, $group, $randPass, false);
                    }
                }
            }

            DB::commit();

            $this->showCreatedResult($created);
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
            'creator' => 'required|exists:users,id',
        ];
    }

    protected function resetFormAfterSuccess(): void
    {
        $this->reset(['username', 'password', 'group_id', 'newCustomerName', 'newCustomerPhone', 'newCustomerEmail', 'searchPlan', 'customerSearch']);
        $this->customer_id = 'new';
        $this->prefix = '';
        $this->planTab = 'volume';
        $this->payFromUserWallet = false;
        $this->resetValidation();
        $this->calculatePrices();
        $this->editingStep = false;
        $this->activeStep = $this->firstIncompleteStep();
    }

    public function render()
    {
        $this->calculatePrices();

        $allGroups = collect();
        $planTabCounts = ['volume' => 0, 'unlimited' => 0];

        if (filled($this->service_group)) {
            $groupsQuery = Group::where('is_enabled', 1)->orderBy('sort_order', 'asc');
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

        $creators = User::where('is_active', 1)
            ->whereIn('role', ['admin', 'manager', 'agent', 'sub_agent'])
            ->orderBy('name')
            ->get();

        $customerQuery = User::query()
            ->where('is_active', 1)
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
            $customers = $customerQuery->with('parentAgent')->orderByDesc('id')->limit(20)->get();
        } else {
            $customers = $customerQuery->with('parentAgent')->orderByDesc('id')->limit(5)->get();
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

        $summary = $this->buildSummary($selectedGroup, $selectedServer, $customerLabel, $progress);

        return view('livewire.admin.account-create', [
            'role' => 'admin',
            'protocolOptions' => $this->protocolDefinitions(),
            'planCards' => $this->planCards($visibleGroups, User::find($this->creator) ?: auth()->user()),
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
            'creators' => $creators,
            'showWallet' => false,
            'submitLabel' => 'ایجاد و ثبت اکانت',
            'backRoute' => 'admin.accounts.list',
            'backLabel' => 'لیست اکانت‌ها',
            'listRoute' => 'admin.accounts.list',
            'detailRoute' => 'admin.accounts.show',
            'subtitle' => 'سرویس را انتخاب کنید؛ همه‌چیز در همین صفحه و مرحله‌به‌مرحله تکمیل می‌شود.',
        ]);
    }

    protected function buildSummary(?Group $group, ?array $server, string $customerLabel, array $progress): array
    {
        $meta = $this->protocolMeta($this->service_group);
        $protocol = filled($this->service_group) ? $meta : null;
        $count = $this->creationType === 'bulk' ? max(1, (int) $this->bulkCount) : 1;

        if ($this->creationType === 'bulk') {
            $target = 'آرشیو نماینده مالک';
        } elseif ((string) $this->customer_id === 'new') {
            $target = filled($this->newCustomerName) ? 'مشتری جدید: ' . $this->newCustomerName : 'مشتری جدید';
        } else {
            $target = $customerLabel;
        }

        $rows = [];
        if ($group) {
            $rows[] = ['label' => 'قیمت پایه فروش', 'value' => number_format((float) $this->basePrice) . ' تومان'];
            if ((float) $this->agentDiscount > 0) {
                $rows[] = ['label' => 'تخفیف نماینده', 'value' => '٪' . $this->agentDiscount];
            }
            $rows[] = ['label' => 'فروش به مشتری (هر اکانت)', 'value' => number_format($this->totalUserPrice / $count) . ' تومان'];
            $rows[] = ['label' => 'خرید نماینده (هر اکانت)', 'value' => number_format($this->totalAgentPrice / $count) . ' تومان'];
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
            'total' => (float) $this->totalAgentPrice,
            'total_label' => 'هزینه برای نماینده',
            'has_quote' => (bool) $group,
            'balance' => null,
            'balance_after' => null,
            'sufficient' => null,
            'missing' => $this->missingRequirements(),
            'ready' => (bool) ($progress['ready'] ?? false),
        ];
    }
}
