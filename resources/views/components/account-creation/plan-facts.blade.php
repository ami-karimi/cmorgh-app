@props(['facts' => []])
@if (! empty($facts))
    <div class="acct-fact-strip">
        <div class="acct-fact"><span>حجم ترافیک</span><strong>{{ $facts['volume'] }}</strong></div>
        <div class="acct-fact"><span>مدت اعتبار</span><strong>{{ $facts['duration'] }}</strong></div>
        <div class="acct-fact"><span>اتصال هم‌زمان</span><strong>{{ $facts['connections'] }}</strong></div>
        <div class="acct-fact">
            <span>{{ $facts['speed'] ? 'محدودیت سرعت' : 'شروع اعتبار' }}</span>
            <strong>{{ $facts['speed'] ?: $facts['start_mode'] }}</strong>
        </div>
    </div>
@endif
