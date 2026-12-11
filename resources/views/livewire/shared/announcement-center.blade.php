@php
    use App\Support\PersianNumber;
    $fa = fn ($value) => PersianNumber::format($value);
    $readCount = max(0, $totalCount - $allUnreadCount);
@endphp

<div class="ann-center-page">
    <header class="ann-center-header">
        <div class="ann-heading-main">
            <span class="ann-mark"><x-ui.icon name="bell" /></span>
            <div>
                <h1>مرکز اطلاعیه‌ها</h1>
                <p>همه اطلاعیه‌های مجاز شما، حتی اطلاعیه‌هایی که پاپ‌آپ آن‌ها را بسته‌اید.</p>
            </div>
        </div>
        <div class="ann-center-header-actions">
            <span class="ann-center-counter"><strong>{{ $fa($allUnreadCount) }}</strong> خوانده‌نشده</span>
            @if($allUnreadCount > 0)
                <button type="button" wire:click="markAllRead" class="commerce-button commerce-button-secondary"><x-ui.icon name="check" />خواندن همه</button>
            @endif
        </div>
    </header>

    @if(session('success'))
        <div role="status" class="commerce-alert commerce-alert-success"><x-ui.icon name="check" /><div>{{ session('success') }}</div></div>
    @endif

    <nav class="ann-tabs" role="tablist" aria-label="فیلتر خوانده‌شده">
        <button type="button" role="tab" wire:click="$set('tab', 'all')" class="ann-tab {{ $tab === 'all' ? 'is-active' : '' }}" aria-selected="{{ $tab === 'all' ? 'true' : 'false' }}"><x-ui.icon name="grid" /><span>همه</span><small>{{ $fa($totalCount) }}</small></button>
        <button type="button" role="tab" wire:click="$set('tab', 'unread')" class="ann-tab {{ $tab === 'unread' ? 'is-active' : '' }}" aria-selected="{{ $tab === 'unread' ? 'true' : 'false' }}"><x-ui.icon name="bell" /><span>خوانده‌نشده</span><small>{{ $fa($allUnreadCount) }}</small></button>
        <button type="button" role="tab" wire:click="$set('tab', 'read')" class="ann-tab {{ $tab === 'read' ? 'is-active' : '' }}" aria-selected="{{ $tab === 'read' ? 'true' : 'false' }}"><x-ui.icon name="check" /><span>خوانده‌شده</span><small>{{ $fa($readCount) }}</small></button>
    </nav>

    <section class="ann-center-filters">
        <div class="ann-search">
            <x-ui.icon name="search" />
            <input type="search" wire:model.live.debounce.350ms="search" placeholder="جستجو در عنوان و متن اطلاعیه‌ها…" aria-label="جستجوی اطلاعیه">
        </div>
        <select wire:model.live="categoryFilter" class="commerce-input" aria-label="فیلتر دسته‌بندی">
            <option value="all">همه دسته‌ها</option>
            @foreach($categories as $category)
                <option value="{{ $category->id }}">{{ $category->name }}</option>
            @endforeach
        </select>
    </section>

    @if(count($announcements) === 0)
        <div class="ann-empty ann-empty--center">
            <span class="ann-mark"><x-ui.icon name="bell" /></span>
            <strong>{{ $tab === 'unread' ? 'اطلاعیه خوانده‌نشده‌ای ندارید' : 'اطلاعیه‌ای برای نمایش نیست' }}</strong>
            <p>{{ $tab === 'read' ? 'هنوز اطلاعیه‌ای را کامل نخوانده‌اید.' : 'به‌محض انتشار اطلاعیه جدید، در همین بخش نمایش داده می‌شود.' }}</p>
        </div>
    @else
        <div class="ann-center-grid">
            @foreach($announcements as $item)
                <article class="ann-center-card {{ $item['read'] ? 'is-read' : 'is-unread' }}" wire:key="center-{{ $item['id'] }}"
                         wire:click="open({{ $item['id'] }})" role="button" tabindex="0" @keydown.enter="$wire.open({{ $item['id'] }})" aria-label="خواندن {{ $item['title'] }}">
                    @if($item['image'])
                        <div class="ann-center-cover"><img src="{{ $item['image'] }}" alt="{{ $item['image_alt'] }}" loading="lazy"></div>
                    @endif
                    <div class="ann-center-body">
                        <div class="ann-center-meta">
                            <span class="ann-category-chip" style="--ann-cat: {{ $item['category']['color'] }}; --ann-cat-bg: {{ $item['category']['bg'] }};">
                                <x-ui.icon :name="$item['category']['icon']" />{{ $item['category']['name'] }}
                            </span>
                            <span class="ann-center-date">{{ $item['published_label'] }}</span>
                        </div>
                        <h2>{{ $item['title'] }}</h2>
                        <p>{{ $item['excerpt'] }}</p>
                        <div class="ann-center-footer">
                            @if($item['read'])
                                <span class="ann-badge ann-badge--muted">خوانده‌شده</span>
                            @else
                                <span class="ann-badge ann-badge--warning"><span class="ann-dot"></span>جدید</span>
                            @endif
                            <span class="ann-center-open">خواندن اطلاعیه <span aria-hidden="true">←</span></span>
                        </div>
                    </div>
                </article>
            @endforeach
        </div>

        @if($paginator->hasPages())
            <div class="ann-pagination">{{ $paginator->links() }}</div>
        @endif
    @endif

    @if($selected)
        <div class="ann-modal-root" x-data x-cloak @keydown.escape.window="$wire.closeModal()">
            <div class="ann-modal-backdrop" @click="$wire.closeModal()" aria-hidden="true"></div>
            <article class="ann-modal" role="dialog" aria-modal="true" aria-labelledby="ann-modal-title" data-ann-event-url="{{ route('announcements.event', $selected['id']) }}">
                <header class="ann-modal-head">
                    <span class="ann-category-chip" style="--ann-cat: {{ $selected['category']['color'] }}; --ann-cat-bg: {{ $selected['category']['bg'] }};"><x-ui.icon :name="$selected['category']['icon']" />{{ $selected['category']['name'] }}</span>
                    <button type="button" class="ann-icon-button" wire:click="closeModal" aria-label="بستن اطلاعیه"><x-ui.icon name="close" /></button>
                </header>
                @if($selected['image'])
                    <div class="ann-modal-cover"><img src="{{ $selected['image'] }}" alt="{{ $selected['image_alt'] }}"></div>
                @endif
                <div class="ann-modal-body">
                    <h2 id="ann-modal-title">{{ $selected['title'] }}</h2>
                    <div class="ann-modal-meta"><span>{{ $selected['published_label'] }}</span><span>خوانده‌شده</span></div>
                    <div class="ann-prose">{!! $selected['content'] !!}</div>
                    @if($selected['cta'])
                        <a href="{{ $selected['cta']['url'] }}" class="ann-popup-cta" data-ann-click="cta_click" target="_blank" rel="noopener noreferrer">{{ $selected['cta']['text'] }}</a>
                    @endif
                </div>
            </article>
        </div>
    @endif
</div>
