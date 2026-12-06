@php
    $navigation = \App\Mobile\MobileNavigation::for(auth()->user());
    $badges = \App\Mobile\MobileNavigationBadges::for(auth()->user());
@endphp
@if($navigation && $navigation['role'] === \App\Mobile\MobileNavigation::ROLE_CUSTOMER)
    <x-mobile.bottom-navigation :navigation="$navigation" :badges="$badges" />
    <x-mobile.more-menu :menu="$navigation['more']" :badges="$badges" />
@endif
