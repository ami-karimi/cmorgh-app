@php
    $statuses = \App\Services\SupportService::statuses();

    $faDigitMap = [
        "0" => "۰", "1" => "۱", "2" => "۲", "3" => "۳", "4" => "۴",
        "5" => "۵", "6" => "۶", "7" => "۷", "8" => "۸", "9" => "۹",
    ];
    $fa = fn ($value) => strtr((string) $value, $faDigitMap);
    $statusClass = fn ($status) => "is-" . str_replace("_", "-", (string) $status);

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

    $previewText = function ($ticket) {
        $text = $ticket->latestMessage?->message ?? $ticket->initial_message ?? "";

        return \Illuminate\Support\Str::limit(\Illuminate\Support\Str::squish((string) $text), 46);
    };

    $previewSender = function ($ticket) {
        $last = $ticket->latestMessage;

        if (! $last) {
            return "شما";
        }

        return $last->user_id === auth()->id() ? "شما" : "پشتیبانی";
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
    ];
    $stepLabels = [
        1 => "موضوع",
        2 => "سرویس",
        3 => "توضیحات",
    ];

    $selectedMessages = $selected ? $selected->messages : collect();
    $totalMessages = $selectedMessages->count();
    $hasSelection = match ($tab) {
        "faqs" => $selectedFaq !== null,
        "new" => true,
        default => $selected !== null,
    };
    $roleLabel = in_array($role, ["admin", "manager"], true)
        ? "پنل مدیریت"
        : (in_array($role, ["agent", "sub_agent"], true) ? "پنل نمایندگی" : "پنل کاربری");

    $staffName = function ($message) {
        $name = $message->user?->name;

        return ($name && ! in_array($name, ["system", "سیستم"], true)) ? $name : "پشتیبانی";
    };
@endphp

<div dir="rtl" class="tg-support {{ $roleClass }}">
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
                        <p>{{ $roleLabel }} · همراه سیمرغ</p>
                    </div>
                </div>

                <div class="tg-sidebar-actions">
                    <button type="button" class="tg-icon-btn" wire:click="startNewTicket" aria-label="ثبت تیکت جدید">
                        <x-icon name="plus" />
                    </button>
                </div>
            </header>

            <nav class="tg-folders" aria-label="بخش‌های پشتیبانی">
                <button type="button" class="tg-folder {{ $tab === "tickets" ? "is-active" : "" }}" wire:click="showTicketsTab" aria-current="{{ $tab === "tickets" ? "page" : "false" }}">
                    <x-icon name="chat" />
                    <span>گفتگوها</span>
                    <b>{{ $fa($tickets->count()) }}</b>
                </button>
                <button type="button" class="tg-folder {{ $tab === "faqs" ? "is-active" : "" }}" wire:click="showFaqsTab" aria-current="{{ $tab === "faqs" ? "page" : "false" }}">
                    <x-icon name="faq" />
                    <span>راهنما</span>
                    <b>{{ $fa($faqs->count()) }}</b>
                </button>
                <button type="button" class="tg-folder {{ $tab === "new" ? "is-active" : "" }}" wire:click="startNewTicket" aria-current="{{ $tab === "new" ? "page" : "false" }}">
                    <x-icon name="plus" />
                    <span>تیکت جدید</span>
                </button>
            </nav>

            @if($tab === "faqs")
                <div class="tg-search">
                    <x-icon name="search" />
                    <input type="search" wire:model.live.debounce.400ms="search" placeholder="جستجو در راهنما..." aria-label="جستجو در راهنمای پشتیبانی">
                    @if(trim($search) !== "")
                        <button type="button" class="tg-search-clear" wire:click="clearFaqSearch" aria-label="پاک کردن جستجو">
                            <x-icon name="close" />
                        </button>
                    @endif
                </div>

                <div class="tg-list-toolbar">
                    <div class="tg-select-wrap">
                        <x-icon name="filter" />
                        <select wire:model.live="faqCategoryId" aria-label="فیلتر دسته‌بندی راهنما">
                            <option value="">همه دسته‌ها</option>
                            @foreach($categories as $category)
                                <option value="{{ $category->id }}">{{ $category->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <span class="tg-list-count">{{ $fa($faqs->count()) }} راهنما</span>
                </div>

                <div class="tg-list" wire:loading.class="is-loading" wire:target="search,faqCategoryId,selectFaq">
                    @forelse($faqs as $faq)
                        @php $isActive = $selectedFaq && $selectedFaq->id === $faq->id; @endphp
                        <button type="button" wire:key="faq-row-{{ $faq->id }}" wire:click="selectFaq({{ $faq->id }})" class="tg-chat-row {{ $isActive ? "is-active" : "" }}" aria-current="{{ $isActive ? "true" : "false" }}">
                            <span class="tg-doc-avatar"><x-icon name="faq" /></span>
                            <span class="tg-chat-row-main">
                                <span class="tg-chat-row-top">
                                    <b class="tg-chat-name">{{ $faq->question }}</b>
                                    <time>{{ $chatTime($faq->updated_at) }}</time>
                                </span>
                                <span class="tg-chat-row-bottom">
                                    <span class="tg-chat-preview">{{ $faq->category?->name ?? "عمومی" }}</span>
                                    <span class="tg-pill">راهنما</span>
                                </span>
                            </span>
                        </button>
                    @empty
                        <div class="tg-list-empty">
                            <x-icon name="faq" />
                            <b>راهنمایی پیدا نشد</b>
                            <p>عبارت جستجو یا فیلتر دسته‌بندی را تغییر دهید.</p>
                        </div>
                    @endforelse
                </div>
            @else
                <div class="tg-list-toolbar">
                    <span class="tg-list-caption">گفتگوهای پشتیبانی</span>
                    <span class="tg-list-count">{{ $fa($tickets->count()) }} تیکت</span>
                </div>

                <div class="tg-list" wire:loading.class="is-loading" wire:target="openTicket,startNewTicket">
                    @forelse($tickets as $ticket)
                        @php
                            $isActive = $selected && $selected->id === $ticket->id;
                            $av = $avatarFor($ticket->id);
                            $activity = $ticket->last_reply_at ?? $ticket->updated_at ?? $ticket->created_at;
                        @endphp
                        <button type="button" wire:key="ticket-row-{{ $ticket->id }}" wire:click="openTicket({{ $ticket->id }})" class="tg-chat-row {{ $isActive ? "is-active" : "" }}" aria-current="{{ $isActive ? "true" : "false" }}" title="#{{ $ticket->number }} · {{ $ticket->category?->name ?? "عمومی" }}">
                            <span class="tg-avatar" style="--av1: {{ $av[0] }}; --av2: {{ $av[1] }};">
                                <x-icon name="support" />
                            </span>
                            <span class="tg-chat-row-main">
                                <span class="tg-chat-row-top">
                                    <b class="tg-chat-name">{{ $ticket->subject }}</b>
                                    <time>{{ $chatTime($activity) }}</time>
                                </span>
                                <span class="tg-chat-row-bottom">
                                    <span class="tg-chat-preview"><span class="tg-chat-user">{{ $previewSender($ticket) }}:</span> {{ $previewText($ticket) ?: "بدون پیام" }}</span>
                                    <span class="tg-status {{ $statusClass($ticket->status) }}">{{ $statuses[$ticket->status] ?? $ticket->status_label }}</span>
                                </span>
                            </span>
                        </button>
                    @empty
                        <div class="tg-list-empty">
                            <x-icon name="inbox" />
                            <b>هنوز گفتگویی ندارید</b>
                            <p>برای دریافت پاسخ سریع‌تر، یک تیکت جدید ثبت کنید.</p>
                            <button type="button" class="tg-btn" wire:click="startNewTicket">
                                <x-icon name="plus" />
                                <span>ثبت تیکت جدید</span>
                            </button>
                        </div>
                    @endforelse
                </div>
            @endif

            <footer class="tg-sidebar-foot">
                <span class="tg-foot-dot"></span>
                <span>{{ $roleLabel }}</span>
                <span class="tg-foot-spacer"></span>
                @if($telegramSupport)
                    <a href="{{ $telegramSupport }}" target="_blank" rel="noopener" class="tg-foot-link">
                        <x-icon name="send" />
                        <span>پشتیبانی تلگرام</span>
                    </a>
                @else
                    <span>همراه سیمرغ</span>
                @endif
            </footer>
        </aside>

        <section class="tg-main {{ $hasSelection ? "" : "tg-mobile-hidden" }}" aria-label="پنل پشتیبانی">
            @if($tab === "tickets")
                @if($selected)
                    @php $supportAv = $avatarFor($selected->id); @endphp
                    <header class="tg-chat-head">
                        <button type="button" class="tg-icon-btn tg-back-btn" wire:click="backToList" aria-label="بازگشت به فهرست">
                            <x-icon name="arrow-right" />
                        </button>
                        <span class="tg-avatar tg-avatar--head" style="--av1: {{ $supportAv[0] }}; --av2: {{ $supportAv[1] }};">
                            <x-icon name="support" />
                        </span>
                        <div class="tg-chat-head-text">
                            <h2>پشتیبانی همراه سیمرغ</h2>
                            <p>
                                <span class="tg-status-dot {{ $statusClass($selected->status) }}"></span>
                                <span>{{ $statuses[$selected->status] ?? $selected->status_label }}</span>
                                <span class="tg-dot-sep">·</span>
                                <span dir="ltr">#{{ $selected->number }}</span>
                            </p>
                        </div>
                        <div class="tg-head-actions" x-data="{ details: false }" @click.outside="details = false">
                            <button type="button" class="tg-icon-btn" @click="details = !details" :aria-expanded="details" aria-haspopup="true" aria-label="اطلاعات تیکت">
                                <x-icon name="more" />
                            </button>
                            <div class="tg-menu" x-show="details" x-cloak x-transition.origin.top.left>
                                <p class="tg-menu-title">اطلاعات تیکت</p>
                                <div class="tg-menu-meta">
                                    <span>شماره: <bdi dir="ltr">#{{ $selected->number }}</bdi></span>
                                    <span>موضوع: {{ $selected->subject }}</span>
                                    <span>دسته: {{ $selected->category?->name ?? "عمومی" }}</span>
                                    @if($selected->account)
                                        <span>سرویس: <bdi dir="ltr">{{ $selected->account->username }}</bdi></span>
                                    @endif
                                    <span>اولویت: {{ $priorities[$selected->priority] ?? $selected->priority ?? "عادی" }}</span>
                                    <span>ایجاد: {{ $fa(jdate($selected->created_at)->format("Y/m/d")) }}</span>
                                </div>
                                <div class="tg-menu-sep"></div>
                                <button type="button" class="tg-menu-item" wire:click="startNewTicket" @click="details = false">
                                    <x-icon name="plus" />
                                    <span>ثبت تیکت جدید</span>
                                </button>
                                @if($telegramSupport)
                                    <a href="{{ $telegramSupport }}" target="_blank" rel="noopener" class="tg-menu-item">
                                        <x-icon name="send" />
                                        <span>پشتیبانی تلگرام</span>
                                    </a>
                                @endif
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

                    <div class="tg-messages" wire:key="user-support-messages-{{ $selected->id }}-{{ $totalMessages }}" x-init="$nextTick(() => { $el.scrollTop = $el.scrollHeight })" role="log" aria-live="polite" aria-label="پیام‌های تیکت">
                        @php $lastDay = null; @endphp
                        @forelse($selectedMessages as $message)
                            @php
                                $dayKey = jdate($message->created_at)->format("Y/m/d");
                                $isMine = $message->user_id === auth()->id();
                                $msgAv = $avatarFor($selected->id);
                            @endphp
                            @if($dayKey !== $lastDay)
                                <div class="tg-day"><span>{{ $dayLabel($message->created_at) }}</span></div>
                                @php $lastDay = $dayKey; @endphp
                            @endif
                            <div class="tg-msg {{ $isMine ? "is-out" : "is-in" }}" wire:key="user-support-message-{{ $message->id }}">
                                @if(! $isMine)
                                    <span class="tg-msg-avatar" style="--av1: {{ $msgAv[0] }}; --av2: {{ $msgAv[1] }};">
                                        <x-icon name="support" />
                                    </span>
                                @endif
                                <div class="tg-bubble">
                                    @if(! $isMine)
                                        <span class="tg-bubble-name">{{ $staffName($message) }}</span>
                                    @endif
                                    <p class="tg-bubble-text" dir="auto">{{ $message->message }}</p>
                                    <div class="tg-bubble-meta">
                                        @if($isMine)
                                            <span class="tg-bubble-author">شما</span>
                                        @endif
                                        <time>{{ $clock($message->created_at) }}</time>
                                        @if($isMine)
                                            <span class="tg-ticks" title="ارسال شده"><x-icon name="checks" /></span>
                                        @endif
                                    </div>
                                </div>
                            </div>
                        @empty
                            <div class="tg-day"><span>{{ $dayLabel($selected->created_at) }}</span></div>
                            <div class="tg-msg is-out">
                                <div class="tg-bubble">
                                    <p class="tg-bubble-text" dir="auto">{{ $selected->initial_message ?: "پیامی برای این تیکت ثبت نشده است." }}</p>
                                    <div class="tg-bubble-meta">
                                        <span class="tg-bubble-author">شما</span>
                                        <time>{{ $clock($selected->created_at) }}</time>
                                        <span class="tg-ticks" title="ارسال شده"><x-icon name="checks" /></span>
                                    </div>
                                </div>
                            </div>
                        @endforelse
                    </div>

                    @if($selected->status !== "closed")
                        <div class="tg-composer-wrap">
                            @error("reply")
                                <p class="tg-compose-error">{{ $message }}</p>
                            @enderror
                            <form class="tg-composer" wire:submit="reply" x-data="{ qr: false }" @click.outside="qr = false">
                                <div class="tg-composer-box">
                                    <div class="tg-quick-wrap">
                                        <button type="button" class="tg-icon-btn tg-quick-btn" @click="qr = !qr" :aria-expanded="qr" aria-haspopup="true" aria-label="پاسخ‌های سریع">
                                            <x-icon name="bolt" />
                                        </button>
                                        <div class="tg-menu tg-quick-menu" x-show="qr" x-cloak x-transition>
                                            <p class="tg-menu-title">پاسخ‌های سریع</p>
                                            @foreach(["سلام، مشکل من هنوز برطرف نشده است.", "لطفاً درخواست من را بررسی کنید.", "ممنون، مشکل حل شد."] as $quick)
                                                <button type="button" class="tg-menu-item" data-reply="{{ $quick }}" @click="qr = false; $wire.useQuickReply($el.dataset.reply)">
                                                    <x-icon name="chat" />
                                                    <span>{{ $quick }}</span>
                                                </button>
                                            @endforeach
                                        </div>
                                    </div>
                                    <textarea x-ref="composer" wire:model="reply" rows="1" dir="auto" placeholder="پیام خود را بنویسید..." aria-label="متن پاسخ" @keydown.enter="if (! $event.shiftKey && ! $event.isComposing) { $event.preventDefault(); $wire.reply(); }" @user-support-reply-sent.window="$nextTick(() => $refs.composer.focus())"></textarea>
                                </div>
                                <button type="submit" class="tg-send" aria-label="ارسال پاسخ" wire:loading.attr="disabled" wire:target="reply">
                                    <span wire:loading.remove wire:target="reply"><x-icon name="send" /></span>
                                    <span class="tg-spinner" wire:loading wire:target="reply"></span>
                                </button>
                            </form>
                        </div>
                    @else
                        <div class="tg-closed-bar">
                            <span class="tg-closed-icon"><x-icon name="lock" /></span>
                            <div>
                                <b>این تیکت بسته شده است</b>
                                <p>برای ادامه گفتگو، یک تیکت جدید ثبت کنید.</p>
                            </div>
                            <button type="button" class="tg-btn tg-btn-ghost" wire:click="startNewTicket">تیکت جدید</button>
                        </div>
                    @endif
                @else
                    <div class="tg-empty">
                        <span class="tg-empty-icon"><x-icon name="send" /></span>
                        <h2>گفتگو را انتخاب کنید</h2>
                        <p>از فهرست کنار، یکی از گفتگوهای خود را باز کنید یا برای شروع یک تیکت جدید ثبت کنید.</p>
                        <div class="tg-empty-actions">
                            <button type="button" class="tg-btn" wire:click="startNewTicket">
                                <x-icon name="plus" />
                                <span>ثبت تیکت جدید</span>
                            </button>
                            <button type="button" class="tg-btn tg-btn-ghost" wire:click="showFaqsTab">
                                <x-icon name="faq" />
                                <span>مرور راهنماها</span>
                            </button>
                        </div>
                    </div>
                @endif
            @elseif($tab === "faqs")
                @if($selectedFaq)
                    <header class="tg-chat-head">
                        <button type="button" class="tg-icon-btn tg-back-btn" wire:click="backToList" aria-label="بازگشت به فهرست">
                            <x-icon name="arrow-right" />
                        </button>
                        <span class="tg-doc-avatar"><x-icon name="faq" /></span>
                        <div class="tg-chat-head-text">
                            <h2>راهنمای پشتیبانی</h2>
                            <p>
                                <span class="tg-status-dot is-answered"></span>
                                <span>راهنما</span>
                                <span class="tg-dot-sep">·</span>
                                <span>{{ $selectedFaq->category?->name ?? "عمومی" }}</span>
                            </p>
                        </div>
                        <div class="tg-head-actions">
                            <button type="button" class="tg-icon-btn" wire:click="startTicketFromFaq" aria-label="ثبت تیکت مرتبط">
                                <x-icon name="plus" />
                            </button>
                        </div>
                    </header>
                    <div class="tg-doc-body">
                        <article class="tg-doc-card">
                            <div class="tg-doc-meta">
                                <span class="tg-pill">راهنمای پشتیبانی</span>
                                <span class="tg-pill">{{ $selectedFaq->category?->name ?? "عمومی" }}</span>
                            </div>
                            <h1 class="tg-doc-question">{{ $selectedFaq->question }}</h1>
                            <div class="tg-doc-answer">{!! \Illuminate\Support\Str::markdown($selectedFaq->answer, ["html_input" => "strip", "allow_unsafe_links" => false]) !!}</div>
                            <div class="tg-doc-foot">
                                <span>آخرین ویرایش: {{ $fa(jdate($selectedFaq->updated_at)->format("Y/m/d H:i")) }}</span>
                                <span>{{ $fa($selectedFaq->views) }} بازدید</span>
                            </div>
                            <div class="tg-doc-actions">
                                <button type="button" class="tg-btn" wire:click="startTicketFromFaq">
                                    <x-icon name="plus" />
                                    <span>ثبت تیکت مرتبط</span>
                                </button>
                                @if($selectedFaq->action_url)
                                    <a href="{{ $selectedFaq->action_url }}" class="tg-btn tg-btn-ghost">
                                        <x-icon name="chat" />
                                        <span>راهنمای مرتبط</span>
                                    </a>
                                @endif
                            </div>
                        </article>
                    </div>
                @else
                    <div class="tg-empty">
                        <span class="tg-empty-icon"><x-icon name="faq" /></span>
                        <h2>یک راهنما انتخاب کنید</h2>
                        <p>پاسخ سؤال‌های پرتکرار را از فهرست کنار بخوانید یا اگر مشکل باقی ماند، تیکت جدیدی ثبت کنید.</p>
                        <div class="tg-empty-actions">
                            <button type="button" class="tg-btn" wire:click="startNewTicket">
                                <x-icon name="plus" />
                                <span>ثبت تیکت جدید</span>
                            </button>
                        </div>
                    </div>
                @endif
            @else
                <header class="tg-chat-head">
                    <button type="button" class="tg-icon-btn tg-back-btn" wire:click="cancelNewTicket" aria-label="بازگشت به گفتگوها">
                        <x-icon name="arrow-right" />
                    </button>
                    <span class="tg-doc-avatar"><x-icon name="plus" /></span>
                    <div class="tg-chat-head-text">
                        <h2>تیکت جدید</h2>
                        <p>مرحله {{ $fa($step) }} از ۳ · {{ $stepLabels[$step] ?? "" }}</p>
                    </div>
                    <div class="tg-head-actions tg-head-actions-desktop">
                        <button type="button" class="tg-icon-btn" wire:click="cancelNewTicket" aria-label="بستن فرم">
                            <x-icon name="close" />
                        </button>
                    </div>
                </header>

                <div class="tg-doc-body">
                    <div class="tg-wizard">
                        <div class="tg-wizard-steps" aria-label="مراحل ثبت تیکت">
                            @foreach($stepLabels as $stepNumber => $stepLabel)
                                <span class="tg-wizard-step {{ $step === $stepNumber ? "is-active" : ($step > $stepNumber ? "is-done" : "") }}">
                                    <i>{{ $fa($stepNumber) }}</i>
                                    <span>{{ $stepLabel }}</span>
                                </span>
                            @endforeach
                        </div>

                        @if($step === 1)
                            <div class="tg-wizard-heading">
                                <h2>موضوع مشکل را انتخاب کنید</h2>
                                <p>با انتخاب موضوع، فرم مناسب برای ثبت درخواست نمایش داده می‌شود.</p>
                            </div>
                            <div class="tg-choice-grid">
                                @forelse($categories as $cat)
                                    <button type="button" wire:key="category-choice-{{ $cat->id }}" wire:click="chooseCategory({{ $cat->id }})" wire:loading.attr="disabled" wire:target="chooseCategory" class="tg-choice">
                                        <span class="tg-choice-icon">
                                            @if($cat->icon)
                                                {{ $cat->icon }}
                                            @else
                                                <x-icon name="category" />
                                            @endif
                                        </span>
                                        <span class="tg-choice-body">
                                            <b>{{ $cat->name }}</b>
                                            <small>{{ $fa($cat->faqs_count) }} راهنمای مرتبط</small>
                                        </span>
                                        <span class="tg-choice-arrow"><x-icon name="chevron-left" /></span>
                                    </button>
                                @empty
                                    <div class="tg-list-empty">
                                        <x-icon name="category" />
                                        <b>دسته‌بندی فعالی وجود ندارد</b>
                                        <p>لطفاً بعداً دوباره تلاش کنید.</p>
                                    </div>
                                @endforelse
                            </div>
                        @elseif($step === 2)
                            <button type="button" class="tg-wizard-back" wire:click="backToCategory">
                                <x-icon name="arrow-right" />
                                <span>تغییر موضوع</span>
                            </button>
                            <div class="tg-wizard-heading">
                                <h2>سرویس مرتبط را انتخاب کنید</h2>
                                <p>اگر مشکل به سرویس خاصی مربوط نیست، درخواست عمومی را انتخاب کنید.</p>
                            </div>
                            <div class="tg-account-list">
                                <button type="button" class="tg-account-choice" wire:click="chooseGeneralAccount">
                                    <span class="tg-doc-avatar"><x-icon name="support" /></span>
                                    <span class="tg-account-body">
                                        <b class="tg-account-username">درخواست عمومی</b>
                                        <small class="tg-account-meta">مشکل مربوط به سرویس خاصی نیست</small>
                                    </span>
                                    <span class="tg-choice-arrow"><x-icon name="chevron-left" /></span>
                                </button>
                                @forelse($accounts as $account)
                                    <button type="button" wire:key="account-choice-{{ $account->id }}" class="tg-account-choice" wire:click="chooseAccount({{ $account->id }})" wire:loading.attr="disabled" wire:target="chooseAccount">
                                        <span class="tg-doc-avatar"><x-icon name="user" /></span>
                                        <span class="tg-account-body">
                                            <b class="tg-account-username" dir="ltr">{{ $account->username }}</b>
                                            <small class="tg-account-meta">{{ $account->group?->name ?? "سرویس" }} · {{ $account->is_enabled ? "فعال" : "غیرفعال" }}</small>
                                        </span>
                                        <span class="tg-choice-arrow"><x-icon name="chevron-left" /></span>
                                    </button>
                                @empty
                                    <p class="tg-muted-note">سرویس فعالی برای انتخاب وجود ندارد؛ می‌توانید درخواست عمومی ثبت کنید.</p>
                                @endforelse
                            </div>
                        @else
                            @php
                                $chosenCategory = $categories->firstWhere("id", (int) $categoryId);
                                $chosenAccount = $accounts->firstWhere("id", (int) $accountId);
                            @endphp
                            <button type="button" class="tg-wizard-back" wire:click="backToAccount">
                                <x-icon name="arrow-right" />
                                <span>تغییر سرویس</span>
                            </button>
                            <div class="tg-wizard-heading">
                                <h2>توضیحات درخواست</h2>
                                <p>مشکل خود را کامل توضیح دهید تا سریع‌تر بررسی شود.</p>
                            </div>
                            <form class="tg-form-card" wire:submit="submitTicket">
                                <div class="tg-doc-meta">
                                    @if($chosenCategory)
                                        <span class="tg-pill">{{ $chosenCategory->name }}</span>
                                    @endif
                                    <span class="tg-pill">{{ $accountId ? ($chosenAccount->username ?? "سرویس") : "درخواست عمومی" }}</span>
                                </div>

                                <div class="tg-field">
                                    <label for="support-subject">موضوع درخواست</label>
                                    <input id="support-subject" type="text" class="tg-input" wire:model="subject" maxlength="255" placeholder="موضوع را کوتاه و واضح بنویسید">
                                    @error("subject") <p class="tg-field-error">{{ $message }}</p> @enderror
                                </div>

                                <div class="tg-field">
                                    <label for="support-message">توضیحات</label>
                                    <textarea id="support-message" class="tg-textarea" rows="7" wire:model="message" placeholder="جزئیات مشکل، زمان شروع و اقداماتی که انجام داده‌اید را بنویسید..."></textarea>
                                    @error("message") <p class="tg-field-error">{{ $message }}</p> @enderror
                                </div>

                                <div class="tg-form-row">
                                    <div class="tg-field">
                                        <label for="support-priority">اولویت</label>
                                        <select id="support-priority" class="tg-select" wire:model="priority">
                                            <option value="low">کم</option>
                                            <option value="normal">عادی</option>
                                            <option value="high">بالا</option>
                                        </select>
                                    </div>
                                    <div class="tg-field">
                                        <label for="support-attachment">فایل پیوست</label>
                                        <label class="tg-file" for="support-attachment">
                                            <x-icon name="paperclip" />
                                            <span>افزودن فایل</span>
                                            @if($attachment)
                                                <span class="tg-file-name">{{ $attachment->getClientOriginalName() }}</span>
                                            @endif
                                            <input id="support-attachment" type="file" wire:model="attachment" accept=".jpg,.jpeg,.png,.webp,.pdf,.txt,.zip">
                                        </label>
                                        @error("attachment") <p class="tg-field-error">{{ $message }}</p> @enderror
                                    </div>
                                </div>

                                <div class="tg-wizard-actions">
                                    <button type="submit" class="tg-btn" wire:loading.attr="disabled" wire:target="submitTicket">
                                        <span wire:loading.remove wire:target="submitTicket">
                                            <x-icon name="send" />
                                            <span>ارسال درخواست</span>
                                        </span>
                                        <span wire:loading wire:target="submitTicket">در حال ثبت...</span>
                                    </button>
                                    <button type="button" class="tg-btn tg-btn-ghost" wire:click="cancelNewTicket">انصراف</button>
                                </div>
                            </form>
                        @endif
                    </div>
                </div>
            @endif
        </section>
    </div>
</div>
