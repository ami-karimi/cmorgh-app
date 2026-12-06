@props(['menu', 'badges' => []])
@php
    $faDigits = ['۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹'];
    $fa = fn ($value) => str_replace(range(0, 9), $faDigits, (string) $value);
@endphp
<x-mobile.bottom-sheet :name="$menu['sheet']" :title="$menu['title']" :subtitle="$menu['subtitle']">
    @if(!empty($menu['profile']))
        <div class="m-sheet-profile">
            <span class="m-sheet-avatar" aria-hidden="true">{{ $menu['profile']['initial'] }}</span>
            <div class="min-w-0 flex-1">
                <strong class="m-sheet-profile-name">{{ $menu['profile']['name'] }}</strong>
                <span class="m-sheet-profile-meta">{{ $menu['profile']['role'] }}@if($menu['profile']['phone'] !== '') · <span dir="ltr">{{ $menu['profile']['phone'] }}</span>@endif</span>
            </div>
            <x-ui.icon name="shield" class="m-sheet-profile-icon" />
        </div>
    @endif

    <x-mobile.action-sheet :actions="$menu['actions'] ?? []" :badges="$badges" />

    @foreach($menu['groups'] ?? [] as $group)
        <section class="m-sheet-group">
            <h3 class="m-sheet-group-title">{{ $group['label'] }}</h3>
            <div class="m-sheet-links">
                @foreach($group['items'] as $link)
                    @php $count = (int) ($badges[$link['badge'] ?? ''] ?? 0); @endphp
                    <a href="{{ $link['url'] }}"
                       wire:navigate
                       class="m-sheet-link {{ (isset($link['match']) && request()->routeIs(...$link['match'])) ? 'is-active' : '' }}"
                       @click="$dispatch('mobile-sheet:close', { name: '{{ $menu['sheet'] }}' })">
                        <span class="m-sheet-link-icon"><x-ui.icon :name="$link['icon'] ?? 'arrow'" /></span>
                        <span class="m-sheet-link-label">{{ $link['label'] }}</span>
                        @if($count > 0)<span class="m-sheet-count">{{ $count > 99 ? '۹۹+' : $fa($count) }}</span>@endif
                    </a>
                @endforeach
            </div>
        </section>
    @endforeach

    @if(!empty($menu['logout']))
        <form method="POST" action="{{ route($menu['logout']['route']) }}" class="m-sheet-logout" onsubmit="return confirm('آیا برای خروج از حساب کاربری مطمئن هستید؟');">
            @csrf
            <button type="submit">
                <x-ui.icon name="logout" />
                {{ $menu['logout']['label'] }}
            </button>
        </form>
    @endif
</x-mobile.bottom-sheet>
