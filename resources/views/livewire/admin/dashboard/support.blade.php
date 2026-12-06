@php
    $support = $payload['metrics']['support'];
@endphp

<section class="dash-grid" aria-label="مرکز پشتیبانی">
    <x-dashboard.panel title="مرکز پشتیبانی" :subtitle="'وضعیت تیکت‌ها — بسته‌شده در بازه: ' . number_format($support['closed_period'])" icon="ticket">
        <x-slot:actions>
            <a href="{{ route('admin.support') }}" wire:navigate class="dash-panel-link">
                مدیریت پشتیبانی <x-dashboard.icon name="arrow-left" style="width:.75rem;height:.75rem" />
            </a>
        </x-slot:actions>

        <div class="dash-stats">
            <x-dashboard.stat label="تیکت باز" :value="number_format($support['open'])" />
            <x-dashboard.stat label="تیکت جدید" :value="number_format($support['new'])" :tone="$support['new'] > 0 ? 'warning' : null" />
            <x-dashboard.stat label="منتظر پاسخ پشتیبانی" :value="number_format($support['waiting_support'])" :tone="$support['waiting_support'] > 0 ? 'danger' : null" />
            <x-dashboard.stat label="منتظر پاسخ مشتری" :value="number_format($support['waiting_customer'])" />
            <x-dashboard.stat label="اولویت بالا" :value="number_format($support['high_priority'])" :tone="$support['high_priority'] > 0 ? 'warning' : null" />
            <x-dashboard.stat :label="'بیش از ' . $support['sla_hours'] . ' ساعت بی‌پاسخ'" :value="number_format($support['sla_breached'])" :tone="$support['sla_breached'] > 0 ? 'danger' : 'success'" />
            <x-dashboard.stat label="بسته‌شده در بازه" :value="number_format($support['closed_period'])" tone="success" />
            <x-dashboard.stat label="کل تیکت‌ها" :value="number_format($support['total'])" />
        </div>

        @if (empty($support['urgent']))
            <x-dashboard.empty title="تیکت بازی وجود ندارد" description="همه تیکت‌های سیستم بسته یا حل شده‌اند؛ وضعیت پشتیبانی سالم است." icon="check" />
        @else
            <div class="dash-desktop-only dash-table-wrap">
                <table class="dash-table">
                    <thead>
                        <tr>
                            <th>شماره</th>
                            <th>موضوع</th>
                            <th>مشتری</th>
                            <th>اولویت</th>
                            <th>وضعیت</th>
                            <th>انتظار</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($support['urgent'] as $ticket)
                            <tr wire:key="support-ticket-{{ $ticket['id'] }}">
                                <td class="num muted" dir="ltr">{{ $ticket['number'] }}</td>
                                <td class="strong">{{ \Illuminate\Support\Str::limit($ticket['subject'], 42) }}</td>
                                <td>
                                    {{ $ticket['customer'] }}
                                    <div class="muted">{{ $ticket['customer_role'] === 'customer' ? 'مشتری' : 'نماینده' }}</div>
                                </td>
                                <td>
                                    <x-dashboard.status :tone="$ticket['priority'] === 'high' ? 'danger' : ($ticket['priority'] === 'low' ? 'muted' : 'info')"
                                                        :label="$ticket['priority'] === 'high' ? 'بالا' : ($ticket['priority'] === 'low' ? 'کم' : 'عادی')" />
                                </td>
                                <td>
                                    <x-dashboard.status :tone="$ticket['needs_support'] ? 'warning' : 'info'" :label="$ticket['status_label']" />
                                </td>
                                <td class="num {{ $ticket['overdue'] ? 'text-rose-300' : 'muted' }}">
                                    {{ $ticket['waiting_hours'] > 0 ? $ticket['waiting_hours'] . ' ساعت' : 'کمتر از ۱ ساعت' }}
                                </td>
                                <td>
                                    <a href="{{ route('admin.support') }}" wire:navigate class="dash-alert-link">پاسخ</a>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <div class="dash-mobile-only dash-mobile-list">
                @foreach ($support['urgent'] as $ticket)
                    <div class="dash-mobile-row" wire:key="support-ticket-m-{{ $ticket['id'] }}">
                        <div class="dash-mobile-row-main">
                            <strong>{{ \Illuminate\Support\Str::limit($ticket['subject'], 30) }}</strong>
                            <small>{{ $ticket['customer'] }} · {{ $ticket['number'] }}</small>
                        </div>
                        <div class="dash-mobile-row-side">
                            <x-dashboard.status :tone="$ticket['needs_support'] ? 'warning' : 'info'" :label="$ticket['status_label']" />
                            <small style="margin-top:.25rem">{{ $ticket['waiting_hours'] > 0 ? $ticket['waiting_hours'] . ' ساعت' : 'کمتر از ۱ ساعت' }}</small>
                        </div>
                    </div>
                @endforeach
            </div>
        @endif
    </x-dashboard.panel>
</section>
