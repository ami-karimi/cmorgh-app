@php
    $filter = fn (string $key) => $filters[$key] ?? '';
    $protocols = \App\Services\Accounts\AccountFilters::PROTOCOLS;
    $statuses = \App\Services\Accounts\AccountFilters::STATUSES;
    $planTypes = \App\Services\Accounts\AccountFilters::PLAN_TYPES;
    $trafficOptions = \App\Services\Accounts\AccountFilters::TRAFFIC;
    $connectionOptions = \App\Services\Accounts\AccountFilters::CONNECTIONS;
    $customerLinkOptions = ['linked' => 'دارای مشتری', 'unlinked' => 'بدون مشتری (اتصال‌نداده)'];
    $agentOptions = ['none' => 'بدون نماینده', 'direct' => 'اکانت‌های مستقیم مدیر'];
    foreach ($creators as $creator) {
        $agentOptions[(string) $creator->id] = $creator->name;
    }
    $locationOptions = collect($locations)->mapWithKeys(fn ($location) => [(string) $location => (string) $location])->all();
    $dateFields = [
        ['key' => 'created_from', 'label' => 'ایجاد از'],
        ['key' => 'created_to', 'label' => 'ایجاد تا'],
        ['key' => 'expire_from', 'label' => 'انقضا از'],
        ['key' => 'expire_to', 'label' => 'انقضا تا'],
        ['key' => 'renew_from', 'label' => 'تمدید از'],
        ['key' => 'renew_to', 'label' => 'تمدید تا'],
    ];
@endphp

{{-- Advanced filter dialog: bottom sheet on mobile, centered panel on desktop. --}}
<div x-cloak x-show="$wire.showFilters" @keydown.escape.window="$wire.set('showFilters', false)" class="admin-layer" role="dialog" aria-modal="true" aria-labelledby="account-filter-title">
    <div class="absolute inset-0 bg-black/60 backdrop-blur-sm" wire:click="$set('showFilters', false)"></div>

    <div class="absolute inset-x-0 bottom-0 sm:inset-0 sm:flex sm:items-center sm:justify-center sm:p-6 pointer-events-none">
        <div class="pointer-events-auto w-full sm:max-w-3xl max-h-[88vh] sm:max-h-[82vh] bg-[#0b1220] border border-zinc-800 rounded-t-3xl sm:rounded-2xl shadow-2xl flex flex-col overflow-hidden">

            <div class="sm:hidden pt-2.5 flex justify-center" aria-hidden="true">
                <span class="w-10 h-1 rounded-full bg-zinc-700"></span>
            </div>

            <header class="flex items-start justify-between gap-3 px-5 pt-3 sm:pt-5 pb-3 border-b border-zinc-800 shrink-0">
                <div class="min-w-0">
                    <h2 id="account-filter-title" class="text-sm font-black text-white">فیلتر پیشرفته</h2>
                    <p class="text-[10px] text-zinc-500 mt-0.5">
                        {{ \App\Support\PersianNumber::format($filteredTotal) }} نتیجه با شرایط فعلی
                        @if($activeFilterCount > 0) • {{ \App\Support\PersianNumber::format($activeFilterCount) }} فیلتر فعال @endif
                    </p>
                </div>
                <button type="button" wire:click="$set('showFilters', false)" class="p-2 rounded-lg text-zinc-400 hover:bg-zinc-800 hover:text-white" aria-label="بستن فیلترها">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-width="2" d="M6 6l12 12M6 18L18 6"/></svg>
                </button>
            </header>

            <div class="flex-1 overflow-y-auto px-5 py-4">
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">

                    <div>
                        <label class="block text-[10px] font-bold text-zinc-400 mb-1.5">وضعیت اکانت</label>
                        <x-ui.searchable-select model="filters.status" :value="$filter('status')" :options="$statuses"
                                                placeholder="همه وضعیت‌ها" search-placeholder="جستجوی وضعیت…" />
                    </div>

                    <div>
                        <label class="block text-[10px] font-bold text-zinc-400 mb-1.5">نوع سرویس</label>
                        <x-ui.searchable-select model="filters.plan_type" :value="$filter('plan_type')" :options="$planTypes"
                                                placeholder="همه" search-placeholder="جستجوی نوع سرویس…" />
                    </div>

                    <div>
                        <label class="block text-[10px] font-bold text-zinc-400 mb-1.5">اتصال به مشتری</label>
                        <x-ui.searchable-select model="filters.customer_link" :value="$filter('customer_link')" :options="$customerLinkOptions"
                                                placeholder="همه" clear-label="همه" search-placeholder="جستجو…" :searchable="false" />
                    </div>

                    <div class="sm:col-span-2">
                        <span class="block text-[10px] font-bold text-zinc-400 mb-1.5">پروتکل</span>
                        <div class="flex flex-wrap gap-1.5">
                            @foreach($protocols as $key => $label)
                                <label class="inline-flex items-center gap-1.5 px-2.5 py-1.5 rounded-lg bg-zinc-950 border border-zinc-800 cursor-pointer hover:border-brand-500/40 has-[:checked]:border-brand-500/60 has-[:checked]:bg-brand-500/10 has-[:checked]:text-brand-200">
                                    <input type="checkbox" value="{{ $key }}" wire:model.live="filters.protocols" class="w-3.5 h-3.5 rounded border-zinc-700 bg-zinc-900 text-brand-500 focus:ring-brand-500">
                                    <span class="text-[11px] text-zinc-300">{{ $label }}</span>
                                </label>
                            @endforeach
                        </div>
                    </div>

                    <div>
                        <label class="block text-[10px] font-bold text-zinc-400 mb-1.5">نماینده</label>
                        <x-ui.searchable-select model="filters.agent" :value="$filter('agent')" :options="$agentOptions"
                                                placeholder="همه" search-placeholder="جستجوی نماینده…" />
                    </div>

                    <div>
                        <label class="block text-[10px] font-bold text-zinc-400 mb-1.5">وضعیت اتصال</label>
                        <x-ui.searchable-select model="filters.connection" :value="$filter('connection')" :options="$connectionOptions"
                                                placeholder="همه" search-placeholder="جستجوی وضعیت اتصال…" />
                    </div>

                    <div>
                        <label class="block text-[10px] font-bold text-zinc-400 mb-1.5">ترافیک</label>
                        <x-ui.searchable-select model="filters.traffic" :value="$filter('traffic')" :options="$trafficOptions"
                                                placeholder="همه" search-placeholder="جستجوی وضعیت ترافیک…" />
                    </div>

                    <div>
                        <span class="block text-[10px] font-bold text-zinc-400 mb-1.5">بازه مصرف (گیگابایت)</span>
                        <div class="flex items-center gap-1.5" dir="ltr">
                            <input type="number" min="0" step="0.1" inputmode="decimal" wire:model.live.debounce.600ms="filters.usage_min" placeholder="از" class="w-full bg-zinc-950 border border-zinc-800 text-xs text-zinc-200 rounded-xl px-2.5 py-2.5 focus:ring-1 focus:ring-brand-500">
                            <span class="text-zinc-700 text-[10px]">—</span>
                            <input type="number" min="0" step="0.1" inputmode="decimal" wire:model.live.debounce.600ms="filters.usage_max" placeholder="تا" class="w-full bg-zinc-950 border border-zinc-800 text-xs text-zinc-200 rounded-xl px-2.5 py-2.5 focus:ring-1 focus:ring-brand-500">
                        </div>
                    </div>

                    <div class="sm:col-span-2">
                        <span class="block text-[10px] font-bold text-zinc-400 mb-1.5">بازه تاریخ (شمسی)</span>
                        <div class="grid grid-cols-2 sm:grid-cols-3 gap-2">
                            @foreach($dateFields as $index => $field)
                                <div wire:ignore
                                     x-data
                                     @account-filters-cleared.window="$refs.dp{{ $index }}.value = ''"
                                     x-init="
                                        $($refs.dp{{ $index }}).persianDatepicker({
                                            format: 'YYYY/MM/DD',
                                            initialValue: '{{ $filter($field['key']) }}' || false,
                                            autoClose: true,
                                            persianDigit: false,
                                            cssClass: 'persian-datepicker-cheetah',
                                            onSelect: function () { $wire.set('filters.{{ $field['key'] }}', $refs.dp{{ $index }}.value); }
                                        });
                                     ">
                                    <input x-ref="dp{{ $index }}" type="text" readonly value="{{ $filter($field['key']) }}"
                                           placeholder="{{ $field['label'] }}" aria-label="{{ $field['label'] }}"
                                           class="w-full bg-zinc-950 border border-zinc-800 text-[10px] text-zinc-300 rounded-xl px-2 py-2.5 text-center font-mono cursor-pointer">
                                </div>
                            @endforeach
                        </div>
                    </div>

                    <div class="sm:col-span-2" x-data="{ serverQuery: '' }">
                        <div class="flex items-center justify-between mb-1.5">
                            <span class="text-[10px] font-bold text-zinc-400">سرور (چند انتخابی)</span>
                            <input x-model="serverQuery" type="search" placeholder="جستجوی سرور…" aria-label="جستجوی سرور" class="w-32 bg-zinc-950 border border-zinc-800 rounded-lg px-2 py-1 text-[10px] text-zinc-300">
                        </div>
                        <div class="max-h-36 overflow-y-auto grid grid-cols-1 sm:grid-cols-2 gap-x-3 gap-y-0.5 rounded-xl border border-zinc-800 p-2 bg-zinc-950/60">
                            @forelse($servers as $server)
                                <label x-show="serverQuery === '' || '{{ mb_strtolower($server->name, 'UTF-8') }}'.includes(serverQuery.toLowerCase())"
                                       class="flex items-center gap-2 px-2 py-1.5 rounded-lg hover:bg-zinc-900 cursor-pointer">
                                    <input type="checkbox" value="{{ $server->id }}" wire:model.live="filters.servers" class="w-3.5 h-3.5 rounded border-zinc-700 bg-zinc-900 text-brand-500 focus:ring-brand-500">
                                    <span class="text-[11px] text-zinc-300 flex-1 truncate">{{ $server->name }}</span>
                                    <span class="text-[9px] text-zinc-600">{{ $server->server_location }}</span>
                                </label>
                            @empty
                                <p class="text-[10px] text-zinc-600 text-center py-3 sm:col-span-2">سروری ثبت نشده است.</p>
                            @endforelse
                        </div>
                    </div>

                    <div>
                        <label class="block text-[10px] font-bold text-zinc-400 mb-1.5">موقعیت سرور</label>
                        <x-ui.searchable-select model="filters.server_location" :value="$filter('server_location')" :options="$locationOptions"
                                                placeholder="همه" search-placeholder="جستجوی موقعیت…" />
                    </div>

                    <div class="grid grid-cols-2 gap-2">
                        <div>
                            <label for="f-note" class="block text-[10px] font-bold text-zinc-400 mb-1.5">یادداشت</label>
                            <select id="f-note" wire:model.live="filters.has_note" class="w-full bg-zinc-950 border border-zinc-800 text-xs text-zinc-200 rounded-xl px-2.5 py-2.5">
                                <option value="">همه</option>
                                <option value="yes">دارد</option>
                                <option value="no">ندارد</option>
                            </select>
                        </div>
                        <div>
                            <label for="f-archived" class="block text-[10px] font-bold text-zinc-400 mb-1.5">آرشیو</label>
                            <select id="f-archived" wire:model.live="filters.archived" class="w-full bg-zinc-950 border border-zinc-800 text-xs text-zinc-200 rounded-xl px-2.5 py-2.5">
                                <option value="">همه</option>
                                <option value="no">بدون آرشیو</option>
                                <option value="yes">فقط آرشیو</option>
                            </select>
                        </div>
                    </div>

                    <div class="sm:col-span-2">
                        <span class="block text-[10px] font-bold text-zinc-400 mb-1.5">برچسب</span>
                        <div class="flex gap-2">
                            <input type="text" wire:model="tagInput" wire:keydown.enter="addTagFilter" maxlength="30" placeholder="مثلاً vip" aria-label="افزودن برچسب" class="flex-1 bg-zinc-950 border border-zinc-800 text-xs text-zinc-200 rounded-xl px-3 py-2">
                            <button type="button" wire:click="addTagFilter" class="px-3 py-2 rounded-xl bg-zinc-800 text-zinc-200 text-[11px] font-bold hover:bg-zinc-700">افزودن</button>
                        </div>
                        @if(! empty($filters['tags']))
                            <div class="flex flex-wrap gap-1.5 mt-2">
                                @foreach($filters['tags'] as $tagIndex => $tag)
                                    <span class="inline-flex items-center gap-1 px-2 py-1 rounded-lg bg-brand-500/10 text-brand-300 text-[10px] font-bold">
                                        {{ $tag }}
                                        <button type="button" wire:click="removeChip('tags', {{ $tagIndex }})" aria-label="حذف برچسب" class="text-brand-300/70 hover:text-white">×</button>
                                    </span>
                                @endforeach
                            </div>
                        @endif
                    </div>
                </div>
            </div>

            <footer class="shrink-0 p-3 sm:p-4 border-t border-zinc-800 bg-[#0b1220] flex items-center gap-2">
                <button type="button" wire:click="clearFilters" class="px-3 py-2.5 rounded-xl border border-zinc-800 text-zinc-300 text-[11px] font-bold hover:bg-zinc-900">پاک کردن همه</button>
                <div class="flex-1 text-center text-[10px] text-zinc-500">
                    {{ \App\Support\PersianNumber::format($filteredTotal) }} نتیجه
                </div>
                <button type="button" wire:click="applyFilters" class="px-5 py-2.5 rounded-xl bg-brand-600 hover:bg-brand-500 text-white text-[11px] font-black">اعمال و بستن</button>
            </footer>
        </div>
    </div>
</div>
