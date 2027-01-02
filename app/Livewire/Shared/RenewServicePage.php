<?php

namespace App\Livewire\Shared;

use App\Models\Accounts;
use App\Models\Group;
use App\Services\Renewal\AccountAccessService;
use App\Services\Renewal\RenewalService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Title('تمدید و مدیریت سرویس | همراه سیمرغ')]
class RenewServicePage extends Component
{
    #[Locked]
    public int $accountId;

    public string $protocol = '';

    public string $planType = 'volume';

    public $groupId = null;

    public bool $payFromUserWallet = false;

    public bool $payFromAgentWallet = false;

    public string $requestToken = '';

    public string $search = '';

    public bool $showMigrationWarning = false;

    public bool $migrationConfirmed = false;

    public ?array $success = null;

    public ?string $flashError = null;

    public function mount(int $id): void
    {
        $this->accountId = $id;
        $account = $this->account();
        app(AccountAccessService::class)->assertCanManage(Auth::user(), $account);

        $service = app(RenewalService::class);
        $role = app(AccountAccessService::class)->roleKey(Auth::user());
        $currentGroup = Group::find($account->group_id);
        $currentProtocol = $service->accountProtocol($account);

        $this->protocol = $currentProtocol;
        $this->planType = $currentGroup?->planType() ?? 'volume';

        $hasCustomer = $account->customer !== null;
        $this->payFromUserWallet = $hasCustomer && in_array($role, ['customer', 'reseller'], true);
        $this->payFromAgentWallet = in_array($role, ['customer', 'reseller'], true);

        $currentUsable = $currentGroup
            && (int) $currentGroup->is_enabled === 1
            && $service->groupProtocol($currentGroup) === $currentProtocol
            && $currentGroup->planType() === $this->planType
            && $service->availableGroups($account, Auth::user(), $currentProtocol, $this->planType)->contains('id', $currentGroup->id);

        if ($currentUsable) {
            $this->groupId = (int) $currentGroup->id;
        } else {
            $this->planType = $this->firstAvailablePlanType($currentProtocol);
            $this->groupId = $this->firstAvailableGroupId($currentProtocol, $this->planType);
        }

        $this->requestToken = (string) Str::uuid();
    }

    protected function account(): Accounts
    {
        return Accounts::with('group')->findOrFail($this->accountId);
    }

    protected function access(): AccountAccessService
    {
        return app(AccountAccessService::class);
    }

    protected function service(): RenewalService
    {
        return app(RenewalService::class);
    }

    public function role(): string
    {
        return $this->access()->roleKey(Auth::user());
    }

    public function layoutName(): string
    {
        return match ($this->role()) {
            'admin' => 'layouts.admin',
            'reseller' => 'layouts.agent',
            default => 'layouts.customer',
        };
    }

    public function backUrl(): string
    {
        return match ($this->role()) {
            'admin' => route('admin.accounts.show', $this->accountId),
            'reseller' => route('reseller.accounts.show', $this->accountId),
            default => route('customer.services'),
        };
    }

    public function updatedPayFromAgentWallet($value): void
    {
        if ($this->role() === 'reseller') {
            $this->payFromAgentWallet = true;
        }
    }

    public function selectProtocol(string $protocol): void
    {
        $protocol = Group::normalizeServiceGroup($protocol);
        $allowed = collect($this->protocolOptions())->firstWhere('key', $protocol);
        if (! $allowed) {
            return;
        }

        $this->protocol = $protocol;
        $this->planType = $this->firstAvailablePlanType($protocol);
        $this->groupId = $this->firstAvailableGroupId($protocol, $this->planType);
        $this->resetTransientState();
    }

    public function setPlanType(string $planType): void
    {
        $this->planType = $planType === 'unlimited' ? 'unlimited' : 'volume';
        $this->groupId = $this->firstAvailableGroupId($this->protocol, $this->planType);
        $this->resetTransientState();
    }

    public function selectGroup(int $groupId): void
    {
        if (! $this->service()->availableGroups($this->account(), Auth::user(), $this->protocol, $this->planType)->contains('id', $groupId)) {
            $this->flashError = 'این گروه غیرفعال است یا برای تمدید این سرویس در دسترس نیست.';
            return;
        }
        $this->groupId = $groupId;
        $this->resetTransientState();
    }

    public function refreshSelection(): void
    {
        $this->groupId = $this->firstAvailableGroupId($this->protocol, $this->planType);
        $this->resetTransientState();
    }

    protected function resetTransientState(): void
    {
        $this->showMigrationWarning = false;
        $this->migrationConfirmed = false;
        $this->flashError = null;
        $this->success = null;
        $this->resetValidation();
    }

    protected function firstAvailablePlanType(string $protocol): string
    {
        $account = $this->account();
        $actor = Auth::user();
        $service = $this->service();

        if ($service->availableGroups($account, $actor, $protocol, 'volume')->isNotEmpty()) {
            return 'volume';
        }

        if ($service->availableGroups($account, $actor, $protocol, 'unlimited')->isNotEmpty()) {
            return 'unlimited';
        }

        return 'volume';
    }

    protected function firstAvailableGroupId(string $protocol, string $planType): ?int
    {
        $group = $this->service()->availableGroups($this->account(), Auth::user(), $protocol, $planType)->first();

        return $group ? (int) $group->id : null;
    }

    /** @return array<int,array<string,mixed>> */
    public function protocolOptions(): array
    {
        return $this->service()->availableProtocols($this->account(), Auth::user());
    }

    /** @return array<int,array<string,mixed>> */
    public function groupCards(): array
    {
        $account = $this->account();
        $actor = Auth::user();
        $service = $this->service();
        $groups = $service->availableGroups($account, $actor, $this->protocol, $this->planType);

        if (trim($this->search) !== '') {
            $term = mb_strtolower(trim($this->search));
            $groups = $groups->filter(fn (Group $group) => str_contains(mb_strtolower((string) $group->name), $term))->values();
        }

        $currentGroupId = (int) ($account->group_id ?? 0);

        return $groups->map(function (Group $group) use ($account, $actor, $service, $currentGroupId) {
            $price = $service->priceFor($account, $group, $actor);
            $migration = $service->isMigration($account, $group);

            return [
                'id' => (int) $group->id,
                'name' => (string) $group->name,
                'protocol' => $group->resolvedServiceGroup(),
                'protocol_label' => $service->protocolLabel($group->resolvedServiceGroup()),
                'plan_type' => $group->planType(),
                'plan_type_label' => $group->planTypeLabel(),
                'duration' => $group->durationLabel(),
                'volume' => $group->volumeLabel(),
                'users' => $group->usersLabel(),
                'multi_login' => (int) ($group->multi_login ?? 1),
                'first_login' => (int) ($group->first_login ?? 0) === 1,
                'policy_label' => $group->startPolicyLabel(),
                'price' => $price,
                'price_label' => number_format($price) . ' تومان',
                'is_current' => (int) $group->id === $currentGroupId,
                'is_migration' => $migration,
                'features' => array_values(array_filter([
                    $group->volumeLabel(),
                    $group->durationLabel(),
                    $group->usersLabel(),
                    $group->startPolicyLabel(),
                    $group->mikrotik_speed ? 'سرعت ' . $group->mikrotik_speed : null,
                ])),
            ];
        })->all();
    }

    public function planTypeCounts(): array
    {
        $account = $this->account();
        $actor = Auth::user();

        return [
            'volume' => $this->service()->availableGroups($account, $actor, $this->protocol, 'volume')->count(),
            'unlimited' => $this->service()->availableGroups($account, $actor, $this->protocol, 'unlimited')->count(),
        ];
    }

    public function currentGroup(): ?Group
    {
        return Group::find($this->account()->group_id);
    }

    public function selectedGroup(): ?Group
    {
        return $this->groupId
            ? $this->service()->availableGroups($this->account(), Auth::user(), $this->protocol, $this->planType)->firstWhere('id', (int) $this->groupId)
            : null;
    }

    public function buildQuote(): ?array
    {
        $group = $this->selectedGroup();
        if (! $group) {
            return null;
        }

        try {
            return $this->service()->quote($this->account(), $group, Auth::user(), [
                'protocol' => $this->protocol,
                'plan_type' => $this->planType,
                'pay_from_user_wallet' => $this->payFromUserWallet,
                'pay_from_agent_wallet' => $this->payFromAgentWallet,
                'request_token' => $this->requestToken,
            ]);
        } catch (\Throwable $e) {
            $this->flashError = $e->getMessage();

            return null;
        }
    }

    public function submit(): void
    {
        if ($this->success) {
            return;
        }

        $quote = $this->buildQuote();
        if (! $quote) {
            $this->flashError = $this->flashError ?: 'برای ادامه یک پلن معتبر انتخاب کنید.';

            return;
        }

        if (! $quote['allowed']) {
            $this->flashError = $quote['errors'][0] ?? 'اطلاعات تمدید معتبر نیست.';

            return;
        }

        if ($quote['migration'] && ! $this->migrationConfirmed) {
            $this->showMigrationWarning = true;

            return;
        }

        $result = $this->service()->execute($this->account(), $this->selectedGroup(), Auth::user(), [
            'protocol' => $this->protocol,
            'plan_type' => $this->planType,
            'pay_from_user_wallet' => $this->payFromUserWallet,
            'pay_from_agent_wallet' => $this->payFromAgentWallet,
            'confirm_migration' => $this->migrationConfirmed,
            'request_token' => $this->requestToken,
        ]);

        if (! ($result['status'] ?? false)) {
            $this->flashError = (string) ($result['message'] ?? 'عملیات تمدید انجام نشد.');
            if (! empty($result['requires_confirmation'])) {
                $this->showMigrationWarning = true;
            }

            return;
        }

        $this->showMigrationWarning = false;
        $this->success = [
            'message' => $result['message'],
            'operation' => $result['operation'] ?? null,
            'account' => $result['account'] ?? $this->account(),
            'connection' => $result['connection'] ?? [],
            'expiry' => $result['expiry'] ?? null,
        ];

        $newAccount = $this->account();
        $newGroup = Group::find($newAccount->group_id);
        $this->protocol = $this->service()->accountProtocol($newAccount);
        $this->planType = $newGroup?->planType() ?? 'volume';
        $this->groupId = $newGroup ? (int) $newGroup->id : null;

        $this->requestToken = (string) Str::uuid();
        $this->dispatch('toast', type: 'success', title: 'عملیات انجام شد', message: $result['message']);
    }

    public function confirmMigration(): void
    {
        $this->migrationConfirmed = true;
        $this->submit();
    }

    public function cancelMigration(): void
    {
        $this->migrationConfirmed = false;
        $this->showMigrationWarning = false;
    }

    public function dismissSuccess(): void
    {
        $this->success = null;
        $this->migrationConfirmed = false;
        $this->requestToken = (string) Str::uuid();

        $account = $this->account();
        $service = $this->service();
        $this->protocol = $service->accountProtocol($account);
        $currentGroup = Group::find($account->group_id);
        $this->planType = $currentGroup?->planType() ?? 'volume';
        $available = $service->availableGroups($account, Auth::user(), $this->protocol, $this->planType);
        $this->groupId = $currentGroup && $available->contains('id', $currentGroup->id)
            ? (int) $currentGroup->id : $this->firstAvailableGroupId($this->protocol, $this->planType);
        $this->flashError = null;
    }

    public function render()
    {
        $account = $this->account();
        $role = $this->role();
        $service = $this->service();
        if ($this->groupId && ! $this->selectedGroup()) {
            $this->groupId = null;
            $this->showMigrationWarning = false;
            $this->migrationConfirmed = false;
            $this->flashError = 'گروه انتخاب‌شده دیگر برای تمدید در دسترس نیست؛ یک گروه فعال انتخاب کنید.';
        }
        $quote = $this->buildQuote();
        $current = $quote['current'] ?? $service->currentSummary($account);
        $operations = $service->operationsFor($account);
        $protos = $this->protocolOptions();
        $counts = $this->planTypeCounts();
        $cards = $this->groupCards();
        $protocolMeta = collect($protos)->firstWhere('key', $this->protocol);

        return view('livewire.shared.renew-service-page', [
            'role' => $role,
            'account' => $account,
            'current' => $current,
            'quote' => $quote,
            'protocolOptions' => $protos,
            'protocolMeta' => $protocolMeta,
            'planTypeCounts' => $counts,
            'groups' => $cards,
            'operations' => $operations,
            'backUrl' => $this->backUrl(),
        ])->layout($this->layoutName());
    }
}
