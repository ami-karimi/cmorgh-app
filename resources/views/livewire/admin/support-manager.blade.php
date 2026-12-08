@php
    $statuses = \App\Services\SupportService::statuses();

    $faDigitMap = [
        "0" => "۰", "1" => "۱", "2" => "۲", "3" => "۳", "4" => "۴",
        "5" => "۵", "6" => "۶", "7" => "۷", "8" => "۸", "9" => "۹",
    ];
    $fa = fn ($value) => strtr((string) $value, $faDigitMap);
    $statusClass = fn ($status) => "is-" . str_replace("_", "-", (string) $status);

    $initial = function ($name) {
        $name = trim((string) $name);

        return $name === "" ? "؟" : mb_substr($name, 0, 1);
    };

    $chatTime = function ($date) use ($fa) {
        if (! $date) {
            return "";
        }

        $carbon = \Carbon\Carbon::parse($date);

        if ($carbon->isToday()) {
            return $fa(jdate($date)->format("H:i"));
        }

        if ($carbon->isYesterday()) {
            return "دیروز";
        }

        return $fa(jdate($date)->format("Y/m/d"));
    };

    $clock = fn ($date) => $date ? $fa(jdate($date)->format("H:i")) : "";

    $dayLabel = function ($date) use ($fa) {
        $carbon = \Carbon\Carbon::parse($date);

        if ($carbon->isToday()) {
            return "امروز";
        }

        if ($carbon->isYesterday()) {
            return "دیروز";
        }

        return $fa(jdate($date)->format("Y/m/d"));
    };

    $preview = function ($ticket) {
        $text = $ticket->latestMessage?->message ?? $ticket->initial_message ?? "";

        return \Illuminate\Support\Str::limit(\Illuminate\Support\Str::squish((string) $text), 44);
    };

    $avatarPalettes = [
        ["#5eb5f7", "#2e6fa3"],
        ["#7dd3a8", "#2f8a63"],
        ["#f7b955", "#b5761d"],
        ["#c4a7ff", "#6d4fc9"],
        ["#ff9db5", "#b84363"],
        ["#8fd8d2", "#2c7f7a"],
    ];
    $avatarFor = fn ($seed) => $avatarPalettes[abs((int) $seed) % count($avatarPalettes)];

    $audiences = [
        "all" => "همه مخاطبان",
        "customers" => "مشتریان",
        "agents" => "نمایندگان",
    ];
    $priorities = [
        "low" => "کم",
        "normal" => "عادی",
        "high" => "بالا",
        "urgent" => "فوری",
    ];

    $selectedMessages = $selected ? $selected->messages : collect();
    $totalMessages = $selectedMessages->count();
    $hasSelection = match ($tab) {
        "faqs" => $selectedFaq !== null,
        "categories" => $selectedCategory !== null,
        default => $selected !== null,
    };
@endphp

<div dir="rtl" class="tg-support" x-data="{}" @keydown.escape.window="$wire.closeModals()">
    @if(session("success") || session("error"))
        <div class="tg-toasts" x-data="{ show: true }" x-init="setTimeout(() => show = false, 5200)" x-show="show" x-transition>
            <div class="tg-toast {{ session("error") ? "is-error" : "" }}" role="status">
                <span class="tg-toast-icon">
                    @if(session("error"))
                        <x-icon name="alert" />
                    @else
                        <x-icon name="check" />
                    @endif
                </span>
                <p>{{ session("success") ?? session("error") }}</p>
                <button type="button" @click="show = false" aria-label="بستن اعلان">
                    <x-icon name="close" />
                </button>
            </div>
        </div>
    @endif

    <div class="tg-shell">
        <aside class="tg-sidebar {{ $hasSelection ? "tg-mobile-hidden" : "" }}" aria-label="فهرست گفتگوهای پشتیبانی">
            <header class="tg-sidebar-head">
                <div class="tg-brand-cluster">
                    <span class="tg-brand-avatar"><x-icon name="support" /></span>
                    <div class="tg-brand-text">
                        <h1>پشتیبانی</h1>
                        <p>همراه سیمرغ · مرکز پاسخ‌گویی</p>
                    </div>
                </div>

                <div class="tg-sidebar-actions" x-data="{ menu: false }" @click.outside="menu = false">
                    <button type="button" class="tg-icon-btn" @click="menu = !menu" :aria-expanded="menu" aria-haspopup="true" aria-label="ایجاد و مدیریت">
                        <x-icon name="more" />
                    </button>
                    <div class="tg-menu" x-show="menu" x-cloak x-transition.origin.top.left>
                        <p class="tg-menu-title">ایجاد</p>
                        <button type="button" class="tg-menu-item" wire:click="openFaq" @click="menu = false">
                            <x-icon name="faq" />
                            <span>سؤال متداول جدید</span>
                        </button>
                        <button type="button" class="tg-menu-item" wire:click="openCategory" @click="menu = false">
                            <x-icon name="category" />
                            <span>دسته‌بندی جدید</span>
                        </button>
                        <div class="tg-menu-sep"></div>
                        <button type="button" class="tg-menu-item" wire:click="$refresh" @click="menu = false">
                            <x-icon name="bolt" />
                            <span>به‌روزرسانی فهرست</span>
                        </button>
                    </div>
                </div>
            </header>

            <nav class="tg-folders" aria-label="بخش‌های پشتیبانی">
                <button type="button" class="tg-folder {{ $tab === "tickets" ? "is-active" : "" }}" wire:click="showTicketsTab" aria-current="{{ $tab === "tickets" ? "page" : "false" }}">
                    <x-icon name="chat" />
                    <span>تیکت‌ها</span>
                    <b>{{ $fa($stats["total"]) }}</b>
                </button>
                <button type="button" class="tg-folder {{ $tab === "faqs" ? "is-active" : "" }}" wire:click="showFaqsTab" aria-current="{{ $tab === "faqs" ? "page" : "false" }}">
                    <x-icon name="faq" />
                    <span>سؤالات</span>
                    <b>{{ $fa($faqs->total()) }}</b>
                </button>
                <button type="button" class="tg-folder {{ $tab === "categories" ? "is-active" : "" }}" wire:click="showCategoriesTab" aria-current="{{ $tab === "categories" ? "page" : "false" }}">
                    <x-icon name="category" />
                    <span>دسته‌ها</span>
                    <b>{{ $fa($categories->count()) }}</b>
                </button>
            </nav>

            @if($tab === "tickets")
                <div class="tg-search">
                    <x-icon name="search" />
                    <input type="search" wire:model.live.debounce.400ms="search" placeholder="جستجو در تیکت‌ها..." aria-label="جستجو در تیکت‌ها">
                    @if(trim($search) !== "")
                        <button type="button" class="tg-search-clear" wire:click="clearTicketSearch" aria-label="پاک کردن جستجو">
                            <x-icon name="close" />
                        </button>
                    @endif
                </div>

                <div class="tg-list-toolbar">
                    <div class="tg-select-wrap">
                        <x-icon name="filter" />
                        <select wire:model.live="statusFilter" aria-label="فیلتر وضعیت تیکت">
                            <option value="">همه وضعیت‌ها</option>
                            @foreach($statuses as $key => $label)
                                <option value="{{ $key }}">{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <span class="tg-list-count">{{ $fa($tickets->total()) }} تیکت</span>
                </div>

                <div class="tg-list" wire:loading.class="is-loading" wire:target="search,statusFilter,openTicket">
                    @forelse($tickets as $ticket)
                        @php
                            $isActive = $selected && $selected->id === $ticket->id;
                            $av = $avatarFor($ticket->user_id ?? $ticket->id);
                            $activity = $ticket->last_reply_at ?? $ticket->updated_at ?? $ticket->created_at;
                            $status = $ticket->status;
                        @endphp
                        <button type="button" wire:key="ticket-row-{{ $ticket->id }}" wire:click="openTicket({{ $ticket->id }})" class="tg-chat-row {{ $isActive ? "is-active" : "" }}" aria-current="{{ $isActive ? "true" : "false" }}" title="#{{ $ticket->number }} · {{ $ticket->category?->name ?? "عمومی" }}">
                            <span class="tg-avatar" style="--av1: {{ $av[0] }}; --av2: {{ $av[1] }};">
                                {{ $fa($initial($ticket->user?->name ?? "کاربر")) }}
                                @if(in_array($status, ["new", "in_progress", "waiting_customer"], true))
                                    <span class="tg-presence {{ $status === "waiting_customer" ? "is-away" : "" }}"></span>
                                @endif
                            </span>
                            <span class="tg-chat-row-main">
                                <span class="tg-chat-row-top">
                                    <b class="tg-chat-name">{{ $ticket->subject }}</b>
                                    <time>{{ $chatTime($activity) }}</time>
                                </span>
                                <span class="tg-chat-row-bottom">
                                    <span class="tg-chat-preview"><span class="tg-chat-user">{{ $ticket->user?->name ?? "کاربر" }}:</span> {{ $preview($ticket) ?: "بدون پیام" }}</span>
                                    <span class="tg-status {{ $statusClass($status) }}">{{ $statuses[$status] ?? $ticket->status_label }}</span>
                                </span>
                            </span>
                        </button>
                    @empty
                        <div class="tg-list-empty">
                            <x-icon name="inbox" />
                            <b>تیکتی پیدا نشد</b>
                            <p>عبارت جستجو یا فیلتر وضعیت را تغییر دهید.</p>
                        </div>
                    @endforelse
                </div>

                @if($tickets->hasPages())
                    <div class="tg-pager">
                        <button type="button" wire:click="previousTicketPage" @disabled($tickets->onFirstPage()) aria-label="صفحه قبل">
                            <x-icon name="chevron-right" />
                        </button>
                        <span>صفحه {{ $fa($tickets->currentPage()) }} از {{ $fa($tickets->lastPage()) }}</span>
                        <button type="button" wire:click="nextTicketPage" @disabled(! $tickets->hasMorePages()) aria-label="صفحه بعد">
                            <x-icon name="chevron-left" />
                        </button>
                    </div>
                @endif
            @elseif($tab === "faqs")
                <div class="tg-search">
                    <x-icon name="search" />
                    <input type="search" wire:model.live.debounce.400ms="faqSearch" placeholder="جستجو در سؤالات متداول..." aria-label="جستجو در سؤالات متداول">
                    @if(trim($faqSearch) !== "")
                        <button type="button" class="tg-search-clear" wire:click="clearFaqSearch" aria-label="پاک کردن جستجو">
                            <x-icon name="close" />
                        </button>
                    @endif
                </div>

                <div class="tg-list-toolbar">
                    <span class="tg-list-caption">مرکز دانش کاربران</span>
                    <span class="tg-list-count">{{ $fa($faqs->total()) }} سؤال</span>
                </div>

                <div class="tg-list" wire:loading.class="is-loading" wire:target="faqSearch,selectFaq">
                    @forelse($faqs as $faq)
                        @php $isActive = $selectedFaq && $selectedFaq->id === $faq->id; @endphp
                        <button type="button" wire:key="faq-row-{{ $faq->id }}" wire:click="selectFaq({{ $faq->id }})" class="tg-chat-row {{ $isActive ? "is-active" : "" }}" aria-current="{{ $isActive ? "true" : "false" }}">
                            <span class="tg-doc-avatar">
                                @if($faq->is_published)
                                    <x-icon name="faq" />
                                @else
                                    <x-icon name="eye-off" />
                                @endif
                            </span>
                            <span class="tg-chat-row-main">
                                <span class="tg-chat-row-top">
                                    <b class="tg-chat-name">{{ $faq->question }}</b>
                                    <time>{{ $chatTime($faq->updated_at) }}</time>
                                </span>
                                <span class="tg-chat-row-bottom">
                                    <span class="tg-chat-preview">{{ $faq->category?->name ?? "عمومی" }}</span>
                                    <span class="tg-pill {{ $faq->is_published ? "is-green" : "is-muted" }}">{{ $faq->is_published ? "منتشرشده" : "پیش‌نویس" }}</span>
                                </span>
                            </span>
                        </button>
                    @empty
                        <div class="tg-list-empty">
                            <x-icon name="faq" />
                            <b>سؤالی پیدا نشد</b>
                            <p>عبارت جستجو را تغییر دهید یا یک سؤال متداول جدید بسازید.</p>
                        </div>
                    @endforelse
                </div>

                @if($faqs->hasPages())
                    <div class="tg-pager">
                        <button type="button" wire:click="previousFaqPage" @disabled($faqs->onFirstPage()) aria-label="صفحه قبل">
                            <x-icon name="chevron-right" />
                        </button>
                        <span>صفحه {{ $fa($faqs->currentPage()) }} از {{ $fa($faqs->lastPage()) }}</span>
                        <button type="button" wire:click="nextFaqPage" @disabled(! $faqs->hasMorePages()) aria-label="صفحه بعد">
                            <x-icon name="chevron-left" />
                        </button>
                    </div>
                @endif
            @else
                <div class="tg-list-toolbar">
                    <span class="tg-list-caption">دسته‌بندی‌های پشتیبانی</span>
                    <span class="tg-list-count">{{ $fa($categories->where("is_active", true)->count()) }} فعال</span>
                </div>

                <div class="tg-list" wire:loading.class="is-loading" wire:target="selectCategory">
                    @forelse($categories as $category)
                        @php $isActive = $selectedCategory && $selectedCategory->id === $category->id; @endphp
                        <button type="button" wire:key="category-row-{{ $category->id }}" wire:click="selectCategory({{ $category->id }})" class="tg-chat-row {{ $isActive ? "is-active" : "" }}" aria-current="{{ $isActive ? "true" : "false" }}">
                            @if($category->icon)
                                <span class="tg-doc-avatar" style="font-size: 20px;">{{ $category->icon }}</span>
                            @else
                                <span class="tg-doc-avatar"><x-icon name="category" /></span>
                            @endif
                            <span class="tg-chat-row-main">
                                <span class="tg-chat-row-top">
                                    <b class="tg-chat-name">{{ $category->name }}</b>
                                    <span class="tg-chat-time">{{ $fa($category->faqs_count) }} سؤال</span>
                                </span>
                                <span class="tg-chat-row-bottom">
                                    <span class="tg-chat-preview">{{ $fa($category->tickets_count) }} تیکت · {{ $audiences[$category->audience] ?? "همه مخاطبان" }}</span>
                                    <span class="tg-pill {{ $category->is_active ? "is-green" : "is-muted" }}">{{ $category->is_active ? "فعال" : "غیرفعال" }}</span>
                                </span>
                            </span>
                        </button>
                    @empty
                        <div class="tg-list-empty">
                            <x-icon name="category" />
                            <b>دسته‌بندی‌ای ثبت نشده است</b>
                            <p>با منوی بالای صفحه یک دسته‌بندی بسازید تا تیکت‌ها مرتب شوند.</p>
                        </div>
                    @endforelse
                </div>
            @endif

            <footer class="tg-sidebar-foot">
                <span class="tg-foot-dot"></span>
                <span>پنل مدیریت پشتیبانی</span>
                <span class="tg-foot-spacer"></span>
                <span>{{ $fa($stats["open"]) }} تیکت باز</span>
            </footer>
        </aside>

        <section class="tg-main {{ $hasSelection ? "" : "tg-mobile-hidden" }}" aria-label="پنل گفتگو">
            @if($tab === "tickets")
                @if($selected)
                    @php $av = $avatarFor($selected->user_id ?? $selected->id); @endphp
                    <header class="tg-chat-head">
                        <button type="button" class="tg-icon-btn tg-back-btn" wire:click="backToList" aria-label="بازگشت به فهرست">
                            <x-icon name="arrow-right" />
                        </button>
                        <span class="tg-avatar tg-avatar--head" style="--av1: {{ $av[0] }}; --av2: {{ $av[1] }};">{{ $fa($initial($selected->user?->name ?? "کاربر")) }}</span>
                        <div class="tg-chat-head-text">
                            <h2>{{ $selected->user?->name ?? "کاربر" }}</h2>
                            <p>
                                <span class="tg-status-dot {{ $statusClass($selected->status) }}"></span>
                                <span>{{ $statuses[$selected->status] ?? $selected->status_label }}</span>
                                <span class="tg-dot-sep">·</span>
                                <span class="tg-head-category">{{ $selected->category?->name ?? "عمومی" }}</span>
                                <span class="tg-dot-sep tg-head-category-sep">·</span>
                                <span class="tg-head-number" dir="ltr">#{{ $selected->number }}</span>
                            </p>
                        </div>
                        <div class="tg-head-actions" x-data="{ statusMenu: false }" @click.outside="statusMenu = false">
                            <button type="button" class="tg-icon-btn" @click="statusMenu = !statusMenu" :aria-expanded="statusMenu" aria-haspopup="true" aria-label="تغییر وضعیت تیکت">
                                <x-icon name="more" />
                            </button>
                            <div class="tg-menu" x-show="statusMenu" x-cloak x-transition.origin.top.left>
                                <p class="tg-menu-title">وضعیت تیکت</p>
                                @foreach($statuses as $key => $label)
                                    <button type="button" class="tg-menu-item {{ $selected->status === $key ? "is-current" : "" }}" data-status="{{ $key }}" @click="statusMenu = false; $wire.setStatus($el.dataset.status)">
                                        <span class="tg-status-dot {{ $statusClass($key) }}"></span>
                                        <span>{{ $label }}</span>
                                        @if($selected->status === $key)
                                            <span class="tg-menu-check"><x-icon name="check" /></span>
                                        @endif
                                    </button>
                                @endforeach
                                <div class="tg-menu-sep"></div>
                                <div class="tg-menu-meta">
                                    <span>شماره: <bdi dir="ltr">#{{ $selected->number }}</bdi></span>
                                    <span>دسته: {{ $selected->category?->name ?? "عمومی" }}</span>
                                    <span>ایجاد: {{ $fa(jdate($selected->created_at)->format("Y/m/d")) }}</span>
                                    @if($selected->account)
                                        <span>سرویس: <bdi dir="ltr">{{ $selected->account->username }}</bdi></span>
                                    @endif
                                    <span>اولویت: {{ $priorities[$selected->priority] ?? $selected->priority ?? "عادی" }}</span>
                                </div>
                            </div>
                        </div>
                    </header>

                    <div class="tg-pinned">
                        <span class="tg-pinned-icon"><x-icon name="chat" /></span>
                        <div class="tg-pinned-text">
                            <span>موضوع تیکت</span>
                            <b>{{ $selected->subject }}</b>
                        </div>
                        <span class="tg-pinned-tag">{{ $selected->category?->name ?? "عمومی" }}</span>
                    </div>

                    <div class="tg-messages" wire:key="support-messages-{{ $selected->id }}-{{ $totalMessages }}" x-init="$nextTick(() => { $el.scrollTop = $el.scrollHeight })" role="log" aria-live="polite" aria-label="پیام‌های تیکت">
                        @php $lastDay = null; @endphp
                        @forelse($selectedMessages as $message)
                            @php
                                $dayKey = jdate($message->created_at)->format("Y/m/d");
                                $isStaff = in_array($message->user?->role, ["admin", "manager"], true);
                                $isMine = $message->user_id === auth()->id();
                                $msgAv = $avatarFor($message->user_id ?? $selected->user_id);
                            @endphp
                            @if($dayKey !== $lastDay)
                                <div class="tg-day"><span>{{ $dayLabel($message->created_at) }}</span></div>
                                @php $lastDay = $dayKey; @endphp
                            @endif
                            <div class="tg-msg {{ $isStaff ? "is-out" : "is-in" }}" wire:key="support-message-{{ $message->id }}">
                                @if(! $isStaff)
                                    <span class="tg-msg-avatar" style="--av1: {{ $msgAv[0] }}; --av2: {{ $msgAv[1] }};">{{ $fa($initial($message->user?->name ?? "کاربر")) }}</span>
                                @endif
                                <div class="tg-bubble">
                                    @if(! $isStaff && $message->user && $message->user_id !== $selected->user_id)
                                        <span class="tg-bubble-name">{{ $message->user->name }}</span>
                                    @endif
                                    <p class="tg-bubble-text" dir="auto">{{ $message->message }}</p>
                                    <div class="tg-bubble-meta">
                                        @if($isStaff)
                                            <span class="tg-bubble-author">{{ $isMine ? "شما" : ($message->user?->name ?? "پشتیبانی") }}</span>
                                        @endif
                                        <time>{{ $clock($message->created_at) }}</time>
                                        @if($isStaff)
                                            <span class="tg-ticks" title="ارسال شده"><x-icon name="checks" /></span>
                                        @endif
                                    </div>
                                </div>
                            </div>
                        @empty
                            <div class="tg-day"><span>{{ $dayLabel($selected->created_at) }}</span></div>
                            <div class="tg-msg is-in">
                                <span class="tg-msg-avatar" style="--av1: {{ $av[0] }}; --av2: {{ $av[1] }};">{{ $fa($initial($selected->user?->name ?? "کاربر")) }}</span>
                                <div class="tg-bubble">
                                    <p class="tg-bubble-text" dir="auto">{{ $selected->initial_message ?: "پیامی برای این تیکت ثبت نشده است." }}</p>
                                    <div class="tg-bubble-meta"><time>{{ $clock($selected->created_at) }}</time></div>
                                </div>
                            </div>
                        @endforelse
                    </div>

                    @if($selected->status !== "closed")
                        <div class="tg-composer-wrap">
                            @error("reply")
                                <p class="tg-compose-error">{{ $message }}</p>
                            @enderror
                            <form class="tg-composer" wire:submit="sendReply" x-data="{ qr: false }" @click.outside="qr = false">
                                <div class="tg-composer-box">
                                    <div class="tg-quick-wrap">
                                        <button type="button" class="tg-icon-btn tg-quick-btn" @click="qr = !qr" :aria-expanded="qr" aria-haspopup="true" aria-label="پاسخ‌های آماده">
                                            <x-icon name="bolt" />
                                        </button>
                                        <div class="tg-menu tg-quick-menu" x-show="qr" x-cloak x-transition>
                                            <p class="tg-menu-title">پاسخ‌های آماده</p>
                                            @foreach(["سلام، در خدمت شما هستیم.", "لطفاً جزئیات بیشتری ارسال کنید.", "درخواست شما در حال بررسی است.", "لطفاً یک بار دیگر بررسی کنید و نتیجه را اعلام کنید."] as $quick)
                                                <button type="button" class="tg-menu-item" data-reply="{{ $quick }}" @click="qr = false; $wire.useQuickReply($el.dataset.reply)">
                                                    <x-icon name="chat" />
                                                    <span>{{ $quick }}</span>
                                                </button>
                                            @endforeach
                                        </div>
                                    </div>
                                    <textarea x-ref="composer" wire:model="reply" rows="1" dir="auto" placeholder="پیام خود را بنویسید..." aria-label="متن پاسخ" @keydown.enter="if (! $event.shiftKey && ! $event.isComposing) { $event.preventDefault(); $wire.sendReply(); }" @tg-reply-sent.window="$nextTick(() => $refs.composer.focus())"></textarea>
                                </div>
                                <button type="submit" class="tg-send" aria-label="ارسال پاسخ" wire:loading.attr="disabled" wire:target="sendReply">
                                    <span wire:loading.remove wire:target="sendReply"><x-icon name="send" /></span>
                                    <span class="tg-spinner" wire:loading wire:target="sendReply"></span>
                                </button>
                            </form>
                        </div>
                    @else
                        <div class="tg-closed-bar">
                            <span class="tg-closed-icon"><x-icon name="lock" /></span>
                            <div>
                                <b>این تیکت بسته شده است</b>
                                <p>برای ادامه گفتگو، تیکت را دوباره باز کنید.</p>
                            </div>
                            <button type="button" class="tg-btn tg-btn-ghost" wire:click="reopenTicket">باز کردن</button>
                        </div>
                    @endif
                @else
                    <div class="tg-empty">
                        <span class="tg-empty-icon"><x-icon name="send" /></span>
                        <h2>یک گفتگو را انتخاب کنید</h2>
                        <p>از فهرست کنار، تیکت مشتری را باز کنید تا پیام‌ها، وضعیت و سابقه گفتگو را ببینید.</p>
                        <div class="tg-empty-stats">
                            <span class="tg-stat"><b>{{ $fa($stats["open"]) }}</b> باز</span>
                            <span class="tg-stat"><b>{{ $fa($stats["answered"]) }}</b> پاسخ داده‌شده</span>
                            <span class="tg-stat"><b>{{ $fa($stats["closed"]) }}</b> بسته</span>
                        </div>
                    </div>
                @endif
            @elseif($tab === "faqs")
                @if($selectedFaq)
                    @php $faqEyeIcon = $selectedFaq->is_published ? "eye-off" : "eye"; @endphp
                    <header class="tg-chat-head">
                        <button type="button" class="tg-icon-btn tg-back-btn" wire:click="backToList" aria-label="بازگشت به فهرست">
                            <x-icon name="arrow-right" />
                        </button>
                        <span class="tg-doc-avatar"><x-icon name="faq" /></span>
                        <div class="tg-chat-head-text">
                            <h2>سؤال متداول</h2>
                            <p>
                                <span class="tg-status-dot {{ $selectedFaq->is_published ? "is-answered" : "is-closed" }}"></span>
                                <span>{{ $selectedFaq->is_published ? "منتشرشده" : "پیش‌نویس" }}</span>
                                <span class="tg-dot-sep">·</span>
                                <span>{{ $selectedFaq->category?->name ?? "عمومی" }}</span>
                            </p>
                        </div>
                        <div class="tg-head-actions tg-head-actions-desktop">
                            <button type="button" class="tg-icon-btn" wire:click="openFaq" aria-label="سؤال متداول جدید">
                                <x-icon name="plus" />
                            </button>
                            <button type="button" class="tg-icon-btn" wire:click="openFaq({{ $selectedFaq->id }})" aria-label="ویرایش سؤال">
                                <x-icon name="edit" />
                            </button>
                            <button type="button" class="tg-icon-btn" wire:click="toggleFaq({{ $selectedFaq->id }})" aria-label="{{ $selectedFaq->is_published ? "لغو انتشار" : "انتشار" }}">
                                <x-icon :name="$faqEyeIcon" />
                            </button>
                            <button type="button" class="tg-icon-btn is-danger" wire:click="deleteFaq({{ $selectedFaq->id }})" wire:confirm="این سؤال متداول حذف شود؟" aria-label="حذف سؤال">
                                <x-icon name="trash" />
                            </button>
                        </div>
                        <div class="tg-head-actions tg-head-actions-mobile" x-data="{ docMenu: false }" @click.outside="docMenu = false">
                            <button type="button" class="tg-icon-btn" @click="docMenu = !docMenu" :aria-expanded="docMenu" aria-haspopup="true" aria-label="مدیریت سؤال">
                                <x-icon name="more" />
                            </button>
                            <div class="tg-menu" x-show="docMenu" x-cloak x-transition.origin.top.left>
                                <p class="tg-menu-title">مدیریت سؤال</p>
                                <button type="button" class="tg-menu-item" wire:click="openFaq" @click="docMenu = false">
                                    <x-icon name="plus" />
                                    <span>سؤال جدید</span>
                                </button>
                                <button type="button" class="tg-menu-item" wire:click="openFaq({{ $selectedFaq->id }})" @click="docMenu = false">
                                    <x-icon name="edit" />
                                    <span>ویرایش سؤال</span>
                                </button>
                                <button type="button" class="tg-menu-item" wire:click="toggleFaq({{ $selectedFaq->id }})" @click="docMenu = false">
                                    <x-icon :name="$faqEyeIcon" />
                                    <span>{{ $selectedFaq->is_published ? "لغو انتشار" : "انتشار" }}</span>
                                </button>
                                <div class="tg-menu-sep"></div>
                                <button type="button" class="tg-menu-item is-danger" wire:click="deleteFaq({{ $selectedFaq->id }})" wire:confirm="این سؤال متداول حذف شود؟" @click="docMenu = false">
                                    <x-icon name="trash" />
                                    <span>حذف سؤال</span>
                                </button>
                            </div>
                        </div>
                    </header>
                    <div class="tg-doc-body">
                        <article class="tg-doc-card">
                            <div class="tg-doc-meta">
                                <span class="tg-pill {{ $selectedFaq->is_published ? "is-green" : "is-muted" }}">{{ $selectedFaq->is_published ? "منتشرشده" : "پیش‌نویس" }}</span>
                                <span class="tg-pill">{{ $selectedFaq->category?->name ?? "بدون دسته‌بندی" }}</span>
                                <span class="tg-pill">FAQ</span>
                            </div>
                            <h1 class="tg-doc-question">{{ $selectedFaq->question }}</h1>
                            <div class="tg-doc-answer">{!! \Illuminate\Support\Str::markdown($selectedFaq->answer, ["html_input" => "strip", "allow_unsafe_links" => false]) !!}</div>
                            <div class="tg-doc-foot">
                                <span>آخرین ویرایش: {{ $fa(jdate($selectedFaq->updated_at)->format("Y/m/d H:i")) }}</span>
                                <span>ایجاد: {{ $fa(jdate($selectedFaq->created_at)->format("Y/m/d")) }}</span>
                                <span>{{ $fa($selectedFaq->views) }} بازدید</span>
                            </div>
                            <div class="tg-doc-actions">
                                <button type="button" class="tg-btn" wire:click="openFaq({{ $selectedFaq->id }})">
                                    <x-icon name="edit" />
                                    <span>ویرایش سؤال</span>
                                </button>
                                <button type="button" class="tg-btn tg-btn-ghost" wire:click="toggleFaq({{ $selectedFaq->id }})">
                                    <x-icon :name="$faqEyeIcon" />
                                    <span>{{ $selectedFaq->is_published ? "لغو انتشار" : "انتشار" }}</span>
                                </button>
                            </div>
                        </article>
                    </div>
                @else
                    <div class="tg-empty">
                        <span class="tg-empty-icon"><x-icon name="faq" /></span>
                        <h2>سؤال متداولی انتخاب نشده است</h2>
                        <p>یک سؤال را از فهرست باز کنید یا یک سؤال جدید برای کاربران بنویسید.</p>
                        <button type="button" class="tg-btn" wire:click="openFaq">
                            <x-icon name="plus" />
                            <span>سؤال جدید</span>
                        </button>
                    </div>
                @endif
            @else
                @if($selectedCategory)
                    @php $categoryEyeIcon = $selectedCategory->is_active ? "eye-off" : "eye"; @endphp
                    <header class="tg-chat-head">
                        <button type="button" class="tg-icon-btn tg-back-btn" wire:click="backToList" aria-label="بازگشت به فهرست">
                            <x-icon name="arrow-right" />
                        </button>
                        @if($selectedCategory->icon)
                            <span class="tg-doc-avatar" style="font-size: 21px;">{{ $selectedCategory->icon }}</span>
                        @else
                            <span class="tg-doc-avatar"><x-icon name="category" /></span>
                        @endif
                        <div class="tg-chat-head-text">
                            <h2>{{ $selectedCategory->name }}</h2>
                            <p>
                                <span class="tg-status-dot {{ $selectedCategory->is_active ? "is-answered" : "is-closed" }}"></span>
                                <span>{{ $selectedCategory->is_active ? "فعال" : "غیرفعال" }}</span>
                                <span class="tg-dot-sep">·</span>
                                <span>{{ $audiences[$selectedCategory->audience] ?? "همه مخاطبان" }}</span>
                            </p>
                        </div>
                        <div class="tg-head-actions tg-head-actions-desktop">
                            <button type="button" class="tg-icon-btn" wire:click="openCategory" aria-label="دسته‌بندی جدید">
                                <x-icon name="plus" />
                            </button>
                            <button type="button" class="tg-icon-btn" wire:click="openCategory({{ $selectedCategory->id }})" aria-label="ویرایش دسته‌بندی">
                                <x-icon name="edit" />
                            </button>
                            <button type="button" class="tg-icon-btn" wire:click="toggleCategory({{ $selectedCategory->id }})" aria-label="{{ $selectedCategory->is_active ? "غیرفعال کردن" : "فعال کردن" }}">
                                <x-icon :name="$categoryEyeIcon" />
                            </button>
                            <button type="button" class="tg-icon-btn is-danger" wire:click="deleteCategory({{ $selectedCategory->id }})" wire:confirm="این دسته‌بندی حذف شود؟" aria-label="حذف دسته‌بندی">
                                <x-icon name="trash" />
                            </button>
                        </div>
                        <div class="tg-head-actions tg-head-actions-mobile" x-data="{ docMenu: false }" @click.outside="docMenu = false">
                            <button type="button" class="tg-icon-btn" @click="docMenu = !docMenu" :aria-expanded="docMenu" aria-haspopup="true" aria-label="مدیریت دسته‌بندی">
                                <x-icon name="more" />
                            </button>
                            <div class="tg-menu" x-show="docMenu" x-cloak x-transition.origin.top.left>
                                <p class="tg-menu-title">مدیریت دسته‌بندی</p>
                                <button type="button" class="tg-menu-item" wire:click="openCategory" @click="docMenu = false">
                                    <x-icon name="plus" />
                                    <span>دسته‌بندی جدید</span>
                                </button>
                                <button type="button" class="tg-menu-item" wire:click="openCategory({{ $selectedCategory->id }})" @click="docMenu = false">
                                    <x-icon name="edit" />
                                    <span>ویرایش دسته‌بندی</span>
                                </button>
                                <button type="button" class="tg-menu-item" wire:click="toggleCategory({{ $selectedCategory->id }})" @click="docMenu = false">
                                    <x-icon :name="$categoryEyeIcon" />
                                    <span>{{ $selectedCategory->is_active ? "غیرفعال کردن" : "فعال کردن" }}</span>
                                </button>
                                <div class="tg-menu-sep"></div>
                                <button type="button" class="tg-menu-item is-danger" wire:click="deleteCategory({{ $selectedCategory->id }})" wire:confirm="این دسته‌بندی حذف شود؟" @click="docMenu = false">
                                    <x-icon name="trash" />
                                    <span>حذف دسته‌بندی</span>
                                </button>
                            </div>
                        </div>
                    </header>
                    <div class="tg-doc-body">
                        <article class="tg-doc-card">
                            <div class="tg-doc-meta">
                                <span class="tg-pill {{ $selectedCategory->is_active ? "is-green" : "is-muted" }}">{{ $selectedCategory->is_active ? "فعال" : "غیرفعال" }}</span>
                                <span class="tg-pill">{{ $audiences[$selectedCategory->audience] ?? "همه مخاطبان" }}</span>
                                <span class="tg-pill">دسته‌بندی</span>
                            </div>
                            <h1 class="tg-doc-question">{{ $selectedCategory->name }}</h1>
                            <p class="tg-doc-sub">{{ $selectedCategory->description ?: "برای این دسته‌بندی توضیحی ثبت نشده است." }}</p>
                            <div class="tg-doc-stats">
                                <div>
                                    <b>{{ $fa($selectedCategory->faqs_count) }}</b>
                                    <span>سؤال متداول</span>
                                </div>
                                <div>
                                    <b>{{ $fa($selectedCategory->tickets_count) }}</b>
                                    <span>تیکت مرتبط</span>
                                </div>
                                <div>
                                    <b>{{ $fa($selectedCategory->sort_order) }}</b>
                                    <span>ترتیب نمایش</span>
                                </div>
                            </div>
                            <div class="tg-doc-foot">
                                <span>ایجاد: {{ $fa(jdate($selectedCategory->created_at)->format("Y/m/d")) }}</span>
                                <span>آخرین ویرایش: {{ $fa(jdate($selectedCategory->updated_at)->format("Y/m/d")) }}</span>
                            </div>
                        </article>
                    </div>
                @else
                    <div class="tg-empty">
                        <span class="tg-empty-icon"><x-icon name="category" /></span>
                        <h2>دسته‌بندی انتخاب نشده است</h2>
                        <p>دسته‌بندی‌ها تیکت‌ها و سؤالات متداول را مرتب می‌کنند. یک دسته‌بندی بسازید یا از فهرست انتخاب کنید.</p>
                        <button type="button" class="tg-btn" wire:click="openCategory">
                            <x-icon name="plus" />
                            <span>دسته‌بندی جدید</span>
                        </button>
                    </div>
                @endif
            @endif
        </section>
    </div>

    @if($faqModal)
        <div class="tg-modal-overlay" role="presentation" wire:click="closeModals">
            <div class="tg-modal" role="dialog" aria-modal="true" aria-labelledby="faq-modal-title" @click.stop>
                <div class="tg-modal-head">
                    <div>
                        <span class="tg-modal-kicker">مرکز دانش</span>
                        <h2 id="faq-modal-title">{{ $editingFaqId ? "ویرایش سؤال متداول" : "سؤال متداول جدید" }}</h2>
                    </div>
                    <button type="button" class="tg-icon-btn" wire:click="closeModals" aria-label="بستن">
                        <x-icon name="close" />
                    </button>
                </div>
                <div class="tg-form">
                    <div class="tg-field">
                        <label for="support-faq-question">عنوان سؤال</label>
                        <input id="support-faq-question" type="text" class="tg-input" wire:model="faqQuestion" placeholder="مثلاً: چگونه سرویس خود را تمدید کنم؟" maxlength="500" autofocus>
                        @error("faqQuestion") <p class="tg-field-error">{{ $message }}</p> @enderror
                    </div>
                    <div class="tg-field">
                        <label for="support-faq-answer">پاسخ کامل</label>
                        <textarea id="support-faq-answer" class="tg-textarea" rows="8" wire:model="faqAnswer" placeholder="پاسخ دقیق و قابل فهم را بنویسید..."></textarea>
                        @error("faqAnswer") <p class="tg-field-error">{{ $message }}</p> @enderror
                    </div>
                    <div class="tg-field">
                        <label for="support-faq-category">دسته‌بندی</label>
                        <select id="support-faq-category" class="tg-select" wire:model="faqCategory">
                            <option value="">دسته‌بندی عمومی</option>
                            @foreach($categories as $category)
                                <option value="{{ $category->id }}">{{ $category->name }}</option>
                            @endforeach
                        </select>
                        @error("faqCategory") <p class="tg-field-error">{{ $message }}</p> @enderror
                    </div>
                </div>
                <div class="tg-modal-foot">
                    <button type="button" class="tg-btn tg-btn-ghost" wire:click="closeModals">انصراف</button>
                    <button type="button" class="tg-btn" wire:click="saveFaq" wire:loading.attr="disabled" wire:target="saveFaq">
                        <span wire:loading.remove wire:target="saveFaq">{{ $editingFaqId ? "ذخیره تغییرات" : "ذخیره سؤال" }}</span>
                        <span wire:loading wire:target="saveFaq">در حال ذخیره...</span>
                    </button>
                </div>
            </div>
        </div>
    @endif

    @if($categoryModal)
        <div class="tg-modal-overlay" role="presentation" wire:click="closeModals">
            <div class="tg-modal" role="dialog" aria-modal="true" aria-labelledby="category-modal-title" @click.stop>
                <div class="tg-modal-head">
                    <div>
                        <span class="tg-modal-kicker">ساختار پشتیبانی</span>
                        <h2 id="category-modal-title">{{ $editingCategoryId ? "ویرایش دسته‌بندی" : "دسته‌بندی جدید" }}</h2>
                    </div>
                    <button type="button" class="tg-icon-btn" wire:click="closeModals" aria-label="بستن">
                        <x-icon name="close" />
                    </button>
                </div>
                <div class="tg-form">
                    <div class="tg-field">
                        <label for="support-category-name">نام دسته‌بندی</label>
                        <input id="support-category-name" type="text" class="tg-input" wire:model="categoryName" placeholder="مثلاً: مشکلات اتصال" maxlength="120" autofocus>
                        @error("categoryName") <p class="tg-field-error">{{ $message }}</p> @enderror
                    </div>
                    <div class="tg-field">
                        <label for="support-category-icon">آیکون یا ایموجی</label>
                        <input id="support-category-icon" type="text" class="tg-input" wire:model="categoryIcon" placeholder="مثلاً 🌐" maxlength="30">
                    </div>
                    <div class="tg-field">
                        <label for="support-category-description">توضیح</label>
                        <textarea id="support-category-description" class="tg-textarea" rows="3" wire:model="categoryDescription" placeholder="توضیح کوتاه درباره این دسته‌بندی..."></textarea>
                    </div>
                    <div class="tg-field">
                        <label for="support-category-audience">مخاطب</label>
                        <select id="support-category-audience" class="tg-select" wire:model="categoryAudience">
                            <option value="all">همه</option>
                            <option value="customers">مشتریان</option>
                            <option value="agents">نمایندگان</option>
                        </select>
                    </div>
                    <label class="tg-check" for="support-category-active">
                        <input id="support-category-active" type="checkbox" wire:model="categoryActive">
                        <span>
                            <b>دسته‌بندی فعال باشد</b>
                            <span>در فرم ثبت تیکت و فهرست سؤالات متداول نمایش داده شود.</span>
                        </span>
                    </label>
                </div>
                <div class="tg-modal-foot">
                    <button type="button" class="tg-btn tg-btn-ghost" wire:click="closeModals">انصراف</button>
                    <button type="button" class="tg-btn" wire:click="saveCategory" wire:loading.attr="disabled" wire:target="saveCategory">
                        <span wire:loading.remove wire:target="saveCategory">{{ $editingCategoryId ? "ذخیره تغییرات" : "ذخیره دسته‌بندی" }}</span>
                        <span wire:loading wire:target="saveCategory">در حال ذخیره...</span>
                    </button>
                </div>
            </div>
        </div>
    @endif
</div>
