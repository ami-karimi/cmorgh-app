<?php

namespace App\Livewire\Concerns;

use App\Models\Accounts;
use App\Models\Group;
use App\Models\Nas;
use App\Models\User;
use App\Models\WireGuardUsers;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Shared behaviour for the admin (Mir) and reseller account creation screens.
 *
 * The two Livewire components keep their own form state and provisioning code,
 * while protocol metadata, step status, plan/server presentation, validation
 * helpers and the post-creation result payload live here so both panels stay
 * identical in behaviour.
 */
trait ManagesAccountCreation
{
    public string $searchPlan = '';

    public ?string $pendingProtocol = null;

    public bool $isSuccessModalOpen = false;

    public array $createdAccountsList = [];

    public bool $isErrorModalOpen = false;

    public string $errorMessage = '';

    public ?string $errorDetails = null;

    public bool $isSubmitting = false;

    public string $customerSearch = '';

    public string $planTab = 'volume';

    public int $activeStep = 1;

    public bool $editingStep = false;

    /** Which panel is rendering this trait: admin or agent. Declared by each component. */

    /**
     * Selectable service cards. L2TP and OpenVPN are one RADIUS service in this
     * system, so they share one card and one create flow. V2Ray is appended for
     * Mir only when its backend flag and a real plan both exist.
     */
    public function protocolDefinitions(): array
    {
        $opEnabled = (bool) setting('CREATE_OP_ACCOUNT', 1);
        $wgEnabled = (bool) setting('CREATE_WG_ACCOUNT', 1);

        $protocols = [
            'wireguard' => [
                'key' => 'wireguard',
                'name' => 'WireGuard',
                'icon' => 'shield',
                'description' => 'سبک و سریع، با کانفیگ اختصاصی برای موبایل و دسکتاپ.',
                'tag' => 'کانفیگ اختصاصی',
                'needs_server' => true,
                'enabled' => $wgEnabled,
            ],
            'l2tp_cisco' => [
                'key' => 'l2tp_cisco',
                'name' => 'L2TP / OpenVPN',
                'icon' => 'globe',
                'description' => 'یک سرویس مشترک روی شبکه رادیوس؛ با نام کاربری و رمز روی L2TP یا OpenVPN وصل شوید.',
                'tag' => 'نام کاربری و رمز',
                'needs_server' => false,
                'enabled' => $opEnabled,
            ],
        ];

        if ((bool) setting('CREATE_V2_ACCOUNT', 1) && $this->v2rayPlansExist()) {
            $protocols['v2ray'] = [
                'key' => 'v2ray',
                'name' => 'V2Ray',
                'icon' => 'zap',
                'description' => 'سرویس مبتنی بر Xray؛ فقط برای مدیران با دسترسی فعال نمایش داده می‌شود.',
                'tag' => 'سرویس پیشرفته',
                'needs_server' => false,
                'enabled' => true,
            ];
        }

        return $protocols;
    }

    protected function v2rayPlansExist(): bool
    {
        if (! Schema::hasTable('groups')) {
            return false;
        }

        // The explicit service group is authoritative; name matching stays as a
        // legacy fallback for rows created before the column existed.
        return Group::where('is_enabled', 1)
            ->where(function ($query) {
                $query->where('service_group', 'v2ray')
                    ->orWhere(function ($legacy) {
                        $legacy->where(function ($q) {
                            $q->whereNull('service_group')->orWhere('service_group', '');
                        })->where(function ($q) {
                            $q->where('name', 'like', '%v2ray%')
                                ->orWhere('name', 'like', '%V2ray%')
                                ->orWhere('name', 'like', '%xray%');
                        });
                    });
            })
            ->exists();
    }

    public function protocolMeta(?string $protocol): array
    {
        $protocol = $protocol ?: (string) ($this->service_group ?? '');
        $definitions = $this->protocolDefinitions();

        if (isset($definitions[$protocol])) {
            return $definitions[$protocol];
        }

        if ($protocol === 'openvpn' || $protocol === 'l2tp') {
            return [
                'key' => $protocol,
                'name' => 'L2TP / OpenVPN',
                'icon' => 'lock',
                'description' => 'سرویس رادیوس مشترک L2TP/OpenVPN',
                'tag' => 'رادیوس',
                'needs_server' => false,
                'enabled' => true,
            ];
        }

        if ($protocol === 'v2ray') {
            return [
                'key' => 'v2ray',
                'name' => 'V2Ray',
                'icon' => 'zap',
                'description' => 'سرویس مبتنی بر Xray',
                'tag' => 'پیشرفته',
                'needs_server' => false,
                'enabled' => true,
            ];
        }

        return [
            'key' => $protocol,
            'name' => $protocol ?: 'انتخاب نشده',
            'icon' => 'server',
            'description' => '',
            'tag' => '',
            'needs_server' => false,
            'enabled' => true,
        ];
    }

    /** Plans follow the explicit group protocol, with a legacy name fallback. */
    public function scopePlansForProtocol($query, ?string $protocol)
    {
        return $query->forServiceGroup($protocol ?: 'l2tp_cisco');
    }

    /** Presentation facts for one plan, all sourced from the groups table. */
    public function planFacts(Group $group): array
    {
        $volume = (int) ($group->group_volume ?? 0);
        $connections = (int) ($group->multi_login ?? 1);
        $speed = $group->mikrotik_speed;
        $speedLabel = null;

        if (is_string($speed) && preg_match('/([0-9]+)\s*M/i', $speed, $matches)) {
            $speedLabel = $matches[1] . ' مگابیت';
        } elseif (is_string($speed) && $speed !== '') {
            $speedLabel = $speed;
        }

        return [
            'volume' => $volume > 0 ? number_format($volume) . ' گیگابایت' : 'حجم نامحدود',
            'duration' => $this->expiryLabel($group),
            'speed' => $speedLabel,
            'connections' => $connections === 1 ? '۱ اتصال همزمان' : number_format($connections) . ' اتصال همزمان',
            'start_mode' => ((int) ($group->first_login ?? 0) === 1) ? 'شروع از اولین اتصال' : 'شروع از زمان صدور',
        ];
    }

    protected function expiryLabel(Group $group): string
    {
        $type = (string) ($group->expire_type ?? 'days');
        $value = (int) ($group->expire_value ?? 0);

        if ($type === 'no_expire') {
            return 'بدون تاریخ انقضا';
        }

        if ($value <= 0) {
            return 'مدت طبق تعرفه';
        }

        $unit = match ($type) {
            'minutes' => 'دقیقه',
            'hours' => 'ساعت',
            'days' => 'روز',
            'month', 'months' => 'ماه',
            'year' => 'سال',
            default => 'روز',
        };

        return number_format($value) . ' ' . $unit;
    }

    /**
     * @param  Collection<int, Group>  $groups
     * @param  Accounts|User|null  $buyer
     */
    public function planCards(Collection $groups, $buyer = null): array
    {
        return $groups->map(function (Group $group) use ($buyer) {
            $base = (float) ($group->price_reseler ?? 0);
            $final = $buyer ? (float) $group->getFinalPriceFor($buyer) : $base;
            $facts = $this->planFacts($group);

            return [
                'id' => (int) $group->id,
                'name' => (string) $group->name,
                'facts' => $facts,
                'price' => $final,
                'base_price' => $base,
                'has_discount' => $final < $base,
            ];
        })->values()->all();
    }

    /**
     * @param  Collection<int, Nas>  $servers
     */
    public function serverCards(Collection $servers): array
    {
        $counts = collect();

        if ($servers->isNotEmpty() && Schema::hasTable('wireguard_users')) {
            $counts = WireGuardUsers::query()
                ->where('is_enabled', 1)
                ->selectRaw('server_id, count(*) as total')
                ->groupBy('server_id')
                ->pluck('total', 'server_id');
        }

        return $servers->map(function (Nas $server) use ($counts) {
            $active = (int) ($counts[$server->id] ?? 0);
            $capacity = (int) ($server->capacity ?? 0);
            $capacity = $capacity > 0 ? $capacity : 250;
            $usage = $capacity > 0 ? (int) min(100, round(($active / $capacity) * 100)) : 0;

            return [
                'id' => (int) $server->id,
                'name' => (string) ($server->name ?? ('سرور #' . $server->id)),
                'host' => (string) ($server->ipaddress ?? ''),
                'location' => (string) ($server->server_location ?? ''),
                'active' => $active,
                'capacity' => $capacity,
                'remaining' => max(0, $capacity - $active),
                'usage' => $usage,
                'bar_color' => $usage > 85 ? '#f43f5e' : ($usage > 60 ? '#f59e0b' : '#10b981'),
                'protocols' => $this->serverProtocolLabels($server),
            ];
        })->values()->all();
    }

    protected function serverProtocolLabels(Nas $server): string
    {
        $labels = array_map(function ($type) {
            return match ($type) {
                'wireguard' => 'WireGuard',
                'l2tp' => 'L2TP',
                'openvpn' => 'OpenVPN',
                'v2ray' => 'V2Ray',
                default => (string) $type,
            };
        }, $server->server_type ?? []);

        return implode(' · ', array_filter($labels));
    }

    /**
     * Archive stays first, then the new-customer shortcut, then the limited
     * (or searched) customer rows supplied by the component.
     *
     * @param  Collection<int, User>  $customers
     */
    public function customerOptions(Collection $customers): array
    {
        $options = [
            ['value' => 'me', 'label' => 'آرشیو اکانت‌های من', 'hint' => 'اکانت بدون مشتری، در آرشیو شما ذخیره می‌شود', 'badge' => null],
            ['value' => 'new', 'label' => 'ثبت مشتری جدید', 'hint' => 'مشخصات مشتری را در همین صفحه وارد کنید', 'badge' => null],
        ];

        foreach ($customers as $customer) {
            $options[] = [
                'value' => (string) $customer->id,
                'label' => (string) ($customer->name ?: ('مشتری #' . $customer->id)),
                'hint' => (string) ($customer->phone ?: ($customer->email ?: 'بدون شماره تماس')),
                'badge' => $this->panel === 'admin' ? ($customer->parentAgent->name ?? null) : null,
            ];
        }

        return array_map(function (array $option) {
            $option['selected'] = (string) $this->customer_id === (string) $option['value'];

            return $option;
        }, $options);
    }

    /**
     * @param  Collection<int, User>  $customers
     */
    public function selectedCustomerLabel(Collection $customers): string
    {
        if ((string) $this->customer_id === 'new') {
            return 'ثبت مشتری جدید';
        }

        if ((string) $this->customer_id === 'me') {
            return 'آرشیو اکانت‌های من';
        }

        $customer = $customers->firstWhere('id', (int) $this->customer_id);

        if (! $customer && is_numeric($this->customer_id) && Schema::hasTable('users')) {
            $query = User::where('role', 'customer');
            if ($this->panel === 'agent') {
                $query->where('creator', auth()->id());
            }
            $customer = $query->find((int) $this->customer_id);
        }

        return $customer ? (string) $customer->name : 'مشتری #' . $this->customer_id;
    }

    public function selectCustomer($value): void
    {
        $value = (string) $value;

        if (! in_array($value, ['new', 'me'], true)) {
            if (! is_numeric($value)) {
                return;
            }

            $query = User::where('role', 'customer')->where('id', (int) $value);
            if ($this->panel === 'agent') {
                $query->where('creator', auth()->id());
            }

            if (! $query->exists()) {
                $this->addError('customer_id', 'مشتری انتخاب‌شده معتبر نیست.');

                return;
            }
        }

        $this->customer_id = $value;
        $this->customerSearch = '';
        $this->resetValidation('customer_id');

        if ($value !== 'new') {
            $this->advanceFromStep(3);
        }
    }

    /** Status of the four sections: pending, in_progress, completed, error. */
    public function stepStates(?bool $hasWgServers = null): array
    {
        $errors = $this->getErrorBag();
        $isBulk = $this->creationType === 'bulk';
        $protocol = $this->service_group;
        $meta = $this->protocolMeta($protocol);

        if ($hasWgServers === null) {
            $hasWgServers = $protocol === 'wireguard' ? $this->wgServersAvailable() : true;
        }

        $step1 = filled($protocol) ? 'completed' : 'pending';
        if ($errors->hasAny(['service_group'])) {
            $step1 = 'error';
        }

        $credentialReady = $isBulk || (filled($this->username) && filled($this->password));
        $serverReady = ! $meta['needs_server'] || ($hasWgServers && filled($this->wg_server_id));
        $step2Touched = filled($this->username) || filled($this->password)
            || ($meta['needs_server'] && $this->wg_server_id !== 'auto');
        $step2 = ($credentialReady && $serverReady) ? 'completed' : ($step2Touched ? 'in_progress' : 'pending');
        if ($errors->hasAny(['username', 'password', 'wg_server_id'])) {
            $step2 = 'error';
        }

        $customerReady = $isBulk
            || (string) $this->customer_id !== 'new'
            || filled($this->newCustomerName);
        $bulkReady = ! $isBulk || ((int) $this->bulkCount >= 2);
        $step3 = (filled($this->group_id) && $customerReady && $bulkReady) ? 'completed'
            : ((filled($this->group_id) || filled($this->newCustomerName) || (string) $this->customer_id !== 'new') ? 'in_progress' : 'pending');
        if ($errors->hasAny(['group_id', 'customer_id', 'newCustomerName', 'newCustomerPhone', 'newCustomerEmail', 'bulkCount', 'prefix', 'creator'])) {
            $step3 = 'error';
        }

        $ready = $step1 === 'completed' && $step2 === 'completed' && $step3 === 'completed';
        $step4 = $ready ? ($errors->any() ? 'error' : 'completed') : 'pending';

        return [1 => $step1, 2 => $step2, 3 => $step3, 4 => $step4];
    }

    public function wgServersAvailable(): bool
    {
        if (! Schema::hasTable('nas')) {
            return false;
        }

        return Nas::where('is_enabled', 1)->supportsProtocol('wireguard')->exists();
    }

    public function progressData(?array $states = null): array
    {
        $states = $states ?? $this->stepStates();
        $completed = count(array_filter($states, fn ($state) => $state === 'completed'));
        $total = 4;
        $current = $total;

        foreach ([1, 2, 3] as $step) {
            if (($states[$step] ?? 'pending') !== 'completed') {
                $current = $step;
                break;
            }
        }

        return [
            'states' => $states,
            'completed' => $completed,
            'total' => $total,
            'percent' => (int) round(($completed / $total) * 100),
            'current' => $current,
            'ready' => $completed === $total,
        ];
    }

    public function setPlanTab(string $tab): void
    {
        if (! in_array($tab, ['volume', 'unlimited'], true)) {
            return;
        }

        $this->planTab = $tab;

        if (filled($this->group_id)) {
            $group = Group::find($this->group_id);
            $isVolume = $group && (int) $group->group_volume > 0;

            if (($tab === 'volume') !== $isVolume) {
                $this->group_id = '';
                $this->resetValidation('group_id');
            }
        }

        $this->retreatStepIfNeeded();
    }

    public function firstIncompleteStep(?array $states = null): int
    {
        $states = $states ?? $this->stepStates();

        foreach ([1, 2, 3] as $step) {
            if (($states[$step] ?? 'pending') !== 'completed') {
                return $step;
            }
        }

        return 4;
    }

    /** Move the open step back when later data made an earlier step incomplete. */
    public function retreatStepIfNeeded(): void
    {
        $first = $this->firstIncompleteStep();

        if ($this->activeStep > $first) {
            $this->activeStep = $first;
            $this->editingStep = false;
            $this->dispatch('scroll-to-step', step: $first);
        }
    }

    /** Advance automatically only when the open step is fully completed. */
    public function syncActiveStep(): void
    {
        $first = $this->firstIncompleteStep();

        if ($this->activeStep > $first) {
            $this->activeStep = $first;
            $this->editingStep = false;
            $this->dispatch('scroll-to-step', step: $first);

            return;
        }

        if ($this->editingStep || $this->activeStep >= 4) {
            return;
        }

        $states = $this->stepStates();

        for ($step = 1; $step < $this->activeStep; $step++) {
            if (($states[$step] ?? 'pending') !== 'completed') {
                return;
            }
        }

        if (($states[$this->activeStep] ?? 'pending') !== 'completed') {
            return;
        }

        $next = $this->firstIncompleteStep($states);

        if ($next > $this->activeStep) {
            $this->activeStep = $next;
            $this->editingStep = false;
            $this->dispatch('scroll-to-step', step: $next);
        }
    }

    public function advanceFromStep(int $step): void
    {
        if ($this->activeStep !== $step) {
            return;
        }

        $states = $this->stepStates();

        if (($states[$step] ?? 'pending') !== 'completed') {
            return;
        }

        $this->editingStep = false;
        $this->advanceCurrentStep();
    }

    public function advanceCurrentStep(): void
    {
        if ($this->activeStep >= 4) {
            return;
        }

        $states = $this->stepStates();

        if (($states[$this->activeStep] ?? 'pending') !== 'completed') {
            $this->dispatch('toast', type: 'warning', title: 'این مرحله کامل نیست', message: 'برای رفتن به مرحله بعد، فیلدهای همین مرحله را تکمیل کنید.');

            return;
        }

        $this->activeStep = min(4, $this->activeStep + 1);
        $this->editingStep = false;
        $this->dispatch('scroll-to-step', step: $this->activeStep);
    }

    public function openStep(int $step): void
    {
        if ($step < 1 || $step > 4) {
            return;
        }

        $states = $this->stepStates();
        $first = $this->firstIncompleteStep($states);
        $isCompleted = ($states[$step] ?? 'pending') === 'completed';

        if ($step > $first && ! $isCompleted) {
            $this->dispatch('toast', type: 'warning', title: 'هنوز نوبت این مرحله نیست', message: 'ابتدا مرحله ' . $first . ' را تکمیل کنید.');
            $this->dispatch('scroll-to-step', step: $first);

            return;
        }

        $this->activeStep = $step;
        $this->editingStep = $isCompleted && $step < 4;
        $this->dispatch('scroll-to-step', step: $step);
    }

    public function openFirstErrorStep(): void
    {
        $map = [
            1 => ['service_group'],
            2 => ['username', 'password', 'wg_server_id'],
            3 => ['group_id', 'customer_id', 'newCustomerName', 'newCustomerPhone', 'newCustomerEmail', 'bulkCount', 'prefix', 'creator'],
        ];

        foreach ($map as $step => $keys) {
            if ($this->getErrorBag()->hasAny($keys)) {
                $this->activeStep = $step;
                $this->editingStep = false;
                $this->dispatch('scroll-to-step', step: $step);

                return;
            }
        }
    }
    public function missingRequirements(): array
    {
        $missing = [];
        $meta = $this->protocolMeta($this->service_group);

        if (! filled($this->service_group)) {
            $missing[] = ['step' => 1, 'text' => 'نوع سرویس را انتخاب کنید'];
        }

        if ($this->creationType === 'single') {
            if (! filled($this->username)) {
                $missing[] = ['step' => 2, 'text' => 'نام کاربری اکانت را وارد کنید'];
            }
            if (! filled($this->password)) {
                $missing[] = ['step' => 2, 'text' => 'کلمه عبور اکانت را وارد کنید'];
            }
        }

        if ($meta['needs_server'] && ! $this->wgServersAvailable()) {
            $missing[] = ['step' => 2, 'text' => 'سرور وایرگارد فعالی موجود نیست'];
        }

        if (! filled($this->group_id)) {
            $missing[] = ['step' => 3, 'text' => 'یک تعرفه انتخاب کنید'];
        }

        if ($this->creationType === 'single' && (string) $this->customer_id === 'new' && ! filled($this->newCustomerName)) {
            $missing[] = ['step' => 3, 'text' => 'نام مشتری جدید را وارد کنید'];
        }

        if ($this->creationType === 'bulk' && (int) $this->bulkCount < 2) {
            $missing[] = ['step' => 3, 'text' => 'تعداد صدور گروهی حداقل ۲ است'];
        }

        if (property_exists($this, 'creator') && ! filled($this->creator)) {
            $missing[] = ['step' => 3, 'text' => 'نماینده مالک اکانت را انتخاب کنید'];
        }

        return $missing;
    }

    public function requestProtocolChange(string $protocol): void
    {
        if ($protocol === $this->service_group) {
            return;
        }

        $meta = $this->protocolMeta($protocol);

        if (! ($meta['enabled'] ?? false)) {
            $this->addError('service_group', 'این سرویس در حال حاضر توسط مدیریت غیرفعال شده است.');

            return;
        }

        if ($this->hasProtocolDependentData()) {
            $this->pendingProtocol = $protocol;
            $this->activeStep = 1;
            $this->editingStep = false;
            $this->dispatch('scroll-to-step', step: 1);

            return;
        }

        $this->setServiceGroup($protocol);
    }

    public function confirmProtocolChange(): void
    {
        if (! $this->pendingProtocol) {
            return;
        }

        $protocol = $this->pendingProtocol;
        $this->username = '';
        $this->password = '';
        $this->setServiceGroup($protocol);
        $this->dispatch('protocol-changed');
    }

    public function cancelProtocolChange(): void
    {
        $this->pendingProtocol = null;
    }

    public function hasProtocolDependentData(): bool
    {
        return filled($this->username)
            || filled($this->password)
            || filled($this->group_id)
            || (property_exists($this, 'wg_server_id') && $this->wg_server_id !== 'auto');
    }

    public function setServiceGroup(string $protocol): void
    {
        if (! array_key_exists($protocol, $this->protocolDefinitions())) {
            return;
        }

        $this->service_group = $protocol;
        $this->group_id = '';
        $this->planTab = 'volume';
        $this->pendingProtocol = null;

        if ($protocol !== 'wireguard') {
            $this->wg_server_id = 'auto';
        }

        $this->resetValidation(['service_group', 'group_id', 'username', 'password', 'wg_server_id']);
        $this->editingStep = false;
        $this->syncActiveStep();
    }

    public function setCreationType(string $type): void
    {
        if (! in_array($type, ['single', 'bulk'], true)) {
            return;
        }

        $this->creationType = $type;
        $this->resetValidation(['bulkCount', 'prefix', 'customer_id', 'newCustomerName', 'newCustomerPhone', 'newCustomerEmail']);

        if ($type === 'bulk' && (int) $this->bulkCount < 2) {
            $this->bulkCount = 2;
        }

        if (property_exists($this, 'payFromUserWallet')) {
            $this->payFromUserWallet = false;
        }

        $this->retreatStepIfNeeded();
    }

    public function generateRandomCredentials(): void
    {
        do {
            $candidate = strtolower(Str::random(6)) . random_int(10, 99);
        } while (Schema::hasTable('accounts') && Accounts::where('username', $candidate)->exists());

        $this->username = $candidate;
        $this->password = (string) random_int(100000, 999999);
        $this->resetValidation(['username', 'password']);
    }

    public function generateRandomEmail(): void
    {
        $this->newCustomerEmail = 'user_' . strtolower(Str::random(5)) . random_int(10, 99) . '@example.com';
        $this->resetValidation(['newCustomerEmail']);
    }

    public function goToStep(int $step): void
    {
        $this->openStep($step);
    }

    public function primaryAction(): void
    {
        if ($this->isSubmitting) {
            return;
        }

        if ($this->getErrorBag()->isNotEmpty()) {
            $this->openFirstErrorStep();
            $this->dispatch('toast', type: 'warning', title: 'فرم نیاز به بررسی دارد', message: 'فیلدهای مشخص‌شده در مرحله باز‌شده را اصلاح کنید.');

            return;
        }

        if ($this->firstIncompleteStep() < 4) {
            $step = $this->firstIncompleteStep();
            $this->openStep($step);
            $this->dispatch('toast', type: 'warning', title: 'فرم هنوز کامل نیست', message: 'برای ساخت اکانت، مرحله ' . $step . ' را تکمیل کنید.');

            return;
        }

        $this->submitAccount();
    }

    public function validateSingleField(string $field): void
    {
        $rules = $this->fieldValidationRules();

        if (! isset($rules[$field])) {
            return;
        }

        $this->validateOnly($field, [$field => $rules[$field]]);
    }

    /** The per-panel submit entry point (admin: save, reseller: createAccounts). */
    abstract public function submitAccount();

    /** Rules used for inline (on-blur) validation of a single field. */
    abstract protected function fieldValidationRules(): array;

    /** Reset editable form state after a successful creation. */
    abstract protected function resetFormAfterSuccess(): void;

    /**
     * Build the payload shown in the success view. All values come from the
     * freshly provisioned account; nothing is invented client-side.
     */
    public function buildResultAccount(?Accounts $account, ?Group $group, ?string $password, bool $rich = true): array
    {
        $protocol = $account->service_group ?? $this->service_group;
        $wgUser = null;

        if ($protocol === 'wireguard' && $account && $account->id && Schema::hasTable('wireguard_users')) {
            $wgUser = $account->wireguardUser ?: WireGuardUsers::where('user_id', $account->id)->first();
        }

        $server = $wgUser ? Nas::find($wgUser->server_id) : null;

        // V2Ray services get their connection data from the 3x-ui mapping.
        $v2rayClient = null;
        $v2raySubscription = null;
        if ($protocol === 'v2ray' && $account && $account->id) {
            $v2rayClient = $account->v2rayClient()->with('server')->first();
            $v2raySubscription = $account->v2raySubscription;
        }
        $configText = $rich ? $wgUser?->getConfigContent() : null;
        $endpoint = null;

        if ($configText && preg_match('/^Endpoint\s*=\s*(.+)$/m', $configText, $matches)) {
            $endpoint = trim($matches[1]);
        }

        $profile = $wgUser?->profile_name;
        $qrPath = $profile ? public_path('configs/' . $profile . '.png') : null;

        return [
            'id' => $account?->id,
            'username' => (string) ($account->username ?? $this->username),
            'password' => (string) $password,
            'service_group' => (string) $protocol,
            'protocol_name' => $this->protocolMeta($protocol)['name'],
            'group_name' => $group?->name,
            'server_name' => $server?->name ?? $v2rayClient?->server?->name,
            'server_location' => $server?->server_location,
            'server_host' => $endpoint ?: ($server?->ipaddress ?? $v2rayClient?->server?->base_url),
            'is_v2ray' => $protocol === 'v2ray',
            'v2ray_protocol' => $v2rayClient?->protocol,
            'subscription_url' => ($v2raySubscription && $v2raySubscription->enabled) ? $v2raySubscription->url() : null,
            'config_profile' => $profile,
            'config_url' => $profile ? route('download.wg.config', ['profile' => $profile]) : null,
            'config_text' => $configText,
            'qr_url' => ($rich && $qrPath && file_exists($qrPath)) ? asset('configs/' . $profile . '.png') : null,
            'connection_hosts' => in_array($protocol, ['l2tp_cisco', 'l2tp', 'openvpn'], true)
                ? $this->radiusHosts(['l2tp', 'openvpn'])
                : [],
        ];
    }

    /**
     * L2TP and OpenVPN are one RADIUS service, so the same host list is used
     * for both and each row carries its supported protocol labels.
     */
    protected function radiusHosts(string|array $protocols): array
    {
        if (! Schema::hasTable('nas')) {
            return [];
        }

        $protocols = array_values(array_filter((array) $protocols));
        if ($protocols === []) {
            return [];
        }

        return Nas::where('is_enabled', 1)
            ->where(function ($query) use ($protocols) {
                foreach ($protocols as $protocol) {
                    $query->orWhere('server_type', 'like', '%' . $protocol . '%');
                }
            })
            ->get()
            ->map(fn (Nas $server) => [
                'name' => (string) ($server->name ?? 'سرور'),
                'location' => (string) ($server->server_location ?? ''),
                'host' => (string) ($server->l2tp_address ?: ($server->ipaddress ?? '')),
                'protocols' => $this->serverProtocolLabels($server),
            ])
            ->filter(fn (array $host) => $host['host'] !== '')
            ->values()
            ->all();
    }

    /** Show a safe message to the user and keep technical detail opt-in. */
    public function failWithMessage(string $message, ?string $technical = null): void
    {
        $this->errorMessage = $message;
        $this->errorDetails = $technical;
        $this->isErrorModalOpen = true;
    }

    public function failWithException(\Throwable $exception): void
    {
        $message = trim($exception->getMessage());
        $isPersian = $message !== '' && preg_match('/[آ-ی]/u', $message);
        $technicalMarkers = ['SQLSTATE', 'RouterOS', 'خطا در ساخت کانفیگ', 'خطا در ثبت کاربر در میکروتیک'];
        $isTechnical = false;

        foreach ($technicalMarkers as $marker) {
            if (str_contains($message, $marker)) {
                $isTechnical = true;
                break;
            }
        }

        $this->errorMessage = ($isPersian && ! $isTechnical)
            ? $message
            : 'ساخت اکانت انجام نشد. لطفاً دوباره تلاش کنید یا با پشتیبانی تماس بگیرید.';
        $this->errorDetails = ($isPersian && ! $isTechnical) ? null : ($message !== '' ? $message : null);
        $this->isErrorModalOpen = true;
    }

    public function closeErrorModal(): void
    {
        $this->isErrorModalOpen = false;
    }

    public function closeResultModal(): void
    {
        $this->isSuccessModalOpen = false;
        $this->createdAccountsList = [];
    }

    public function createAnother(): void
    {
        $this->isSuccessModalOpen = false;
        $this->createdAccountsList = [];
        $this->resetFormAfterSuccess();
        $this->editingStep = false;
        $this->activeStep = $this->firstIncompleteStep();
        $this->dispatch('scroll-to-step', step: $this->activeStep);
    }

    public function showCreatedResult(array $accounts): void
    {
        $this->createdAccountsList = $accounts;
        $this->isSuccessModalOpen = true;
    }
}
