@php
    $accounts = $payload['metrics']['accounts'];
    $windowDays = ['today' => 0, 'tomorrow' => 1, '3' => 3, '7' => 7][$expiryWindow] ?? 7;
    $rows = $accountView === 'expired'
        ? collect($accounts['expired_recent_list'])
        : collect($accounts['expiring_list'])->filter(fn ($row) => $row['days_left'] <= $windowDays)->values();
    $windows = ['today' => 'امروز', 'tomorrow' => 'فردا', '3' => '۳ روز آینده', '7' => '۷ روز آینده'];
@endphp

<section aria-label="اکانت‌های VPN">
    <x-dashboard.panel title="اکانت‌های VPN" :subtitle="'وضعیت سرویس‌ها و انقضا — ساخته‌شده در بازه: ' . number_format($accounts['created_period'])" icon="accounts">
        <x-slot:actions>
            <a href="{{ route('admin.accounts.list') }}" wire:navigate class="dash-panel-link">
                همه اکانت‌ها <x-dashboard.icon name="arrow-left" style="width:.75rem;height:.75rem" />
            </a>
        </x-slot:actions>

        <div class="dash-stats">
            <x-dashboard.stat label="کل اکانت‌ها" :value="number_format($accounts['total'])" />
            <x-dashboard.stat label="فعال" :value="number_format($accounts['active'])" tone="success" />
            <x-dashboard.stat label="منقضی" :value="number_format($accounts['expired'])" :tone="$accounts['expired'] > 0 ? 'warning' : null" />
            <x-dashboard.stat label="در آستانه انقضا (۷ روز)" :value="number_format($accounts['expiring']['next7'])" :tone="$accounts['expiring']['next7'] > 0 ? 'warning' : 'success'" />
        </div>

        <div class="dash-protocols">
            @forelse ($accounts['protocols'] as $protocol)
                <div class="dash-protocol">
                    <div class="dash-protocol-top">
                        <strong>{{ $protocol['label'] }}</strong>
                        <span>{{ number_format($protocol['count']) }} <small>({{ $protocol['percent'] }}٪)</small></span>
                    </div>
                    <div class="dash-protocol-track">
                        <i style="width: {{ max(2, $protocol['percent']) }}%"></i>
                    </div>
                </div>
            @empty
                <p class="dash-note">اکانتی برای تفکیک پروتکل ثبت نشده است.</p>
            @endforelse
        </div>

        <div class="dash-subhead">
            <div class="dash-tabs" role="group" aria-label="نمایش لیست">
                <button type="button" class="dash-tab" wire:click="setAccountView('expiring')" aria-pressed="{{ $accountView === 'expiring' ? 'true' : 'false' }}">در آستانه انقضا</button>
                <button type="button" class="dash-tab" wire:click="setAccountView('expired')" aria-pressed="{{ $accountView === 'expired' ? 'true' : 'false' }}">منقضی اما فعال ({{ number_format($accounts['expiring']['expired_recent']) }})</button>
            </div>

            @if ($accountView === 'expiring')
                <div class="dash-tabs" role="group" aria-label="بازه انقضا">
                    @foreach ($windows as $key => $label)
                        <button type="button" class="dash-tab" wire:click="setExpiryWindow('{{ $key }}')" aria-pressed="{{ $expiryWindow === $key ? 'true' : 'false' }}">{{ $label }}</button>
                    @endforeach
                </div>
            @endif
        </div>

        @if ($rows->isEmpty())
            <x-dashboard.empty
                :title="$accountView === 'expired' ? 'اکانت منقضیِ فعالی وجود ندارد' : 'اکانتی در این بازه منقضی نمی‌شود'"
                :description="$accountView === 'expired'
                    ? 'همه اکانت‌های منقضی غیرفعال شده‌اند؛ وضعیت سالم است.'
                    : 'با توجه به داده فعلی، اکانت فعالی در بازه انتخابی به پایان اعتبار نمی‌رسد.'"
                icon="check" />
        @else
            <div class="dash-desktop-only dash-table-wrap">
                <table class="dash-table">
                    <thead>
                        <tr>
                            <th>یوزرنیم</th>
                            <th>پروتکل</th>
                            <th>مشتری / نماینده</th>
                            <th>سرور</th>
                            <th>تاریخ انقضا</th>
                            <th>باقی‌مانده</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($rows as $row)
                            <tr wire:key="expiring-account-{{ $row['id'] }}">
                                <td class="strong" dir="ltr">{{ $row['username'] }}</td>
                                <td>{{ $row['protocol'] }}</td>
                                <td>{{ $row['owner'] }}</td>
                                <td class="muted">{{ $row['server'] ?? '—' }}</td>
                                <td class="num muted">{{ \Morilog\Jalali\Jalalian::fromCarbon($row['expire_date'])->format('Y/m/d H:i') }}</td>
                                <td class="num {{ $row['days_left'] <= 1 ? 'text-rose-300' : 'text-amber-300' }}">
                                    {{ $row['days_left'] < 0 ? 'منقضی' : ($row['days_left'] === 0 ? 'امروز' : $row['days_left'] . ' روز') }}
                                </td>
                                <td>
                                    <a href="{{ route('admin.accounts.show', ['id' => $row['id']]) }}" wire:navigate class="dash-alert-link">مشاهده</a>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <div class="dash-mobile-only dash-mobile-list">
                @foreach ($rows as $row)
                    <div class="dash-mobile-row" wire:key="expiring-account-m-{{ $row['id'] }}">
                        <div class="dash-mobile-row-main">
                            <strong dir="ltr">{{ $row['username'] }}</strong>
                            <small>{{ $row['protocol'] }} · {{ $row['owner'] }}</small>
                            <small>{{ $row['server'] ?? 'سرور نامشخص' }}</small>
                        </div>
                        <div class="dash-mobile-row-side">
                            <strong class="{{ $row['days_left'] <= 1 ? 'text-rose-300' : 'text-amber-300' }}">
                                {{ $row['days_left'] < 0 ? 'منقضی' : ($row['days_left'] === 0 ? 'امروز' : $row['days_left'] . ' روز') }}
                            </strong>
                            <small>{{ \Morilog\Jalali\Jalalian::fromCarbon($row['expire_date'])->format('m/d') }}</small>
                        </div>
                    </div>
                @endforeach
            </div>

            <p class="dash-note">
                <x-dashboard.icon name="info" />
                «منقضی اما فعال» یعنی تاریخ پایان گذشته ولی سرویس هنوز فعال است. نمایندگان موظف‌اند این موارد را تمدید یا غیرفعال کنند.
            </p>
        @endif
    </x-dashboard.panel>
</section>
