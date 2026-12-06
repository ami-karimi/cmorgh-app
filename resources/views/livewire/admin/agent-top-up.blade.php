<div class="m-topup" dir="rtl" x-data @mobile-sheet:closed.window="if ($event.detail?.name === 'agent-topup') $wire.handleSheetClosed()">
    @if($step === 'form')
        <div class="space-y-4">
            <div class="rounded-2xl border border-amber-500/20 bg-amber-500/10 p-3 text-[10px] font-bold leading-5 text-amber-200">
                موجودی نماینده فقط پس از تأیید نهایی افزایش می‌یابد. این عملیات در گزارش مالی ثبت می‌شود.
            </div>

            <div>
                <label for="mobile-topup-agent" class="mb-1.5 block text-[11px] font-bold text-zinc-300">نماینده</label>
                <select id="mobile-topup-agent" wire:model.live="agentId" class="w-full rounded-xl border border-zinc-700 bg-zinc-900/70 px-3 py-3 text-sm text-white outline-none transition focus:border-brand-400 focus:ring-2 focus:ring-brand-500/20">
                    <option value="">انتخاب نماینده...</option>
                    @foreach($agents as $agent)
                        <option value="{{ $agent->id }}">{{ $agent->name }}@if($agent->phone) — {{ $agent->phone }}@endif</option>
                    @endforeach
                </select>
                @error('agentId')<p class="mt-1 text-[10px] font-bold text-rose-400">{{ $message }}</p>@enderror
                @if($agents->isEmpty())
                    <p class="mt-2 text-[10px] font-bold text-zinc-500">نماینده فعالی برای افزایش موجودی وجود ندارد.</p>
                @endif
            </div>

            @if($this->selectedAgent)
                <div class="flex items-center justify-between rounded-xl border border-zinc-700/80 bg-zinc-900/50 px-3.5 py-2.5 text-[11px]">
                    <span class="text-zinc-400">موجودی فعلی</span>
                    <strong class="font-black text-emerald-400">{{ number_format($this->currentBalance) }} <span class="text-[9px] font-normal text-zinc-500">تومان</span></strong>
                </div>
            @endif

            <div>
                <label for="mobile-topup-amount" class="mb-1.5 block text-[11px] font-bold text-zinc-300">مبلغ افزایش موجودی (تومان)</label>
                <input id="mobile-topup-amount" wire:model.live.debounce.250ms="amount" type="number" inputmode="numeric" min="1000" step="1000" placeholder="مثلاً 500000" dir="ltr" class="w-full rounded-xl border border-zinc-700 bg-zinc-900/70 px-3 py-3 text-left text-base font-black text-white outline-none transition focus:border-brand-400 focus:ring-2 focus:ring-brand-500/20">
                @error('amount')<p class="mt-1 text-[10px] font-bold text-rose-400">{{ $message }}</p>@enderror
                <div class="mt-2 grid grid-cols-4 gap-1.5">
                    @foreach([100000, 300000, 500000, 1000000] as $quickAmount)
                        <button type="button" wire:click="$set('amount', {{ $quickAmount }})" class="rounded-lg border border-zinc-700 bg-zinc-800/60 px-1 py-2 text-[10px] font-bold text-zinc-300 transition hover:border-brand-500/50 hover:text-brand-200">{{ number_format($quickAmount / 1000) }}ه</button>
                    @endforeach
                </div>
            </div>

            <button type="button" wire:click="proceed" wire:loading.attr="disabled" wire:target="proceed" class="flex min-h-12 w-full items-center justify-center gap-2 rounded-xl bg-brand-600 px-4 text-sm font-black text-white shadow-lg shadow-brand-600/20 transition hover:bg-brand-700 disabled:opacity-60">
                <span wire:loading.remove wire:target="proceed">ادامه و بررسی نهایی</span>
                <span wire:loading wire:target="proceed">در حال بررسی...</span>
            </button>
        </div>
    @elseif($step === 'confirm')
        <div class="space-y-4">
            <div class="rounded-2xl border border-zinc-700 bg-zinc-900/60 p-4">
                <h3 class="text-sm font-black text-white">تأیید نهایی افزایش موجودی</h3>
                <p class="mt-1 text-[10px] leading-5 text-zinc-400">با تأیید این مرحله، مبلغ به کیف پول نماینده اضافه می‌شود و قابل بازگشت نیست.</p>

                <dl class="mt-4 grid gap-2.5 text-[11px]">
                    <div class="flex items-center justify-between gap-3 border-b border-zinc-800 pb-2">
                        <dt class="text-zinc-500">نماینده</dt>
                        <dd class="font-bold text-zinc-100">{{ $this->selectedAgent?->name }}</dd>
                    </div>
                    <div class="flex items-center justify-between gap-3 border-b border-zinc-800 pb-2">
                        <dt class="text-zinc-500">موجودی فعلی</dt>
                        <dd class="font-bold text-zinc-300">{{ number_format($this->currentBalance) }} تومان</dd>
                    </div>
                    <div class="flex items-center justify-between gap-3 border-b border-zinc-800 pb-2">
                        <dt class="text-zinc-500">مبلغ افزایش</dt>
                        <dd class="font-black text-emerald-400">+ {{ number_format((int) $amount) }} تومان</dd>
                    </div>
                    <div class="flex items-center justify-between gap-3">
                        <dt class="text-zinc-500">موجودی پس از عملیات</dt>
                        <dd class="font-black text-brand-300">{{ number_format($this->currentBalance + (int) $amount) }} تومان</dd>
                    </div>
                </dl>
            </div>

            @error('amount')<p class="rounded-xl border border-rose-500/20 bg-rose-500/10 p-3 text-[10px] font-bold text-rose-300">{{ $message }}</p>@enderror

            <div class="grid grid-cols-2 gap-2">
                <button type="button" wire:click="back" wire:loading.attr="disabled" wire:target="confirmTopUp,back" class="min-h-12 rounded-xl border border-zinc-700 bg-zinc-800/70 px-3 text-xs font-bold text-zinc-300 disabled:opacity-50">بازگشت</button>
                <button type="button" wire:click="confirmTopUp" wire:loading.attr="disabled" wire:target="confirmTopUp" class="flex min-h-12 items-center justify-center gap-2 rounded-xl bg-emerald-600 px-3 text-xs font-black text-white shadow-lg shadow-emerald-600/20 transition hover:bg-emerald-500 disabled:opacity-60">
                    <span wire:loading.remove wire:target="confirmTopUp">تأیید و افزایش موجودی</span>
                    <span wire:loading wire:target="confirmTopUp">در حال ثبت...</span>
                </button>
            </div>
        </div>
    @else
        <div class="space-y-4 text-center">
            <span class="mx-auto grid h-16 w-16 place-items-center rounded-2xl bg-emerald-500/15 text-emerald-400">
                <x-ui.icon name="check" class="h-8 w-8" />
            </span>
            <div>
                <h3 class="text-base font-black text-white">موجودی با موفقیت افزایش یافت</h3>
                <p class="mt-1 text-[11px] text-zinc-400">تراکنش مالی ثبت و در گزارش‌ها قابل مشاهده است.</p>
            </div>
            <div class="rounded-2xl border border-emerald-500/20 bg-emerald-500/10 p-4 text-right">
                <div class="flex items-center justify-between gap-3 text-[11px] text-emerald-100/80"><span>نماینده</span><strong>{{ $receipt['agent'] ?? '—' }}</strong></div>
                <div class="mt-2 flex items-center justify-between gap-3 text-[11px] text-emerald-100/80"><span>مبلغ</span><strong class="text-emerald-300">+ {{ number_format($receipt['amount'] ?? 0) }} تومان</strong></div>
                <div class="mt-2 flex items-center justify-between gap-3 text-[11px] text-emerald-100/80"><span>موجودی جدید</span><strong class="text-emerald-300">{{ number_format($receipt['balance_after'] ?? 0) }} تومان</strong></div>
                <div class="mt-2 border-t border-emerald-500/20 pt-2 text-[9px] text-emerald-200/60">شماره تراکنش: #{{ $receipt['id'] ?? '—' }}</div>
            </div>
            <div class="grid grid-cols-2 gap-2">
                <button type="button" wire:click="resetForm" class="min-h-11 rounded-xl border border-zinc-700 bg-zinc-800/70 px-3 text-[11px] font-bold text-zinc-300">ثبت شارژ دیگر</button>
                <button type="button" @click="$dispatch('mobile-sheet:close', { name: 'agent-topup' })" class="min-h-11 rounded-xl bg-brand-600 px-3 text-[11px] font-black text-white">بستن</button>
            </div>
        </div>
    @endif
</div>
