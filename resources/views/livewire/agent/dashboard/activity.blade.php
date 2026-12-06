@php
    $icons = ['created' => 'plus', 'renew' => 'renew', 'charge' => 'money', 'enabled' => 'check', 'disabled' => 'trash', 'deleted' => 'trash', 'password' => 'key', 'expired' => 'clock', 'plan' => 'accounts', 'info' => 'activity'];
@endphp

<section aria-label="فعالیت‌های اخیر">
    <x-dashboard.panel title="آخرین فعالیت‌های شما" subtitle="رخدادهای ثبت‌شده روی اکانت‌های شما" icon="activity">
        @if (empty($payload['metrics']['activity']))
            <x-dashboard.empty title="رخدادی ثبت نشده است" description="با صدور یا تمدید سرویس، فعالیت‌ها اینجا نمایش داده می‌شوند." icon="activity" tone="muted" />
        @else
            <ul class="dash-feed">
                @foreach ($payload['metrics']['activity'] as $event)
                    <li wire:key="agent-activity-{{ $event['id'] }}">
                        <span class="dash-feed-icon dash-feed-icon--{{ $event['kind'] }}">
                            <x-dashboard.icon :name="$icons[$event['kind']] ?? 'activity'" />
                        </span>
                        <div class="dash-feed-body">
                            <p class="dash-feed-text">{{ \Illuminate\Support\Str::limit($event['content'], 90) }}</p>
                            <div class="dash-feed-meta">
                                <span>{{ $event['actor'] }}</span>
                                <span aria-hidden="true">·</span>
                                <span>{{ $event['at'] ? \Morilog\Jalali\Jalalian::fromCarbon($event['at'])->format('Y/m/d H:i') : '—' }}</span>
                                @if ($event['account_id'])
                                    <span aria-hidden="true">·</span>
                                    <a href="{{ route('reseller.accounts.show', ['id' => $event['account_id']]) }}" wire:navigate>مشاهده سرویس</a>
                                @endif
                            </div>
                        </div>
                    </li>
                @endforeach
            </ul>
        @endif
    </x-dashboard.panel>
</section>
