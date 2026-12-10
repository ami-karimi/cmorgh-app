<?php

namespace App\Livewire\Admin\V2ray;

use App\Models\Accounts;
use App\Models\Group;
use App\Modules\V2ray\Models\XuiClient;
use App\Modules\V2ray\Models\XuiServer;
use App\Modules\V2ray\Services\Provisioner;
use App\Services\VpnManagerService;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

#[Title('سرویس‌های V2Ray | همراه سیمرغ')]
#[Layout('layouts.admin')]
class AccountManager extends Component
{
    use WithPagination;

    public string $search = '';

    public string $status = 'all';

    public string $syncState = 'all';

    public ?int $serverId = null;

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

    public function updatedSyncState(): void
    {
        $this->resetPage();
    }

    public function updatedServerId(): void
    {
        $this->resetPage();
    }

    public function toggle(int $accountId): void
    {
        Gate::authorize('v2ray.accounts.view');
        $account = Accounts::where('service_group', 'v2ray')->findOrFail($accountId);

        $ok = VpnManagerService::toggleAccount($account);
        $this->dispatch('toast', type: $ok ? 'success' : 'error', message: $ok ? 'وضعیت سرویس تغییر کرد.' : 'تغییر وضعیت روی پنل ناموفق بود.');
    }

    public function syncOne(int $accountId): void
    {
        Gate::authorize('v2ray.accounts.view');
        $mapping = XuiClient::where('account_id', $accountId)->first();

        if (! $mapping) {
            $this->dispatch('toast', type: 'error', message: 'این سرویس به پنل متصل نیست.');
            return;
        }

        $result = app(Provisioner::class)->refresh($mapping);
        $this->dispatch('toast', type: $result->ok ? 'success' : 'error', message: $result->ok ? 'مصرف به‌روزرسانی شد.' : $result->message);
    }

    public function resetUsage(int $accountId): void
    {
        Gate::authorize('v2ray.accounts.view');
        $account = Accounts::where('service_group', 'v2ray')->findOrFail($accountId);
        $result = app(Provisioner::class)->resetUsage($account);

        if ($result->ok) {
            $account->forceFill(['usage' => 0, 'upload_usage' => 0, 'download_usage' => 0])->saveQuietly();
        }

        $this->dispatch('toast', type: $result->ok ? 'success' : 'error', message: $result->ok ? 'مصرف صفر شد.' : $result->message);
    }

    public function render()
    {
        $query = Accounts::query()
            ->with(['group:id,name', 'v2rayClient.server:id,name', 'v2raySubscription'])
            ->where('service_group', 'v2ray');

        if ($this->search !== '') {
            $term = '%' . $this->search . '%';
            $query->where(fn ($q) => $q->where('username', 'like', $term)->orWhere('name', 'like', $term)->orWhere('email', 'like', $term));
        }

        if ($this->status === 'active') {
            $query->where('is_enabled', true)->where(fn ($q) => $q->whereNull('expire_date')->orWhere('expire_date', '>=', now()));
        } elseif ($this->status === 'expired') {
            $query->whereNotNull('expire_date')->where('expire_date', '<', now());
        } elseif ($this->status === 'disabled') {
            $query->where('is_enabled', false);
        }

        if ($this->syncState !== 'all') {
            $query->whereHas('v2rayClient', fn ($q) => $q->where('sync_state', $this->syncState));
        }

        if ($this->serverId) {
            $query->whereHas('v2rayClient', fn ($q) => $q->where('xui_server_id', $this->serverId));
        }

        return view('livewire.admin.v2ray.account-manager', [
            'accounts' => $query->orderByDesc('id')->paginate($this->perPage),
            'servers' => XuiServer::orderBy('name')->get(['id', 'name']),
            'groups' => Group::where('service_group', 'v2ray')->orderBy('name')->get(['id', 'name']),
        ]);
    }
}
