<?php

namespace App\Livewire\Agent\V2ray;

use App\Models\Accounts;
use App\Services\Renewal\AccountAccessService;
use App\Services\VpnManagerService;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

#[Title('سرویس‌های V2Ray | پنل نمایندگی')]
#[Layout('layouts.agent')]
class ServiceList extends Component
{
    use WithPagination;

    public string $search = '';

    public string $status = 'all';

    public int $perPage = 20;

    public function mount(): void
    {
        abort_unless(in_array(auth()->user()->role, ['agent', 'sub_agent'], true), 403);
        Gate::authorize('v2ray.reseller.access');
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedStatus(): void
    {
        $this->resetPage();
    }

    public function toggle(int $accountId): void
    {
        Gate::authorize('v2ray.reseller.access');
        $account = $this->scopedQuery()->findOrFail($accountId);

        $ok = VpnManagerService::toggleAccount($account);
        $this->dispatch('toast', type: $ok ? 'success' : 'error', message: $ok ? 'وضعیت سرویس تغییر کرد.' : 'تغییر وضعیت روی پنل ناموفق بود.');
    }

    private function networkIds(): array
    {
        return app(AccountAccessService::class)->resellerNetworkIds(auth()->user());
    }

    private function scopedQuery()
    {
        return Accounts::query()
            ->whereIn('creator', $this->networkIds())
            ->where('service_group', 'v2ray');
    }

    public function render()
    {
        $query = $this->scopedQuery()->with(['group:id,name', 'v2rayClient.server:id,name', 'v2raySubscription']);

        if ($this->search !== '') {
            $query->where('username', 'like', '%' . $this->search . '%');
        }

        if ($this->status === 'active') {
            $query->where('is_enabled', true)->where(fn ($q) => $q->whereNull('expire_date')->orWhere('expire_date', '>=', now()));
        } elseif ($this->status === 'expired') {
            $query->whereNotNull('expire_date')->where('expire_date', '<', now());
        }

        return view('livewire.agent.v2ray.service-list', [
            'accounts' => $query->orderByDesc('id')->paginate($this->perPage),
        ]);
    }
}
