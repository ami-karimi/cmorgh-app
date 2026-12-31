@php
    use App\Models\AccountBulkOperation;
@endphp
@if($showBulkPanel)
@php
    $bulkRequiresAmount = in_array($bulk['type'], AccountBulkOperation::AMOUNT_TYPES, true);
    $bulkIsDestructive = in_array($bulk['type'], AccountBulkOperation::DESTRUCTIVE_TYPES, true);
    $typeLabel = AccountBulkOperation::TYPES[$bulk['type']] ?? 'عملیات گروهی';

    $bulkTypeOptions = collect(AccountBulkOperation::TYPES)
        ->reject(fn ($label, $key) => $key === AccountBulkOperation::TYPE_DELETE && ! auth()->user()->can('accounts.bulk.delete'))
        ->all();

    $groupOptions = collect($groups)->mapWithKeys(fn ($group) => [(string) $group->id => $group->name . ' — ' . $group->serviceGroupLabel()])->all();
    $creatorOptions = collect($creators)->mapWithKeys(fn ($creator) => [(string) $creator->id => $creator->name . ' (' . $creator->role_label . ')'])->all();
@endphp

{{-- Bulk operation panel: choose action, preflight, confirm --}}
<div x-cloak x-show="$wire.showBulkPanel" @keydown.escape.window="cancelBulk" class="admin-layer admin-layer--raised flex items-end sm:items-center justify-center" role="dialog" aria-modal="true" aria-label="عملیات گروهی">
    <div class="absolute inset-0 bg-black/70 backdrop-blur-sm" wire:click="cancelBulk"></div>

    <div class="relative w-full sm:max-w-2xl bg-[#0b1220] border border-zinc-800 rounded-t-3xl sm:rounded-3xl shadow-2xl max-h-[92vh] flex flex-col">
        <header class="flex items-center justify-between px-5 h-16 border-b border-zinc-800 shrink-0">
            <div>
                <h2 class="text-sm font-black text-white">عملیات گروهی</h2>
                <p class="text-[10px] text-zinc-500 mt-0.5">
                    {{ \App\Support\PersianNumber::format($selectionCount) }} اکانت انتخاب شده
                    @if($selectAllFiltered) • تمام نتایج فیلترشده @endif
                </p>
            </div>
            <button type="button" wire:click="cancelBulk" class="p-2 rounded-lg text-zinc-400 hover:bg-zinc-800 hover:text-white" aria-label="بستن">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-width="2" d="M6 6l12 12M6 18L18 6"/></svg>
            </button>
        </header>

        <div class="flex-1 overflow-y-auto p-5 space-y-4">
            @if($flashType === 'error' && $flashMessage)
                <div class="p-3 rounded-xl bg-rose-500/10 border border-rose-500/20 text-rose-300 text-xs font-bold">{{ $flashMessage }}</div>
            @endif

            <div>
                <label class="block text-[11px] font-bold text-zinc-400 mb-2">نوع عملیات</label>
                <x-ui.searchable-select model="bulk.type" :value="$bulk['type']" :options="$bulkTypeOptions"
                                        placeholder="یک عملیات انتخاب کنید…" clear-label="—" search-placeholder="جستجوی عملیات…" />
                @error('bulk.type') <p class="text-[10px] text-rose-400 mt-1">{{ $message }}</p> @enderror
            </div>

            @if($bulkRequiresAmount)
                <div>
                    <label class="block text-[11px] font-bold text-zinc-400 mb-2">
                        {{ in_array($bulk['type'], [AccountBulkOperation::TYPE_ADD_DAYS, AccountBulkOperation::TYPE_REDUCE_DAYS], true) ? 'تعداد روز' : 'حجم (گیگابایت)' }}
                    </label>
                    <input type="number" min="{{ in_array($bulk['type'], [AccountBulkOperation::TYPE_ADD_DAYS, AccountBulkOperation::TYPE_REDUCE_DAYS], true) ? 1 : 0.1 }}"
                           step="{{ in_array($bulk['type'], [AccountBulkOperation::TYPE_ADD_DAYS, AccountBulkOperation::TYPE_REDUCE_DAYS], true) ? 1 : 0.1 }}"
                           wire:model.live="bulk.amount" class="w-full bg-zinc-950 border border-zinc-800 text-sm text-zinc-200 rounded-xl px-3 py-3" dir="ltr">
                    @error('bulk.amount') <p class="text-[10px] text-rose-400 mt-1">{{ $message }}</p> @enderror
                </div>
            @endif

            @if($bulk['type'] === AccountBulkOperation::TYPE_SET_EXPIRE)
                <div wire:ignore x-data x-init="
                    $($refs.exp).persianDatepicker({
                        format: 'YYYY/MM/DD', initialValue: false, autoClose: true, persianDigit: false,
                        cssClass: 'persian-datepicker-cheetah',
                        onSelect: function () { $wire.set('bulk.date', $refs.exp.value); }
                    });
                ">
                    <label class="block text-[11px] font-bold text-zinc-400 mb-2">تاریخ انقضای جدید</label>
                    <input x-ref="exp" type="text" readonly wire:model="bulk.date" class="w-full bg-zinc-950 border border-zinc-800 text-sm text-zinc-200 rounded-xl px-3 py-3 text-center font-mono cursor-pointer" placeholder="1404/01/01">
                    @error('bulk.date') <p class="text-[10px] text-rose-400 mt-1">{{ $message }}</p> @enderror
                </div>
            @endif

            @if($bulk['type'] === AccountBulkOperation::TYPE_CHANGE_GROUP)
                <div>
                    <label class="block text-[11px] font-bold text-zinc-400 mb-2">پلن مقصد (فقط هم‌پروتکل)</label>
                    <x-ui.searchable-select model="bulk.group_id" :value="$bulk['group_id']" :options="$groupOptions"
                                            placeholder="انتخاب پلن…" clear-label="—" search-placeholder="جستجوی پلن…" />
                    @error('bulk.group_id') <p class="text-[10px] text-rose-400 mt-1">{{ $message }}</p> @enderror
                </div>
            @endif

            @if($bulk['type'] === AccountBulkOperation::TYPE_CHANGE_CREATOR)
                <div>
                    <label class="block text-[11px] font-bold text-zinc-400 mb-2">نماینده مقصد</label>
                    <x-ui.searchable-select model="bulk.creator_id" :value="$bulk['creator_id']" :options="$creatorOptions"
                                            placeholder="انتخاب نماینده…" clear-label="—" search-placeholder="جستجوی نماینده…" />
                    @error('bulk.creator_id') <p class="text-[10px] text-rose-400 mt-1">{{ $message }}</p> @enderror
                </div>
            @endif

            @if($bulk['type'] === AccountBulkOperation::TYPE_ASSIGN_CUSTOMER)
                <div>
                    <label class="block text-[11px] font-bold text-zinc-400 mb-2">مشتری مقصد</label>

                    @if($bulk['customer_id'] !== '')
                        <div class="flex items-center justify-between gap-2 px-3 py-2.5 rounded-xl bg-brand-500/10 border border-brand-500/30">
                            <span class="text-xs font-bold text-brand-200">{{ $selectedCustomerLabel ?: ('#' . $bulk['customer_id']) }}</span>
                            <button type="button" wire:click="clearCustomerSelection" class="text-[10px] font-bold text-rose-300">تغییر</button>
                        </div>
                    @else
                        <div class="relative">
                            <input type="search" wire:model.live.debounce.400ms="customerSearch" autocomplete="off"
                                   placeholder="نام، موبایل یا ایمیل مشتری را بنویسید…"
                                   class="w-full bg-zinc-950 border border-zinc-800 text-xs text-zinc-200 rounded-xl px-3 py-2.5 focus:ring-1 focus:ring-brand-500">
                            @if(mb_strlen(trim($customerSearch)) >= 2)
                                <div class="mt-1 max-h-44 overflow-y-auto rounded-xl border border-zinc-800 bg-zinc-950 divide-y divide-zinc-800/60">
                                    @forelse($customerResults as $customerId => $customerLabel)
                                        <button type="button" wire:click="selectCustomer({{ $customerId }})"
                                                class="w-full text-right px-3 py-2 text-[11px] text-zinc-300 hover:bg-zinc-900">
                                            {{ $customerLabel }}
                                        </button>
                                    @empty
                                        <p class="px-3 py-3 text-center text-[10px] text-zinc-600">مشتری‌ای پیدا نشد.</p>
                                    @endforelse
                                </div>
                            @endif
                        </div>
                    @endif

                    @error('bulk.customer_id') <p class="text-[10px] text-rose-400 mt-1">{{ $message }}</p> @enderror
                </div>
            @endif

            @if($bulk['type'] === AccountBulkOperation::TYPE_ADD_NOTE)
                <div>
                    <label class="block text-[11px] font-bold text-zinc-400 mb-2">یادداشت (به یادداشت فعلی اضافه می‌شود)</label>
                    <textarea wire:model.live="bulk.note" rows="3" maxlength="1000" class="w-full bg-zinc-950 border border-zinc-800 text-sm text-zinc-200 rounded-xl px-3 py-2"></textarea>
                    @error('bulk.note') <p class="text-[10px] text-rose-400 mt-1">{{ $message }}</p> @enderror
                </div>
            @endif

            @if(in_array($bulk['type'], [AccountBulkOperation::TYPE_SET_TAGS, AccountBulkOperation::TYPE_REMOVE_TAGS], true))
                <div>
                    <label class="block text-[11px] font-bold text-zinc-400 mb-2">برچسب‌ها (با کاما جدا کنید)</label>
                    <input type="text" wire:model.live="bulk.tags" maxlength="300" placeholder="vip, renewal, follow-up" class="w-full bg-zinc-950 border border-zinc-800 text-sm text-zinc-200 rounded-xl px-3 py-3">
                    @error('bulk.tags') <p class="text-[10px] text-rose-400 mt-1">{{ $message }}</p> @enderror
                </div>
            @endif

            @if($bulk['type'] === AccountBulkOperation::TYPE_DELETE)
                <div class="rounded-xl border border-rose-500/30 bg-rose-500/5 p-3 space-y-2">
                    <p class="text-[11px] text-rose-300 font-bold">حذف دائمی قابل بازگشت نیست.</p>
                    <label class="flex items-center gap-2 text-[11px] text-rose-200">
                        <input type="checkbox" wire:model.live="bulk.delete_server_config" class="rounded border-rose-500/40 bg-zinc-950 text-rose-500">
                        تنظیمات سمت سرور (WireGuard/V2Ray) هم حذف شود
                    </label>
                </div>
            @endif

            @if($bulk['type'] !== '')
                <button type="button" wire:click="previewBulk" wire:loading.attr="disabled" class="w-full px-4 py-3 rounded-xl bg-zinc-800 hover:bg-zinc-700 text-white text-xs font-black disabled:opacity-50">
                    <span wire:loading.remove wire:target="previewBulk">پیش‌نمایش و بررسی واجد شرایط‌ها</span>
                    <span wire:loading wire:target="previewBulk">در حال بررسی…</span>
                </button>
            @endif

            @if(! empty($preview))
                <div class="rounded-2xl border border-zinc-800 bg-zinc-950/60 p-4 space-y-3">
                    <div class="flex items-center justify-between text-xs">
                        <span class="text-zinc-400">واجد شرایط</span>
                        <span class="font-black text-emerald-400">{{ \App\Support\PersianNumber::format($preview['eligible'] ?? 0) }}</span>
                    </div>
                    <div class="flex items-center justify-between text-xs">
                        <span class="text-zinc-400">غیرقابل اجرا</span>
                        <span class="font-black text-amber-400">{{ \App\Support\PersianNumber::format($preview['ineligible'] ?? 0) }}</span>
                    </div>

                    @if(! empty($preview['ineligible_sample']))
                        <div class="max-h-40 overflow-y-auto divide-y divide-zinc-800/60 rounded-xl border border-zinc-800">
                            @foreach($preview['ineligible_sample'] as $row)
                                <div class="flex items-center justify-between gap-2 px-3 py-2 text-[10px]">
                                    <span class="font-mono text-zinc-300" dir="ltr">{{ $row['username'] }}</span>
                                    <span class="text-amber-400/90">{{ $row['reason'] }}</span>
                                </div>
                            @endforeach
                        </div>
                    @endif

                    @if(($preview['eligible'] ?? 0) === 0)
                        <p class="text-[11px] text-amber-400 font-bold">هیچ اکانتی واجد شرایط این عملیات نیست.</p>
                    @endif
                </div>
            @endif
        </div>

        <footer class="p-4 border-t border-zinc-800 flex items-center gap-2 shrink-0">
            <button type="button" wire:click="cancelBulk" class="flex-1 px-4 py-3 rounded-xl border border-zinc-800 text-zinc-300 text-xs font-bold hover:bg-zinc-900">لغو</button>
            <button type="button"
                    wire:click="confirmBulk"
                    wire:loading.attr="disabled"
                    @if($bulkIsDestructive && $bulk['type'] !== '')
                        wire:confirm="این عملیات برای {{ \App\Support\PersianNumber::format($selectionCount) }} اکانت اجرا می‌شود و قابل بازگشت نیست. مطمئن هستید؟"
                    @endif
                    @disabled(empty($preview) || ($preview['eligible'] ?? 0) === 0)
                    class="flex-[2] px-4 py-3 rounded-xl {{ $bulkIsDestructive ? 'bg-rose-600 hover:bg-rose-500' : 'bg-brand-600 hover:bg-brand-500' }} text-white text-xs font-black disabled:opacity-40 disabled:cursor-not-allowed">
                تأیید و اجرای {{ $typeLabel }}
            </button>
        </footer>
    </div>
</div>
@endif

{{-- Progress / result of the running batch --}}
@if($activeOperationId && $operationSnapshot)
    <div class="admin-layer admin-layer--top flex items-center justify-center" role="dialog" aria-modal="true" aria-label="پیشرفت عملیات گروهی"
         @if(! $operationSnapshot['finished']) wire:poll.2500ms="pollOperation" @endif>
        <div class="absolute inset-0 bg-black/70 backdrop-blur-sm"></div>
        <div class="relative w-full sm:max-w-lg mx-4 bg-[#0b1220] border border-zinc-800 rounded-3xl shadow-2xl">
            <header class="flex items-center justify-between px-5 h-16 border-b border-zinc-800">
                <div>
                    <h2 class="text-sm font-black text-white">{{ $operationSnapshot['label'] }}</h2>
                    <p class="text-[10px] text-zinc-500 mt-0.5">
                        #{{ $operationSnapshot['id'] }}
                        @if($operationSnapshot['created_by']) • {{ $operationSnapshot['created_by'] }} @endif
                        @if($operationSnapshot['created_at']) • {{ $operationSnapshot['created_at'] }} @endif
                    </p>
                </div>
                <span class="px-2.5 py-1 rounded-lg text-[10px] font-bold border
                    {{ $operationSnapshot['status'] === 'completed' ? 'bg-emerald-500/10 text-emerald-400 border-emerald-500/20' : '' }}
                    {{ $operationSnapshot['status'] === 'running' ? 'bg-brand-500/10 text-brand-300 border-brand-500/20' : '' }}
                    {{ $operationSnapshot['status'] === 'pending' ? 'bg-amber-500/10 text-amber-300 border-amber-500/20' : '' }}
                    {{ $operationSnapshot['status'] === 'failed' ? 'bg-rose-500/10 text-rose-300 border-rose-500/20' : '' }}">
                    {{ ['pending' => 'در صف', 'running' => 'در حال اجرا', 'completed' => 'پایان‌یافته', 'failed' => 'ناموفق'][$operationSnapshot['status']] ?? $operationSnapshot['status'] }}
                </span>
            </header>

            <div class="p-5 space-y-4">
                <div>
                    <div class="flex items-center justify-between text-[11px] text-zinc-400 mb-1.5">
                        <span>پیشرفت</span>
                        <span class="font-mono">{{ \App\Support\PersianNumber::format($operationSnapshot['processed']) }} / {{ \App\Support\PersianNumber::format($operationSnapshot['total']) }}</span>
                    </div>
                    <div class="h-2.5 rounded-full bg-zinc-800 overflow-hidden">
                        <div class="h-full transition-all duration-500 {{ $operationSnapshot['failed'] > 0 ? 'bg-amber-500' : 'bg-emerald-500' }}" style="width: {{ $operationSnapshot['percent'] }}%"></div>
                    </div>
                </div>

                <div class="grid grid-cols-4 gap-2 text-center">
                    <div class="rounded-xl bg-zinc-950 border border-zinc-800 p-2">
                        <p class="text-[9px] text-zinc-500">کل</p>
                        <p class="text-sm font-black text-zinc-200">{{ \App\Support\PersianNumber::format($operationSnapshot['total']) }}</p>
                    </div>
                    <div class="rounded-xl bg-zinc-950 border border-zinc-800 p-2">
                        <p class="text-[9px] text-zinc-500">موفق</p>
                        <p class="text-sm font-black text-emerald-400">{{ \App\Support\PersianNumber::format($operationSnapshot['succeeded']) }}</p>
                    </div>
                    <div class="rounded-xl bg-zinc-950 border border-zinc-800 p-2">
                        <p class="text-[9px] text-zinc-500">ناموفق</p>
                        <p class="text-sm font-black text-rose-400">{{ \App\Support\PersianNumber::format($operationSnapshot['failed']) }}</p>
                    </div>
                    <div class="rounded-xl bg-zinc-950 border border-zinc-800 p-2">
                        <p class="text-[9px] text-zinc-500">رد شده</p>
                        <p class="text-sm font-black text-amber-400">{{ \App\Support\PersianNumber::format($operationSnapshot['skipped']) }}</p>
                    </div>
                </div>

                @if(! $operationSnapshot['finished'])
                    <div class="rounded-xl border border-amber-500/25 bg-amber-500/5 p-3 space-y-2">
                        <p class="text-[10px] text-amber-300 font-bold">این عملیات هنوز در صف است و تا روشن‌بودن Queue Worker اجرا نمی‌شود.</p>
                        <p class="text-[9px] text-zinc-500 font-mono" dir="ltr">php artisan queue:work</p>
                        <button type="button" wire:click="runQueuedOperation" wire:loading.attr="disabled"
                                class="w-full px-3 py-2 rounded-xl bg-amber-500/15 border border-amber-500/30 text-amber-200 text-[11px] font-black hover:bg-amber-500/25 disabled:opacity-50">
                            <span wire:loading.remove wire:target="runQueuedOperation">اجرای فوری در همین درخواست</span>
                            <span wire:loading wire:target="runQueuedOperation">در حال اجرا…</span>
                        </button>
                    </div>
                @endif

                @if($operationSnapshot['error'])
                    <p class="text-[11px] text-rose-300 bg-rose-500/5 border border-rose-500/20 rounded-xl p-3">{{ $operationSnapshot['error'] }}</p>
                @endif

                @if($operationSnapshot['finished'] && $operationSnapshot['failed'] > 0)
                    <button type="button" wire:click="retryFailedItems" class="w-full px-4 py-2.5 rounded-xl border border-amber-500/30 bg-amber-500/5 text-amber-300 text-xs font-bold hover:bg-amber-500/10">
                        تلاش دوباره برای موارد ناموفق
                    </button>
                @endif
            </div>

            <footer class="px-4 pb-4 flex gap-2">
                <button type="button" wire:click="openOperation({{ $operationSnapshot['id'] }})" class="flex-1 px-4 py-2.5 rounded-xl border border-zinc-800 text-zinc-300 text-xs font-bold hover:bg-zinc-900">جزئیات</button>
                <button type="button" wire:click="closeProgress" class="flex-1 px-4 py-2.5 rounded-xl bg-zinc-800 hover:bg-zinc-700 text-white text-xs font-bold">بستن</button>
            </footer>
        </div>
    </div>
@endif
