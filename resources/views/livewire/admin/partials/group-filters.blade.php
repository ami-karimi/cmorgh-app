<div class="mb-6 p-4 bg-zinc-900/40 border border-zinc-800 rounded-2xl space-y-4">
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3">
        <label class="text-xs text-zinc-400">جستجو
            <input type="search" wire:model.live.debounce.300ms="search" placeholder="نام یا شناسه پلن" class="mt-2 w-full bg-zinc-950 border border-zinc-700 rounded-xl text-white p-2.5">
        </label>
        <label class="text-xs text-zinc-400">وضعیت
            <select wire:model.live="statusFilter" class="mt-2 w-full bg-zinc-950 border border-zinc-700 rounded-xl text-white p-2.5">
                <option value="">همه وضعیت‌ها</option><option value="1">فعال</option><option value="0">غیرفعال</option>
            </select>
        </label>
        <label class="text-xs text-zinc-400">پروتکل
            <select wire:model.live="protocolFilter" class="mt-2 w-full bg-zinc-950 border border-zinc-700 rounded-xl text-white p-2.5">
                <option value="">همه پروتکل‌ها</option><option value="wireguard">WireGuard</option><option value="l2tp_cisco">L2TP / RADIUS</option><option value="openvpn">OpenVPN</option><option value="v2ray">V2Ray</option>
            </select>
        </label>
        <label class="text-xs text-zinc-400">نوع پلن
            <select wire:model.live="planTypeFilter" class="mt-2 w-full bg-zinc-950 border border-zinc-700 rounded-xl text-white p-2.5">
                <option value="">همه پلن‌ها</option><option value="volume">حجمی</option><option value="unlimited">نامحدود</option>
            </select>
        </label>
        <label class="text-xs text-zinc-400">اکانت‌ها
            <select wire:model.live="accountFilter" class="mt-2 w-full bg-zinc-950 border border-zinc-700 rounded-xl text-white p-2.5">
                <option value="">همه</option><option value="with">دارای اکانت</option><option value="without">بدون اکانت</option>
            </select>
        </label>
    </div>
    <div class="flex flex-wrap items-center justify-between gap-3 text-xs">
        <div class="flex items-center gap-3">
            <span class="text-zinc-400">{{ number_format($groups->total()) }} پلن</span>
            <button type="button" wire:click="resetFilters" class="text-brand-400 hover:underline">پاک کردن فیلترها</button>
            <label class="text-zinc-400">در هر صفحه
                <select wire:model.live="perPage" class="bg-zinc-950 border border-zinc-700 rounded-lg text-white p-1.5">
                    <option value="25">۲۵</option><option value="50">۵۰</option><option value="100">۱۰۰</option>
                </select>
            </label>
        </div>
        <div class="flex gap-2" role="group" aria-label="نوع نمایش">
            <button type="button" wire:click="$set('viewMode', 'list')" aria-pressed="{{ $viewMode === 'list' ? 'true' : 'false' }}" class="px-3 py-2 rounded-lg border {{ $viewMode === 'list' ? 'bg-brand-500/10 text-brand-400 border-brand-500/30' : 'text-zinc-400 border-zinc-700' }}">نمایش لیستی</button>
            <button type="button" wire:click="$set('viewMode', 'cards')" aria-pressed="{{ $viewMode === 'cards' ? 'true' : 'false' }}" class="px-3 py-2 rounded-lg border {{ $viewMode === 'cards' ? 'bg-brand-500/10 text-brand-400 border-brand-500/30' : 'text-zinc-400 border-zinc-700' }}">نمایش کارتی</button>
        </div>
    </div>
    <p class="text-xs text-zinc-500">تعداد اکانت‌ها شامل همه اکانت‌های فعلی متصل به پلن، با هر وضعیت، است.</p>
</div>
