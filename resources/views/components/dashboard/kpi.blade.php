@props(['kpi'])
@php
    $value = $kpi['value'];
    $formatted = $value === null ? '—' : number_format((float) $value);
    $delta = $kpi['delta'];
    $improving = $delta !== null && ($delta >= 0) === (bool) $kpi['positive_is_good'];
    $tone = $kpi['tone'] ?? null;
    $deltaClass = $delta === null ? 'dash-delta--flat' : (abs($delta) < 0.1 ? 'dash-delta--flat' : ($improving ? 'dash-delta--up' : 'dash-delta--down'));
@endphp
<div {{ $attributes->merge(['class' => 'dash-kpi' . ($tone ? ' dash-kpi--' . $tone : '')]) }}>
    <div class="dash-kpi-top">
        <span class="dash-kpi-label">{{ $kpi['label'] }}</span>
        <span class="dash-kpi-icon"><x-dashboard.icon :name="$kpi['key']" /></span>
    </div>
    <div class="dash-kpi-value">
        {{ $formatted }}@if ($kpi['format'] === 'currency' && $value !== null)<small>تومان</small>@endif
    </div>
    <div class="dash-kpi-foot">
        @if ($delta !== null)
            <span class="dash-delta {{ $deltaClass }}" title="مقایسه با دوره قبل">
                {{ $delta > 0 ? '+' : '' }}{{ number_format($delta, 1) }}٪
            </span>
        @endif
        <span>{{ $kpi['hint'] }}</span>
    </div>
</div>
