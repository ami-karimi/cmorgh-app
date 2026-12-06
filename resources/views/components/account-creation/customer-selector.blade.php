@props([
    'options' => [],
    'selectedLabel' => '',
    'selected' => 'new',
    'showNew' => true,
    'search' => '',
    'limit' => 5,
])
<div class="grid gap-4">
    <div class="relative" x-data="{ open: false }" @click.outside="open = false" @keydown.escape="open = false">
        <label class="block text-[11px] font-bold text-zinc-300 mb-1.5">تحویل اکانت به</label>
        <button type="button"
                class="commerce-input flex items-center justify-between gap-2 text-start"
                @click="open = !open; if (open) $nextTick(() => $refs.customerSearch?.focus())"
                :aria-expanded="open"
                aria-haspopup="listbox">
            <span class="truncate text-[12px]">{{ $selectedLabel }}</span>
            <x-ui.icon name="chevron" class="w-4 h-4 shrink-0 text-zinc-500" ::class="open ? 'rotate-180' : ''" />
        </button>

        <div x-show="open" x-cloak x-transition.opacity.duration.150ms
             class="absolute z-[70] mt-2 w-full overflow-hidden rounded-xl border border-zinc-700 bg-zinc-900 shadow-2xl">
            <div class="border-b border-zinc-800 p-2">
                <input type="search" x-ref="customerSearch"
                       wire:model.live.debounce.400ms="customerSearch"
                       wire:key="acct-customer-search"
                       @click.stop @keydown.enter.prevent
                       class="commerce-input" style="min-height: 38px;"
                       placeholder="جستجوی نام، شماره تماس یا ایمیل…" aria-label="جستجوی مشتری">
                <p class="acct-hint mt-1.5 px-1">
                    @if (filled($search))
                        {{ number_format(max(0, count($options) - 2)) }} نتیجه برای «{{ $search }}»
                        @if ((count($options) - 2) >= 20)
                            · برای نتیجه دقیق‌تر، نام یا شماره را کامل‌تر وارد کنید.
                        @endif
                    @else
                        {{ number_format($limit) }} مشتری اخیر نمایش داده می‌شود؛ برای پیدا کردن بقیه جستجو کنید.
                    @endif
                </p>
            </div>
            <div class="acct-customer-results max-h-64 overflow-y-auto p-1" role="listbox" aria-label="مشتریان"
                 wire:loading.class="opacity-60" wire:target="customerSearch">
                @foreach ($options as $option)
                    <button type="button" role="option"
                            aria-selected="{{ (string) $selected === (string) $option['value'] ? 'true' : 'false' }}"
                            wire:click="selectCustomer('{{ $option['value'] }}')"
                            @click="open = false"
                            wire:key="acct-customer-option-{{ $option['value'] }}"
                            @class(['flex w-full items-center gap-2 rounded-lg px-2.5 py-2 text-start transition hover:bg-zinc-800', 'bg-zinc-800/60' => (string) $selected === (string) $option['value']])>
                        <span class="min-w-0 flex-1">
                            <span class="block truncate text-[11px] font-bold text-zinc-200">{{ $option['label'] }}</span>
                            <span class="block truncate text-[9px] text-zinc-500">{{ $option['hint'] }}</span>
                        </span>
                        @if ($option['badge'])
                            <span class="commerce-badge shrink-0">{{ $option['badge'] }}</span>
                        @endif
                        @if ((string) $selected === (string) $option['value'])
                            <x-ui.icon name="check" class="w-3.5 h-3.5 shrink-0 text-brand-400" />
                        @endif
                    </button>
                @endforeach

                @if (count($options) <= 2)
                    <p class="p-4 text-center text-[10px] text-zinc-500">
                        @if (filled($search))
                            مشتری‌ای با این مشخصات پیدا نشد.
                        @else
                            هنوز مشتری ثبت نشده است؛ «ثبت مشتری جدید» را انتخاب کنید.
                        @endif
                    </p>
                @endif
            </div>
            <p class="acct-hint border-t border-zinc-800 px-3 py-2" wire:loading wire:target="customerSearch">در حال جستجو…</p>
        </div>

        <p class="acct-hint mt-1.5">آرشیو همیشه در بالای فهرست است. فقط ۵ مشتری اخیر بدون جستجو نمایش داده می‌شود.</p>
        @error('customer_id')
            <p class="commerce-field-error mt-1">{{ $message }}</p>
        @enderror
    </div>

    @if ($showNew)
        <div class="grid gap-4 rounded-xl border border-brand-500/20 bg-brand-500/5 p-4 sm:grid-cols-2">
            <div class="commerce-field">
                <label for="acct-customer-name">نام و نام خانوادگی مشتری <span class="text-rose-400">*</span></label>
                <input id="acct-customer-name" type="text" wire:model="newCustomerName"
                       @class(['commerce-input', 'is-invalid' => $errors->has('newCustomerName')])
                       aria-invalid="{{ $errors->has('newCustomerName') ? 'true' : 'false' }}" aria-describedby="acct-customer-name-error"
                       placeholder="مثلاً: علی محمدی" maxlength="255" autocomplete="off">
                @error('newCustomerName')
                    <p class="commerce-field-error" id="acct-customer-name-error">{{ $message }}</p>
                @enderror
            </div>
            <div class="commerce-field">
                <label for="acct-customer-phone">شماره تماس <span class="commerce-optional">برای ورود مشتری به پنل</span></label>
                <input id="acct-customer-phone" type="text" dir="ltr" inputmode="tel" wire:model="newCustomerPhone"
                       @class(['commerce-input', 'is-invalid' => $errors->has('newCustomerPhone')])
                       aria-invalid="{{ $errors->has('newCustomerPhone') ? 'true' : 'false' }}" aria-describedby="acct-customer-phone-error"
                       placeholder="0912…" maxlength="20" autocomplete="off">
                @error('newCustomerPhone')
                    <p class="commerce-field-error" id="acct-customer-phone-error">{{ $message }}</p>
                @enderror
            </div>
            <div class="commerce-field sm:col-span-2">
                <label for="acct-customer-email">ایمیل <span class="commerce-optional">اختیاری</span></label>
                <div class="flex gap-2">
                    <input id="acct-customer-email" type="email" dir="ltr" wire:model="newCustomerEmail"
                           @class(['commerce-input', 'flex-1', 'is-invalid' => $errors->has('newCustomerEmail')])
                           aria-invalid="{{ $errors->has('newCustomerEmail') ? 'true' : 'false' }}" aria-describedby="acct-customer-email-error"
                           placeholder="name@example.com" maxlength="255" autocomplete="off">
                    <button type="button" wire:click="generateRandomEmail" class="commerce-button commerce-button-secondary shrink-0" title="تولید ایمیل تصادفی">
                        <x-ui.icon name="refresh" />
                        <span class="hidden sm:inline">تولید</span>
                    </button>
                </div>
                @error('newCustomerEmail')
                    <p class="commerce-field-error" id="acct-customer-email-error">{{ $message }}</p>
                @enderror
            </div>
        </div>
    @endif
</div>
