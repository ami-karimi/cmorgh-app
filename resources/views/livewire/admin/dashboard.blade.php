<div class="dash" @if ($payload) data-dash-charts="{{ json_encode($payload['metrics']['charts'], JSON_UNESCAPED_UNICODE) }}" @endif>
    @include('livewire.admin.dashboard.header')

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
        @include('livewire.admin.dashboard.action-center')
        <x-mobile.quick-actions role="admin" />
        @include('livewire.admin.dashboard.kpis')
        @include('livewire.admin.dashboard.analytics')
        @include('livewire.admin.dashboard.support')
        @include('livewire.admin.dashboard.orders')
        @include('livewire.admin.dashboard.accounts')
        @include('livewire.admin.dashboard.servers')
        @include('livewire.admin.dashboard.resellers')
        @include('livewire.admin.dashboard.activity')
        </div>
    @endif
</div>
