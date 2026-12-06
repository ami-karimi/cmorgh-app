@php
    $servers = $payload['metrics']['servers'];
    $statusTone = ['online' => 'success', 'offline' => 'danger', 'unknown' => 'warning'];
    $statusLabel = ['online' => 'سالم', 'offline' => 'بدون پاسخ', 'unknown' => 'نامشخص'];
    $checkTone = ['completed' => 'success', 'failed' => 'danger', 'running' => 'info', 'pending' => 'muted'];
@endphp

<section aria-label="سلامت سرورها">
    <x-dashboard.panel title="سلامت سرورها و نودها" subtitle="پایش زنده از API مدیریتی روترها (CPU، RAM، دیسک)" icon="server">
        <x-slot:actions>
            <a href="{{ route('admin.nas.list') }}" wire:navigate class="dash-panel-link">
                مدیریت سرورها <x-dashboard.icon name="arrow-left" style="width:.75rem;height:.75rem" />
            </a>
        </x-slot:actions>

        <div class="dash-stats">
            <x-dashboard.stat label="کل نودها" :value="number_format($servers['total'])" />
            <x-dashboard.stat label="سالم (پاسخ API)" :value="number_format($servers['online'])" tone="success" />
            <x-dashboard.stat label="بدون پاسخ" :value="number_format($servers['offline'])" :tone="$servers['offline'] > 0 ? 'danger' : null" />
            <x-dashboard.stat label="نامشخص / بدون پایش" :value="number_format($servers['unknown'])" :tone="$servers['unknown'] > 0 ? 'warning' : null" />
        </div>

        <p class="dash-note">
            <x-dashboard.icon name="info" />
            @if ($servers['monitor_collected_at'])
                داده منابع از {{ number_format($servers['monitoring_configured']) }} نود دارای API در
                {{ \Morilog\Jalali\Jalalian::fromCarbon($servers['monitor_collected_at'])->format('H:i') }}
                خوانده شده است ({{ number_format($servers['monitor_duration_ms']) }} میلی‌ثانیه).
                نودهای بدون API یا با خطای احراز هویت به‌عنوان «نامشخص» نمایش داده می‌شوند، نه سالم.
            @else
                پایش زنده در حال حاضر داده‌ای برنگردانده است؛ وضعیت اتصال نودها «نامشخص» است و هیچ عدد ساختگی نمایش داده نمی‌شود.
            @endif
        </p>

        <div class="dash-desktop-only dash-table-wrap">
            <table class="dash-table">
                <thead>
                    <tr>
                        <th>نود</th>
                        <th>موقعیت</th>
                        <th>پروتکل</th>
                        <th>اتصال</th>
                        <th>CPU</th>
                        <th>RAM</th>
                        <th>دیسک</th>
                        <th>اکانت</th>
                        <th>نشست</th>
                        <th>مغایرت</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($servers['rows'] as $server)
                        <tr wire:key="server-row-{{ $server['id'] }}">
                            <td>
                                <span class="strong">{{ $server['name'] }}</span>
                                <div class="muted" dir="ltr">{{ $server['ip'] }}</div>
                            </td>
                            <td class="muted">{{ $server['location'] }}</td>
                            <td class="muted">{{ $server['protocols'] ? implode(' · ', $server['protocols']) : '—' }}</td>
                            <td>
                                <x-dashboard.status :tone="$statusTone[$server['status']] ?? 'muted'" :label="$statusLabel[$server['status']] ?? 'نامشخص'" />
                                @if (! $server['enabled'])
                                    <div class="muted">غیرفعال</div>
                                @endif
                            </td>
                            <td><x-dashboard.meter :value="$server['cpu']" label="CPU" /></td>
                            <td><x-dashboard.meter :value="$server['memory']" label="RAM" /></td>
                            <td><x-dashboard.meter :value="$server['disk']" label="Disk" /></td>
                            <td class="num">{{ number_format($server['accounts']) }}</td>
                            <td class="num">{{ number_format($server['online_sessions']) }}</td>
                            <td class="num {{ $server['open_issues'] > 0 ? 'text-amber-300' : 'muted' }}">
                                {{ $server['open_issues'] > 0 ? number_format($server['open_issues']) : '—' }}
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        <div class="dash-mobile-only dash-mobile-list">
            @foreach ($servers['rows'] as $server)
                <div class="dash-mobile-row" wire:key="server-m-{{ $server['id'] }}">
                    <div class="dash-mobile-row-main">
                        <strong>{{ $server['name'] }}</strong>
                        <small>{{ $server['location'] }} · {{ $server['protocols'] ? implode(' / ', $server['protocols']) : 'بدون پروتکل' }}</small>
                        <small>
                            <x-dashboard.status :tone="$statusTone[$server['status']] ?? 'muted'" :label="$statusLabel[$server['status']] ?? 'نامشخص'" />
                            @if ($server['cpu'] !== null)
                                CPU {{ $server['cpu'] }}٪ · RAM {{ $server['memory'] }}٪
                            @endif
                        </small>
                    </div>
                    <div class="dash-mobile-row-side">
                        <strong>{{ number_format($server['accounts']) }}</strong>
                        <small>اکانت</small>
                    </div>
                </div>
            @endforeach
        </div>

        <div class="dash-grid dash-grid--3" style="margin-top:.8rem">
            <div class="dash-subpanel">
                <h4 class="dash-subpanel-title">وضعیت سرویس‌ها</h4>
                @forelse ($servers['services'] as $service)
                    <div class="dash-line">
                        <span>{{ $service['name'] }}</span>
                        <x-dashboard.status :tone="$service['status'] === 'operational' ? 'success' : ($service['status'] === 'degraded' ? 'warning' : 'danger')"
                                            :label="$service['status'] === 'operational' ? 'عملیاتی' : ($service['status'] === 'degraded' ? 'کاهش کیفیت' : 'قطعی')" />
                    </div>
                @empty
                    <p class="dash-note">وضعیت سرویس‌ها (L2TP/OpenVPN/WireGuard) توسط مدیریت ثبت نشده است.</p>
                @endforelse
            </div>

            <div class="dash-subpanel">
                <h4 class="dash-subpanel-title">آخرین بررسی سلامت</h4>
                @forelse ($servers['checks'] as $check)
                    <div class="dash-line">
                        <span>{{ $check['service'] }}</span>
                        <x-dashboard.status :tone="$checkTone[$check['status']] ?? 'muted'" :label="$check['status'] === 'completed' ? 'موفق' : ($check['status'] === 'failed' ? 'ناموفق' : $check['status'])" />
                    </div>
                @empty
                    <p class="dash-note">بررسی سلامت هنوز اجرا نشده است.</p>
                @endforelse
            </div>

            <div class="dash-subpanel">
                <h4 class="dash-subpanel-title">مغایرت‌های باز</h4>
                <p class="dash-line">
                    <span>موارد ناسازگار</span>
                    <strong class="{{ $servers['issues_total'] > 0 ? 'text-amber-300' : 'text-emerald-300' }}">{{ number_format($servers['issues_total']) }}</strong>
                </p>
                <p class="dash-line">
                    <span>آخرین بررسی</span>
                    <span class="muted">{{ $servers['last_check_at'] ? \Morilog\Jalali\Jalalian::fromCarbon($servers['last_check_at'])->format('Y/m/d H:i') : 'ثبت نشده' }}</span>
                </p>
                <a href="{{ route('admin.system.check') }}" wire:navigate class="dash-panel-link">اجرای بررسی سیستم</a>
            </div>
        </div>
    </x-dashboard.panel>
</section>
