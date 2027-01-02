@php($remainingStock = app(\App\Services\AccountInventory::class)->remaining())
<div role="status" aria-live="polite" class="rounded-xl border p-4 my-4 {{ $remainingStock === 0 ? 'border-rose-500/30 bg-rose-500/10 text-rose-400' : 'border-emerald-500/30 bg-emerald-500/10 text-emerald-400' }}">
    <div class="flex flex-wrap items-center justify-between gap-2 font-bold text-sm">
        <span>موجودی مشترک اکانت</span>
        <span>{{ $remainingStock === null ? 'نامحدود' : ($remainingStock === 0 ? 'ناموجود' : number_format($remainingStock).' اکانت باقی‌مانده') }}</span>
    </div>
    <p class="text-xs mt-2">مشترک بین همه سرویس‌ها. {{ $remainingStock === 0 ? 'صدور اکانت جدید تا شارژ موجودی متوقف است؛ تمدید امکان‌پذیر است.' : 'هر اکانت جدید یک واحد از موجودی کم می‌کند.' }}</p>
</div>
