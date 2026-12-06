@props(['label', 'value', 'unit' => null, 'tone' => null])
<div {{ $attributes->merge(['class' => 'dash-stat' . ($tone ? ' dash-stat--' . $tone : '')]) }}>
    <span>{{ $label }}</span>
    <strong>{{ $value }}@if ($unit)<small> {{ $unit }}</small>@endif</strong>
</div>
