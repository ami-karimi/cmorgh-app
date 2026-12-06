@php
    $icons = ['created' => 'plus', 'renew' => 'renew', 'charge' => 'money', 'enabled' => 'check', 'disabled' => 'trash', 'deleted' => 'trash', 'password' => 'key', 'expired' => 'clock', 'plan' => 'accounts', 'info' => 'activity'];
@endphp

<div class="dash-grid dash-grid--sidebar">
    <x-dashboard.panel title="آخرین فعالیت‌های سیستم" subtitle="رخدادهای واقعی ثبت‌شده در پنل" icon="activity">
        <x-slot:actions>
            <a href="{{ route('admin.accounts.logs') }}" wire:navigate class="dash-panel-link">
                همه رخدادها <x-dashboard.icon name="arrow-left" style="width:.75rem;height:.75rem" />
            </a>
        </x-slot:actions>

        @if (empty($payload['metrics']['activity']))
            <x-dashboard.empty title="رخدادی ثبت نشده است" description="با ایجاد یا ویرایش اکانت‌ها، فعالیت‌ها اینجا نمایش داده می‌شوند." icon="activity" tone="muted" />
        @else
            <ul class="dash-feed">
                @foreach ($payload['metrics']['activity'] as $event)
                    <li wire:key="activity-{{ $event['id'] }}">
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
                                    <a href="{{ route('admin.accounts.show', ['id' => $event['account_id']]) }}" wire:navigate>مشاهده اکانت</a>
                                @endif
                            </div>
                        </div>
                    </li>
                @endforeach
            </ul>
        @endif
    </x-dashboard.panel>

    <x-dashboard.panel title="دسترسی سریع" subtitle="عملیات پرتکرار پنل مدیریت" icon="sparkles">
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
