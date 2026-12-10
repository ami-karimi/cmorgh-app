@php
    use App\Navigation\AdminNavigation;

    $navUser = auth()->user();
    $navDashboard = AdminNavigation::dashboard($navUser);
    $navSettings = AdminNavigation::settings($navUser);
    $navGroups = AdminNavigation::groups($navUser);
    $navBadges = \App\Mobile\MobileNavigationBadges::for($navUser);
    $navActive = AdminNavigation::activeItem($navUser);
    $navActiveGroup = $navActive['group'] ?? null;
    $navSearch = AdminNavigation::searchIndex($navUser);
    $navTitle = setting('SITE_TITLE', 'همراه سیمرغ');
    $navLogo = setting('SITE_LOGO');
    $navName = $navUser?->name ?: 'مدیر سیستم';
    $navRole = $navUser?->role_label ?: 'مدیریت';
    $navInitial = mb_substr(trim($navName), 0, 1) ?: 'م';
    $faDigits = ['۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹'];
    $fa = fn ($value) => str_replace(range(0, 9), $faDigits, (string) (int) $value);
@endphp

<div x-show="sidebarOpen" x-transition.opacity class="admin-sidebar-overlay" @click="closeMobile()" aria-hidden="true" x-cloak></div>

<aside id="admin-sidebar"
       class="admin-sidebar fixed inset-y-0 right-0 flex flex-col transition-transform duration-200"
       :class="sidebarOpen ? 'translate-x-0' : 'translate-x-full lg:translate-x-0'"
       aria-label="ناوبری پنل مدیریت">

    <div class="admin-sidebar-brand">
        <a href="{{ route('admin.dashboard') }}" wire:navigate class="admin-sidebar-brand-link" aria-label="داشبورد مدیریت">
            <x-ui.brand :name="$navTitle" :logo="$navLogo" subtitle="پنل مدیریت" />
        </a>
        <button type="button" class="admin-sidebar-close lg:hidden" x-ref="drawerClose" @click="closeMobile()" aria-label="بستن منو">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="m6 6 12 12M6 18 18 6" /></svg>
        </button>
        <button type="button"
                class="admin-sidebar-collapse hidden lg:grid"
                @click="toggleCollapse()"
                :aria-label="collapsed ? 'باز کردن منوی مدیریت' : 'جمع کردن منوی مدیریت'"
                :aria-expanded="!collapsed"
                aria-controls="admin-sidebar">
            <svg class="admin-collapse-icon" :class="collapsed ? 'is-flipped' : ''" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                <path d="m11 17-5-5 5-5M18 17l-5-5 5-5" />
            </svg>
        </button>
    </div>

    <div class="admin-sidebar-search" x-show="!collapsed || isMobile" x-cloak>
        <span class="admin-search-icon" aria-hidden="true"><x-ui.icon name="search" /></span>
        <input x-ref="menuSearch"
               x-model="query"
               type="search"
               class="admin-search-input"
               placeholder="جستجوی صفحه یا قابلیت…"
               aria-label="جستجوی منو"
               autocomplete="off"
               @keydown.escape="query = ''">
        <kbd class="admin-search-kbd" x-show="!isMobile" aria-hidden="true" dir="ltr">⌘ K</kbd>
    </div>

    <button type="button"
            class="admin-sidebar-search-compact"
            x-show="collapsed && !isMobile"
            x-cloak
            @click="openSearch()"
            aria-label="جستجوی منو"
            data-nav-tip="جستجوی منو">
        <x-ui.icon name="search" />
    </button>

    @if($navUser)
        <div class="admin-sidebar-quick" x-show="query.trim().length === 0">
            <button type="button" class="admin-quick" @click="$dispatch('mobile-sheet:open', { name: 'agent-topup' }); closeMobile()">
                <span class="admin-quick-icon admin-quick-icon--emerald" aria-hidden="true"><x-ui.icon name="wallet" /></span>
                <span>شارژ نماینده</span>
            </button>
            <a href="{{ route('admin.accounts.create') }}" wire:navigate class="admin-quick" @click="closeMobile()">
                <span class="admin-quick-icon admin-quick-icon--brand" aria-hidden="true"><x-ui.icon name="plus" /></span>
                <span>ایجاد اکانت</span>
            </a>
        </div>
    @endif

    <nav class="admin-sidebar-nav" aria-label="منوی مدیریت" @click="if ($event.target.closest('a')) closeMobile()">

        <div class="admin-sidebar-results" x-show="query.trim().length > 0 && !collapsed" x-cloak>
            <p class="admin-results-head">
                <span>نتایج جستجو</span>
                <span class="admin-results-count" x-text="faNumber(results.length)"></span>
            </p>
            <template x-for="item in results" :key="item.id">
                <a :href="item.url" wire:navigate class="admin-result" @click="query = ''">
                    <span class="admin-result-icon" aria-hidden="true"><x-ui.icon name="arrow" /></span>
                    <span class="admin-result-body">
                        <span class="admin-result-label" x-text="item.label"></span>
                        <span class="admin-result-group" x-text="item.group"></span>
                    </span>
                    <span class="admin-result-path" dir="ltr" x-text="item.path"></span>
                </a>
            </template>
            <p class="admin-results-empty" x-show="results.length === 0">صفحه‌ای با این عنوان پیدا نشد.</p>
        </div>

        <div class="admin-sidebar-menu" x-show="query.trim().length === 0 || collapsed">
            @if($navDashboard)
                <a href="{{ $navDashboard['url'] }}"
                   wire:navigate
                   class="admin-menu-row {{ $navDashboard['active'] ? 'is-active' : '' }}"
                   data-nav-tip="{{ $navDashboard['label'] }}"
                   @if($navDashboard['active']) aria-current="page" @endif>
                    <span class="admin-menu-icon" aria-hidden="true"><x-ui.icon :name="$navDashboard['icon']" /></span>
                    <span class="admin-menu-text">{{ $navDashboard['label'] }}</span>
                </a>
            @endif

            <div class="admin-sidebar-divider" aria-hidden="true"></div>

            @foreach($navGroups as $group)
                @php
                    $groupBadge = 0;
                    foreach ($group['items'] as $item) {
                        $groupBadge += (int) ($navBadges[$item['badge'] ?? ''] ?? 0);
                    }
                    $groupActive = $navActiveGroup === $group['id'];
                @endphp
                <section class="admin-menu-group" wire:key="admin-nav-{{ $group['id'] }}">
                    <button type="button"
                            class="admin-menu-row admin-menu-toggle {{ $groupActive ? 'is-current-group' : '' }}"
                            @click="toggleGroup('{{ $group['id'] }}')"
                            :aria-expanded="openGroup === '{{ $group['id'] }}' ? 'true' : 'false'"
                            aria-controls="admin-subnav-{{ $group['id'] }}"
                            data-nav-tip="{{ $group['label'] }}">
                        <span class="admin-menu-icon" aria-hidden="true"><x-ui.icon :name="$group['icon']" /></span>
                        <span class="admin-menu-text">{{ $group['label'] }}</span>
                        @if($groupBadge > 0)
                            <span class="admin-menu-badge admin-menu-group-badge" x-show="openGroup !== '{{ $group['id'] }}'">{{ $groupBadge > 99 ? '۹۹+' : $fa($groupBadge) }}</span>
                        @endif
                        <svg class="admin-menu-chevron" :class="openGroup === '{{ $group['id'] }}' ? 'is-open' : ''" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                            <path d="m6 9 6 6 6-6" />
                        </svg>
                    </button>

                    <div id="admin-subnav-{{ $group['id'] }}"
                         class="admin-menu-children"
                         :class="{ 'is-open': openGroup === '{{ $group['id'] }}' }"
                         :inert="openGroup !== '{{ $group['id'] }}'"
                         :aria-hidden="openGroup !== '{{ $group['id'] }}' ? 'true' : 'false'">
                        <div class="admin-menu-children-inner">
                            @php $lastSection = null; @endphp
                            @foreach($group['items'] as $item)
                                @if($item['section'] && $item['section'] !== $lastSection)
                                    <p class="admin-menu-section">{{ $item['section'] }}</p>
                                    @php $lastSection = $item['section']; @endphp
                                @endif
                                @php $itemCount = (int) ($navBadges[$item['badge'] ?? ''] ?? 0); @endphp
                                <a href="{{ $item['url'] }}"
                                   wire:navigate
                                   class="admin-menu-child {{ $item['active'] ? 'is-active' : '' }}"
                                   @if($item['active']) aria-current="page" @endif>
                                    <span class="admin-menu-dot" aria-hidden="true"></span>
                                    <span class="admin-menu-text">{{ $item['label'] }}</span>
                                    @if($itemCount > 0)
                                        <span class="admin-menu-badge">{{ $itemCount > 99 ? '۹۹+' : $fa($itemCount) }}</span>
                                    @endif
                                </a>
                            @endforeach
                        </div>
                    </div>
                </section>
            @endforeach

            <div class="admin-sidebar-divider" aria-hidden="true"></div>

            @if($navSettings)
                <a href="{{ $navSettings['url'] }}"
                   wire:navigate
                   class="admin-menu-row {{ $navSettings['active'] ? 'is-active' : '' }}"
                   data-nav-tip="{{ $navSettings['label'] }}"
                   @if($navSettings['active']) aria-current="page" @endif>
                    <span class="admin-menu-icon" aria-hidden="true"><x-ui.icon :name="$navSettings['icon']" /></span>
                    <span class="admin-menu-text">{{ $navSettings['label'] }}</span>
                </a>
            @endif
        </div>
    </nav>

    @if($navUser)
        <div class="admin-sidebar-footer">
            <a href="{{ route('admin.managers.edit', $navUser->id) }}" wire:navigate class="admin-sidebar-user" data-nav-tip="پروفایل من" aria-label="پروفایل من">
                <span class="admin-user-avatar" aria-hidden="true">{{ $navInitial }}</span>
                <span class="admin-user-meta">
                    <strong>{{ $navName }}</strong>
                    <span>{{ $navRole }}</span>
                </span>
            </a>
            <form method="POST" action="{{ route('logout') }}" class="admin-sidebar-logout" onsubmit="return confirm('از حساب کاربری خارج می‌شوید؟');">
                @csrf
                <button type="submit" data-nav-tip="خروج از حساب" aria-label="خروج از حساب کاربری">
                    <x-ui.icon name="logout" />
                </button>
            </form>
        </div>
    @endif
</aside>

<script type="application/json" id="admin-nav-data">@json($navSearch)</script>