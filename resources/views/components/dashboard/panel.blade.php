@props(['title', 'subtitle' => null, 'icon' => 'sparkles', 'flush' => false])
<section {{ $attributes->merge(['class' => 'dash-panel']) }}>
    <div class="dash-panel-head">
        <div>
            <h3 class="dash-panel-title"><x-dashboard.icon :name="$icon" />{{ $title }}</h3>
            @if ($subtitle)
                <p class="dash-panel-sub">{{ $subtitle }}</p>
            @endif
        </div>
        @isset($actions)
            <div>{{ $actions }}</div>
        @endisset
    </div>
    <div class="dash-panel-body {{ $flush ? 'dash-panel-body--flush' : '' }}">
        {{ $slot }}
    </div>
</section>
