<?php

namespace App\Livewire\Admin\V2ray;

use App\Modules\V2ray\Integration\XuiPanelClient;
use App\Modules\V2ray\Models\XuiInbound;
use App\Modules\V2ray\Models\XuiServer;
use App\Modules\V2ray\Services\InboundSync;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Title('Inboundهای V2Ray | همراه سیمرغ')]
#[Layout('layouts.admin')]
class InboundManager extends Component
{
    public XuiServer $server;

    public ?string $flash = null;

    public function mount(XuiServer $server): void
    {
        Gate::authorize('v2ray.inbounds.manage');
        $this->server = $server;
    }

    public function sync(): void
    {
        Gate::authorize('v2ray.inbounds.manage');

        $result = (new InboundSync($this->server))->run();
        $this->server->refresh();

        $this->flash = $result->ok
            ? 'همگام‌سازی انجام شد؛ ' . ($result->data['synced'] ?? 0) . ' Inbound ثبت/به‌روز شد.'
            : $result->message;

        $this->dispatch('toast', type: $result->ok ? 'success' : 'error', message: $this->flash);
    }

    public function toggleSaleable(int $inboundId): void
    {
        Gate::authorize('v2ray.inbounds.manage');

        $inbound = XuiInbound::where('xui_server_id', $this->server->id)->findOrFail($inboundId);

        if (! $inbound->enable && ! $inbound->is_saleable) {
            $this->dispatch('toast', type: 'error', message: 'Inbound غیرفعال در پنل را نمی‌توان قابل فروش کرد.');

            return;
        }

        $inbound->is_saleable = ! $inbound->is_saleable;
        $inbound->save();

        $this->dispatch('toast', type: 'success', message: $inbound->is_saleable ? 'Inbound قابل فروش شد.' : 'Inbound از فروش خارج شد.');
    }

    public function toggleEnable(int $inboundId): void
    {
        Gate::authorize('v2ray.inbounds.manage');

        $inbound = XuiInbound::where('xui_server_id', $this->server->id)->findOrFail($inboundId);
        $target = ! $inbound->enable;

        $result = (new XuiPanelClient($this->server))->setInboundEnable((int) $inbound->remote_id, $target);

        if (! $result->ok) {
            $this->dispatch('toast', type: 'error', message: $result->message);

            return;
        }

        $inbound->forceFill(['enable' => $target, 'is_saleable' => $target ? $inbound->is_saleable : false])->save();

        $this->dispatch('toast', type: 'success', message: $target ? 'Inbound در پنل فعال شد.' : 'Inbound در پنل غیرفعال شد.');
    }

    public function render()
    {
        $inbounds = XuiInbound::where('xui_server_id', $this->server->id)
            ->orderByDesc('enable')
            ->orderBy('remark')
            ->get();

        return view('livewire.admin.v2ray.inbound-manager', [
            'inbounds' => $inbounds,
        ]);
    }
}
