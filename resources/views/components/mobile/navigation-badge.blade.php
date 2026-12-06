@props(['count' => 0])
@php
    $count = (int) $count;
    $fa = str_replace(range(0, 9), ['۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹'], (string) $count);
@endphp
@if($count > 0)
    <span {{ $attributes->class(['m-nav-badge']) }} aria-hidden="true">{{ $count > 99 ? '۹۹+' : $fa }}</span>
@endif
