<div class="dash" @if ($payload) data-dash-charts="{{ json_encode($payload['metrics']['charts'], JSON_UNESCAPED_UNICODE) }}" @endif>
    @include('livewire.agent.dashboard.header')

    @if ($error)
        <div class="dash-error" role="alert">
            <strong>داشبورد بارگذاری نشد</strong>
            <p>{{ $error }}</p>
            <div>
                <button type="button" wire:click="refresh" class="ui-button ui-button-secondary text-xs">تلاش دوباره</button>
            </div>
        </div>
    @elseif ($payload)
        <div class="dash-body"
             wire:loading.class="dash-loading"
             wire:target="setPeriod,applyCustomRange,refresh,setExpiryWindow,setAccountView">
        @include('livewire.agent.dashboard.action-center')
        <x-mobile.quick-actions role="reseller" />
        @include('livewire.agent.dashboard.kpis')
        @include('livewire.agent.dashboard.analytics')
        @include('livewire.agent.dashboard.wallet')
        @include('livewire.agent.dashboard.accounts')
        @include('livewire.agent.dashboard.orders')
        @include('livewire.agent.dashboard.support')
        @include('livewire.agent.dashboard.activity')
        </div>
    @endif
</div>
