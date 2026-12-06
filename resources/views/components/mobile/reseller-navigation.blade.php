@php
    $navigation = \App\Mobile\MobileNavigation::for(auth()->user());
    $badges = \App\Mobile\MobileNavigationBadges::for(auth()->user());
@endphp
@if($navigation && $navigation['role'] === \App\Mobile\MobileNavigation::ROLE_RESELLER)
    @unless(request()->routeIs('reseller.accounts.create'))
        <x-mobile.bottom-navigation :navigation="$navigation" :badges="$badges" />
        <x-mobile.more-menu :menu="$navigation['more']" :badges="$badges" />
    @endunless
@endif
