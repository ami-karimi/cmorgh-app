@php
    $orders = $payload['metrics']['orders'];
    $attention = $orders['attention'];
    $sales = $payload['metrics']['summary']['sales'];
    $statusTone = fn ($status) => match ($status) {
        'approved', 'paid' => 'success',
        'pending' => 'warning',
        'rejected', 'cancelled' => 'danger',
        default => 'muted',
    };
    $fulfillTone = fn ($state) => match ($state) {
        'completed' => 'success',
        'failed', 'requires_review' => 'danger',
        'processing' => 'info',
        default => 'muted',
    };
    $fulfillLabel = fn ($state) => match ($state) {
        'completed' => 'صادر شده',
        'failed' => 'خطای صدور',
        'requires_review' => 'نیاز به بررسی',
        'processing' => 'در حال صدور',
        'waiting' => 'در انتظار',
        'refunded' => 'بازگشت وجه',
        default => $state ?: '—',
    };
@endphp

<section aria-label="سفارش‌های نمایندگی">
    <x-dashboard.panel title="سفارش‌های شما" subtitle="سفارش‌های اخیر و موارد نیازمند پیگیری" icon="orders">
        <x-slot:actions>
            <a href="{{ route('reseller.store.orders') }}" wire:navigate class="dash-panel-link">
                همه سفارش‌ها <x-dashboard.icon name="arrow-left" style="width:.75rem;height:.75rem" />
            </a>
        </x-slot:actions>

        <div class="dash-stats">
            <x-dashboard.stat label="سفارش موفق" :value="number_format($sales['success_count'])" tone="success" />
            <x-dashboard.stat label="در انتظار پرداخت" :value="number_format($attention['pending'])" :tone="$attention['pending'] > 0 ? 'warning' : null" />
            <x-dashboard.stat label="ناموفق / لغو" :value="number_format($sales['failed_count'])" :tone="$sales['failed_count'] > 0 ? 'danger' : null" />
            <x-dashboard.stat label="نیازمند پیگیری" :value="number_format($attention['failed'] + $attention['stuck'])" :tone="($attention['failed'] + $attention['stuck']) > 0 ? 'danger' : 'success'" />
        </div>

        @if (empty($orders['recent']))
            <x-dashboard.empty title="سفارشی ثبت نشده است" description="با ثبت سفارش از فروشگاه، وضعیت آن در این بخش نمایش داده می‌شود." icon="orders" tone="muted" />
        @else
            <div class="dash-desktop-only dash-table-wrap">
                <table class="dash-table">
                    <thead>
                        <tr>
                            <th>سفارش</th>
                            <th>مشتری</th>
                            <th>سرویس</th>
                            <th>مبلغ</th>
                            <th>پرداخت</th>
                            <th>صدور</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($orders['recent'] as $order)
                            <tr wire:key="agent-order-{{ $order['id'] }}">
                                <td class="num muted">#{{ $order['id'] }}</td>
                                <td class="strong">{{ $order['customer'] }}</td>
                                <td>{{ \Illuminate\Support\Str::limit($order['plan'], 26) }}</td>
                                <td class="num strong">{{ number_format($order['price']) }}</td>
                                <td><x-dashboard.status :tone="$statusTone($order['status'])" :label="$order['status_label']" /></td>
                                <td><x-dashboard.status :tone="$fulfillTone($order['fulfillment_state'])" :label="$fulfillLabel($order['fulfillment_state'])" /></td>
                                <td>
                                    <a href="{{ route('reseller.store.orders') }}" wire:navigate class="dash-alert-link">مشاهده</a>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <div class="dash-mobile-only dash-mobile-list">
                @foreach ($orders['recent'] as $order)
                    <div class="dash-mobile-row" wire:key="agent-order-m-{{ $order['id'] }}">
                        <div class="dash-mobile-row-main">
                            <strong>{{ $order['customer'] }} · #{{ $order['id'] }}</strong>
                            <small>{{ \Illuminate\Support\Str::limit($order['plan'], 24) }}</small>
                            <small><x-dashboard.status :tone="$fulfillTone($order['fulfillment_state'])" :label="$fulfillLabel($order['fulfillment_state'])" /></small>
                        </div>
                        <div class="dash-mobile-row-side">
                            <strong>{{ number_format($order['price']) }}</strong>
                            <small>تومان</small>
                        </div>
                    </div>
                @endforeach
            </div>
        @endif
    </x-dashboard.panel>
</section>
