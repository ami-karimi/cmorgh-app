<?php

namespace App\Livewire\User;

use App\Modules\V2ray\Models\XuiSubscription;
use App\Modules\V2ray\Services\SubscriptionService;
use Livewire\Component;

class V2raySubscriptionStatus extends Component
{
    public string $token = '';

    public array $state = [];

    public string $serviceName = '';

    public function mount(string $token): void
    {
        $subscription = app(SubscriptionService::class)->resolve($token);
        abort_unless($subscription instanceof XuiSubscription, 404);

        $this->token = $token;
        $this->state = app(SubscriptionService::class)->snapshot($subscription);
        $this->serviceName = (string) $this->state['service_name'];
    }

    public function refreshState(): void
    {
        $subscription = app(SubscriptionService::class)->resolve($this->token);
        if ($subscription) {
            $this->state = app(SubscriptionService::class)->snapshot($subscription);
        }

        $this->dispatch('toast', type: 'success', message: 'وضعیت به‌روزرسانی شد.');
    }

    public function render()
    {
        return view('livewire.v2ray.subscription-status', [
            'state' => $this->state,
        ])->layout('layouts.public', [
            'brandName' => setting('SITE_TITLE', 'همراه سیمرغ'),
            'brandLogo' => setting('SITE_LOGO'),
            'supportId' => setting('SUPPORT_TELEGRAM_ID'),
        ]);
    }
}
