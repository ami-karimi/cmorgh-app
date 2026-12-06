@php
    $navigation = \App\Mobile\MobileNavigation::for(auth()->user());
    $badges = \App\Mobile\MobileNavigationBadges::for(auth()->user());
@endphp
@if($navigation && $navigation['role'] === \App\Mobile\MobileNavigation::ROLE_ADMIN)
    @unless(request()->routeIs('admin.accounts.create'))
        <x-mobile.bottom-navigation :navigation="$navigation" :badges="$badges" />
        <x-mobile.more-menu :menu="$navigation['more']" :badges="$badges" />
        <x-mobile.bottom-sheet name="agent-topup" title="افزایش موجودی نماینده" subtitle="انتخاب نماینده، مبلغ و تأیید نهایی" icon="wallet">
            <livewire:admin.agent-top-up />
        </x-mobile.bottom-sheet>
    @endunless
@endif
