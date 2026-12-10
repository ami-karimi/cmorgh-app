@php
    $navigation = \App\Mobile\MobileNavigation::for(auth()->user());
    $badges = \App\Mobile\MobileNavigationBadges::for(auth()->user());
@endphp
@if($navigation && $navigation['role'] === \App\Mobile\MobileNavigation::ROLE_ADMIN)
    @unless(request()->routeIs('admin.accounts.create'))
        {{-- Quick layer only: "بیشتر" opens the same drawer the desktop sidebar renders. --}}
        <x-mobile.bottom-navigation :navigation="$navigation" :badges="$badges" />
    @endunless

    {{-- Kept on every admin page so the drawer quick action always has a target. --}}
    <x-mobile.bottom-sheet name="agent-topup" title="افزایش موجودی نماینده" subtitle="انتخاب نماینده، مبلغ و تأیید نهایی" icon="wallet">
        <livewire:admin.agent-top-up />
    </x-mobile.bottom-sheet>
@endif
