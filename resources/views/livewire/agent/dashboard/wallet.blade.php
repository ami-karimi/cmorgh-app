@php
    $wallet = $payload['metrics']['wallet'] ?? ['balance' => 0, 'debt' => 0, 'deposits' => 0, 'spend' => 0, 'low' => false, 'threshold' => 50000];
@endphp

<div class="dash-grid dash-grid--sidebar">
    <x-dashboard.panel title="کیف پول و وضعیت مالی" subtitle="موجودی قابل استفاده، امانت و گردش ماه جاری" icon="wallet">
        <x-slot:actions>
            <a href="{{ route('reseller.financial') }}" wire:navigate class="dash-panel-link">
                تراکنش‌ها <x-dashboard.icon name="arrow-left" style="width:.75rem;height:.75rem" />
            </a>
        </x-slot:actions>

        <div class="dash-stats">
            <x-dashboard.stat label="موجودی قابل استفاده" :value="number_format($wallet['balance'])" unit="تومان" :tone="$wallet['low'] ? 'warning' : 'success'" />
            <x-dashboard.stat label="امانت / بدهی" :value="number_format($wallet['debt'])" unit="تومان" :tone="$wallet['debt'] > 0 ? 'danger' : null" />
            <x-dashboard.stat label="واریز ماه جاری" :value="number_format($wallet['deposits'])" unit="تومان" />
            <x-dashboard.stat label="خرید ماه جاری" :value="number_format($wallet['spend'])" unit="تومان" />
        </div>

        <p class="dash-note">
            <x-dashboard.icon name="info" />
            «موجودی» مبلغ قابل استفاده برای خرید و صدور سرویس است. «امانت/بدهی» از تراکنش‌های امانی محاسبه می‌شود و با موجودی جمع نمی‌شود.
            @if ($wallet['low'])
                موجودی شما کمتر از حد هشدار ({{ number_format($wallet['threshold']) }} تومان) است.
            @endif
        </p>

        <div style="margin-top:.6rem">
            <a href="{{ route('reseller.financial') }}" wire:navigate class="ui-button ui-button-secondary text-xs">شارژ کیف پول</a>
        </div>
    </x-dashboard.panel>

    <x-dashboard.panel title="دسترسی سریع" subtitle="عملیات پرتکرار نمایندگی" icon="sparkles">
        <div class="dash-quick">
            @foreach ($payload['metrics']['quick_actions'] as $action)
                <a href="{{ route($action['route']) }}" wire:navigate>
                    <span class="dash-quick-icon"><x-dashboard.icon :name="$action['icon']" /></span>
                    <span>{{ $action['label'] }}</span>
                </a>
            @endforeach
        </div>
    </x-dashboard.panel>
</div>
