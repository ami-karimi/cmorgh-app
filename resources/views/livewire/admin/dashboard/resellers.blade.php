@php
    $resellers = $payload['metrics']['resellers'];
@endphp

<section aria-label="عملکرد نمایندگان">
    <x-dashboard.panel title="عملکرد نمایندگان" :subtitle="'فروش و موجودی — ' . $range->label()" icon="users">
        <x-slot:actions>
            <a href="{{ route('admin.managers.list') }}" wire:navigate class="dash-panel-link">
                مدیریت نمایندگان <x-dashboard.icon name="arrow-left" style="width:.75rem;height:.75rem" />
            </a>
        </x-slot:actions>

        <div class="dash-stats">
            <x-dashboard.stat label="نماینده فعال" :value="number_format($resellers['active'])" tone="success" />
            <x-dashboard.stat label="غیرفعال" :value="number_format($resellers['inactive'])" :tone="$resellers['inactive'] > 0 ? 'warning' : null" />
            <x-dashboard.stat label="اعتبار کم" :value="number_format($resellers['low_balance_count'])" :tone="$resellers['low_balance_count'] > 0 ? 'warning' : 'success'" />
            <x-dashboard.stat label="مجموع اعتبار" :value="number_format($resellers['total_credit'])" unit="تومان" />
            <x-dashboard.stat label="فروش نمایندگان" :value="number_format($resellers['sales_period'])" unit="تومان" />
            <x-dashboard.stat label="اکانت صادرشده" :value="number_format($resellers['accounts_created'])" />
        </div>

        @if (empty($resellers['rows']))
            <x-dashboard.empty title="نماینده‌ای ثبت نشده است" description="پس از ایجاد نماینده، عملکرد و موجودی آن‌ها اینجا نمایش داده می‌شود." icon="users" tone="muted" />
        @else
            <div class="dash-desktop-only dash-table-wrap">
                <table class="dash-table">
                    <thead>
                        <tr>
                            <th>نماینده</th>
                            <th>اکانت‌ها</th>
                            <th>فروش دوره</th>
                            <th>موجودی</th>
                            <th>آخرین فعالیت</th>
                            <th>وضعیت</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($resellers['rows'] as $reseller)
                            <tr wire:key="reseller-row-{{ $reseller['id'] }}">
                                <td>
                                    <span class="strong">{{ $reseller['name'] }}</span>
                                    <div class="muted">{{ $reseller['role_label'] }}</div>
                                </td>
                                <td class="num">
                                    {{ number_format($reseller['active_accounts']) }}
                                    <span class="muted">/ {{ number_format($reseller['accounts']) }}</span>
                                </td>
                                <td class="num strong">{{ number_format($reseller['sales']) }}</td>
                                <td class="num {{ $reseller['low_balance'] ? 'text-amber-300' : '' }}">{{ number_format($reseller['balance']) }}</td>
                                <td class="muted">
                                    {{ $reseller['last_activity'] ? \Morilog\Jalali\Jalalian::fromCarbon($reseller['last_activity'])->ago() : 'بدون فعالیت' }}
                                </td>
                                <td>
                                    <x-dashboard.status :tone="$reseller['active'] ? 'success' : 'muted'" :label="$reseller['active'] ? 'فعال' : 'غیرفعال'" />
                                </td>
                                <td>
                                    <a href="{{ route('admin.managers.edit', ['manager' => $reseller['id']]) }}" wire:navigate class="dash-alert-link">پروفایل</a>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <div class="dash-mobile-only dash-mobile-list">
                @foreach ($resellers['rows'] as $reseller)
                    <div class="dash-mobile-row" wire:key="reseller-m-{{ $reseller['id'] }}">
                        <div class="dash-mobile-row-main">
                            <strong>{{ $reseller['name'] }}</strong>
                            <small>{{ $reseller['role_label'] }} · {{ number_format($reseller['active_accounts']) }} اکانت فعال</small>
                            <small class="{{ $reseller['low_balance'] ? 'text-amber-300' : '' }}">موجودی: {{ number_format($reseller['balance']) }} تومان</small>
                        </div>
                        <div class="dash-mobile-row-side">
                            <strong>{{ number_format($reseller['sales']) }}</strong>
                            <small>فروش دوره</small>
                        </div>
                    </div>
                @endforeach
            </div>
        @endif
    </x-dashboard.panel>
</section>