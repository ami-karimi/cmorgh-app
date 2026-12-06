<div class="mx-auto w-full max-w-3xl space-y-5 pb-12 font-sans" dir="rtl">
    <header class="flex items-center gap-3">
        <span class="grid h-12 w-12 flex-none place-items-center rounded-2xl bg-brand-500/10 text-lg font-black text-brand-600 dark:text-brand-300">{{ mb_substr($user->name ?? 'م', 0, 1) }}</span>
        <div class="min-w-0">
            <span class="text-[10px] font-bold text-brand-600 dark:text-brand-300">حساب کاربری</span>
            <h1 class="truncate text-xl font-black tracking-tight text-zinc-900 dark:text-white">{{ $user->name }}</h1>
            <p class="mt-0.5 text-[11px] text-zinc-500" dir="ltr">{{ $user->phone ?? $user->email }}</p>
        </div>
    </header>

    @if(session('account_success'))
        <div class="flex items-center gap-2 rounded-2xl border border-emerald-200 bg-emerald-50 p-3.5 text-xs font-bold text-emerald-700 dark:border-emerald-500/20 dark:bg-emerald-500/10 dark:text-emerald-300" role="status">
            <x-ui.icon name="check" class="h-4 w-4" />
            {{ session('account_success') }}
        </div>
    @endif

    <section class="grid grid-cols-3 gap-2.5">
        <div class="rounded-2xl border border-zinc-200 bg-white p-3.5 text-center shadow-sm dark:border-zinc-800 dark:bg-[#111c2e]">
            <strong class="block text-base font-black text-emerald-500">{{ number_format($balance) }}</strong>
            <span class="mt-1 block text-[10px] font-bold text-zinc-500">موجودی (تومان)</span>
        </div>
        <div class="rounded-2xl border border-zinc-200 bg-white p-3.5 text-center shadow-sm dark:border-zinc-800 dark:bg-[#111c2e]">
            <strong class="block text-base font-black text-zinc-900 dark:text-white">{{ number_format($ordersCount) }}</strong>
            <span class="mt-1 block text-[10px] font-bold text-zinc-500">سفارش</span>
        </div>
        <div class="rounded-2xl border border-zinc-200 bg-white p-3.5 text-center shadow-sm dark:border-zinc-800 dark:bg-[#111c2e]">
            <strong class="block text-base font-black text-zinc-900 dark:text-white">{{ number_format($transactionsCount) }}</strong>
            <span class="mt-1 block text-[10px] font-bold text-zinc-500">تراکنش</span>
        </div>
    </section>

    <section class="rounded-2xl border border-zinc-200 bg-white p-4 shadow-sm dark:border-zinc-800 dark:bg-[#111c2e]">
        <h2 class="mb-3 text-sm font-black text-zinc-900 dark:text-white">دسترسی سریع</h2>
        <div class="grid grid-cols-2 gap-2.5">
            <a href="{{ route('customer.wallet') }}" wire:navigate class="flex min-h-14 items-center gap-2.5 rounded-xl border border-zinc-200 bg-zinc-50 p-3 text-[11px] font-bold text-zinc-700 dark:border-zinc-700 dark:bg-zinc-800/60 dark:text-zinc-200">
                <span class="grid h-8 w-8 place-items-center rounded-lg bg-emerald-500/10 text-emerald-500"><x-ui.icon name="wallet" /></span>
                کیف پول و شارژ
            </a>
            <a href="{{ route('customer.orders') }}" wire:navigate class="flex min-h-14 items-center gap-2.5 rounded-xl border border-zinc-200 bg-zinc-50 p-3 text-[11px] font-bold text-zinc-700 dark:border-zinc-700 dark:bg-zinc-800/60 dark:text-zinc-200">
                <span class="grid h-8 w-8 place-items-center rounded-lg bg-brand-500/10 text-brand-500"><x-ui.icon name="receipt" /></span>
                سفارش‌های من
            </a>
            <a href="{{ route('downloads.index') }}" wire:navigate class="flex min-h-14 items-center gap-2.5 rounded-xl border border-zinc-200 bg-zinc-50 p-3 text-[11px] font-bold text-zinc-700 dark:border-zinc-700 dark:bg-zinc-800/60 dark:text-zinc-200">
                <span class="grid h-8 w-8 place-items-center rounded-lg bg-amber-500/10 text-amber-500"><x-ui.icon name="download" /></span>
                مرکز دانلود
            </a>
            <a href="{{ route('support.index') }}" wire:navigate class="flex min-h-14 items-center gap-2.5 rounded-xl border border-zinc-200 bg-zinc-50 p-3 text-[11px] font-bold text-zinc-700 dark:border-zinc-700 dark:bg-zinc-800/60 dark:text-zinc-200">
                <span class="grid h-8 w-8 place-items-center rounded-lg bg-rose-500/10 text-rose-500"><x-ui.icon name="headset" /></span>
                پشتیبانی
            </a>
        </div>
    </section>

    <section class="rounded-2xl border border-zinc-200 bg-white p-4 shadow-sm dark:border-zinc-800 dark:bg-[#111c2e]">
        <h2 class="text-sm font-black text-zinc-900 dark:text-white">تغییر رمز عبور</h2>
        <p class="mt-1 text-[11px] text-zinc-500">برای امنیت حساب، ابتدا رمز عبور فعلی را وارد کنید.</p>

        <form wire:submit.prevent="updatePassword" class="mt-4 grid gap-3" novalidate>
            <div>
                <label for="account-current-password" class="mb-1.5 block text-[11px] font-bold text-zinc-600 dark:text-zinc-300">رمز عبور فعلی</label>
                <input id="account-current-password" wire:model="current_password" type="password" autocomplete="current-password" class="w-full rounded-xl border border-zinc-200 bg-zinc-50 px-3.5 py-3 text-sm text-zinc-900 outline-none transition focus:border-brand-400 focus:ring-2 focus:ring-brand-500/20 dark:border-zinc-700 dark:bg-zinc-900/60 dark:text-white">
                @error('current_password')<p class="mt-1 text-[10px] font-bold text-rose-500">{{ $message }}</p>@enderror
            </div>
            <div class="grid gap-3 sm:grid-cols-2">
                <div>
                    <label for="account-new-password" class="mb-1.5 block text-[11px] font-bold text-zinc-600 dark:text-zinc-300">رمز عبور جدید</label>
                    <input id="account-new-password" wire:model="password" type="password" autocomplete="new-password" class="w-full rounded-xl border border-zinc-200 bg-zinc-50 px-3.5 py-3 text-sm text-zinc-900 outline-none transition focus:border-brand-400 focus:ring-2 focus:ring-brand-500/20 dark:border-zinc-700 dark:bg-zinc-900/60 dark:text-white">
                    @error('password')<p class="mt-1 text-[10px] font-bold text-rose-500">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label for="account-password-confirmation" class="mb-1.5 block text-[11px] font-bold text-zinc-600 dark:text-zinc-300">تکرار رمز جدید</label>
                    <input id="account-password-confirmation" wire:model="password_confirmation" type="password" autocomplete="new-password" class="w-full rounded-xl border border-zinc-200 bg-zinc-50 px-3.5 py-3 text-sm text-zinc-900 outline-none transition focus:border-brand-400 focus:ring-2 focus:ring-brand-500/20 dark:border-zinc-700 dark:bg-zinc-900/60 dark:text-white">
                </div>
            </div>
            <button type="submit" wire:loading.attr="disabled" wire:target="updatePassword" class="mt-1 flex min-h-11 items-center justify-center gap-2 rounded-xl bg-brand-600 px-4 text-xs font-black text-white transition hover:bg-brand-700 disabled:opacity-60">
                <span wire:loading.remove wire:target="updatePassword">ذخیره رمز جدید</span>
                <span wire:loading wire:target="updatePassword">در حال ذخیره...</span>
            </button>
        </form>
    </section>

    <section class="rounded-2xl border border-zinc-200 bg-white p-4 shadow-sm dark:border-zinc-800 dark:bg-[#111c2e]">
        <div class="flex items-center justify-between gap-3">
            <div>
                <h2 class="text-sm font-black text-zinc-900 dark:text-white">خروج از حساب</h2>
                <p class="mt-1 text-[11px] text-zinc-500">نشست فعلی این دستگاه بسته می‌شود.</p>
            </div>
            <form method="POST" action="{{ route('customer.logout') }}" onsubmit="return confirm('آیا برای خروج از حساب کاربری مطمئن هستید؟');">
                @csrf
                <button type="submit" class="flex min-h-10 items-center gap-2 rounded-xl border border-rose-500/25 bg-rose-500/10 px-4 text-[11px] font-bold text-rose-500">
                    <x-ui.icon name="logout" class="h-4 w-4" />
                    خروج
                </button>
            </form>
        </div>
    </section>
</div>
