@props(['value' => null, 'label' => null])
@php
    $level = $value === null ? 'ok' : ($value >= 90 ? 'hot' : ($value >= 75 ? 'warn' : 'ok'));
@endphp
<div class="dash-meter" title="{{ $label ? $label . ': ' : '' }}{{ $value === null ? 'داده‌ای نیست' : $value . '٪' }}">
    <div class="dash-meter-track">
        <div class="dash-meter-fill dash-meter-fill--{{ $level }}" style="width: {{ $value === null ? 0 : max(4, min(100, $value)) }}%"></div>
    </div>
    <span>{{ $value === null ? '—' : $value . '٪' }}</span>
</div>
