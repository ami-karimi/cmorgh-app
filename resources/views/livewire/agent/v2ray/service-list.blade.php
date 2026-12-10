<div class="space-y-6">
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
            <h1 class="text-xl font-black text-white">سرویس‌های V2Ray</h1>
            <p class="text-xs text-zinc-500 mt-1">فقط سرویس‌های شبکه نمایندگی شما؛ لینک اشتراک و وضعیت هر مشتری.</p>
        </div>
        <a href="{{ route('reseller.accounts.create') }}" wire:navigate class="px-4 py-2.5 text-xs font-bold text-white bg-brand-600 hover:bg-brand-500 rounded-xl transition">فروش سرویس جدید</a>
    </div>

    <div class="bg-[#111c2e] border border-[#243247] rounded-xl overflow-hidden">
        <div class="p-4 border-b border-[#243247] flex flex-col sm:flex-row gap-3">
            <input wire:model.live.debounce.400ms="search" type="text" placeholder="جستجوی نام کاربری…" class="bg-[#080f1d] border border-[#243247] rounded-xl text-white text-sm p-2.5 flex-1">
            <select wire:model.live="status" class="bg-[#080f1d] border border-[#243247] rounded-xl text-white text-sm p-2.5">
                <option value="all">همه</option>
                <option value="active">فعال</option>
                <option value="expired">منقضی</option>
            </select>
            <span class="text-[11px] text-zinc-500 flex items-center">{{ number_format($accounts->total()) }} سرویس</span>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-[#0b1424] text-zinc-400 text-xs"><tr>
                    <th class="text-right px-4 py-3">کاربر</th>
                    <th class="text-right px-4 py-3">پلن</th>
                    <th class="text-right px-4 py-3">سرور</th>
                    <th class="text-right px-4 py-3">مصرف</th>
                    <th class="text-right px-4 py-3">انقضا</th>
                    <th class="text-right px-4 py-3">عملیات</th>
                </tr></thead>
                <tbody class="divide-y divide-[#1d2a3f]">
                    @forelse($accounts as $account)
                        @php $sub = $account->v2raySubscription; @endphp
                        <tr>
                            <td class="px-4 py-3 text-zinc-200 font-mono text-xs" dir="ltr">{{ $account->username }}</td>
                            <td class="px-4 py-3 text-zinc-400 text-xs">{{ $account->group?->name ?? '—' }}</td>
                            <td class="px-4 py-3 text-zinc-400 text-xs">{{ $account->v2rayClient?->server?->name ?? '—' }}</td>
                            <td class="px-4 py-3 text-zinc-400 text-xs" dir="ltr">{{ $account->used_formatted }} / {{ $account->max_formatted }}</td>
                            <td class="px-4 py-3 text-zinc-400 text-xs">{{ $account->expire_date ? \Morilog\Jalali\Jalalian::forge($account->expire_date)->format('Y/m/d') : 'بدون انقضا' }}</td>
                            <td class="px-4 py-3">
                                <div class="flex flex-wrap gap-1.5">
                                    <a href="{{ route('reseller.accounts.show', $account->id) }}" wire:navigate class="px-2.5 py-1.5 text-[10px] font-bold rounded-lg bg-[#17253a] text-zinc-300 border border-[#243247] hover:text-white transition">جزئیات</a>
                                    <a href="{{ route('reseller.accounts.renew', $account->id) }}" wire:navigate class="px-2.5 py-1.5 text-[10px] font-bold rounded-lg bg-brand-500/10 text-brand-400 border border-brand-500/30 transition">تمدید</a>
                                    @if($sub?->enabled)
                                        <button type="button" x-data="{ c: false }" @click="navigator.clipboard.writeText('{{ $sub->url() }}'); c = true; setTimeout(() => c = false, 1200)" class="px-2.5 py-1.5 text-[10px] font-bold rounded-lg bg-[#17253a] text-zinc-300 border border-[#243247] transition" x-text="c ? 'کپی شد' : 'لینک'">لینک</button>
                                        <div x-data="{ qr: false }">
                                            <button type="button" @click="qr = true" class="px-2.5 py-1.5 text-[10px] font-bold rounded-lg bg-[#17253a] text-zinc-300 border border-[#243247] transition">QR</button>
                                            <div x-show="qr" x-cloak @click.self="qr = false" class="fixed inset-0 z-[70] flex items-center justify-center p-4 bg-black/70">
                                                <div class="bg-zinc-950 border border-zinc-800 rounded-2xl p-5 text-center" dir="rtl">
                                                    <x-v2ray.qr :text="$sub->url()" :size="200" />
                                                    <button type="button" @click="qr = false" class="mt-4 w-full py-2 text-xs font-bold bg-zinc-800 text-zinc-300 rounded-xl">بستن</button>
                                                </div>
                                            </div>
                                        </div>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="px-4 py-14 text-center text-zinc-500">سرویس V2Ray‌ای ثبت نشده است.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="p-4">{{ $accounts->links() }}</div>
    </div>
</div>
