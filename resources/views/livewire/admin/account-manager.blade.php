@php
    use App\Models\AccountBulkOperation;
    use App\Models\Group;
    use App\Services\Accounts\AccountFilters;
    use App\Support\PersianNumber;

    $statusMeta = function ($account): array {
        if ($account->archived_at) return ['آرشیو', 'bg-sky-500/10 text-sky-300 border-sky-500/20'];
        if ($account->deleted_at) return ['حذف‌شده', 'bg-zinc-500/10 text-zinc-400 border-zinc-500/20'];
        if ($account->expire_date && $account->expire_date->isPast()) return ['منقضی‌شده', 'bg-rose-500/10 text-rose-300 border-rose-500/20'];
        if ((int) $account->is_enabled !== 1) return ['غیرفعال', 'bg-zinc-500/10 text-zinc-300 border-zinc-500/20'];
        if ((int) $account->max_usage > 0 && (int) $account->usage >= (int) $account->max_usage) return ['حجم تمام', 'bg-amber-500/10 text-amber-300 border-amber-500/20'];
        return ['فعال', 'bg-emerald-500/10 text-emerald-300 border-emerald-500/20'];
    };
    $protocol = fn ($account) => AccountFilters::PROTOCOLS[Group::normalizeServiceGroup((string) $account->service_group)] ?? (string) $account->service_group;
    $protocolTone = fn ($account) => match (Group::normalizeServiceGroup((string) $account->service_group)) {
        'wireguard' => 'bg-cyan-500/10 text-cyan-300 border-cyan-500/20',
        'v2ray' => 'bg-violet-500/10 text-violet-300 border-violet-500/20',
        'openvpn' => 'bg-orange-500/10 text-orange-300 border-orange-500/20',
        default => 'bg-blue-500/10 text-blue-300 border-blue-500/20',
    };
    $serverName = fn ($account) => $account->wgServer?->name ?? ($hasV2ray ?? false ? $account->v2rayClient?->server?->name : null);
    $pctTone = fn ($pct) => $pct >= 100 ? 'bg-rose-500' : ($pct >= 90 ? 'bg-orange-500' : ($pct >= 80 ? 'bg-amber-500' : 'bg-emerald-500'));
    $jalali = fn ($date) => $date ? \Morilog\Jalali\Jalalian::fromCarbon($date)->format('Y/m/d') : '—';
@endphp

<div class="space-y-4" x-data="{ showCardSettings: false }">

    {{-- Header ---------------------------------------------------------- --}}
    <div class="flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
        <div class="min-w-0">
            <h1 class="text-xl sm:text-2xl font-black text-white tracking-tight">مدیریت اکانت‌ها</h1>
            <p class="text-[11px] sm:text-xs text-zinc-500 mt-1">
                {{ PersianNumber::format($counts['total']) }} اکانت در محدوده فعلی • جستجو، فیلتر، عملیات گروهی و خروجی
            </p>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            <a href="{{ route('admin.accounts.create') }}" wire:navigate
               class="inline-flex items-center gap-2 px-4 py-2.5 bg-brand-600 hover:bg-brand-500 text-white text-xs font-black rounded-xl shadow-lg shadow-brand-600/20 transition">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
                صدور اکانت
            </a>
            <button type="button" wire:click="exportCsv" wire:loading.attr="disabled"
                    class="inline-flex items-center gap-2 px-3 py-2.5 bg-zinc-900 hover:bg-zinc-800 border border-zinc-800 text-zinc-200 text-xs font-bold rounded-xl">
                <span wire:loading.remove wire:target="exportCsv">خروجی CSV</span>
                <span wire:loading wire:target="exportCsv">آماده‌سازی…</span>
            </button>
            <button type="button" wire:click="$set('showSavedViews', true)"
                    class="px-3 py-2.5 bg-zinc-900 hover:bg-zinc-800 border border-zinc-800 text-zinc-200 text-xs font-bold rounded-xl">
                نماهای ذخیره‌شده
            </button>
            <button type="button" wire:click="$set('showHistory', true)"
                    class="px-3 py-2.5 bg-zinc-900 hover:bg-zinc-800 border border-zinc-800 text-zinc-200 text-xs font-bold rounded-xl">
                تاریخچه عملیات
            </button>
            <button type="button" wire:click="$set('showColumns', true)"
                    class="px-3 py-2.5 bg-zinc-900 hover:bg-zinc-800 border border-zinc-800 text-zinc-200 text-xs font-bold rounded-xl"
                    aria-label="تنظیمات نمایش جدول">
                ستون‌ها
            </button>
        </div>
    </div>

    @if($flashMessage !== '')
        <div class="flex items-start justify-between gap-3 p-3.5 rounded-xl border text-xs font-bold
            {{ $flashType === 'error' ? 'bg-rose-500/10 border-rose-500/20 text-rose-300' : 'bg-emerald-500/10 border-emerald-500/20 text-emerald-300' }}">
            <span>{{ $flashMessage }}</span>
            <button type="button" wire:click="dismissFlash" class="opacity-70 hover:opacity-100" aria-label="بستن">×</button>
        </div>
    @endif

    {{-- Stat cards ------------------------------------------------------ --}}
    <div class="flex items-center justify-between gap-2">
        <p class="text-[10px] font-black text-zinc-600 uppercase tracking-widest">آمار واقعی (تمام رکوردهای فیلترشده)</p>
        <div class="relative" x-data="{ open: false }" @click.away="open = false">
            <button type="button" @click="open = !open" class="text-[10px] font-bold text-zinc-500 hover:text-zinc-300 px-2 py-1 rounded-lg hover:bg-zinc-900">نمایش کارت‌ها</button>
            <div x-show="open" x-cloak class="absolute left-0 mt-1 w-44 bg-[#0b1220] border border-zinc-800 rounded-xl shadow-2xl z-40 p-1">
                @foreach($counts as $key => $value)
                    <button type="button" wire:click="toggleCard('{{ $key }}')" class="w-full text-right px-3 py-1.5 text-[11px] rounded-lg hover:bg-zinc-900 {{ in_array($key, $hiddenCards, true) ? 'text-zinc-600 line-through' : 'text-zinc-300' }}">
                        {{ ['total' => 'کل', 'active' => 'فعال', 'disabled' => 'غیرفعال', 'expired' => 'منقضی', 'quota' => 'حجم تمام', 'review' => 'نیازمند بررسی', 'archived' => 'آرشیو'][$key] ?? $key }}
                    </button>
                @endforeach
            </div>
        </div>
    </div>

    <div class="-mx-4 px-4 sm:mx-0 sm:px-0 flex gap-2.5 overflow-x-auto pb-1 snap-x">
        @foreach($cards as $card)
            @php
                $active = match ($card['key']) {
                    'total' => ($filters['status'] ?? '') === '' && ($filters['customer_link'] ?? '') === '',
                    'unlinked' => ($filters['customer_link'] ?? '') === 'unlinked',
                    default => ($filters['status'] ?? '') === $card['key'],
                };
                $tones = [
                    'brand' => 'text-brand-300 border-brand-500/30 bg-brand-500/5',
                    'emerald' => 'text-emerald-300 border-emerald-500/20 bg-emerald-500/5',
                    'zinc' => 'text-zinc-300 border-zinc-700 bg-zinc-800/30',
                    'rose' => 'text-rose-300 border-rose-500/20 bg-rose-500/5',
                    'amber' => 'text-amber-300 border-amber-500/20 bg-amber-500/5',
                    'fuchsia' => 'text-fuchsia-300 border-fuchsia-500/20 bg-fuchsia-500/5',
                    'sky' => 'text-sky-300 border-sky-500/20 bg-sky-500/5',
                    'cyan' => 'text-cyan-300 border-cyan-500/20 bg-cyan-500/5',
                ];
            @endphp
            <button type="button" wire:click="applyCardFilter('{{ $card['key'] }}')"
                    class="snap-start shrink-0 w-[132px] sm:w-auto sm:flex-1 text-right rounded-2xl border p-3 transition
                    {{ $tones[$card['tone']] ?? $tones['zinc'] }} {{ $active ? 'ring-2 ring-brand-500/50 border-brand-500/40' : 'hover:border-zinc-600' }}">
                <p class="text-[10px] font-bold opacity-80">{{ $card['label'] }}</p>
                <p class="text-lg font-black text-white mt-1 font-mono-digit">{{ PersianNumber::format($card['value']) }}</p>
            </button>
        @endforeach
    </div>

    {{-- Toolbar --------------------------------------------------------- --}}
    <div class="bg-[#0b1220] border border-zinc-800 rounded-2xl p-3 sm:p-4 space-y-3">
        <div class="flex flex-col sm:flex-row gap-2.5">
            <div class="w-full sm:w-64 shrink-0">
                <label id="quick-agent-label" class="block text-[10px] font-bold text-zinc-400 mb-1.5">فیلتر نماینده</label>
                <x-ui.searchable-select model="filters.agent" :value="$filters['agent'] ?? ''"
                                        :options="$agentFilterOptions" placeholder="همه نماینده‌ها"
                                        search-placeholder="نام یا شناسه نماینده…" aria-labelledby="quick-agent-label" />
            </div>
            <div class="flex-1 relative">
                <input type="search" wire:model.live.debounce.400ms="search" wire:keydown.enter="$refresh"
                       placeholder="نام کاربری، نام مشتری، موبایل، ایمیل، شناسه، نماینده یا سرور…"
                       class="w-full bg-zinc-950 border border-zinc-800 text-sm text-zinc-100 rounded-xl pr-11 pl-3 py-3 focus:outline-none focus:ring-1 focus:ring-brand-500 placeholder:text-zinc-600">
                <div class="absolute inset-y-0 right-0 flex items-center pr-4 text-zinc-500 pointer-events-none">
                    <svg wire:loading.remove wire:target="search" class="w-4.5 h-4.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
                    <svg wire:loading wire:target="search" class="w-4 h-4 animate-spin text-brand-500" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"/></svg>
                </div>
            </div>

            <button type="button" wire:click="openFilters"
                    class="inline-flex items-center justify-center gap-2 px-4 py-3 rounded-xl border text-xs font-black transition
                    {{ $activeFilterCount > 0 ? 'bg-brand-500/10 border-brand-500/40 text-brand-300' : 'bg-zinc-950 border-zinc-800 text-zinc-300 hover:border-zinc-700' }}">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-width="2" d="M3 4a1 1 0 011-1h16a1 1 0 011 1v2.586a1 1 0 01-.293.707l-6.414 6.414a1 1 0 00-.293.707V17l-4 4v-6.586a1 1 0 00-.293-.707L3.293 7.293A1 1 0 013 6.586V4z"/></svg>
                فیلترها
                @if($activeFilterCount > 0)
                    <span class="px-1.5 py-0.5 rounded-md bg-brand-500 text-white text-[9px] font-black">{{ PersianNumber::format($activeFilterCount) }}</span>
                @endif
            </button>

            <select wire:model.live="perPage" class="bg-zinc-950 border border-zinc-800 text-xs text-zinc-300 rounded-xl px-3 py-3" aria-label="تعداد رکورد در هر صفحه">
                @foreach([10, 25, 50, 100, 200] as $size)
                    <option value="{{ $size }}">{{ PersianNumber::format($size) }} در صفحه</option>
                @endforeach
            </select>
        </div>

        @if($chips !== [])
            <div class="flex flex-wrap items-center gap-1.5">
                @foreach($chips as $chip)
                    <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-zinc-900 border border-zinc-800 text-[10px] font-bold text-zinc-300">
                        {{ $chip['label'] }}
                        <button type="button" wire:click="removeChip('{{ $chip['key'] }}', {{ $chip['index'] === null ? 'null' : $chip['index'] }})" class="text-zinc-500 hover:text-rose-400" aria-label="حذف فیلتر">×</button>
                    </span>
                @endforeach
                <button type="button" wire:click="clearFilters" class="text-[10px] font-black text-rose-400 hover:text-rose-300 px-2">پاک کردن همه</button>
            </div>
        @endif
    </div>

    {{-- Quick status tabs: the most used filter in one click ---------------- --}}
    <div class="flex items-center gap-1.5 overflow-x-auto pb-1 -mx-4 px-4 sm:mx-0 sm:px-0">
        @php
            $statusTabs = [
                ['key' => 'total', 'label' => 'همه', 'count' => $counts['total']],
                ['key' => 'active', 'label' => 'فعال', 'count' => $counts['active']],
                ['key' => 'disabled', 'label' => 'غیرفعال', 'count' => $counts['disabled']],
                ['key' => 'expired', 'label' => 'منقضی', 'count' => $counts['expired']],
                ['key' => 'quota', 'label' => 'حجم تمام', 'count' => $counts['quota']],
                ['key' => 'review', 'label' => 'نیازمند بررسی', 'count' => $counts['review']],
                ['key' => 'archived', 'label' => 'آرشیو', 'count' => $counts['archived']],
            ];
        @endphp

        @foreach($statusTabs as $tab)
            @php
                $isActiveTab = ($filters['status'] ?? '') === ($tab['key'] === 'total' ? '' : $tab['key']);
            @endphp
            <button type="button" wire:click="applyCardFilter('{{ $tab['key'] }}')"
                    aria-pressed="{{ $isActiveTab ? 'true' : 'false' }}"
                    class="shrink-0 inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl border text-[11px] font-bold transition
                    {{ $isActiveTab ? 'bg-brand-500/10 border-brand-500/40 text-brand-200' : 'bg-zinc-900/60 border-zinc-800 text-zinc-400 hover:text-zinc-200 hover:border-zinc-700' }}">
                {{ $tab['label'] }}
                <span class="font-mono-digit text-[10px] {{ $isActiveTab ? 'text-brand-300' : 'text-zinc-600' }}">{{ \App\Support\PersianNumber::format($tab['count']) }}</span>
            </button>
        @endforeach
    </div>

    {{-- Table (desktop) -------------------------------------------------- --}}
    <div class="hidden md:block bg-[#0b1220] border border-zinc-800 rounded-2xl overflow-hidden relative">
        <div wire:loading.flex wire:target="search,filters,sort,direction,perPage,applyFilters,clearFilters" class="absolute inset-0 z-20 bg-[#0b1220]/70 backdrop-blur-[1px] items-start justify-center pt-10">
            <span class="text-[11px] font-bold text-zinc-400">به‌روزرسانی…</span>
        </div>

        <div class="overflow-x-auto custom-scrollbar">
            <table class="w-full text-sm">
                <thead class="bg-zinc-950/80 text-[11px] text-zinc-500">
                    <tr>
                        <th class="w-10 px-3 py-3">
                            <input type="checkbox" wire:click="togglePageSelection" @checked($pageAllSelected)
                                   class="rounded border-zinc-700 bg-zinc-900 text-brand-500 focus:ring-brand-500" aria-label="انتخاب صفحه">
                        </th>
                        @foreach($columnOrder as $column)
                            @continue(! in_array($column, $visibleColumns, true))
                            <th class="px-3 py-3 text-right font-bold whitespace-nowrap">
                                @if($columns[$column]['sortable'])
                                    <button type="button" wire:click="sortBy('{{ $column }}')" class="inline-flex items-center gap-1 hover:text-zinc-200 {{ $sort === $column ? 'text-brand-300' : '' }}">
                                        {{ $columns[$column]['label'] }}
                                        @if($sort === $column)<span>{{ $direction === 'asc' ? '↑' : '↓' }}</span>@endif
                                    </button>
                                @else
                                    {{ $columns[$column]['label'] }}
                                @endif
                            </th>
                        @endforeach
                    </tr>
                </thead>

                <tbody class="divide-y divide-zinc-800/60">
                    @forelse($accounts as $account)
                        @php
                            [$statusLabel, $statusClass] = $statusMeta($account);
                            $pct = (int) $account->usage_percentage;
                            $isSelectedRow = $this->isSelected($account->id);
                        @endphp
                        <tr wire:key="row-{{ $account->id }}" class="hover:bg-zinc-900/40 transition {{ $isSelectedRow ? 'bg-brand-500/[0.04]' : '' }}">
                            <td class="px-3 py-3 align-top">
                                <input type="checkbox" value="{{ $account->id }}" wire:click="toggleRowSelection({{ $account->id }})"
                                       @checked($isSelectedRow)
                                       class="rounded border-zinc-700 bg-zinc-900 text-brand-500 focus:ring-brand-500" aria-label="انتخاب اکانت {{ $account->username }}">
                            </td>

                            @foreach($columnOrder as $column)
                                @continue(! in_array($column, $visibleColumns, true))
                                <td class="px-3 py-3 align-top whitespace-nowrap">
                                    @switch($column)
                                        @case('id')
                                            <span class="font-mono text-[11px] text-zinc-500">#{{ PersianNumber::format($account->id) }}</span>
                                            @break
                                        @case('username')
                                            <div class="flex items-center gap-1.5">
                                                <span class="font-mono text-xs font-bold text-white" dir="ltr">{{ $account->username }}</span>
                                                <button type="button" data-copy="{{ $account->username }}" onclick="navigator.clipboard.writeText(this.dataset.copy)" class="text-zinc-600 hover:text-brand-400" title="کپی نام کاربری" aria-label="کپی نام کاربری">
                                                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-width="2" d="M8 16H6a2 2 0 01-2-2V6a2 2 0 012-2h8a2 2 0 012 2v2m-6 12h8a2 2 0 002-2v-8a2 2 0 00-2-2h-8a2 2 0 00-2 2v8a2 2 0 002 2z"/></svg>
                                                </button>
                                            </div>
                                            @if($account->admin_tags)
                                                <div class="flex flex-wrap gap-1 mt-1">
                                                    @foreach($account->admin_tags as $tag)
                                                        <span class="px-1.5 py-0.5 rounded bg-zinc-800 text-[9px] text-zinc-400">{{ $tag }}</span>
                                                    @endforeach
                                                </div>
                                            @endif
                                            @break
                                        @case('name')
                                            <div class="flex items-center gap-1.5">
                                                <span class="text-xs text-zinc-200">{{ $account->name ?: '—' }}</span>
                                                @if((int) $account->users_count === 0)
                                                    <span class="px-1.5 py-0.5 rounded bg-cyan-500/10 border border-cyan-500/20 text-[9px] font-bold text-cyan-300" title="این اکانت به هیچ کاربری وصل نیست">بدون مشتری</span>
                                                @endif
                                            </div>
                                            @break
                                        @case('phonenumber')
                                            <span class="text-[11px] text-zinc-400 font-mono" dir="ltr">{{ $account->phonenumber ?: '—' }}</span>
                                            @break
                                        @case('service_group')
                                            <span class="px-2 py-0.5 rounded-lg border text-[10px] font-bold {{ $protocolTone($account) }}">{{ $protocol($account) }}</span>
                                            @break
                                        @case('plan')
                                            <span class="text-[11px] text-zinc-300">{{ $account->group?->name ?? '—' }}</span>
                                            <span class="block text-[9px] text-zinc-600">{{ $account->group?->planTypeLabel() }}</span>
                                            @break
                                        @case('status')
                                            <span class="px-2 py-0.5 rounded-lg border text-[10px] font-bold {{ $statusClass }}">{{ $statusLabel }}</span>
                                            @break
                                        @case('server')
                                            <span class="text-[11px] text-zinc-300">{{ $serverName($account) ?? '—' }}</span>
                                            @break
                                        @case('agent')
                                            <span class="text-[11px] text-zinc-300">{{ $account->creatorUser?->name ?? 'بدون نماینده' }}</span>
                                            @break
                                        @case('max_usage')
                                            <span class="text-[11px] text-zinc-400">{{ $account->max_usage > 0 ? $account->max_formatted : 'نامحدود' }}</span>
                                            @break
                                        @case('usage')
                                            <span class="text-[11px] text-zinc-300">{{ $account->used_formatted }}</span>
                                            @break
                                        @case('remaining')
                                            <span class="text-[11px] text-zinc-400">{{ $account->max_usage > 0 ? $account->remaining_formatted : '—' }}</span>
                                            @break
                                        @case('usage_percent')
                                            @if($account->max_usage > 0)
                                                <div class="w-24">
                                                    <div class="flex items-center justify-between text-[9px] text-zinc-500 mb-1">
                                                        <span>{{ PersianNumber::percent($account->usage_percentage) }}</span>
                                                    </div>
                                                    <div class="h-1.5 rounded-full bg-zinc-800 overflow-hidden">
                                                        <div class="h-full {{ $pctTone($pct) }}" style="width: {{ min(100, $pct) }}%"></div>
                                                    </div>
                                                </div>
                                            @else
                                                <span class="text-[10px] text-zinc-500">نامحدود ∞</span>
                                            @endif
                                            @break
                                        @case('created_at')
                                            <span class="text-[10px] text-zinc-500">{{ $jalali($account->created_at) }}</span>
                                            @break
                                        @case('expire_date')
                                            <span class="text-[11px] {{ $account->expire_date && $account->expire_date->isPast() ? 'text-rose-400' : 'text-zinc-300' }}">{{ $jalali($account->expire_date) }}</span>
                                            @break
                                        @case('last_seen')
                                            <span class="text-[10px] text-zinc-500">{{ $account->last_seen ? \Illuminate\Support\Carbon::parse($account->last_seen)->diffForHumans() : '—' }}</span>
                                            @break
                                        @case('is_online')
                                            <span class="inline-flex items-center gap-1.5 text-[10px] {{ $account->is_online_raw ? 'text-emerald-400' : 'text-zinc-500' }}">
                                                <span class="w-1.5 h-1.5 rounded-full {{ $account->is_online_raw ? 'bg-emerald-400' : 'bg-zinc-600' }}"></span>
                                                {{ $account->is_online_raw ? 'آنلاین' : 'آفلاین' }}
                                            </span>
                                            @break
                                        @case('multi_login')
                                            <span class="text-[11px] text-zinc-400 font-mono">{{ PersianNumber::format($account->multi_login) }}</span>
                                            @break
                                        @case('actions')
                                            <div class="flex items-center gap-1">
                                                <button type="button" wire:click="openDetail({{ $account->id }})" class="p-1.5 rounded-lg text-zinc-400 hover:bg-zinc-800 hover:text-white" title="جزئیات" aria-label="جزئیات اکانت">
                                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/></svg>
                                                </button>
                                                <button type="button" wire:click="toggleAccount({{ $account->id }})" class="p-1.5 rounded-lg {{ $account->is_enabled ? 'text-emerald-400 hover:bg-emerald-500/10' : 'text-zinc-500 hover:bg-zinc-800' }}" title="{{ $account->is_enabled ? 'غیرفعال‌سازی' : 'فعال‌سازی' }}" aria-label="تغییر وضعیت">
                                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z"/></svg>
                                                </button>
                                                @can('accounts.bulk.delete')
                                                    <button type="button" wire:click="deleteAccount({{ $account->id }})"
                                                            wire:confirm="اکانت {{ $account->username }} برای همیشه حذف شود؟ این عمل قابل بازگشت نیست."
                                                            class="p-1.5 rounded-lg text-rose-400/80 hover:bg-rose-500/10 hover:text-rose-300" title="حذف دائمی" aria-label="حذف دائمی اکانت">
                                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                                                    </button>
                                                @endcan
                                                <button type="button" wire:click="expandRow({{ $account->id }})" class="p-1.5 rounded-lg text-zinc-400 hover:bg-zinc-800 hover:text-white" title="اطلاعات بیشتر" aria-label="گسترش ردیف">
                                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-width="2" d="M19 9l-7 7-7-7"/></svg>
                                                </button>
                                            </div>
                                            @break
                                    @endswitch
                                </td>
                            @endforeach
                        </tr>

                        @if($expandedRow === $account->id)
                            <tr wire:key="expand-{{ $account->id }}" class="bg-zinc-950/60">
                                <td colspan="{{ count($visibleColumns) + 1 }}" class="px-4 py-4">
                                    <div class="grid grid-cols-2 lg:grid-cols-4 gap-4 text-[11px]">
                                        <div>
                                            <p class="text-[9px] text-zinc-600 font-bold uppercase">شناسه / ایمیل</p>
                                            <p class="text-zinc-300 mt-1 font-mono" dir="ltr">#{{ $account->id }} • {{ $account->email ?: '—' }}</p>
                                        </div>
                                        <div>
                                            <p class="text-[9px] text-zinc-600 font-bold uppercase">اولین اتصال</p>
                                            <p class="text-zinc-300 mt-1">{{ $account->first_login ? $jalali($account->first_login) : 'هنوز متصل نشده' }}</p>
                                        </div>
                                        <div>
                                            <p class="text-[9px] text-zinc-600 font-bold uppercase">اتصال هم‌زمان</p>
                                            <p class="text-zinc-300 mt-1">{{ PersianNumber::format($account->live_sessions ?? 0) }} نشست فعال / سقف {{ PersianNumber::format($account->multi_login) }}</p>
                                        </div>
                                        <div>
                                            <p class="text-[9px] text-zinc-600 font-bold uppercase">یادداشت مدیر</p>
                                            <p class="text-zinc-300 mt-1 whitespace-pre-line">{{ $account->admin_note ?: '—' }}</p>
                                        </div>
                                    </div>
                                    <div class="flex items-center gap-2 mt-4">
                                        <a href="{{ route('admin.accounts.show', $account->id) }}" wire:navigate class="px-3 py-1.5 rounded-lg bg-zinc-800 hover:bg-zinc-700 text-[10px] font-bold text-zinc-200">صفحه اکانت</a>
                                        <a href="{{ route('admin.accounts.renew', $account->id) }}" wire:navigate class="px-3 py-1.5 rounded-lg bg-zinc-800 hover:bg-zinc-700 text-[10px] font-bold text-zinc-200">تمدید / مدیریت سرویس</a>
                                        <button type="button" wire:click="openDetail({{ $account->id }})" class="px-3 py-1.5 rounded-lg bg-brand-500/10 text-brand-300 text-[10px] font-bold">جزئیات کامل</button>
                                    </div>
                                </td>
                            </tr>
                        @endif
                    @empty
                        <tr>
                            <td colspan="{{ count($visibleColumns) + 1 }}">
                                <div class="py-16 text-center">
                                    <div class="w-14 h-14 mx-auto rounded-2xl bg-zinc-900 border border-zinc-800 flex items-center justify-center text-zinc-600">
                                        <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-width="2" d="M9.172 16.172a4 4 0 015.656 0M9 10h.01M15 10h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                                    </div>
                                    <p class="text-sm font-bold text-zinc-300 mt-4">اکانتی با این شرایط پیدا نشد</p>
                                    <p class="text-[11px] text-zinc-500 mt-1">فیلترها را تغییر دهید یا جستجو را پاک کنید.</p>
                                    @if($activeFilterCount > 0 || $search !== '')
                                        <button type="button" wire:click="clearFilters" class="mt-4 px-4 py-2 rounded-xl bg-zinc-800 hover:bg-zinc-700 text-xs font-bold text-zinc-200">پاک کردن فیلترها</button>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    {{-- Cards (mobile) --------------------------------------------------- --}}
    <div class="md:hidden space-y-2.5">
        @if($accounts->isEmpty())
            <div class="bg-[#0b1220] border border-zinc-800 rounded-2xl py-12 text-center">
                <p class="text-sm font-bold text-zinc-300">نتیجه‌ای یافت نشد</p>
                <p class="text-[11px] text-zinc-500 mt-1">فیلترها را تغییر دهید.</p>
                <button type="button" wire:click="clearFilters" class="mt-3 px-4 py-2 rounded-xl bg-zinc-800 text-xs font-bold text-zinc-200">پاک کردن فیلترها</button>
            </div>
        @endif

        @foreach($accounts as $account)
            @php
                [$statusLabel, $statusClass] = $statusMeta($account);
                $pct = (int) $account->usage_percentage;
                $isSelectedRow = $this->isSelected($account->id);
            @endphp
            <article wire:key="card-{{ $account->id }}" class="bg-[#0b1220] border {{ $isSelectedRow ? 'border-brand-500/50' : 'border-zinc-800' }} rounded-2xl p-3.5">
                <div class="flex items-start gap-3">
                    <input type="checkbox" value="{{ $account->id }}" wire:click="toggleRowSelection({{ $account->id }})" @checked($isSelectedRow)
                           class="mt-1 w-5 h-5 rounded border-zinc-700 bg-zinc-900 text-brand-500 focus:ring-brand-500" aria-label="انتخاب {{ $account->username }}">

                    <div class="flex-1 min-w-0">
                        <div class="flex items-start justify-between gap-2">
                            <div class="min-w-0">
                                <p class="font-mono text-sm font-black text-white truncate" dir="ltr">{{ $account->username }}</p>
                                <p class="text-[11px] text-zinc-400 truncate mt-0.5">{{ $account->name ?: 'بدون نام' }} {{ $account->phonenumber ? '• ' . $account->phonenumber : '' }}</p>
                                @if((int) $account->users_count === 0)
                                    <span class="inline-flex mt-1 px-1.5 py-0.5 rounded bg-cyan-500/10 border border-cyan-500/20 text-[9px] font-bold text-cyan-300">بدون مشتری</span>
                                @endif
                            </div>
                            <span class="shrink-0 px-2 py-0.5 rounded-lg border text-[10px] font-bold {{ $statusClass }}">{{ $statusLabel }}</span>
                        </div>

                        <div class="flex flex-wrap items-center gap-1.5 mt-2">
                            <span class="px-2 py-0.5 rounded-lg border text-[9px] font-bold {{ $protocolTone($account) }}">{{ $protocol($account) }}</span>
                            <span class="text-[9px] text-zinc-500">{{ $serverName($account) ?? 'بدون سرور' }}</span>
                            <span class="text-zinc-700">|</span>
                            <span class="text-[9px] {{ $account->is_online_raw ? 'text-emerald-400' : 'text-zinc-500' }}">{{ $account->is_online_raw ? 'آنلاین' : 'آفلاین' }}</span>
                        </div>

                        <div class="mt-2.5">
                            @if($account->max_usage > 0)
                                <div class="flex items-center justify-between text-[9px] text-zinc-500 mb-1">
                                    <span>{{ $account->used_formatted }} / {{ $account->max_formatted }}</span>
                                    <span>{{ PersianNumber::percent($account->usage_percentage) }}</span>
                                </div>
                                <div class="h-1.5 rounded-full bg-zinc-800 overflow-hidden">
                                    <div class="h-full {{ $pctTone($pct) }}" style="width: {{ min(100, $pct) }}%"></div>
                                </div>
                            @else
                                <p class="text-[9px] text-zinc-500">ترافیک نامحدود</p>
                            @endif
                        </div>

                        <div class="flex items-center justify-between mt-2.5">
                            <span class="text-[9px] text-zinc-500">انقضا: {{ $jalali($account->expire_date) }}</span>
                            <div class="flex items-center gap-1">
                                <button type="button" wire:click="toggleAccount({{ $account->id }})" class="p-1.5 rounded-lg {{ $account->is_enabled ? 'text-emerald-400' : 'text-zinc-500' }} bg-zinc-900" aria-label="تغییر وضعیت">
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z"/></svg>
                                </button>
                                <button type="button" wire:click="openDetail({{ $account->id }})" class="px-2.5 py-1.5 rounded-lg bg-zinc-900 text-[10px] font-bold text-zinc-200">جزئیات</button>
                            </div>
                        </div>

                        @if($expandedRow === $account->id)
                            <div class="mt-3 pt-3 border-t border-zinc-800 grid grid-cols-2 gap-2 text-[10px]">
                                <div><p class="text-zinc-600">شناسه</p><p class="text-zinc-300 font-mono">#{{ $account->id }}</p></div>
                                <div><p class="text-zinc-600">پلن</p><p class="text-zinc-300">{{ $account->group?->name ?? '—' }}</p></div>
                                <div><p class="text-zinc-600">نماینده</p><p class="text-zinc-300">{{ $account->creatorUser?->name ?? 'بدون نماینده' }}</p></div>
                                <div><p class="text-zinc-600">ایجاد</p><p class="text-zinc-300">{{ $jalali($account->created_at) }}</p></div>
                                @if($account->admin_note)
                                    <div class="col-span-2"><p class="text-zinc-600">یادداشت</p><p class="text-zinc-300 whitespace-pre-line">{{ $account->admin_note }}</p></div>
                                @endif
                                <div class="col-span-2 flex gap-2 pt-1">
                                    <a href="{{ route('admin.accounts.show', $account->id) }}" wire:navigate class="flex-1 text-center px-2 py-1.5 rounded-lg bg-zinc-900 text-zinc-200 font-bold">صفحه اکانت</a>
                                    <a href="{{ route('admin.accounts.renew', $account->id) }}" wire:navigate class="flex-1 text-center px-2 py-1.5 rounded-lg bg-zinc-900 text-zinc-200 font-bold">تمدید</a>
                                    @can('accounts.bulk.delete')
                                        <button type="button" wire:click="deleteAccount({{ $account->id }})"
                                                wire:confirm="اکانت {{ $account->username }} برای همیشه حذف شود؟"
                                                class="flex-1 text-center px-2 py-1.5 rounded-lg bg-rose-500/15 text-rose-300 font-bold">حذف</button>
                                    @endcan
                                </div>
                            </div>
                        @endif
                    </div>
                </div>

                <button type="button" wire:click="expandRow({{ $account->id }})" class="w-full mt-2 text-[9px] font-bold text-zinc-500 hover:text-zinc-300">
                    {{ $expandedRow === $account->id ? 'بستن اطلاعات بیشتر' : 'اطلاعات بیشتر' }}
                </button>
            </article>
        @endforeach
    </div>

    {{-- Pager ----------------------------------------------------------- --}}
    <div class="flex flex-col sm:flex-row items-center justify-between gap-3 bg-[#0b1220] border border-zinc-800 rounded-2xl px-4 py-3">
        <p class="text-[11px] text-zinc-500">
            {{ PersianNumber::format($accounts->firstItem() ?? 0) }} تا {{ PersianNumber::format($accounts->lastItem() ?? 0) }}
            از {{ PersianNumber::format($accounts->total()) }} نتیجه
        </p>
        <div>{{ $accounts->links() }}</div>
    </div>

    {{-- Sticky bulk bar ------------------------------------------------- --}}
    @if($selectionCount > 0)
        <div class="admin-content-bottom p-3 sm:p-4 pointer-events-none">
            <div class="mx-auto max-w-5xl pointer-events-auto bg-[#0b1220]/95 backdrop-blur border border-brand-500/30 rounded-2xl shadow-2xl shadow-black/60 p-3 flex flex-wrap items-center gap-2">
                <div class="flex items-center gap-2 mr-1">
                    <span class="w-8 h-8 rounded-xl bg-brand-500/15 text-brand-300 flex items-center justify-center text-xs font-black">{{ PersianNumber::format($selectionCount) }}</span>
                    <div>
                        <p class="text-[11px] font-black text-white">اکانت انتخاب شده</p>
                        <p class="text-[9px] text-zinc-500">{{ $selectAllFiltered ? 'تمام نتایج فیلترشده' : 'انتخاب دستی' }}</p>
                    </div>
                </div>

                @if(! $selectAllFiltered)
                    <button type="button" wire:click="selectAllFilteredRows" class="px-3 py-2 rounded-xl bg-zinc-900 border border-zinc-800 text-[10px] font-bold text-zinc-200 hover:border-brand-500/40">
                        انتخاب همه {{ PersianNumber::format($filteredTotal) }} نتیجه
                    </button>
                @endif
                <button type="button" wire:click="invertPageSelection" class="px-3 py-2 rounded-xl bg-zinc-900 border border-zinc-800 text-[10px] font-bold text-zinc-300 hover:border-zinc-700">معکوس صفحه</button>
                <button type="button" wire:click="clearSelection" class="px-3 py-2 rounded-xl bg-zinc-900 border border-zinc-800 text-[10px] font-bold text-rose-300 hover:border-rose-500/40">لغو انتخاب</button>

                <div class="flex-1"></div>

                <button type="button" wire:click="openBulkPanel('enable')" class="px-3 py-2 rounded-xl bg-emerald-500/10 border border-emerald-500/25 text-emerald-300 text-[10px] font-bold">فعال‌سازی</button>
                <button type="button" wire:click="openBulkPanel('disable')" class="px-3 py-2 rounded-xl bg-zinc-900 border border-zinc-800 text-zinc-200 text-[10px] font-bold">غیرفعال‌سازی</button>
                <button type="button" wire:click="openBulkPanel" class="px-4 py-2.5 rounded-xl bg-brand-600 hover:bg-brand-500 text-white text-[11px] font-black">عملیات گروهی</button>
            </div>
        </div>
    @endif

    {{-- Drawers --------------------------------------------------------- --}}
    @if($showFilters)
    @include('livewire.admin.partials.account-filters', ['filters' => $filters, 'activeFilterCount' => $activeFilterCount, 'servers' => $servers, 'locations' => $locations, 'creators' => $creators, 'filteredTotal' => $filteredTotal])
    @endif
    @include('livewire.admin.partials.account-bulk', ['bulk' => $bulk, 'bulkTypes' => $bulkTypes, 'preview' => $preview, 'groups' => $groups, 'creators' => $creators, 'selectionCount' => $selectionCount, 'selectAllFiltered' => $selectAllFiltered, 'activeOperationId' => $activeOperationId, 'operationSnapshot' => $operationSnapshot, 'flashType' => $flashType, 'flashMessage' => $flashMessage, 'customerResults' => $customerResults, 'selectedCustomerLabel' => $selectedCustomerLabel])

    {{-- Columns drawer --------------------------------------------------- --}}
    @if($showColumns)
    <div x-cloak x-show="$wire.showColumns" @keydown.escape.window="$wire.set('showColumns', false)" class="admin-layer admin-layer--raised" role="dialog" aria-modal="true" aria-label="تنظیمات ستون‌ها">
        <div class="absolute inset-0 bg-black/60" wire:click="$set('showColumns', false)"></div>
        <aside class="absolute inset-y-0 left-0 w-full sm:w-96 bg-[#0b1220] border-r sm:border-l border-zinc-800 flex flex-col">
            <header class="flex items-center justify-between px-5 h-16 border-b border-zinc-800">
                <h2 class="text-sm font-black text-white">ستون‌های جدول</h2>
                <button type="button" wire:click="$set('showColumns', false)" class="p-2 rounded-lg text-zinc-400 hover:bg-zinc-800" aria-label="بستن">×</button>
            </header>
            <div class="flex-1 overflow-y-auto p-4 space-y-1.5">
                @foreach($columnOrder as $column)
                    <div class="flex items-center gap-2 px-3 py-2 rounded-xl bg-zinc-950 border border-zinc-800">
                        <label class="flex flex-1 items-center gap-2 cursor-pointer">
                            <input type="checkbox" value="{{ $column }}" wire:model.live="visibleColumns"
                                   @checked(in_array($column, $visibleColumns, true))
                                   class="rounded border-zinc-700 bg-zinc-900 text-brand-500 focus:ring-brand-500">
                            <span class="text-xs text-zinc-300">{{ $columns[$column]['label'] }}</span>
                        </label>
                        <button type="button" wire:click="moveColumn('{{ $column }}', -1)" class="p-1 text-zinc-500 hover:text-white" aria-label="بالا">↑</button>
                        <button type="button" wire:click="moveColumn('{{ $column }}', 1)" class="p-1 text-zinc-500 hover:text-white" aria-label="پایین">↓</button>
                    </div>
                @endforeach
            </div>
            <footer class="p-4 border-t border-zinc-800">
                <button type="button" wire:click="resetColumns" class="w-full px-4 py-2.5 rounded-xl border border-zinc-800 text-xs font-bold text-zinc-300 hover:bg-zinc-900">بازگشت به حالت پیش‌فرض</button>
            </footer>
        </aside>
    </div>

    @endif

    {{-- Saved views drawer ----------------------------------------------- --}}
    @if($showSavedViews)
    <div x-cloak x-show="$wire.showSavedViews" @keydown.escape.window="$wire.set('showSavedViews', false)" class="admin-layer admin-layer--raised" role="dialog" aria-modal="true" aria-label="نماهای ذخیره‌شده">
        <div class="absolute inset-0 bg-black/60" wire:click="$set('showSavedViews', false)"></div>
        <aside class="absolute inset-y-0 left-0 w-full sm:w-96 bg-[#0b1220] border-r sm:border-l border-zinc-800 flex flex-col">
            <header class="flex items-center justify-between px-5 h-16 border-b border-zinc-800">
                <h2 class="text-sm font-black text-white">نماهای ذخیره‌شده</h2>
                <button type="button" wire:click="$set('showSavedViews', false)" class="p-2 rounded-lg text-zinc-400 hover:bg-zinc-800" aria-label="بستن">×</button>
            </header>

            <div class="p-4 border-b border-zinc-800 space-y-2">
                <label class="block text-[10px] font-bold text-zinc-500">ذخیره وضعیت فعلی (فیلتر، مرتب‌سازی و ستون‌ها)</label>
                <div class="flex gap-2">
                    <input type="text" wire:model="viewName" maxlength="80" placeholder="نام نما…" class="flex-1 bg-zinc-950 border border-zinc-800 rounded-xl px-3 py-2 text-xs text-zinc-200">
                    <button type="button" wire:click="saveView" class="px-3 py-2 rounded-xl bg-brand-600 hover:bg-brand-500 text-white text-[11px] font-black">ذخیره</button>
                </div>
            </div>

            <div class="flex-1 overflow-y-auto p-3 space-y-2">
                @forelse($savedViews as $view)
                    <div class="rounded-xl border {{ $view->is_default ? 'border-brand-500/40 bg-brand-500/5' : 'border-zinc-800 bg-zinc-950' }} p-3">
                        <div class="flex items-center justify-between gap-2">
                            <button type="button" wire:click="applyView({{ $view->id }})" class="text-right flex-1">
                                <p class="text-xs font-bold text-zinc-100">{{ $view->name }}</p>
                                <p class="text-[9px] text-zinc-500 mt-0.5">{{ $view->is_default ? 'نمای پیش‌فرض' : 'ذخیره‌شده' }}</p>
                            </button>
                            <div class="flex items-center gap-1">
                                <button type="button" wire:click="makeDefaultView({{ $view->id }})" class="p-1.5 rounded-lg text-zinc-500 hover:text-brand-300" title="پیش‌فرض" aria-label="پیش‌فرض">★</button>
                                <button type="button" wire:click="deleteView({{ $view->id }})" class="p-1.5 rounded-lg text-zinc-500 hover:text-rose-400" title="حذف" aria-label="حذف">×</button>
                            </div>
                        </div>
                    </div>
                @empty
                    <p class="text-center text-[11px] text-zinc-500 py-8">هنوز نمایی ذخیره نشده است.</p>
                @endforelse
            </div>

            <footer class="p-4 border-t border-zinc-800">
                <button type="button" wire:click="clearDefaultView" class="w-full px-4 py-2 rounded-xl border border-zinc-800 text-[11px] font-bold text-zinc-400 hover:bg-zinc-900">حذف نمای پیش‌فرض</button>
            </footer>
        </aside>
    </div>

    @endif

    {{-- History drawer --------------------------------------------------- --}}
    @if($showHistory)
    <div x-cloak x-show="$wire.showHistory" @keydown.escape.window="$wire.set('showHistory', false)" class="admin-layer admin-layer--raised" role="dialog" aria-modal="true" aria-label="تاریخچه عملیات گروهی">
        <div class="absolute inset-0 bg-black/60" wire:click="$set('showHistory', false)"></div>
        <aside class="absolute inset-y-0 left-0 w-full sm:w-[440px] bg-[#0b1220] border-r sm:border-l border-zinc-800 flex flex-col">
            <header class="flex items-center justify-between px-5 h-16 border-b border-zinc-800">
                <h2 class="text-sm font-black text-white">تاریخچه عملیات گروهی</h2>
                <button type="button" wire:click="$set('showHistory', false)" class="p-2 rounded-lg text-zinc-400 hover:bg-zinc-800" aria-label="بستن">×</button>
            </header>
            <div class="flex-1 overflow-y-auto p-3 space-y-2">
                @forelse($history as $operation)
                    <div class="rounded-xl border border-zinc-800 bg-zinc-950 p-3">
                        <div class="flex items-center justify-between gap-2">
                            <button type="button" wire:click="openOperation({{ $operation->id }})" class="flex-1 text-right">
                                <p class="text-[11px] font-bold text-zinc-100">{{ $operation->typeLabel() }}</p>
                            </button>
                            <span class="px-2 py-0.5 rounded-md text-[9px] font-bold border
                                {{ $operation->status === 'completed' ? 'bg-emerald-500/10 text-emerald-300 border-emerald-500/20' : '' }}
                                {{ $operation->status === 'failed' ? 'bg-rose-500/10 text-rose-300 border-rose-500/20' : '' }}
                                {{ in_array($operation->status, ['pending', 'running'], true) ? 'bg-amber-500/10 text-amber-300 border-amber-500/20' : '' }}">
                                {{ ['pending' => 'در صف', 'running' => 'در حال اجرا', 'completed' => 'پایان', 'failed' => 'ناموفق'][$operation->status] ?? $operation->status }}
                            </span>
                        </div>
                        <p class="text-[9px] text-zinc-500 mt-1">
                            {{ PersianNumber::format($operation->succeeded) }} موفق • {{ PersianNumber::format($operation->failed) }} ناموفق • {{ $operation->created_at?->format('Y-m-d H:i') }}
                        </p>
                        @if(in_array($operation->status, [\App\Models\AccountBulkOperation::STATUS_PENDING, \App\Models\AccountBulkOperation::STATUS_RUNNING], true))
                            <button type="button" wire:click="runQueuedOperation({{ $operation->id }})"
                                    class="mt-2 w-full px-2 py-1.5 rounded-lg bg-amber-500/10 border border-amber-500/25 text-amber-300 text-[10px] font-bold">
                                اجرای فوری
                            </button>
                        @endif
                    </div>
                @empty
                    <p class="text-center text-[11px] text-zinc-500 py-8">عملیات گروهی ثبت نشده است.</p>
                @endforelse
            </div>
        </aside>
    </div>

    @endif

    {{-- Detail drawer ---------------------------------------------------- --}}
    @if($showDetail)
    <div x-cloak x-show="$wire.showDetail" @keydown.escape.window="closeDetail" class="admin-layer admin-layer--raised" role="dialog" aria-modal="true" aria-label="جزئیات اکانت">
        <div class="absolute inset-0 bg-black/60" wire:click="closeDetail"></div>
        <aside class="absolute inset-y-0 left-0 w-full sm:w-[480px] bg-[#0b1220] border-r sm:border-l border-zinc-800 flex flex-col">
            <header class="flex items-center justify-between px-5 h-16 border-b border-zinc-800">
                <div class="min-w-0">
                    <h2 class="text-sm font-black text-white truncate" dir="ltr">{{ $detail['username'] ?? '' }}</h2>
                    <p class="text-[10px] text-zinc-500 mt-0.5">#{{ $detail['id'] ?? '' }} • {{ $detail['protocol'] ?? '' }}</p>
                </div>
                <button type="button" wire:click="closeDetail" class="p-2 rounded-lg text-zinc-400 hover:bg-zinc-800" aria-label="بستن">×</button>
            </header>

            @if(! empty($detail))
                <div class="flex-1 overflow-y-auto p-4 space-y-4 text-[11px]">
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="px-2 py-0.5 rounded-lg bg-zinc-800 text-zinc-200 text-[10px] font-bold">{{ $detail['status'] }}</span>
                        <span class="px-2 py-0.5 rounded-lg bg-zinc-800 text-zinc-300 text-[10px]">{{ $detail['plan'] ?? 'بدون پلن' }}</span>
                        <span class="px-2 py-0.5 rounded-lg bg-zinc-800 text-zinc-300 text-[10px]">{{ $detail['plan_type'] ?? '' }}</span>
                        @if($detail['issue'])
                            <span class="px-2 py-0.5 rounded-lg bg-fuchsia-500/10 border border-fuchsia-500/20 text-fuchsia-300 text-[10px] font-bold">مغایرت: {{ $detail['issue'] }}</span>
                        @endif
                    </div>

                    <div class="grid grid-cols-2 gap-3">
                        <div class="rounded-xl bg-zinc-950 border border-zinc-800 p-3">
                            <p class="text-[9px] text-zinc-600">مشتری</p>
                            <p class="text-zinc-200 mt-1">{{ $detail['name'] ?: '—' }}</p>
                            <p class="text-zinc-500 font-mono mt-0.5" dir="ltr">{{ $detail['phone'] ?: '—' }}</p>
                        </div>
                        <div class="rounded-xl bg-zinc-950 border border-zinc-800 p-3">
                            <p class="text-[9px] text-zinc-600">نماینده</p>
                            <p class="text-zinc-200 mt-1">{{ $detail['agent'] ?: 'بدون نماینده' }}</p>
                            <p class="text-zinc-500 mt-0.5">{{ $detail['agent_role'] ?? '' }}</p>
                        </div>
                        <div class="rounded-xl bg-zinc-950 border border-zinc-800 p-3">
                            <p class="text-[9px] text-zinc-600">سرور</p>
                            <p class="text-zinc-200 mt-1">{{ $detail['server'] ?: '—' }}</p>
                        </div>
                        <div class="rounded-xl bg-zinc-950 border border-zinc-800 p-3">
                            <p class="text-[9px] text-zinc-600">انقضا</p>
                            <p class="text-zinc-200 mt-1">{{ $detail['expire'] ?: 'بدون انقضا' }}</p>
                        </div>
                        <div class="rounded-xl bg-zinc-950 border border-zinc-800 p-3 col-span-2">
                            <div class="flex items-center justify-between mb-1.5">
                                <p class="text-[9px] text-zinc-600">ترافیک</p>
                                <p class="text-zinc-300 font-mono" dir="ltr">
                                    {{ $detail['max_usage'] > 0 ? round($detail['usage'] / 1073741824, 2) . ' / ' . round($detail['max_usage'] / 1073741824, 2) . ' GB' : 'نامحدود' }}
                                </p>
                            </div>
                            @if($detail['max_usage'] > 0)
                                <div class="h-1.5 rounded-full bg-zinc-800 overflow-hidden">
                                    <div class="h-full {{ $pctTone((int) $detail['percent']) }}" style="width: {{ min(100, (int) $detail['percent']) }}%"></div>
                                </div>
                            @endif
                        </div>
                        <div class="rounded-xl bg-zinc-950 border border-zinc-800 p-3">
                            <p class="text-[9px] text-zinc-600">اتصال</p>
                            <p class="mt-1 {{ $detail['is_online'] ? 'text-emerald-400' : 'text-zinc-400' }}">{{ $detail['is_online'] ? 'آنلاین' : 'آفلاین' }}</p>
                            <p class="text-zinc-500 mt-0.5">{{ PersianNumber::format($detail['sessions']) }} نشست فعال / سقف {{ PersianNumber::format($detail['multi_login']) }}</p>
                        </div>
                        <div class="rounded-xl bg-zinc-950 border border-zinc-800 p-3">
                            <p class="text-[9px] text-zinc-600">آخرین اتصال</p>
                            <p class="text-zinc-300 mt-1">{{ $detail['last_seen'] ?: '—' }}</p>
                        </div>
                    </div>

                    @if(empty($detail['customers']))
                        <div class="rounded-xl bg-cyan-500/5 border border-cyan-500/20 p-3">
                            <p class="text-[10px] text-cyan-300 font-bold">این اکانت به هیچ مشتری وصل نیست.</p>
                            <p class="text-[10px] text-zinc-500 mt-1 leading-6">برای اتصال، این اکانت را انتخاب کنید و از «عملیات گروهی → اتصال به مشتری» استفاده کنید؛ یا فیلتر «بدون مشتری» را اعمال کنید تا همه‌ی موارد مشابه را یک‌جا ببینید.</p>
                        </div>
                    @else
                        <div class="rounded-xl bg-zinc-950 border border-zinc-800 p-3">
                            <p class="text-[9px] text-zinc-600 mb-2">مشتری متصل</p>
                            @foreach($detail['customers'] as $customer)
                                <p class="text-[11px] text-zinc-300 py-0.5">
                                    {{ $customer['name'] }}
                                    <span class="text-zinc-600 font-mono" dir="ltr">{{ $customer['phone'] }}</span>
                                </p>
                            @endforeach
                        </div>
                    @endif

                    @if($detail['note'])
                        <div class="rounded-xl bg-zinc-950 border border-zinc-800 p-3">
                            <p class="text-[9px] text-zinc-600 mb-1">یادداشت مدیر</p>
                            <p class="text-zinc-300 whitespace-pre-line">{{ $detail['note'] }}</p>
                        </div>
                    @endif

                    <div class="rounded-xl bg-zinc-950 border border-zinc-800 p-3">
                        <p class="text-[9px] text-zinc-600 mb-2">تاریخچه تمدید</p>
                        @forelse($detail['renewals'] as $renewal)
                            <p class="text-[10px] text-zinc-400 py-1 border-b border-zinc-900 last:border-0">{{ $renewal['date'] }} @if($renewal['price']) • {{ PersianNumber::format($renewal['price']) }} تومان @endif</p>
                        @empty
                            <p class="text-[10px] text-zinc-600">تمدیدی ثبت نشده است.</p>
                        @endforelse
                    </div>

                    <div class="rounded-xl bg-zinc-950 border border-zinc-800 p-3">
                        <p class="text-[9px] text-zinc-600 mb-2">آخرین رخدادها</p>
                        @forelse($detail['activities'] as $activity)
                            <p class="text-[10px] text-zinc-400 py-1 border-b border-zinc-900 last:border-0">{{ $activity['content'] }}</p>
                        @empty
                            <p class="text-[10px] text-zinc-600">رخدادی ثبت نشده است.</p>
                        @endforelse
                    </div>

                    <div class="rounded-xl border border-rose-500/25 bg-rose-500/5 p-3 space-y-2">
                        <p class="text-[10px] font-black text-rose-300">حذف دائمی اکانت</p>
                        @can('accounts.bulk.delete')
                            <label class="flex items-center gap-2 text-[10px] text-rose-200 cursor-pointer">
                                <input type="checkbox" wire:model.live="deleteServerConfigForAccount"
                                       class="rounded border-rose-500/40 bg-zinc-950 text-rose-500 focus:ring-rose-500">
                                تنظیمات سمت سرور (WireGuard/V2Ray) هم حذف شود
                            </label>
                            <button type="button" wire:click="deleteAccount({{ $detail['id'] }})"
                                    wire:confirm="اکانت {{ $detail['username'] }} برای همیشه حذف شود؟ این عمل قابل بازگشت نیست."
                                    class="w-full px-3 py-2 rounded-xl bg-rose-600 hover:bg-rose-500 text-white text-[11px] font-black">
                                حذف دائمی اکانت
                            </button>
                            <p class="text-[9px] text-zinc-500 leading-5">حساب ورود مشتری و کیف پول او حذف نمی‌شود؛ فقط سرویس و اتصال آن پاک می‌شود.</p>
                        @else
                            <p class="text-[10px] text-zinc-500">فقط مدیر ارشد اجازه حذف دائمی اکانت را دارد.</p>
                        @endcan
                    </div>
                </div>

                <footer class="p-4 border-t border-zinc-800 flex gap-2">
                    <a href="{{ route('admin.accounts.show', $detail['id']) }}" wire:navigate class="flex-1 text-center px-4 py-2.5 rounded-xl bg-zinc-800 hover:bg-zinc-700 text-xs font-bold text-white">صفحه کامل اکانت</a>
                    <a href="{{ route('admin.accounts.renew', $detail['id']) }}" wire:navigate class="flex-1 text-center px-4 py-2.5 rounded-xl bg-brand-600 hover:bg-brand-500 text-xs font-black text-white">تمدید</a>
                </footer>
            @endif
        </aside>
    </div>
    @endif

</div>
