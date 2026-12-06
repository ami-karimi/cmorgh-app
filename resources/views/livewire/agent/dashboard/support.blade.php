@php
    $support = $payload['metrics']['support'];
@endphp

<section aria-label="تیکت‌های پشتیبانی">
    <x-dashboard.panel title="تیکت‌های پشتیبانی" :subtitle="'تیکت‌های شما — بسته‌شده در بازه: ' . number_format($support['closed_period'])" icon="ticket">
        <x-slot:actions>
            <a href="{{ route('support.index') }}" wire:navigate class="dash-panel-link">
                مرکز پشتیبانی <x-dashboard.icon name="arrow-left" style="width:.75rem;height:.75rem" />
            </a>
        </x-slot:actions>

        <div class="dash-stats">
            <x-dashboard.stat label="تیکت باز" :value="number_format($support['open'])" />
            <x-dashboard.stat label="منتظر پاسخ پشتیبانی" :value="number_format($support['waiting_support'])" :tone="$support['waiting_support'] > 0 ? 'warning' : null" />
            <x-dashboard.stat label="منتظر پاسخ شما" :value="number_format($support['waiting_customer'])" :tone="$support['waiting_customer'] > 0 ? 'danger' : 'success'" />
            <x-dashboard.stat label="بسته‌شده در بازه" :value="number_format($support['closed_period'])" />
        </div>

        @if (empty($support['urgent']))
            <x-dashboard.empty title="تیکت بازی ندارید" description="در صورت بروز مشکل، از مرکز پشتیبانی تیکت جدید ثبت کنید." icon="ticket" />
        @else
            <div class="dash-mobile-list">
                @foreach ($support['urgent'] as $ticket)
                    <div class="dash-mobile-row" wire:key="agent-ticket-{{ $ticket['id'] }}">
                        <div class="dash-mobile-row-main">
                            <strong>{{ $ticket['subject'] }}</strong>
                            <small>{{ $ticket['number'] }} · {{ $ticket['status_label'] }}</small>
                        </div>
                        <div class="dash-mobile-row-side">
                            <x-dashboard.status :tone="$ticket['needs_support'] ? 'warning' : 'info'" :label="$ticket['priority'] === 'high' ? 'اولویت بالا' : 'عادی'" />
                            <small style="margin-top:.25rem">{{ $ticket['waiting_hours'] > 0 ? $ticket['waiting_hours'] . ' ساعت' : 'کمتر از ۱ ساعت' }}</small>
                        </div>
                    </div>
                @endforeach
            </div>
        @endif
    </x-dashboard.panel>
</section>
