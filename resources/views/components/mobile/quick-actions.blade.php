@props(['role' => null])
@php
    $role = $role ?: \App\Mobile\MobileNavigation::roleFor(auth()->user());
    $actions = $role ? \App\Mobile\MobileNavigation::quickActions($role) : [];
    $badges = \App\Mobile\MobileNavigationBadges::for(auth()->user());
    $faDigits = ['۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹'];
    $fa = fn ($value) => str_replace(range(0, 9), $faDigits, (string) $value);
@endphp
@if(count($actions) > 0)
<section {{ $attributes->class(['m-quick-actions']) }} aria-label="دسترسی سریع" x-data>
    <div class="m-quick-head">
        <h2>دسترسی سریع</h2>
        <span>عملیات پرتکرار، یک لمس دورتر</span>
    </div>
    <div class="m-quick-grid">
        @foreach($actions as $action)
            @php
                $count = (int) ($badges[$action['badge'] ?? ''] ?? 0);
                $active = isset($action['match']) && request()->routeIs(...$action['match']);
            @endphp
            @if(!empty($action['url']))
                <a href="{{ $action['url'] }}"
                   wire:navigate
                   class="m-quick {{ $active ? 'is-active' : '' }} m-quick--{{ $action['tone'] ?? 'brand' }}"
                   aria-label="{{ $action['label'] }}{{ $count > 0 ? '، ' . $fa($count) . ' مورد جدید' : '' }}">
                    <span class="m-quick-icon"><x-ui.icon :name="$action['icon'] ?? 'sparkles'" /></span>
                    <span class="m-quick-label">{{ $action['label'] }}</span>
                    <x-mobile.navigation-badge :count="$count" />
                </a>
            @else
                <button type="button"
                        class="m-quick m-quick--{{ $action['tone'] ?? 'brand' }}"
                        aria-haspopup="dialog"
                        aria-label="{{ $action['label'] }}"
                        @click="$dispatch('mobile-sheet:open', { name: '{{ $action['sheet'] }}' })">
                    <span class="m-quick-icon"><x-ui.icon :name="$action['icon'] ?? 'sparkles'" /></span>
                    <span class="m-quick-label">{{ $action['label'] }}</span>
                    <x-mobile.navigation-badge :count="$count" />
                </button>
            @endif
        @endforeach
    </div>
</section>
@endif
