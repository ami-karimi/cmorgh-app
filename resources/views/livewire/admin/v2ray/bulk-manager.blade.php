<div class="space-y-6">
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
            <h1 class="text-2xl font-black text-white tracking-wide">عملیات گروهی V2Ray</h1>
            <p class="text-xs text-zinc-500 mt-1 leading-6">
                تغییر گروهی انقضا، حجم، مصرف و وضعیت سرویس‌های 3x-ui. هر عملیات ابتدا روی پنل اعمال و سپس در دیتابیس ثبت می‌شود؛
                بنابراین آیتم ناموفق، تغییری در آرتا ایجاد نکرده و قابل تلاش دوباره است.
            </p>
        </div>
        <div class="inline-flex items-center gap-2 px-4 py-2 rounded-xl bg-amber-500/10 border border-amber-500/20 text-amber-300 text-[11px] font-bold">
            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-width="2" d="M12 9v4m0 4h.01M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z"></path></svg>
            اجرای گروهی فقط با پیش‌نمایش و تأیید صریح
        </div>
    </div>

    <div class="grid grid-cols-1 xl:grid-cols-3 gap-6">
        <div class="xl:col-span-2 space-y-6">
            <form wire:submit.prevent="preview" class="bg-zinc-950 border border-zinc-800/80 rounded-2xl overflow-hidden">
                <div class="px-5 py-4 border-b border-zinc-800/80 bg-zinc-900/40">
                    <h2 class="text-sm font-bold text-white">۱) ساخت فیلتر و پیش‌نمایش</h2>
                    <p class="text-[11px] text-zinc-500 mt-1">فقط سرویس‌های گروه V2Ray که نگاشت فعال روی پنل دارند هدف قرار می‌گیرند.</p>
                </div>

                <div class="p-5 space-y-5">
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
                        <div>
                            <label class="block text-xs font-bold text-zinc-400 mb-2">نوع عملیات</label>
                            <select wire:model.live="type" class="w-full bg-zinc-900 border border-zinc-800 rounded-xl text-white p-3 text-sm focus:ring-1 focus:ring-brand-500">
                                @foreach($types as $value => $label)
                                    <option value="{{ $value }}">{{ $label }}</option>
                                @endforeach
                            </select>
                            @error('type') <span class="text-red-500 text-[10px] mt-1 block">{{ $message }}</span> @enderror
                        </div>

                        <div>
                            <label class="block text-xs font-bold text-zinc-400 mb-2">مقدار</label>
                            <input wire:model="amount" type="number" min="0" @disabled(! in_array($type, \App\Modules\V2ray\Models\XuiBulkOperation::AMOUNT_TYPES, true)) class="w-full bg-zinc-900 border border-zinc-800 rounded-xl text-white p-3 disabled:opacity-50 focus:ring-1 focus:ring-brand-500">
                            <p class="text-[10px] text-zinc-500 mt-1">
                                @if(in_array($type, [\App\Modules\V2ray\Models\XuiBulkOperation::TYPE_ADD_DAYS, \App\Modules\V2ray\Models\XuiBulkOperation::TYPE_SUB_DAYS, \App\Modules\V2ray\Models\XuiBulkOperation::TYPE_SET_EXPIRY], true))
                                    تعداد روز، بین ۱ تا ۳۶۵۰.
                                @elseif(in_array($type, [\App\Modules\V2ray\Models\XuiBulkOperation::TYPE_ADD_GB, \App\Modules\V2ray\Models\XuiBulkOperation::TYPE_SUB_GB], true))
                                    حجم به گیگابایت، بین ۱ تا ۱۰۲۴.
                                @else
                                    این نوع عملیات مقدار عددی ندارد.
                                @endif
                            </p>
                            @error('amount') <span class="text-red-500 text-[10px] mt-1 block">{{ $message }}</span> @enderror
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
                        <div>
                            <label class="block text-xs font-bold text-zinc-400 mb-2">وضعیت سرویس</label>
                            <select wire:model="statusFilter" class="w-full bg-zinc-900 border border-zinc-800 rounded-xl text-white p-3 text-sm">
                                <option value="all">همه</option>
                                <option value="active">فعال</option>
                                <option value="expired">منقضی</option>
                                <option value="suspended">غیرفعال / معلق</option>
                            </select>
                        </div>
                        <div>
                            <label class="block text-xs font-bold text-zinc-400 mb-2">سرور</label>
                            <select wire:model.live="server_id" class="w-full bg-zinc-900 border border-zinc-800 rounded-xl text-white p-3 text-sm">
                                <option value="">همه سرورها</option>
                                @foreach($servers as $server)
                                    <option value="{{ $server->id }}">{{ $server->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label class="block text-xs font-bold text-zinc-400 mb-2">Inbound</label>
                            <select wire:model="inbound_id" class="w-full bg-zinc-900 border border-zinc-800 rounded-xl text-white p-3 text-sm">
                                <option value="">همه Inboundها</option>
                                @foreach($inbounds as $inbound)
                                    <option value="{{ $inbound->id }}">{{ $inbound->remark ?: ('Inbound #' . $inbound->remote_id) }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label class="block text-xs font-bold text-zinc-400 mb-2">پلن</label>
                            <select wire:model="group_id" class="w-full bg-zinc-900 border border-zinc-800 rounded-xl text-white p-3 text-sm">
                                <option value="">همه پلن‌ها</option>
                                @foreach($groups as $group)
                                    <option value="{{ $group->id }}">{{ $group->name }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
                        <div>
                            <label class="block text-xs font-bold text-zinc-400 mb-2">ایجادکننده</label>
                            <select wire:model="creator_id" class="w-full bg-zinc-900 border border-zinc-800 rounded-xl text-white p-3 text-sm">
                                <option value="">همه</option>
                                @foreach($creators as $creator)
                                    <option value="{{ $creator->id }}">{{ $creator->name }} ({{ $creator->role }})</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label class="block text-xs font-bold text-zinc-400 mb-2">انقضا از تاریخ</label>
                            <input wire:model="expiry_from" type="date" dir="ltr" class="w-full bg-zinc-900 border border-zinc-800 rounded-xl text-white p-3 text-sm [color-scheme:dark]">
                            @error('expiry_from') <span class="text-red-500 text-[10px] mt-1 block">{{ $message }}</span> @enderror
                        </div>
                        <div>
                            <label class="block text-xs font-bold text-zinc-400 mb-2">انقضا تا تاریخ</label>
                            <input wire:model="expiry_to" type="date" dir="ltr" class="w-full bg-zinc-900 border border-zinc-800 rounded-xl text-white p-3 text-sm [color-scheme:dark]">
                            @error('expiry_to') <span class="text-red-500 text-[10px] mt-1 block">{{ $message }}</span> @enderror
                        </div>
                        <div class="grid grid-cols-2 gap-3">
                            <div>
                                <label class="block text-xs font-bold text-zinc-400 mb-2">مصرف از (GB)</label>
                                <input wire:model="usage_min" type="number" step="0.1" min="0" class="w-full bg-zinc-900 border border-zinc-800 rounded-xl text-white p-3 text-sm">
                            </div>
                            <div>
                                <label class="block text-xs font-bold text-zinc-400 mb-2">تا (GB)</label>
                                <input wire:model="usage_max" type="number" step="0.1" min="0" class="w-full bg-zinc-900 border border-zinc-800 rounded-xl text-white p-3 text-sm">
                            </div>
                        </div>
                    </div>

                    <div class="flex flex-wrap items-center justify-between gap-3 pt-2 border-t border-zinc-800/60">
                        <p class="text-[10px] text-zinc-500">تاریخ‌های فیلتر میلادی هستند؛ خروجی جدول به شمسی نمایش داده می‌شود.</p>
                        <button type="submit" wire:loading.attr="disabled" class="inline-flex items-center gap-2 px-5 py-2.5 text-sm font-bold text-white bg-brand-600 hover:bg-brand-500 rounded-xl transition disabled:opacity-60">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"></path><path stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"></path></svg>
                            <span wire:loading.remove wire:target="preview">پیش‌نمایش</span>
                            <span wire:loading wire:target="preview">در حال محاسبه…</span>
                        </button>
                    </div>
                </div>
            </form>

            @if($previewedAt)
                <div class="bg-zinc-950 border border-zinc-800/80 rounded-2xl overflow-hidden">
                    <div class="px-5 py-4 border-b border-zinc-800/80 bg-zinc-900/40 flex flex-wrap items-center justify-between gap-3">
                        <div>
                            <h2 class="text-sm font-bold text-white">۲) نتیجه پیش‌نمایش</h2>
                            <p class="text-[11px] text-zinc-500 mt-1">
                                {{ number_format($previewCount) }} سرویس هدف — نمایش {{ count($previewRows) }} ردیف اول
                                @if($previewErrorCount > 0)
                                    · <span class="text-amber-400">{{ number_format($previewErrorCount) }} ردیف قابل اجرا نیست</span>
                                @endif
                            </p>
                        </div>
                        <div class="flex items-center gap-2 text-[10px] text-zinc-500">
                            <span>محاسبه: {{ $previewedAt }}</span>
                            <span class="px-2 py-1 rounded-lg bg-zinc-900 border border-zinc-800 text-zinc-300">{{ $types[$type] ?? $type }}</span>
                        </div>
                    </div>

                    <div class="overflow-x-auto">
                        <table class="w-full text-sm">
                            <thead class="bg-zinc-900/60 text-zinc-400 text-xs">
                                <tr>
                                    <th class="text-right px-4 py-3 font-bold">سرویس</th>
                                    <th class="text-right px-4 py-3 font-bold">انقضا (قبل ← بعد)</th>
                                    <th class="text-right px-4 py-3 font-bold">حجم (قبل ← بعد)</th>
                                    <th class="text-right px-4 py-3 font-bold">مصرف</th>
                                    <th class="text-right px-4 py-3 font-bold">وضعیت</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-zinc-800/60">
                                @forelse($previewRows as $row)
                                    <tr class="hover:bg-zinc-900/40 transition-colors align-top">
                                        <td class="px-4 py-3">
                                            <div class="font-bold text-white text-xs">{{ $row['username'] }}</div>
                                            <div class="text-[10px] text-zinc-500 mt-0.5">{{ $row['server'] ?: 'بدون سرور' }} · #{{ $row['account_id'] }}</div>
                                        </td>
                                        <td class="px-4 py-3 text-[11px] text-zinc-300 leading-5">
                                            <div>{{ $this->formatDate($row['before']['expire_date'] ?? null) }}</div>
                                            <div class="text-brand-400">← {{ $this->formatDate($row['after']['expire_date'] ?? null) }}</div>
                                        </td>
                                        <td class="px-4 py-3 text-[11px] text-zinc-300 leading-5">
                                            <div>{{ (int) ($row['before']['max_usage'] ?? 0) > 0 ? $this->formatBytes((int) $row['before']['max_usage']) : 'نامحدود' }}</div>
                                            <div class="text-brand-400">← {{ (int) ($row['after']['max_usage'] ?? 0) > 0 ? $this->formatBytes((int) $row['after']['max_usage']) : 'نامحدود' }}</div>
                                        </td>
                                        <td class="px-4 py-3 text-[11px] text-zinc-300 leading-5">
                                            <div>{{ $this->formatBytes((int) ($row['before']['usage'] ?? 0)) }}</div>
                                            @if((int) ($row['after']['usage'] ?? 0) !== (int) ($row['before']['usage'] ?? 0))
                                                <div class="text-brand-400">← {{ $this->formatBytes((int) $row['after']['usage']) }}</div>
                                            @endif
                                        </td>
                                        <td class="px-4 py-3">
                                            @if($row['error'])
                                                <span class="inline-flex px-2 py-1 rounded-lg text-[10px] font-bold bg-red-500/10 text-red-400 border border-red-500/20" title="{{ $row['error'] }}">رد می‌شود</span>
                                                <div class="text-[10px] text-red-300/80 mt-1 max-w-[220px]">{{ $row['error'] }}</div>
                                            @else
                                                <span class="inline-flex px-2 py-1 rounded-lg text-[10px] font-bold bg-emerald-500/10 text-emerald-400 border border-emerald-500/20">آماده اجرا</span>
                                                @if(in_array($type, [\App\Modules\V2ray\Models\XuiBulkOperation::TYPE_ENABLE, \App\Modules\V2ray\Models\XuiBulkOperation::TYPE_DISABLE], true))
                                                    <div class="text-[10px] text-zinc-400 mt-1">{{ ! empty($row['before']['is_enabled']) ? 'فعال' : 'غیرفعال' }} ← {{ ! empty($row['after']['is_enabled']) ? 'فعال' : 'غیرفعال' }}</div>
                                                @endif
                                                @if(! empty($row['after']['clamped']))
                                                    <span class="inline-flex px-2 py-1 rounded-lg text-[10px] font-bold bg-amber-500/10 text-amber-300 border border-amber-500/20 mt-1">محدود به اکنون</span>
                                                @endif
                                            @endif
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="5" class="px-4 py-12 text-center text-zinc-500">سرویسی با این فیلترها پیدا نشد.</td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>

                    <div class="p-5 border-t border-zinc-800/80 bg-zinc-900/30 space-y-4">
                        <label class="flex items-start gap-3 cursor-pointer">
                            <input type="checkbox" wire:model.live="confirmed" class="mt-0.5 rounded border-zinc-700 bg-zinc-950 text-brand-500 focus:ring-brand-500 w-5 h-5">
                            <span class="text-xs text-zinc-300 leading-6">
                                تأیید می‌کنم این عملیات روی <b class="text-white">{{ number_format($previewCount) }}</b> سرویس اعمال شود.
                                تغییر روی پنل 3x-ui و دیتابیس آرتا غیرقابل بازگشت است.
                            </span>
                        </label>
                        @error('confirmed') <span class="text-red-500 text-[10px] block">{{ $message }}</span> @enderror

                        <div class="flex flex-wrap items-center justify-end gap-3">
                            <button type="button" wire:click="preview" class="px-4 py-2.5 text-sm font-bold text-zinc-400 hover:text-white bg-zinc-900 border border-zinc-800 rounded-xl transition">محاسبه دوباره</button>
                            <button type="button" wire:click="createAndRun" wire:loading.attr="disabled" @disabled($previewCount === 0 || ! $confirmed) class="inline-flex items-center gap-2 px-5 py-2.5 text-sm font-bold text-white bg-red-600 hover:bg-red-500 rounded-xl transition shadow-lg disabled:opacity-40 disabled:cursor-not-allowed">
                                <span wire:loading.remove wire:target="createAndRun">ثبت و اجرای گروهی</span>
                                <span wire:loading wire:target="createAndRun">در حال ثبت…</span>
                            </button>
                        </div>
                    </div>
                </div>
            @endif
        </div>

        <aside class="space-y-4">
            <div class="bg-zinc-950 border border-zinc-800/80 rounded-2xl p-5">
                <h3 class="text-sm font-bold text-white mb-3">قواعد اجرا</h3>
                <ul class="space-y-3 text-[11px] text-zinc-400 leading-6 list-disc pr-4">
                    <li>افزودن/کاهش روز: بین ۱ تا ۳۶۵۰ روز؛ کاهش هرگز انقضا را به قبل از اکنون نمی‌برد (به اکنون محدود می‌شود).</li>
                    <li>افزودن/کاهش حجم: بین ۱ تا ۱۰۲۴ گیگابایت؛ برای پلن نامحدود یا حجم کمتر از مصرف فعلی اجرا نمی‌شود.</li>
                    <li>تنظیم انقضا: تاریخ انقضا برابر «اکنون + تعداد روز» می‌شود.</li>
                    <li>ریست مصرف: مصرف پنل و شمارنده‌های آرتا صفر می‌شود.</li>
                    <li>فعال/غیرفعال: وضعیت کلاینت در پنل و اکانت در آرتا هم‌زمان تغییر می‌کند.</li>
                    <li>هر آیتم حداکثر ۵۰ رکورد در هر دسته پردازش و نتیجه‌اش جداگانه ثبت می‌شود.</li>
                </ul>
            </div>
            <div class="bg-zinc-950 border border-zinc-800/80 rounded-2xl p-5">
                <h3 class="text-sm font-bold text-white mb-2">ترتیب امنیتی</h3>
                <p class="text-[11px] text-zinc-400 leading-6">
                    ابتدا تغییر روی پنل 3x-ui اعمال می‌شود و تنها در صورت موفقیت، اکانت آرتا به‌روزرسانی می‌شود.
                    اگر پنل پاسخ خطا بدهد، آیتم «ناموفق» می‌ماند و دیتابیس دست‌نخورده می‌ماند؛ از دکمه «تلاش دوباره» استفاده کنید.
                </p>
            </div>
        </aside>
    </div>

    <div class="bg-zinc-950 border border-zinc-800/80 rounded-2xl overflow-hidden">
        <div class="px-5 py-4 border-b border-zinc-800/80 bg-zinc-900/40 flex flex-wrap items-center justify-between gap-2">
            <div>
                <h2 class="text-sm font-bold text-white">۳) تاریخچه عملیات</h2>
                <p class="text-[11px] text-zinc-500 mt-1">وضعیت، پیشرفت و آمار هر دسته؛ برای دیدن نتیجه هر رکورد روی «نتایج» بزنید.</p>
            </div>
            <span class="text-[10px] text-zinc-500">{{ number_format($operations->total()) }} عملیات</span>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-zinc-900/60 text-zinc-400 text-xs">
                    <tr>
                        <th class="text-right px-4 py-3 font-bold">#</th>
                        <th class="text-right px-4 py-3 font-bold">نوع / مقدار</th>
                        <th class="text-right px-4 py-3 font-bold">وضعیت</th>
                        <th class="text-right px-4 py-3 font-bold">پیشرفت</th>
                        <th class="text-right px-4 py-3 font-bold">آمار</th>
                        <th class="text-right px-4 py-3 font-bold">ایجادکننده</th>
                        <th class="text-right px-4 py-3 font-bold">زمان</th>
                        <th class="text-right px-4 py-3 font-bold">عملیات</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-zinc-800/60">
                    @forelse($operations as $operation)
                        <tr class="hover:bg-zinc-900/40 transition-colors align-top">
                            <td class="px-4 py-4 font-mono text-xs text-zinc-300">#{{ $operation->id }}</td>
                            <td class="px-4 py-4">
                                <div class="text-xs font-bold text-white">{{ $operation->typeLabel() }}</div>
                                <div class="text-[10px] text-zinc-500 mt-0.5">{{ $operation->amountLabel() }}</div>
                            </td>
                            <td class="px-4 py-4">
                                <span class="inline-flex px-2 py-1 rounded-lg text-[10px] font-bold border {{ $operation->statusClass() }}">{{ $operation->statusLabel() }}</span>
                            </td>
                            <td class="px-4 py-4 min-w-32">
                                <div class="h-1.5 rounded-full bg-zinc-800 overflow-hidden">
                                    <div class="h-full bg-brand-500 transition-all" style="width: {{ $operation->progressPercent() }}%"></div>
                                </div>
                                <div class="text-[10px] text-zinc-500 mt-1">{{ $operation->progressPercent() }}% — {{ number_format((int) $operation->processed) }} از {{ number_format((int) $operation->previewed_count) }}</div>
                            </td>
                            <td class="px-4 py-4 text-[10px] leading-5">
                                <div class="text-emerald-400">موفق: {{ number_format((int) $operation->succeeded) }}</div>
                                <div class="{{ (int) $operation->failed > 0 ? 'text-red-400' : 'text-zinc-500' }}">ناموفق: {{ number_format((int) $operation->failed) }}</div>
                            </td>
                            <td class="px-4 py-4 text-[11px] text-zinc-400">{{ $operation->creator?->name ?? 'سیستم' }}</td>
                            <td class="px-4 py-4 text-[10px] text-zinc-400 leading-5">
                                <div>شروع: {{ $this->formatDate($operation->started_at?->toIso8601String()) }}</div>
                                <div>پایان: {{ $this->formatDate($operation->finished_at?->toIso8601String()) }}</div>
                            </td>
                            <td class="px-4 py-4">
                                <div class="flex flex-wrap items-center gap-2">
                                    <button wire:click="viewResults({{ $operation->id }})" class="px-3 py-1.5 text-[10px] font-bold rounded-lg bg-zinc-800 text-zinc-300 border border-zinc-700 hover:bg-zinc-700 transition">نتایج</button>
                                    @if((int) $operation->failed > 0)
                                        <button wire:click="retryFailed({{ $operation->id }})" wire:confirm="تلاش دوباره برای {{ number_format((int) $operation->failed) }} آیتم ناموفق انجام شود؟" wire:loading.attr="disabled" class="px-3 py-1.5 text-[10px] font-bold rounded-lg bg-amber-500/10 text-amber-300 border border-amber-500/30 hover:bg-amber-500/20 transition disabled:opacity-50">تلاش دوباره</button>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="px-4 py-16 text-center text-zinc-500">هنوز عملیات گروهی ثبت نشده است.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($operations->hasPages())
            <div class="p-4 border-t border-zinc-800/80 bg-zinc-900/20">{{ $operations->links() }}</div>
        @endif
    </div>

    @if($selectedOperation && $items)
        <div class="bg-zinc-950 border border-zinc-800/80 rounded-2xl overflow-hidden">
            <div class="px-5 py-4 border-b border-zinc-800/80 bg-zinc-900/40 flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h2 class="text-sm font-bold text-white">نتایج عملیات #{{ $selectedOperation->id }}</h2>
                    <p class="text-[11px] text-zinc-500 mt-1">
                        {{ $selectedOperation->typeLabel() }} — {{ $selectedOperation->amountLabel() }} ·
                        {{ number_format((int) $selectedOperation->succeeded) }} موفق /
                        {{ number_format((int) $selectedOperation->failed) }} ناموفق /
                        {{ number_format((int) $selectedOperation->previewed_count) }} هدف
                    </p>
                </div>
                <button wire:click="closeResults" class="px-3 py-1.5 text-[11px] font-bold rounded-lg bg-zinc-900 text-zinc-400 border border-zinc-800 hover:text-white transition">بستن</button>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead class="bg-zinc-900/60 text-zinc-400 text-xs">
                        <tr>
                            <th class="text-right px-4 py-3 font-bold">سرویس</th>
                            <th class="text-right px-4 py-3 font-bold">وضعیت</th>
                            <th class="text-right px-4 py-3 font-bold">انقضا (قبل ← بعد)</th>
                            <th class="text-right px-4 py-3 font-bold">حجم (قبل ← بعد)</th>
                            <th class="text-right px-4 py-3 font-bold">مصرف (قبل ← بعد)</th>
                            <th class="text-right px-4 py-3 font-bold">خطا / تلاش</th>
                            <th class="text-right px-4 py-3 font-bold">زمان</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-zinc-800/60">
                        @forelse($items as $item)
                            <tr class="hover:bg-zinc-900/40 transition-colors align-top">
                                <td class="px-4 py-3">
                                    <div class="text-xs font-bold text-white">{{ $item->account?->username ?? ('#' . $item->account_id) }}</div>
                                    <div class="text-[10px] text-zinc-500 mt-0.5">#{{ $item->account_id }}</div>
                                </td>
                                <td class="px-4 py-3">
                                    <span class="inline-flex px-2 py-1 rounded-lg text-[10px] font-bold border {{ $item->statusClass() }}">{{ $item->statusLabel() }}</span>
                                    @if(in_array($selectedOperation->type, [\App\Modules\V2ray\Models\XuiBulkOperation::TYPE_ENABLE, \App\Modules\V2ray\Models\XuiBulkOperation::TYPE_DISABLE], true))
                                        <div class="text-[10px] text-zinc-400 mt-1">{{ ! empty($item->before['is_enabled']) ? 'فعال' : 'غیرفعال' }} ← {{ ! empty($item->after['is_enabled']) ? 'فعال' : 'غیرفعال' }}</div>
                                    @endif
                                    @if($item->wasClamped())
                                        <div class="text-[10px] text-amber-400 mt-1">محدود به اکنون</div>
                                    @endif
                                </td>
                                <td class="px-4 py-3 text-[10px] text-zinc-400 leading-5">
                                    <div>{{ $this->formatDate($item->before['expire_date'] ?? null) }}</div>
                                    @if(($item->after['expire_date'] ?? null) !== ($item->before['expire_date'] ?? null) && $item->after)
                                        <div class="text-brand-400">← {{ $this->formatDate($item->after['expire_date'] ?? null) }}</div>
                                    @endif
                                </td>
                                <td class="px-4 py-3 text-[10px] text-zinc-400 leading-5">
                                    <div>{{ (int) ($item->before['max_usage'] ?? 0) > 0 ? $this->formatBytes((int) $item->before['max_usage']) : 'نامحدود' }}</div>
                                    @if($item->after && (int) ($item->after['max_usage'] ?? 0) !== (int) ($item->before['max_usage'] ?? 0))
                                        <div class="text-brand-400">← {{ (int) $item->after['max_usage'] > 0 ? $this->formatBytes((int) $item->after['max_usage']) : 'نامحدود' }}</div>
                                    @endif
                                </td>
                                <td class="px-4 py-3 text-[10px] text-zinc-400 leading-5">
                                    <div>{{ $this->formatBytes((int) ($item->before['usage'] ?? 0)) }}</div>
                                    @if($item->after && (int) ($item->after['usage'] ?? 0) !== (int) ($item->before['usage'] ?? 0))
                                        <div class="text-brand-400">← {{ $this->formatBytes((int) $item->after['usage']) }}</div>
                                    @endif
                                </td>
                                <td class="px-4 py-3 text-[10px] leading-5">
                                    @if($item->error)
                                        <div class="text-red-400 max-w-[260px]">{{ $item->error }}</div>
                                    @else
                                        <div class="text-zinc-500">—</div>
                                    @endif
                                    <div class="text-zinc-500 mt-1">تلاش: {{ number_format((int) $item->attempts) }}</div>
                                </td>
                                <td class="px-4 py-3 text-[10px] text-zinc-400">{{ $this->formatDate($item->processed_at?->toIso8601String()) }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="px-4 py-12 text-center text-zinc-500">آیتمی برای این عملیات ثبت نشده است.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @if($items->hasPages())
                <div class="p-4 border-t border-zinc-800/80 bg-zinc-900/20">{{ $items->links() }}</div>
            @endif
        </div>
    @endif
</div>
