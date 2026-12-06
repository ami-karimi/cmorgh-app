@props(['alert'])
<article {{ $attributes->merge(['class' => 'dash-alert dash-alert--' . $alert['severity']]) }}>
    <div class="dash-alert-top">
        <span class="dash-alert-title">
            <x-dashboard.icon :name="$alert['severity'] === 'critical' ? 'alert' : ($alert['severity'] === 'high' ? 'alert' : 'info')" />
            {{ $alert['title'] }}
        </span>
        <span class="dash-alert-count" title="{{ $alert['severity_label'] }}">{{ number_format($alert['count']) }}</span>
    </div>
    <p class="dash-alert-desc">{{ $alert['description'] }}</p>
    @if (! empty($alert['items']))
        <ul class="dash-alert-items">
            @foreach (array_slice($alert['items'], 0, 3) as $item)
                <li>{{ $item }}</li>
            @endforeach
        </ul>
    @endif
    <div class="dash-alert-foot">
        <span>
            @if ($alert['detected_at'])
                <x-dashboard.icon name="clock" class="inline" style="width:.7rem;height:.7rem" />
                {{ \Morilog\Jalali\Jalalian::fromCarbon($alert['detected_at'])->ago() }}
            @else
                {{ $alert['severity_label'] }}
            @endif
        </span>
        @if ($alert['action_url'])
            <a href="{{ $alert['action_url'] }}" wire:navigate class="dash-alert-link">
                {{ $alert['action_label'] ?? 'مشاهده' }}
                <x-dashboard.icon name="arrow-left" style="width:.7rem;height:.7rem" />
            </a>
        @endif
    </div>
</article>
