<div>
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 mb-8">
        <div>
            <h1 class="text-2xl font-black text-white tracking-wide">سرویس‌های V2Ray</h1>
            <p class="text-xs text-zinc-500 mt-1">مدیریت کلاینت‌های 3x-ui، وضعیت همگام‌سازی و مصرف.</p>
        </div>
        <div class="flex flex-wrap items-center gap-3">
            <a href="{{ route('admin.v2ray.bulk') }}" wire:navigate class="px-4 py-2.5 text-xs font-bold text-brand-300 bg-brand-500/10 border border-brand-500/30 rounded-xl hover:bg-brand-500/20 transition">عملیات گروهی</a>
            <a href="{{ route('admin.accounts.create') }}" wire:navigate class="px-4 py-2.5 text-xs font-bold text-white bg-brand-600 hover:bg-brand-500 rounded-xl transition">صدور اکانت</a>
        </div>
    </div>

    <div class="bg-zinc-950 border border-zinc-800/80 rounded-2xl overflow-hidden">
        <div class="p-4 border-b border-zinc-800/60 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3">
            <input wire:model.live.debounce.400ms="search" type="text" placeholder="جستجوی نام کاربری…" class="bg-zinc-900 border border-zinc-800 rounded-xl text-white text-sm p-2.5">
            <select wire:model.live="status" class="bg-zinc-900 border border-zinc-800 rounded-xl text-white text-sm p-2.5">
                <option value="all">همه وضعیت‌ها</option>
                <option value="active">فعال</option>
                <option value="expired">منقضی</option>
                <option value="disabled">غیرفعال</option>
            </select>
            <select wire:model.live="syncState" class="bg-zinc-900 border border-zinc-800 rounded-xl text-white text-sm p-2.5">
                <option value="all">همه همگام‌سازی‌ها</option>
                <option value="active">همگام</option>
                <option value="pending">در انتظار</option>
                <option value="error">خطا</option>
                <option value="deleted">حذف‌شده</option>
            </select>
            <select wire:model.live="serverId" class="bg-zinc-900 border border-zinc-800 rounded-xl text-white text-sm p-2.5">
                <option value="">همه سرورها</option>
                @foreach($servers as $server)
                    <option value="{{ $server->id }}">{{ $server->name }}</option>
                @endforeach
            </select>
            <div class="text-[11px] text-zinc-500 flex items-center">{{ number_format($accounts->total()) }} سرویس</div>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-zinc-900/60 text-zinc-400 text-xs">
                    <tr>
                        <th class="text-right px-4 py-3 font-bold">کاربر</th>
                        <th class="text-right px-4 py-3 font-bold">پلن</th>
                        <th class="text-right px-4 py-3 font-bold">سرور / پروتکل</th>
                        <th class="text-right px-4 py-3 font-bold">مصرف</th>
                        <th class="text-right px-4 py-3 font-bold">انقضا</th>
                        <th class="text-right px-4 py-3 font-bold">همگام‌سازی</th>
                        <th class="text-right px-4 py-3 font-bold">عملیات</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-zinc-800/60">
                    @forelse($accounts as $account)
                        @php $client = $account->v2rayClient; $sub = $account->v2raySubscription; @endphp
                        <tr class="hover:bg-zinc-900/40 transition-colors">
                            <td class="px-4 py-4">
                                <div class="font-bold text-white font-mono" dir="ltr">{{ $account->username }}</div>
                                <div class="text-[10px] text-zinc-500 mt-0.5">
                                    {{ $client?->email ?? 'بدون نگاشت' }}
                                    @if(!$account->is_enabled) • <span class="text-rose-400">غیرفعال</span> @endif
                                </div>
                            </td>
                            <td class="px-4 py-4 text-zinc-300 text-xs">{{ $account->group?->name ?? '—' }}</td>
                            <td class="px-4 py-4">
                                <div class="text-zinc-300 text-xs">{{ $client?->server?->name ?? '—' }}</div>
                                <div class="text-[10px] text-zinc-500" dir="ltr">{{ $client ? strtoupper($client->protocol) : '' }}</div>
                            </td>
                            <td class="px-4 py-4">
                                <div class="text-zinc-300 text-xs" dir="ltr">{{ $account->used_formatted }} / {{ $account->max_formatted }}</div>
                                <div class="w-24 h-1 bg-zinc-800 rounded-full mt-1.5 overflow-hidden">
                                    <div class="h-full bg-brand-500" style="width: {{ $account->usage_percentage }}%"></div>
                                </div>
                            </td>
                            <td class="px-4 py-4 text-zinc-300 text-xs">
                                {{ $account->expire_date ? \Morilog\Jalali\Jalalian::forge($account->expire_date)->format('Y/m/d') : 'بدون انقضا' }}
                            </td>
                            <td class="px-4 py-4">
                                @php $state = $client?->sync_state ?? 'missing'; @endphp
                                <span class="px-2.5 py-1 rounded-lg text-[10px] font-bold border
                                    {{ $state === 'active' ? 'bg-emerald-500/10 text-emerald-400 border-emerald-500/20' : '' }}
                                    {{ $state === 'pending' ? 'bg-amber-500/10 text-amber-400 border-amber-500/20' : '' }}
                                    {{ in_array($state, ['error','missing','deleted'], true) ? 'bg-rose-500/10 text-rose-400 border-rose-500/20' : '' }}">
                                    {{ $state }}
                                </span>
                                @if($client?->sync_error)
                                    <div class="text-[9px] text-rose-400 mt-1 max-w-[140px] truncate" title="{{ $client->sync_error }}">{{ $client->sync_error }}</div>
                                @endif
                            </td>
                            <td class="px-4 py-4">
                                <div class="flex flex-wrap gap-1.5">
                                    <a href="{{ route('admin.accounts.show', $account->id) }}" wire:navigate class="px-2.5 py-1.5 text-[10px] font-bold rounded-lg bg-zinc-800 text-zinc-300 border border-zinc-700 hover:bg-zinc-700 transition">جزئیات</a>
                                    <button wire:click="syncOne({{ $account->id }})" class="px-2.5 py-1.5 text-[10px] font-bold rounded-lg bg-brand-500/10 text-brand-400 border border-brand-500/30 hover:bg-brand-500/20 transition">همگام</button>
                                    <button wire:click="resetUsage({{ $account->id }})" wire:confirm="مصرف این سرویس صفر شود؟" class="px-2.5 py-1.5 text-[10px] font-bold rounded-lg bg-zinc-800 text-zinc-300 border border-zinc-700 hover:bg-zinc-700 transition">ریست</button>
                                    <button wire:click="toggle({{ $account->id }})" class="px-2.5 py-1.5 text-[10px] font-bold rounded-lg bg-zinc-800 text-zinc-300 border border-zinc-700 hover:bg-zinc-700 transition">{{ $account->is_enabled ? 'تعلیق' : 'فعال' }}</button>
                                    @if($sub?->enabled)
                                        <button type="button" x-data="{ c: false }" @click="navigator.clipboard.writeText('{{ $sub->url() }}'); c = true; setTimeout(() => c = false, 1200)" class="px-2.5 py-1.5 text-[10px] font-bold rounded-lg bg-zinc-800 text-zinc-300 border border-zinc-700 hover:bg-zinc-700 transition" x-text="c ? 'کپی شد' : 'لینک'">لینک</button>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="px-4 py-16 text-center text-zinc-500">سرویس V2Ray‌ای یافت نشد.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="p-4 border-t border-zinc-800/60">{{ $accounts->links() }}</div>
    </div>
</div>
