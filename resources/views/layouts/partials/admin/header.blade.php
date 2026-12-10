@php
    $activeNav = \App\Navigation\AdminNavigation::activeItem();
    $headerTitle = $header ?? ($activeNav['label'] ?? 'داشبورد مدیریت');
    $headerGroup = $activeNav['groupLabel'] ?? null;
@endphp
<header class="h-[76px] sticky top-0 z-30 bg-zinc-950/80 backdrop-blur-xl border-b border-zinc-800/80 flex items-center justify-between px-4 lg:px-8 gap-3">

    <div class="flex items-center gap-3 min-w-0">
        <button type="button"
                @click="sidebarOpen = true"
                :aria-expanded="sidebarOpen"
                aria-controls="admin-sidebar"
                aria-label="باز کردن منوی مدیریت"
                class="ui-icon-button lg:hidden shrink-0">
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                <path d="M4 6h16M4 12h16M4 18h16"/>
            </svg>
        </button>
        <div class="hidden min-w-0 sm:block">
            @if($headerGroup)
                <p class="hidden sm:block text-[10px] font-medium text-zinc-500 leading-none mb-1">{{ $headerGroup }}</p>
            @endif
            <h2 class="text-sm font-bold text-white tracking-wide truncate">
                {{ $headerTitle }}
            </h2>
        </div>
    </div>

    <div class="flex items-center gap-2 sm:gap-4 min-w-0">
        <livewire:admin.global-search />

        <livewire:shared.notification-bell />

        <livewire:admin.profile-dropdown />
    </div>
</header>