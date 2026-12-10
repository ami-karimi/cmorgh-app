<?php

namespace App\Livewire\Admin\V2ray;

use App\Modules\V2ray\Models\XuiSubscription;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

#[Title('اشتراک‌های V2Ray | همراه سیمرغ')]
#[Layout('layouts.admin')]
class SubscriptionManager extends Component
{
    use WithPagination;

    public string $search = '';

    public string $status = 'all';

    public int $perPage = 20;

    public function mount(): void
    {
        Gate::authorize('v2ray.accounts.view');
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedStatus(): void
    {
        $this->resetPage();
    }

    public function rotate(int $id): void
    {
        Gate::authorize('v2ray.accounts.view');
        $subscription = XuiSubscription::findOrFail($id);
        $subscription->rotate();

        $this->dispatch('toast', type: 'success', message: 'لینک اشتراک جدید ساخته شد؛ لینک قبلی باطل شد.');
    }

    public function revoke(int $id): void
    {
        Gate::authorize('v2ray.accounts.view');
        $subscription = XuiSubscription::findOrFail($id);
        $subscription->revoke();

        $this->dispatch('toast', type: 'success', message: 'اشتراک غیرفعال شد.');
    }

    public function enable(int $id): void
    {
        Gate::authorize('v2ray.accounts.view');
        $subscription = XuiSubscription::findOrFail($id);
        $subscription->forceFill(['enabled' => true, 'revoked_at' => null])->save();

        $this->dispatch('toast', type: 'success', message: 'اشتراک دوباره فعال شد.');
    }

    public function render()
    {
        $query = XuiSubscription::query()
            ->with(['account:id,username,service_group,expire_date,is_enabled'])
            ->whereHas('account', fn ($q) => $q->where('service_group', 'v2ray'));

        if ($this->search !== '') {
            $term = '%' . $this->search . '%';
            $query->where(function ($inner) use ($term) {
                $inner->where('token', 'like', $term)
                    ->orWhereHas('account', fn ($account) => $account->where('username', 'like', $term));
            });
        }

        if ($this->status === 'active') {
            $query->where('enabled', true)->whereNull('revoked_at');
        } elseif ($this->status === 'revoked') {
            $query->where(fn ($q) => $q->where('enabled', false)->orWhereNotNull('revoked_at'));
        }

        $subscriptions = $query->orderByDesc('id')->paginate($this->perPage);

        return view('livewire.admin.v2ray.subscription-manager', [
            'subscriptions' => $subscriptions,
        ]);
    }
}
