@props(['tone' => 'muted', 'label', 'dot' => true])
<span {{ $attributes->merge(['class' => 'dash-pill dash-pill--' . $tone]) }}>
    @if ($dot)<i class="dash-dot"></i>@endif
    {{ $label }}
</span>
