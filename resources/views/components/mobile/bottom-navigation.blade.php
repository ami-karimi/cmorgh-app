@props(['navigation', 'badges' => []])
@php
    $items = $navigation['items'] ?? [];
    $faDigits = ['۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹'];
    $fa = fn ($value) => str_replace(range(0, 9), $faDigits, (string) $value);
@endphp
@if(count($items) > 0)
<nav class="m-bottom-nav" style="--m-nav-count: {{ count($items) }}" aria-label="{{ $navigation['label'] ?? 'ناوبری موبایل' }}">
    @foreach($items as $item)
        @php
            $count = (int) ($badges[$item['badge'] ?? ''] ?? 0);
            $label = $item['label'] . ($count > 0 ? '، ' . $fa($count) . ' مورد جدید' : '');
            $classes = ['m-nav-item'];
            if ($item['center'] ?? false) $classes[] = 'm-nav-item--primary';
            if ($item['active'] ?? false) $classes[] = 'is-active';
        @endphp

        @if(($item['type'] ?? 'link') === 'link')
            <a href="{{ $item['url'] }}"
               wire:navigate
               class="{{ implode(' ', $classes) }}"
               @if($item['active'] ?? false) aria-current="page" @endif
               aria-label="{{ $label }}">
                <span class="m-nav-icon">
                    <x-ui.icon :name="$item['icon']" />
                    <x-mobile.navigation-badge :count="$count" />
                </span>
                <span class="m-nav-label">{{ $item['label'] }}</span>
            </a>
        @elseif(($item['type'] ?? 'link') === 'action')
            <button type="button"
                    class="{{ implode(' ', $classes) }}"
                    aria-label="{{ $label }}"
                    aria-haspopup="dialog"
                    aria-controls="admin-sidebar"
                    @click="$dispatch('{{ $item['event'] }}')">
                <span class="m-nav-icon">
                    <x-ui.icon :name="$item['icon']" />
                    <x-mobile.navigation-badge :count="$count" />
                </span>
                <span class="m-nav-label">{{ $item['label'] }}</span>
            </button>
        @else
            <button type="button"
                    class="{{ implode(' ', $classes) }}"
                    aria-label="{{ $label }}"
                    aria-haspopup="dialog"
                    @click="$dispatch('mobile-sheet:open', { name: '{{ $item['sheet'] }}' })">
                <span class="m-nav-icon">
                    <x-ui.icon :name="$item['icon']" />
                    <x-mobile.navigation-badge :count="$count" />
                </span>
                <span class="m-nav-label">{{ $item['label'] }}</span>
            </button>
        @endif
    @endforeach
</nav>
@endif
