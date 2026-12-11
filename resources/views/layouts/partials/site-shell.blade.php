@php
    $siteName = $brand_name ?? setting('SITE_TITLE', 'همراه سیمرغ');
    $siteLogo = $brand_logo ?? setting('SITE_LOGO');
    $accountRoute = match(auth()->user()?->role) {
        'admin', 'manager' => 'admin.dashboard',
        'agent', 'sub_agent' => 'reseller.dashboard',
        'customer' => 'customer.dashboard',
        default => 'login',
    };
    $supportLink = setting('TELEGRAM_SUPPORT');
@endphp
<!DOCTYPE html>
<html lang="fa" dir="rtl" class="dark">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#080f1d">
    <title>{{ $title ?? $siteName }}</title>
    <meta name="description" content="{{ $metaDescription ?? setting('SITE_DESCRIPTION', 'خرید و مدیریت سرویس VPN و V2Ray؛ تحویل خودکار، پنل کاربری و تمدید آنلاین.') }}">
    <meta property="og:type" content="website">
    <meta property="og:title" content="{{ $title ?? $siteName }}">
    <meta property="og:description" content="{{ $metaDescription ?? 'خرید سرویس VPN و V2Ray با تحویل خودکار و مدیریت آنلاین.' }}">
    <link rel="canonical" href="{{ url()->current() }}">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
</head>
<body class="ui-shell flex flex-col antialiased" x-data="{ mobileMenuOpen: false }" @keydown.escape.window="mobileMenuOpen = false">
<a href="#main-content" class="ui-skip-link">رفتن به محتوای اصلی</a>
<x-announcements.top-bar />
<header class="ui-header sticky top-0 z-50">
    <div class="ui-container flex h-[72px] items-center justify-between gap-3">
        <a href="{{ route('main') }}" wire:navigate aria-label="صفحه اصلی {{ $siteName }}" class="shrink-0"><x-ui.brand :name="$siteName" :logo="$siteLogo" /></a>

        <nav class="hidden lg:flex items-center gap-1" aria-label="منوی اصلی">
            <a href="{{ route('main') }}" wire:navigate class="ui-nav-link">صفحه اصلی</a>
            <a href="{{ route('store.index') }}" wire:navigate class="ui-nav-link" @if(request()->routeIs('store.*')) aria-current="page" @endif>خرید سرویس</a>
            <a href="{{ route('tutorials.index') }}" wire:navigate class="ui-nav-link" @if(request()->routeIs('tutorials.*')) aria-current="page" @endif>راهنمای اتصال</a>
            <a href="{{ route('store.index') }}#faq" class="ui-nav-link">سوالات متداول</a>
            @auth
                <a href="{{ route('support.index') }}" wire:navigate class="ui-nav-link">پشتیبانی</a>
            @endauth
        </nav>

        <div class="flex items-center gap-2">
            @auth
                <span class="hidden md:inline-flex items-center gap-1.5 rounded-xl border border-zinc-700/70 bg-zinc-900/60 px-3 py-2 text-[11px] font-bold text-zinc-300">
                    <svg class="w-3.5 h-3.5 text-emerald-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" d="M21 12V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2h10"/><path stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" d="M16 12h5m0 0v5m0-5l-6 6"/></svg>
                    {{ number_format((int) auth()->user()->balance) }} تومان
                </span>
                <a href="{{ route($accountRoute) }}" wire:navigate class="ui-button text-xs sm:text-sm">{{ auth()->user()->name ?: 'حساب کاربری' }}</a>
                <form method="POST" action="{{ route('logout') }}" class="hidden md:block">
                    @csrf
                    <button class="ui-icon-button" type="submit" aria-label="خروج از حساب">
                        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7"><path d="M9 5H5v14h4m5-12 5 5-5 5m-5-5h10"/></svg>
                    </button>
                </form>
            @else
                <a href="{{ route('login') }}" wire:navigate class="ui-button text-xs sm:text-sm">ورود / ثبت‌نام</a>
            @endauth
            <button type="button" class="ui-icon-button lg:hidden" @click="mobileMenuOpen = !mobileMenuOpen" :aria-expanded="mobileMenuOpen" aria-controls="site-mobile-menu" aria-label="منوی اصلی">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7"><path d="M4 6h16M4 12h16M4 18h16"/></svg>
            </button>
        </div>
    </div>
    <nav id="site-mobile-menu" x-show="mobileMenuOpen" x-cloak x-transition class="lg:hidden border-t border-zinc-800 ui-container py-3" aria-label="منوی موبایل">
        <a href="{{ route('main') }}" wire:navigate @click="mobileMenuOpen = false" class="ui-nav-link">صفحه اصلی</a>
        <a href="{{ route('store.index') }}" wire:navigate @click="mobileMenuOpen = false" class="ui-nav-link">خرید سرویس</a>
        <a href="{{ route('tutorials.index') }}" wire:navigate @click="mobileMenuOpen = false" class="ui-nav-link">راهنمای اتصال</a>
        <a href="{{ route('store.index') }}#faq" @click="mobileMenuOpen = false" class="ui-nav-link">سوالات متداول</a>
        @auth
            <a href="{{ route('support.index') }}" wire:navigate @click="mobileMenuOpen = false" class="ui-nav-link">پشتیبانی</a>
            <a href="{{ route($accountRoute) }}" wire:navigate @click="mobileMenuOpen = false" class="ui-nav-link">پنل کاربری</a>
            <form method="POST" action="{{ route('logout') }}">@csrf<button type="submit" class="ui-nav-link text-rose-400 w-full">خروج از حساب</button></form>
        @else
            <a href="{{ route('login') }}" wire:navigate @click="mobileMenuOpen = false" class="ui-nav-link">ورود / ثبت‌نام</a>
        @endauth
    </nav>
</header>
<main id="main-content" tabindex="-1" class="flex-1">{{ $slot }}</main>
<footer class="border-t border-zinc-800 mt-auto bg-[#070d18]">
    <div class="ui-container py-10 grid grid-cols-1 md:grid-cols-4 gap-8">
        <div class="md:col-span-2">
            <x-ui.brand :name="$siteName" :logo="$siteLogo" />
            <p class="mt-3 text-xs text-zinc-400 leading-7 max-w-sm">خرید سرویس VPN و V2Ray، دریافت خودکار اطلاعات اتصال و مدیریت مصرف از پنل کاربری؛ در یک تجربه ساده.</p>
            @if($supportLink)
                <a href="https://t.me/{{ ltrim($supportLink, '@') }}" target="_blank" rel="noopener noreferrer" class="mt-4 inline-flex items-center gap-2 text-xs font-bold text-brand-300 hover:text-brand-200">پشتیبانی تلگرام ←</a>
            @endif
        </div>
        <div>
            <h3 class="text-xs font-black text-zinc-200 mb-3">فروشگاه</h3>
            <ul class="space-y-2 text-xs text-zinc-400">
                <li><a href="{{ route('store.index') }}" wire:navigate class="hover:text-white">خرید سرویس</a></li>
                <li><a href="{{ route('tutorials.index') }}" wire:navigate class="hover:text-white">راهنمای اتصال</a></li>
                <li><a href="{{ route('downloads.index') }}" wire:navigate class="hover:text-white">مرکز دانلود</a></li>
                <li><a href="{{ route('store.index') }}#faq" class="hover:text-white">سوالات متداول</a></li>
            </ul>
        </div>
        <div>
            <h3 class="text-xs font-black text-zinc-200 mb-3">حساب کاربری</h3>
            <ul class="space-y-2 text-xs text-zinc-400">
                <li><a href="{{ route($accountRoute) }}" wire:navigate class="hover:text-white">{{ auth()->check() ? 'پنل کاربری' : 'ورود / ثبت‌نام' }}</a></li>
                @auth<li><a href="{{ route('support.index') }}" wire:navigate class="hover:text-white">پشتیبانی</a></li>@endauth
                <li><span class="text-zinc-600">© {{ date('Y') }} {{ $siteName }}</span></li>
            </ul>
        </div>
    </div>
</footer>
@include('layouts.partials.ui-feedback')
<x-announcements.runtime />
@livewireScripts
</body>
</html>
