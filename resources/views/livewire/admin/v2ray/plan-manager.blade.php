<div>
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 mb-8">
        <div>
            <h1 class="text-2xl font-black text-white tracking-wide">پلن‌های V2Ray</h1>
            <p class="text-xs text-zinc-500 mt-1">همان پلن‌های موجود سیستم؛ اینجا فقط ویژگی‌های فنی و Inboundهای مجاز هر پلن تعیین می‌شود.</p>
        </div>
        <a href="{{ route('admin.groups.list') }}" wire:navigate class="px-4 py-2.5 text-xs font-bold text-zinc-300 bg-zinc-900 border border-zinc-800 rounded-xl hover:bg-zinc-800 transition">مدیریت قیمت و حجم پلن‌ها</a>
    </div>

    <div class="bg-zinc-950 border border-zinc-800/80 rounded-2xl overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-zinc-900/60 text-zinc-400 text-xs">
                    <tr>
                        <th class="text-right px-4 py-3 font-bold">پلن</th>
                        <th class="text-right px-4 py-3 font-bold">حجم</th>
                        <th class="text-right px-4 py-3 font-bold">مدت</th>
                        <th class="text-right px-4 py-3 font-bold">قیمت</th>
                        <th class="text-right px-4 py-3 font-bold">پروتکل</th>
                        <th class="text-right px-4 py-3 font-bold">Inbound مجاز</th>
                        <th class="text-right px-4 py-3 font-bold">وضعیت فروش</th>
                        <th class="text-right px-4 py-3 font-bold">عملیات</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-zinc-800/60">
                    @forelse($plans as $plan)
                        @php
                            $setting = $settings->get($plan->id);
                            $mapped = $mappings->get($plan->id, collect());
                        @endphp
                        <tr class="hover:bg-zinc-900/40 transition-colors">
                            <td class="px-4 py-4">
                                <div class="font-bold text-white">{{ $plan->name }}</div>
                                @if(!$plan->is_enabled)<div class="text-[11px] text-red-400 mt-0.5">غیرفعال</div>@endif
                            </td>
                            <td class="px-4 py-4 text-zinc-300">{{ $plan->volumeLabel() }}</td>
                            <td class="px-4 py-4 text-zinc-300">{{ $plan->durationLabel() }}</td>
                            <td class="px-4 py-4 text-zinc-300">{{ number_format((int) $plan->price) }} <span class="text-[10px] text-zinc-500">تومان</span></td>
                            <td class="px-4 py-4">
                                <span class="inline-flex px-2.5 py-1 rounded-lg text-[11px] font-bold bg-zinc-800 text-zinc-200 border border-zinc-700" dir="ltr">{{ strtoupper($setting->protocol ?? 'vless') }}</span>
                            </td>
                            <td class="px-4 py-4">
                                @if($mapped->count() > 0)
                                    <span class="text-emerald-400 text-xs font-bold">{{ $mapped->count() }} Inbound</span>
                                @else
                                    <span class="text-amber-400 text-xs font-bold">تنظیم نشده</span>
                                @endif
                            </td>
                            @php $ready = $readiness[$plan->id] ?? ['mapped' => 0, 'valid' => 0, 'ready' => false, 'disabled' => false]; @endphp
                            <td class="px-4 py-4">
                                @if($ready['ready'])
                                    <span class="px-2.5 py-1 rounded-lg text-[11px] font-bold bg-emerald-500/10 text-emerald-400 border border-emerald-500/20">آماده فروش</span>
                                @elseif($ready['disabled'])
                                    <span class="px-2.5 py-1 rounded-lg text-[11px] font-bold bg-zinc-800 text-zinc-400 border border-zinc-700">پلن غیرفعال</span>
                                @elseif($ready['mapped'] === 0)
                                    <span class="px-2.5 py-1 rounded-lg text-[11px] font-bold bg-amber-500/10 text-amber-400 border border-amber-500/20">Inbound متصل نشده</span>
                                @else
                                    <span class="px-2.5 py-1 rounded-lg text-[11px] font-bold bg-rose-500/10 text-rose-400 border border-rose-500/20">Inbound غیرقابل استفاده</span>
                                @endif
                            </td>
                            <td class="px-4 py-4">
                                <button wire:click="edit({{ $plan->id }})" class="px-3 py-1.5 text-[11px] font-bold rounded-lg bg-zinc-800 text-zinc-300 border border-zinc-700 hover:bg-zinc-700 transition">تنظیمات فنی</button>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="px-4 py-16 text-center text-zinc-500">هیچ پلنی با نوع سرویس V2Ray ثبت نشده است.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    @if($isFormOpen && $editingGroup)
        <div class="fixed inset-0 z-50 flex items-center justify-center p-4 sm:p-6 bg-black/70 backdrop-blur-sm">
            <div class="relative w-full max-w-3xl bg-zinc-950 border border-zinc-800/80 rounded-2xl shadow-2xl flex flex-col max-h-[95vh] overflow-hidden">
                <div class="flex items-center justify-between px-6 py-4 border-b border-zinc-800/80 bg-zinc-900/50">
                    <div>
                        <h2 class="text-lg font-bold text-white">تنظیمات فنی «{{ $editingGroup->name }}»</h2>
                        <p class="text-[11px] text-zinc-500 mt-0.5">حجم، مدت و قیمت از همان پلن تجاری خوانده می‌شود.</p>
                    </div>
                    <button wire:click="$set('isFormOpen', false)" class="p-2 text-zinc-500 hover:text-red-500 hover:bg-red-500/10 rounded-xl transition-colors" aria-label="بستن">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-width="2" d="M6 18L18 6M6 6l12 12"></path></svg>
                    </button>
                </div>

                <div class="p-6 overflow-y-auto">
                    <div class="mb-5 p-3 rounded-xl bg-zinc-900/60 border border-zinc-800 text-[11px] leading-6 text-zinc-400">
                        سیاست شروع اعتبار این پلن:
                        <b class="text-zinc-200">{{ $editingGroup->first_login ? 'از اولین اتصال کاربر' : 'از زمان خرید' }}</b>
                        — این مقدار از صفحه «گروه‌های سرویس» قابل تغییر است.
                        @if($editingGroup->first_login)
                            <span class="text-amber-400">تا اولین اتصال، سرویس بدون تاریخ انقضا نمایش داده می‌شود.</span>
                        @endif
                    </div>
                    <form wire:submit.prevent="save" class="space-y-6">
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-5">
                            <div>
                                <label class="block text-xs font-bold text-zinc-400 mb-2">پروتکل کلاینت</label>
                                <select wire:model="protocol" class="w-full bg-zinc-900 border border-zinc-800 rounded-xl text-white p-3" dir="ltr">
                                    <option value="vless">VLESS</option>
                                    <option value="vmess">VMess</option>
                                    <option value="trojan">Trojan</option>
                                    <option value="ss">Shadowsocks</option>
                                </select>
                                @error('protocol') <span class="text-red-500 text-[10px] mt-1 block">{{ $message }}</span> @enderror
                            </div>
                            <div>
                                <label class="block text-xs font-bold text-zinc-400 mb-2">Flow (اختیاری)</label>
                                <select wire:model="flow" class="w-full bg-zinc-900 border border-zinc-800 rounded-xl text-white p-3" dir="ltr">
                                    <option value="">بدون Flow</option>
                                    <option value="xtls-rprx-vision">xtls-rprx-vision</option>
                                </select>
                                <p class="text-[10px] text-zinc-500 mt-1">فقط برای VLESS روی TCP + TLS/REALITY.</p>
                            </div>
                            <div>
                                <label class="block text-xs font-bold text-zinc-400 mb-2">محدودیت IP هم‌زمان</label>
                                <input wire:model="limit_ip" type="number" min="0" max="100" class="w-full bg-zinc-900 border border-zinc-800 rounded-xl text-white p-3">
                                <p class="text-[10px] text-zinc-500 mt-1">۰ = نامحدود (اعمال توسط 3x-ui).</p>
                            </div>
                            <div>
                                <label class="block text-xs font-bold text-zinc-400 mb-2">روش انتخاب سرور</label>
                                <select wire:model="strategy" class="w-full bg-zinc-900 border border-zinc-800 rounded-xl text-white p-3">
                                    <option value="priority">اولویت تعریف‌شده</option>
                                    <option value="least_loaded">کم‌مصرف‌ترین</option>
                                    <option value="random">تصادفی</option>
                                </select>
                            </div>
                        </div>

                        <div class="flex flex-wrap items-center gap-5">
                            <label class="flex items-center gap-2 text-sm font-bold text-zinc-300 cursor-pointer">
                                <input type="checkbox" wire:model="allow_renew" class="rounded border-zinc-700 bg-zinc-950 text-brand-500 focus:ring-brand-500 w-5 h-5">
                                امکان تمدید
                            </label>
                            <label class="flex items-center gap-2 text-sm font-bold text-zinc-300 cursor-pointer">
                                <input type="checkbox" wire:model="allow_user_server_choice" class="rounded border-zinc-700 bg-zinc-950 text-brand-500 focus:ring-brand-500 w-5 h-5">
                                کاربر می‌تواند سرور را انتخاب کند
                            </label>
                        </div>

                        <div>
                            <label class="block text-xs font-bold text-zinc-400 mb-3">Inboundهای مجاز این پلن</label>
                            <div class="space-y-4 max-h-72 overflow-y-auto bg-zinc-900/40 border border-zinc-800/60 rounded-2xl p-4">
                                @forelse($inboundGroups as $serverName => $group)
                                    <div>
                                        <div class="text-[11px] font-black text-brand-400 mb-2">{{ $serverName }}</div>
                                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                                            @foreach($group as $inbound)
                                                <label class="flex items-center gap-2 text-xs text-zinc-300 bg-zinc-950 border border-zinc-800 rounded-xl px-3 py-2 cursor-pointer hover:border-zinc-700">
                                                    <input type="checkbox" wire:model="selectedInbounds" value="{{ $inbound->id }}" class="rounded border-zinc-700 bg-zinc-900 text-brand-500 focus:ring-brand-500">
                                                    <span class="font-bold">{{ $inbound->remark ?: ('#' . $inbound->remote_id) }}</span>
                                                    <span class="text-zinc-500" dir="ltr">{{ strtoupper($inbound->protocol) }}:{{ $inbound->port }}</span>
                                                    @if(!$inbound->is_saleable)<span class="text-[10px] text-amber-500">(خارج از فروش)</span>@endif
                                                </label>
                                            @endforeach
                                        </div>
                                    </div>
                                @empty
                                    <p class="text-xs text-zinc-500">هیچ Inbound فعالی وجود ندارد. ابتدا سرور را اضافه و Inboundها را دریافت کنید.</p>
                                @endforelse
                            </div>
                            @error('selectedInbounds.*') <span class="text-red-500 text-[10px] mt-1 block">{{ $message }}</span> @enderror
                        </div>

                        <div>
                            <label class="block text-xs font-bold text-zinc-400 mb-2">یادداشت داخلی</label>
                            <textarea wire:model="note" rows="2" class="w-full bg-zinc-900 border border-zinc-800 rounded-xl text-white p-3"></textarea>
                        </div>

                        <div class="flex items-center justify-end gap-3 pt-2 border-t border-zinc-800/60">
                            <button type="button" wire:click="$set('isFormOpen', false)" class="px-5 py-2.5 text-sm font-bold text-zinc-400 hover:text-white bg-zinc-900 border border-zinc-800 rounded-xl transition">انصراف</button>
                            <button type="submit" wire:loading.attr="disabled" class="px-6 py-2.5 text-sm font-bold text-white bg-brand-600 hover:bg-brand-500 rounded-xl transition shadow-lg disabled:opacity-60">
                                <span wire:loading.remove wire:target="save">ذخیره تنظیمات</span>
                                <span wire:loading wire:target="save">در حال ذخیره…</span>
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    @endif
</div>
