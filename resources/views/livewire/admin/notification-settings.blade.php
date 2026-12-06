<div class="space-y-6 pb-12 font-sans" wire:key="notification-settings-view">

    {{-- Header --}}
    <div class="relative overflow-hidden bg-zinc-900/60 backdrop-blur-xl border border-zinc-800/60 rounded-[1.25rem] p-6 sm:p-8 shadow-2xl">
        <div class="absolute top-0 right-0 w-64 h-64 bg-brand-500/10 rounded-full blur-3xl pointer-events-none"></div>

        <div class="relative z-10 flex flex-col lg:flex-row lg:items-center justify-between gap-6">
            <div class="flex items-center gap-4 sm:gap-5">
                <div class="w-14 h-14 sm:w-16 sm:h-16 rounded-2xl bg-gradient-to-br from-zinc-800 to-zinc-900 border border-zinc-700/50 flex items-center justify-center text-brand-400 shadow-inner shadow-white/5 shrink-0">
                    <svg class="w-7 h-7 sm:w-8 sm:h-8" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9M10 21h4"/></svg>
                </div>
                <div>
                    <h1 class="text-xl sm:text-2xl font-black text-white tracking-tight">تنظیمات اعلان‌های تلگرام</h1>
                    <p class="text-xs font-medium text-zinc-400 mt-1 leading-6">ارسال خودکار رخدادهای مهم سیستم به مدیران، مستقل از پنل و بدون تأثیر بر فرآیند اصلی.</p>
                </div>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <span class="inline-flex items-center gap-2 px-3 py-2 rounded-xl text-xs font-bold border {{ $configured ? 'bg-emerald-500/10 text-emerald-400 border-emerald-500/20' : 'bg-amber-500/10 text-amber-400 border-amber-500/20' }}">
                    <span class="w-2 h-2 rounded-full {{ $configured ? 'bg-emerald-400' : 'bg-amber-400' }}"></span>
                    {{ $configured ? 'آماده ارسال' : 'نیازمند تنظیم' }}
                </span>
                <span class="inline-flex items-center gap-2 px-3 py-2 rounded-xl text-xs font-bold bg-zinc-950/60 text-zinc-400 border border-zinc-800">
                    {{ number_format($activeEventCount) }} رویداد فعال
                </span>
            </div>
        </div>
    </div>

    {{-- Inline feedback --}}
    @if ($statusMessage)
        <div class="px-5 py-4 text-sm rounded-2xl font-bold flex items-start gap-3 shadow-lg border {{ $statusType === 'success' ? 'text-emerald-400 bg-emerald-500/10 border-emerald-500/20' : 'text-rose-400 bg-rose-500/10 border-rose-500/20' }}" role="status">
            <span class="mt-0.5 shrink-0">
                @if ($statusType === 'success')
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
                @else
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v4m0 4h.01M10.3 3.9 1.8 18a2 2 0 0 0 1.7 3h17a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0Z"/></svg>
                @endif
            </span>
            <span class="leading-6">{{ $statusMessage }}</span>
        </div>
    @endif

    @unless ($schemaReady)
        <div class="rounded-2xl border border-amber-500/20 bg-amber-500/10 p-6 text-sm text-amber-300 font-bold">
            جدول‌های این بخش هنوز ساخته نشده‌اند. بعد از اجرای <code class="px-2 py-1 rounded bg-zinc-950/60" dir="ltr">php artisan migrate</code> صفحه را دوباره باز کنید.
        </div>
    @else

        {{-- Tabs --}}
        <div class="flex gap-2 overflow-x-auto pb-1 -mx-1 px-1">
            @php
                $tabs = [
                    'connection' => 'اتصال ربات',
                    'events' => 'مدیریت رویدادها',
                    'recipients' => 'گیرندگان',
                    'logs' => 'گزارش ارسال',
                ];
            @endphp
            @foreach ($tabs as $key => $label)
                <button type="button" wire:click="setTab('{{ $key }}')" class="shrink-0 px-5 py-3 rounded-xl text-sm font-bold transition-all border {{ $activeTab === $key ? 'bg-brand-500/10 text-brand-400 border-brand-500/20' : 'bg-zinc-900/40 text-zinc-400 border-transparent hover:bg-zinc-800/50 hover:text-white' }}">
                    {{ $label }}
                </button>
            @endforeach
        </div>

        {{-- Connection --}}
        @if ($activeTab === 'connection')
            <div class="grid grid-cols-1 xl:grid-cols-3 gap-6">
                <div class="xl:col-span-2 space-y-6">
                    <div class="bg-zinc-900/40 backdrop-blur-xl border border-zinc-800/60 rounded-[1.25rem] p-6 shadow-xl">
                        <div class="flex items-center justify-between gap-4 mb-6">
                            <div>
                                <h2 class="text-white font-black text-base">تنظیمات ربات</h2>
                                <p class="text-[11px] text-zinc-500 mt-1">توکن فقط یک‌بار وارد می‌شود و به‌صورت رمزنگاری‌شده در دیتابیس ذخیره می‌گردد.</p>
                            </div>
                            @if ($settings?->hasStoredToken())
                                <button type="button" wire:click="clearStoredToken" wire:confirm="توکن ذخیره‌شده حذف شود؟ تا زمان ثبت توکن جدید یا وجود توکن محیطی، ارسال انجام نمی‌شود." wire:loading.attr="disabled" class="text-xs font-bold text-rose-400 hover:text-rose-300 px-3 py-2 rounded-lg hover:bg-rose-500/10 transition-colors">
                                    حذف توکن
                                </button>
                            @endif
                        </div>

                        <div class="space-y-5">
                            <div class="p-4 bg-zinc-950/50 border border-zinc-800/80 rounded-2xl flex items-center justify-between gap-4">
                                <div>
                                    <h3 class="text-white font-bold text-sm mb-1">فعال بودن ارسال اعلان‌ها</h3>
                                    <p class="text-[11px] text-zinc-500">با غیرفعال بودن این گزینه، هیچ اعلانی حتی برای رویدادهای فعال ارسال نمی‌شود.</p>
                                </div>
                                <label class="relative inline-flex items-center cursor-pointer shrink-0">
                                    <input type="checkbox" wire:model="botEnabled" class="sr-only peer">
                                    <div class="w-12 h-6 bg-zinc-800 peer-focus:outline-none rounded-full peer peer-checked:after:translate-x-full rtl:peer-checked:after:-translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-[2px] after:start-[2px] after:bg-white after:border-gray-300 after:border after:rounded-full after:h-5 after:w-5 after:transition-all peer-checked:bg-emerald-500 shadow-inner"></div>
                                </label>
                            </div>

                            <div>
                                <label class="block text-sm font-bold text-zinc-300 mb-2">توکن ربات (Telegram Bot Token)</label>
                                <input wire:model="botToken" type="password" dir="ltr" autocomplete="new-password" placeholder="{{ $settings?->hasStoredToken() ? 'برای تغییر، توکن جدید را وارد کنید (خالی = بدون تغییر)' : '123456789:AA...' }}" class="w-full bg-zinc-950 border border-zinc-700/50 text-white rounded-xl p-4 focus:ring-2 focus:ring-brand-500/20 focus:border-brand-500/50 transition-all shadow-inner font-mono text-sm">
                                @error('botToken') <span class="text-rose-400 text-xs mt-2 block">{{ $message }}</span> @enderror
                                <p class="text-[11px] text-zinc-500 mt-2 leading-6">
                                    ربات را در <span dir="ltr">@BotFather</span> بسازید و توکن آن را اینجا وارد کنید. توکن هرگز در خروجی API، HTML صفحه یا لاگ‌ها نمایش داده نمی‌شود.
                                    @if ($maskedToken)
                                        <span class="block mt-1">توکن فعلی: <code dir="ltr" class="px-2 py-1 rounded bg-zinc-950/70 text-zinc-300">{{ $maskedToken }}</code>
                                            — منبع: {{ $tokenSource === 'database' ? 'تنظیمات پنل' : 'متغیر محیطی' }}
                                        </span>
                                    @endif
                                </p>
                            </div>

                            <div class="flex flex-wrap gap-3 pt-2">
                                <button type="button" wire:click="saveBotSettings" wire:loading.attr="disabled" class="px-6 py-3 bg-brand-600 hover:bg-brand-500 disabled:opacity-50 text-white font-bold text-sm rounded-xl shadow-lg transition-all flex items-center gap-2">
                                    <span wire:loading.remove wire:target="saveBotSettings">ذخیره تنظیمات ربات</span>
                                    <span wire:loading wire:target="saveBotSettings">در حال ذخیره...</span>
                                </button>
                                <button type="button" wire:click="testConnection" wire:loading.attr="disabled" class="px-6 py-3 bg-zinc-800 hover:bg-zinc-700 disabled:opacity-50 text-white font-bold text-sm rounded-xl border border-zinc-700 transition-all flex items-center gap-2">
                                    <span wire:loading.remove wire:target="testConnection">تست اتصال</span>
                                    <span wire:loading wire:target="testConnection">در حال بررسی...</span>
                                </button>
                            </div>
                        </div>
                    </div>

                    <div class="bg-zinc-900/40 backdrop-blur-xl border border-zinc-800/60 rounded-[1.25rem] p-6 shadow-xl">
                        <h2 class="text-white font-black text-base mb-1">ارسال پیام تست</h2>
                        <p class="text-[11px] text-zinc-500 mb-5">یک پیام واقعی از طریق Bot API برای گیرنده انتخاب‌شده ارسال می‌شود.</p>

                        <div class="flex flex-col sm:flex-row gap-3">
                            <select wire:model="testRecipientId" class="flex-1 bg-zinc-950 border border-zinc-700/50 text-zinc-200 rounded-xl p-4 text-sm focus:ring-2 focus:ring-brand-500/20 focus:border-brand-500/50">
                                <option value="">همه گیرندگان فعال ({{ $recipients->where('is_active', true)->count() }} نفر)</option>
                                @foreach ($recipients->where('is_active', true) as $recipient)
                                    <option value="{{ $recipient->id }}">{{ $recipient->name }} — {{ $recipient->chat_id }}</option>
                                @endforeach
                            </select>
                            <button type="button" wire:click="sendTestMessage" wire:loading.attr="disabled" @disabled($recipients->where('is_active', true)->isEmpty()) class="px-6 py-4 bg-emerald-600 hover:bg-emerald-500 disabled:opacity-40 disabled:cursor-not-allowed text-white font-bold text-sm rounded-xl transition-all shadow-lg flex items-center justify-center gap-2">
                                <span wire:loading.remove wire:target="sendTestMessage">ارسال پیام تست</span>
                                <span wire:loading wire:target="sendTestMessage">در حال ارسال...</span>
                            </button>
                        </div>
                        @if ($recipients->where('is_active', true)->isEmpty())
                            <p class="text-[11px] text-amber-400 mt-3">برای ارسال پیام تست، ابتدا از تب «گیرندگان» حداقل یک Chat ID فعال اضافه کنید.</p>
                        @endif
                    </div>
                </div>

                <div class="space-y-6">
                    <div class="bg-zinc-900/40 backdrop-blur-xl border border-zinc-800/60 rounded-[1.25rem] p-6 shadow-xl">
                        <h2 class="text-white font-black text-base mb-4">وضعیت اتصال</h2>
                        <div class="space-y-4 text-sm">
                            <div class="flex items-center justify-between gap-3">
                                <span class="text-zinc-500 text-xs">اتصال</span>
                                @if ($configured)
                                    <span class="inline-flex items-center gap-2 text-emerald-400 font-bold text-xs"><span class="w-2 h-2 rounded-full bg-emerald-400"></span> پیکربندی شده</span>
                                @else
                                    <span class="inline-flex items-center gap-2 text-amber-400 font-bold text-xs"><span class="w-2 h-2 rounded-full bg-amber-400"></span> ناقص</span>
                                @endif
                            </div>
                            <div class="flex items-center justify-between gap-3">
                                <span class="text-zinc-500 text-xs">ربات</span>
                                <span class="text-zinc-200 text-xs font-bold" dir="ltr">{{ $settings?->bot_username ? '@' . $settings->bot_username : '—' }}</span>
                            </div>
                            <div class="flex items-center justify-between gap-3">
                                <span class="text-zinc-500 text-xs">گیرندگان فعال</span>
                                <span class="text-zinc-200 text-xs font-bold">{{ $recipients->where('is_active', true)->count() }}</span>
                            </div>
                            <div class="flex items-center justify-between gap-3">
                                <span class="text-zinc-500 text-xs">آخرین تست</span>
                                <span class="text-zinc-200 text-xs font-bold">
                                    @if ($settings?->last_test_ok === true)
                                        <span class="text-emerald-400">موفق</span>
                                    @elseif ($settings?->last_test_ok === false)
                                        <span class="text-rose-400">ناموفق</span>
                                    @else
                                        —
                                    @endif
                                </span>
                            </div>
                            <div class="flex items-center justify-between gap-3">
                                <span class="text-zinc-500 text-xs">آخرین ارسال موفق</span>
                                <span class="text-zinc-200 text-xs font-bold">{{ \App\Support\JalaliDateTime::display($settings?->last_success_at) }}</span>
                            </div>
                            <div class="flex items-center justify-between gap-3">
                                <span class="text-zinc-500 text-xs">آخرین تست در</span>
                                <span class="text-zinc-200 text-xs font-bold">{{ \App\Support\JalaliDateTime::display($settings?->last_tested_at) }}</span>
                            </div>
                        </div>
                    </div>

                    <div class="grid grid-cols-3 gap-3">
                        <div class="bg-zinc-900/40 border border-zinc-800/60 rounded-2xl p-4 text-center">
                            <p class="text-2xl font-black text-emerald-400">{{ number_format($stats['sent']) }}</p>
                            <p class="text-[10px] text-zinc-500 mt-1">ارسال موفق ۲۴ ساعت</p>
                        </div>
                        <div class="bg-zinc-900/40 border border-zinc-800/60 rounded-2xl p-4 text-center">
                            <p class="text-2xl font-black text-rose-400">{{ number_format($stats['failed']) }}</p>
                            <p class="text-[10px] text-zinc-500 mt-1">ناموفق ۲۴ ساعت</p>
                        </div>
                        <div class="bg-zinc-900/40 border border-zinc-800/60 rounded-2xl p-4 text-center">
                            <p class="text-2xl font-black text-amber-400">{{ number_format($stats['pending']) }}</p>
                            <p class="text-[10px] text-zinc-500 mt-1">در صف</p>
                        </div>
                    </div>

                    @if ($stats['pending'] > 0)
                        <div class="rounded-2xl border border-amber-500/20 bg-amber-500/10 p-4 text-[11px] leading-6 text-amber-300">
                            <strong class="block text-amber-200">پردازش صف متوقف است</strong>
                            {{ number_format($stats['pending']) }} اعلان در صف منتظر Worker است. روی سرور دستور زیر را اجرا کنید:
                            <code dir="ltr" class="mt-2 block rounded-lg bg-zinc-950/60 px-3 py-2 text-[10px] text-zinc-300">php artisan queue:work --queue=default --tries=5 --timeout=60</code>
                        </div>
                    @endif

                    @php
                        $errorText = $settings?->last_test_error ?: $settings?->last_error;
                    @endphp
                    @if ($errorText)
                        <div class="bg-rose-500/5 border border-rose-500/20 rounded-2xl p-5">
                            <h3 class="text-rose-400 font-bold text-xs mb-2">آخرین خطای ثبت‌شده</h3>
                            <p class="text-rose-300/90 text-[11px] leading-6 break-words" title="{{ $errorText }}">{{ \Illuminate\Support\Str::limit($errorText, 320) }}</p>
                            @if ($settings?->last_error_at)
                                <p class="text-zinc-500 text-[10px] mt-2">{{ \App\Support\JalaliDateTime::display($settings->last_error_at) }}</p>
                            @endif
                        </div>
                    @endif
                </div>
            </div>
        @endif

        {{-- Events --}}
        @if ($activeTab === 'events')
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 bg-zinc-900/40 border border-zinc-800/60 rounded-2xl p-5">
                <div>
                    <h2 class="text-white font-black text-base">مدیریت رویدادها</h2>
                    <p class="text-[11px] text-zinc-500 mt-1 leading-6">هر رویداد مستقل است. قالب و گیرندگان را می‌توانید سفارشی کنید؛ تغییرات با دکمه ذخیره اعمال می‌شود.</p>
                </div>
                <button type="button" wire:click="saveEvents" wire:loading.attr="disabled" class="px-6 py-3 bg-brand-600 hover:bg-brand-500 disabled:opacity-50 text-white font-bold text-sm rounded-xl shadow-lg transition-all shrink-0">
                    <span wire:loading.remove wire:target="saveEvents">ذخیره تنظیمات رویدادها</span>
                    <span wire:loading wire:target="saveEvents">در حال ذخیره...</span>
                </button>
            </div>

            @foreach ($eventGroups as $groupLabel => $rows)
                <section class="space-y-3">
                    <h3 class="text-xs font-black text-zinc-500 tracking-wide px-1">{{ $groupLabel }}</h3>

                    @foreach ($rows as $row)
                        @php
                            $key = $row['key'];
                            $event = $row['event'];
                            $rowData = $events[$key] ?? [];
                        @endphp
                        <div class="bg-zinc-900/40 border border-zinc-800/60 rounded-2xl overflow-hidden" x-data="{ open: false }" wire:key="event-{{ $key }}">
                            <div class="p-5 flex flex-col sm:flex-row sm:items-center gap-4">
                                <label class="relative inline-flex items-center cursor-pointer shrink-0">
                                    <input type="checkbox" wire:model="events.{{ $key }}.enabled" class="sr-only peer">
                                    <div class="w-11 h-6 bg-zinc-800 rounded-full peer peer-checked:after:translate-x-full rtl:peer-checked:after:-translate-x-full after:content-[''] after:absolute after:top-[2px] after:start-[2px] after:bg-white after:rounded-full after:h-5 after:w-5 after:transition-all peer-checked:bg-emerald-500"></div>
                                    <span class="sr-only">فعال یا غیرفعال کردن {{ $event->label() }}</span>
                                </label>

                                <div class="flex-1 min-w-0">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <h4 class="text-white font-bold text-sm">{{ $event->label() }}</h4>
                                        <span class="text-[10px] px-2 py-1 rounded-lg bg-zinc-950/60 border border-zinc-800 text-zinc-500 font-mono" dir="ltr">{{ $event->value }}</span>
                                        @if (! empty($rowData['recipient_ids']))
                                            <span class="text-[10px] px-2 py-1 rounded-lg bg-brand-500/10 text-brand-300 border border-brand-500/20">{{ count($rowData['recipient_ids']) }} گیرنده اختصاصی</span>
                                        @endif
                                    </div>
                                    <p class="text-[11px] text-zinc-500 mt-1 leading-6">{{ $event->description() }}</p>
                                </div>

                                <button type="button" @click="open = !open" class="shrink-0 text-xs font-bold text-zinc-400 hover:text-white px-4 py-2.5 rounded-xl border border-zinc-800 hover:bg-zinc-800/60 transition-colors flex items-center gap-2">
                                    <span x-text="open ? 'بستن جزئیات' : 'قالب و گیرندگان'">قالب و گیرندگان</span>
                                    <svg class="w-4 h-4 transition-transform" :class="open ? 'rotate-180' : ''" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="m6 9 6 6 6-6"/></svg>
                                </button>
                            </div>

                            <div x-show="open" x-cloak x-transition.opacity.duration.150ms class="px-5 pb-5 pt-1 border-t border-zinc-800/70 space-y-4">
                                <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                                    <div class="sm:col-span-1">
                                        <label class="block text-[11px] font-bold text-zinc-400 mb-2">نوع قالب (Parse Mode)</label>
                                        <select wire:model="events.{{ $key }}.parse_mode" class="w-full bg-zinc-950 border border-zinc-700/50 text-zinc-200 rounded-xl p-3 text-xs">
                                            @foreach ($parseModeOptions as $value => $label)
                                                <option value="{{ $value }}">{{ $label }}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                    <div class="sm:col-span-2">
                                        <label class="block text-[11px] font-bold text-zinc-400 mb-2">متغیرهای قابل استفاده</label>
                                        <div class="flex flex-wrap gap-1.5">
                                            @foreach ($event->placeholders() as $placeholder)
                                                <code class="px-2 py-1 rounded-lg bg-zinc-950/70 border border-zinc-800 text-[10px] text-brand-300" dir="ltr">&#123;&#123; {{ $placeholder }} &#125;&#125;</code>
                                            @endforeach
                                        </div>
                                    </div>
                                </div>

                                <div>
                                    <div class="flex items-center justify-between gap-3 mb-2">
                                        <label class="block text-[11px] font-bold text-zinc-400">قالب پیام</label>
                                        <button type="button" wire:click="resetEventTemplate('{{ $key }}')" class="text-[10px] font-bold text-zinc-500 hover:text-brand-300">بازگردانی قالب پیش‌فرض</button>
                                    </div>
                                    <textarea wire:model="events.{{ $key }}.template" rows="8" dir="rtl" class="w-full bg-zinc-950 border border-zinc-700/50 text-zinc-200 rounded-xl p-4 text-xs leading-7 font-sans focus:ring-2 focus:ring-brand-500/20 focus:border-brand-500/50"></textarea>
                                    @error('events.'.$key.'.template') <span class="text-rose-400 text-[11px] mt-1 block">{{ $message }}</span> @enderror
                                </div>

                                <div class="rounded-xl border border-zinc-800 bg-zinc-950/40 p-4">
                                    <div class="flex flex-wrap items-center justify-between gap-3">
                                        <div>
                                            <p class="text-xs font-bold text-zinc-300">گیرندگان این رویداد</p>
                                            <p class="text-[10px] text-zinc-500 mt-1">در حالت پیش‌فرض به همه گیرندگان فعال ارسال می‌شود.</p>
                                        </div>
                                        <label class="inline-flex items-center gap-2 text-[11px] font-bold text-zinc-300 cursor-pointer">
                                            <input type="checkbox" wire:model.live="events.{{ $key }}.all_recipients" class="rounded border-zinc-700 bg-zinc-900 text-brand-500 focus:ring-brand-500/30">
                                            ارسال به همه گیرندگان فعال
                                        </label>
                                    </div>

                                    @if (! ($rowData['all_recipients'] ?? true))
                                        @if ($recipients->isEmpty())
                                            <p class="text-[11px] text-amber-400 mt-3">هنوز گیرنده‌ای ثبت نشده است. از تب «گیرندگان» اضافه کنید.</p>
                                        @else
                                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-2 mt-3">
                                                @foreach ($recipients as $recipient)
                                                    <label class="flex items-center gap-2 px-3 py-2 rounded-lg bg-zinc-900/60 border border-zinc-800 text-[11px] {{ $recipient->is_active ? 'text-zinc-300' : 'text-zinc-600' }}">
                                                        <input type="checkbox" wire:model="events.{{ $key }}.recipient_ids" value="{{ $recipient->id }}" class="rounded border-zinc-700 bg-zinc-900 text-brand-500 focus:ring-brand-500/30">
                                                        <span class="flex-1">{{ $recipient->name }}</span>
                                                        <span dir="ltr" class="text-[10px] font-mono text-zinc-500">{{ $recipient->chat_id }}</span>
                                                        @unless ($recipient->is_active)
                                                            <span class="text-[9px] text-rose-400">غیرفعال</span>
                                                        @endunless
                                                    </label>
                                                @endforeach
                                            </div>
                                        @endif
                                    @endif
                                </div>
                            </div>
                        </div>
                    @endforeach
                </section>
            @endforeach

            <div class="flex justify-end">
                <button type="button" wire:click="saveEvents" wire:loading.attr="disabled" class="px-8 py-3.5 bg-brand-600 hover:bg-brand-500 disabled:opacity-50 text-white font-bold text-sm rounded-xl shadow-lg transition-all">
                    <span wire:loading.remove wire:target="saveEvents">ذخیره تنظیمات رویدادها</span>
                    <span wire:loading wire:target="saveEvents">در حال ذخیره...</span>
                </button>
            </div>
        @endif

        {{-- Recipients --}}
        @if ($activeTab === 'recipients')
            <div class="grid grid-cols-1 xl:grid-cols-3 gap-6">
                <div class="xl:col-span-1 bg-zinc-900/40 border border-zinc-800/60 rounded-[1.25rem] p-6 shadow-xl h-fit">
                    <h2 class="text-white font-black text-base mb-1">افزودن گیرنده</h2>
                    <p class="text-[11px] text-zinc-500 mb-5 leading-6">می‌توانید Chat ID شخصی، گروه یا کانال را ثبت کنید. ربات باید عضو گروه/کانال باشد.</p>

                    <div class="space-y-4">
                        <div>
                            <label class="block text-xs font-bold text-zinc-300 mb-2">نام / عنوان</label>
                            <input wire:model="recipientName" type="text" placeholder="مثلاً مدیر فنی" class="w-full bg-zinc-950 border border-zinc-700/50 text-white rounded-xl p-3.5 text-sm focus:ring-2 focus:ring-brand-500/20 focus:border-brand-500/50">
                            @error('recipientName') <span class="text-rose-400 text-[11px] mt-1 block">{{ $message }}</span> @enderror
                        </div>
                        <div>
                            <label class="block text-xs font-bold text-zinc-300 mb-2">Chat ID</label>
                            <input wire:model="recipientChatId" type="text" dir="ltr" placeholder="123456789 یا -1001234567890 یا @channel" class="w-full bg-zinc-950 border border-zinc-700/50 text-white rounded-xl p-3.5 text-sm font-mono focus:ring-2 focus:ring-brand-500/20 focus:border-brand-500/50">
                            @error('recipientChatId') <span class="text-rose-400 text-[11px] mt-1 block">{{ $message }}</span> @enderror
                        </div>
                        <button type="button" wire:click="addRecipient" wire:loading.attr="disabled" class="w-full px-6 py-3.5 bg-brand-600 hover:bg-brand-500 disabled:opacity-50 text-white font-bold text-sm rounded-xl shadow-lg transition-all">
                            <span wire:loading.remove wire:target="addRecipient">افزودن گیرنده</span>
                            <span wire:loading wire:target="addRecipient">در حال ذخیره...</span>
                        </button>
                    </div>

                    <div class="mt-6 pt-5 border-t border-zinc-800/80 text-[11px] text-zinc-500 leading-6 space-y-2">
                        <p><span class="text-zinc-300 font-bold">چگونه Chat ID را پیدا کنم؟</span> به ربات پیام <code dir="ltr" class="px-1.5 py-0.5 rounded bg-zinc-950/70">/start</code> بدهید؛ سپس در پنل ادمین تلگرام (BotFather → API) یا با یک ربات کمکی، مقدار numeric ID را بردارید.</p>
                        <p>برای گروه/کانال، ربات را ابتدا عضو و در صورت نیاز ادمین کنید و از شناسه منفی استفاده کنید.</p>
                        <p class="text-emerald-400/80">Chat IDها فقط در همین پنل مدیریتی قابل مشاهده‌اند.</p>
                    </div>
                </div>

                <div class="xl:col-span-2 space-y-3">
                    @forelse ($recipients as $recipient)
                        <div class="bg-zinc-900/40 border border-zinc-800/60 rounded-2xl p-5 flex flex-col sm:flex-row sm:items-center gap-4" wire:key="recipient-{{ $recipient->id }}">
                            <div class="w-11 h-11 rounded-xl bg-zinc-950/70 border border-zinc-800 flex items-center justify-center text-zinc-400 shrink-0">
                                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 12h.01M12 12h.01M16 12h.01M21 12c0 4.418-4.03 8-9 8a9.86 9.86 0 0 1-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8Z"/></svg>
                            </div>
                            <div class="flex-1 min-w-0">
                                <div class="flex flex-wrap items-center gap-2">
                                    <h3 class="text-white font-bold text-sm">{{ $recipient->name }}</h3>
                                    @if ($recipient->is_active)
                                        <span class="text-[10px] px-2 py-0.5 rounded-md bg-emerald-500/10 text-emerald-400 border border-emerald-500/20">فعال</span>
                                    @else
                                        <span class="text-[10px] px-2 py-0.5 rounded-md bg-rose-500/10 text-rose-400 border border-rose-500/20">غیرفعال</span>
                                    @endif
                                </div>
                                <p dir="ltr" class="text-[11px] font-mono text-zinc-500 mt-1 break-all">{{ $recipient->chat_id }}</p>
                            </div>
                            <div class="flex items-center gap-2 shrink-0">
                                <button type="button" wire:click="toggleRecipient({{ $recipient->id }})" class="px-3 py-2 rounded-lg text-[11px] font-bold {{ $recipient->is_active ? 'text-amber-400 bg-amber-500/10 border border-amber-500/20' : 'text-emerald-400 bg-emerald-500/10 border border-emerald-500/20' }}">
                                    {{ $recipient->is_active ? 'غیرفعال' : 'فعال' }}
                                </button>
                                <button type="button" wire:click="deleteRecipient({{ $recipient->id }})" wire:confirm="این گیرنده حذف شود؟" class="px-3 py-2 rounded-lg text-[11px] font-bold text-rose-400 bg-rose-500/10 border border-rose-500/20">حذف</button>
                            </div>
                        </div>
                    @empty
                        <div class="bg-zinc-900/40 border border-dashed border-zinc-800 rounded-2xl p-10 text-center">
                            <svg class="w-10 h-10 text-zinc-700 mx-auto mb-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.7" d="M17 20h5v-2a4 4 0 0 0-4-4M9 20H4v-2a4 4 0 0 1 4-4m4-8a4 4 0 1 1-8 0 4 4 0 0 1 8 0Zm8 0a3 3 0 1 1-6 0 3 3 0 0 1 6 0Z"/></svg>
                            <p class="text-zinc-400 text-sm font-bold">هیچ گیرنده‌ای ثبت نشده است</p>
                            <p class="text-zinc-500 text-[11px] mt-1">از فرم کنار، اولین Chat ID مدیر را اضافه کنید.</p>
                        </div>
                    @endforelse
                </div>
            </div>
        @endif

        {{-- Logs --}}
        @if ($activeTab === 'logs')
            <div class="grid grid-cols-3 gap-3 sm:gap-4">
                <div class="bg-zinc-900/40 border border-zinc-800/60 rounded-2xl p-4 sm:p-5">
                    <p class="text-2xl sm:text-3xl font-black text-emerald-400">{{ number_format($stats['sent']) }}</p>
                    <p class="text-[10px] text-zinc-500 mt-1">ارسال موفق ۲۴ ساعت گذشته</p>
                </div>
                <div class="bg-zinc-900/40 border border-zinc-800/60 rounded-2xl p-4 sm:p-5">
                    <p class="text-2xl sm:text-3xl font-black text-rose-400">{{ number_format($stats['failed']) }}</p>
                    <p class="text-[10px] text-zinc-500 mt-1">ناموفق ۲۴ ساعت گذشته</p>
                </div>
                <div class="bg-zinc-900/40 border border-zinc-800/60 rounded-2xl p-4 sm:p-5">
                    <p class="text-2xl sm:text-3xl font-black text-amber-400">{{ number_format($stats['pending']) }}</p>
                    <p class="text-[10px] text-zinc-500 mt-1">در انتظار ارسال</p>
                </div>
            </div>

            <div class="space-y-3">
                @forelse ($logs as $log)
                    @php
                        $badge = match ($log->status) {
                            'sent' => 'bg-emerald-500/10 text-emerald-400 border-emerald-500/20',
                            'failed' => 'bg-rose-500/10 text-rose-400 border-rose-500/20',
                            'skipped' => 'bg-zinc-500/10 text-zinc-400 border-zinc-500/20',
                            default => 'bg-amber-500/10 text-amber-400 border-amber-500/20',
                        };
                    @endphp
                    <div class="bg-zinc-900/40 border border-zinc-800/60 rounded-2xl p-5" wire:key="log-{{ $log->id }}">
                        <div class="flex flex-col sm:flex-row sm:items-center gap-3">
                            <span class="text-[10px] px-2.5 py-1 rounded-lg border font-bold shrink-0 {{ $badge }}">{{ $log->status_label }}</span>
                            <div class="flex-1 min-w-0">
                                <div class="flex flex-wrap items-center gap-2">
                                    <h3 class="text-white font-bold text-sm">{{ $log->event_label }}</h3>
                                    <span dir="ltr" class="text-[10px] font-mono text-zinc-500">{{ $log->chat_id }}</span>
                                    <span class="text-[10px] text-zinc-600">تلاش: {{ $log->attempts }}</span>
                                </div>
                                <p class="text-[10px] text-zinc-500 mt-1">ایجاد: {{ \App\Support\JalaliDateTime::display($log->created_at) }} @if ($log->sent_at) — ارسال: {{ \App\Support\JalaliDateTime::display($log->sent_at) }} @endif</p>
                            </div>
                            @if ($log->status !== 'sent')
                                <button type="button" wire:click="retryLog({{ $log->id }})" wire:loading.attr="disabled" class="shrink-0 px-4 py-2 rounded-lg text-[11px] font-bold text-brand-300 bg-brand-500/10 border border-brand-500/20 hover:bg-brand-500/20 transition-colors">
                                    تلاش مجدد
                                </button>
                            @endif
                        </div>

                        @if ($log->error)
                            <p class="mt-3 text-[11px] text-rose-300/90 bg-rose-500/5 border border-rose-500/10 rounded-lg px-3 py-2 leading-6 break-words">{{ \Illuminate\Support\Str::limit($log->error, 400) }}</p>
                        @endif

                        <details class="mt-3 group">
                            <summary class="cursor-pointer text-[10px] font-bold text-zinc-500 hover:text-zinc-300">نمایش متن ارسال‌شده</summary>
                            <pre class="mt-2 whitespace-pre-wrap text-[11px] leading-6 text-zinc-400 bg-zinc-950/60 border border-zinc-800 rounded-lg p-3 max-h-56 overflow-auto" dir="rtl">{{ $log->message }}</pre>
                        </details>
                    </div>
                @empty
                    <div class="bg-zinc-900/40 border border-dashed border-zinc-800 rounded-2xl p-10 text-center">
                        <p class="text-zinc-400 text-sm font-bold">هنوز اعلانی ارسال نشده است</p>
                        <p class="text-zinc-500 text-[11px] mt-1">پس از فعال‌سازی ربات و ثبت گیرنده، گزارش‌ها اینجا نمایش داده می‌شوند.</p>
                    </div>
                @endforelse
            </div>
        @endif

    @endunless
</div>