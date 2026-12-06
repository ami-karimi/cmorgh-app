@php
    $charts = $payload['metrics']['charts'];
    $orderTotal = array_sum($charts['order_status']['data']);
    $protocolTotal = array_sum($charts['protocols']['data']);
@endphp

<div class="dash-grid dash-grid--sidebar">
    <x-dashboard.panel title="روند فروش شما" :subtitle="'بازه: ' . $range->label()" icon="chart">
        <x-dashboard.chart id="revenue" :tall="true" :empty="! $charts['has_sales']" empty-title="در این بازه فروشی برای حساب شما ثبت نشده است." />
        @if ($charts['has_sales'])
            <ul class="dash-legend">
                @foreach ($charts['revenue']['datasets'] as $dataset)
                    <li><i style="background: {{ $dataset['color'] }}"></i>{{ $dataset['label'] }}</li>
                @endforeach
            </ul>
        @endif
    </x-dashboard.panel>

    <x-dashboard.panel title="وضعیت سفارش‌ها" subtitle="سفارش‌های شما در بازه" icon="orders">
        <x-dashboard.chart id="order_status" type="doughnut" :empty="$orderTotal === 0" empty-title="سفارشی در این بازه ثبت نشده است." />
        @if ($orderTotal > 0)
            <ul class="dash-legend">
                @foreach ($charts['order_status']['labels'] as $index => $label)
                    <li>
                        <i style="background: {{ $charts['order_status']['colors'][$index] }}"></i>
                        {{ $label }}: {{ number_format($charts['order_status']['data'][$index]) }}
                    </li>
                @endforeach
            </ul>
        @endif
    </x-dashboard.panel>
</div>

<div class="dash-grid dash-grid--3">
    <x-dashboard.panel title="اکانت‌های صادرشده" subtitle="تعداد صدور در {{ $range->label() }}" icon="accounts">
        <x-dashboard.chart id="accounts" type="bar" :empty="! $charts['has_accounts']" empty-title="در این بازه اکانتی صادر نکرده‌اید." />
    </x-dashboard.panel>

    <x-dashboard.panel title="سهم پروتکل‌ها" subtitle="از اکانت‌های شما" icon="network">
        <x-dashboard.chart id="protocols" type="doughnut" :empty="$protocolTotal === 0" empty-title="اکانتی برای شما ثبت نشده است." />
        @if ($protocolTotal > 0)
            <ul class="dash-legend">
                @foreach ($payload['metrics']['accounts']['protocols'] as $index => $protocol)
                    <li>
                        <i style="background: {{ $charts['protocols']['colors'][$index] ?? '#94a3b8' }}"></i>
                        {{ $protocol['label'] }}: {{ number_format($protocol['count']) }}
                    </li>
                @endforeach
            </ul>
        @endif
    </x-dashboard.panel>

    <x-dashboard.panel title="روند تیکت‌ها" subtitle="ایجاد و بسته شدن تیکت‌های شما" icon="ticket">
        <x-dashboard.chart id="support" :empty="! $charts['has_tickets']" empty-title="در این بازه تیکتی ثبت یا بسته نشده است." />
        @if ($charts['has_tickets'])
            <ul class="dash-legend">
                @foreach ($charts['support']['datasets'] as $dataset)
                    <li><i style="background: {{ $dataset['color'] }}"></i>{{ $dataset['label'] }}</li>
                @endforeach
            </ul>
        @endif
    </x-dashboard.panel>
</div>