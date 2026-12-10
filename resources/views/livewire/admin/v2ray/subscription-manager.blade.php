<div>
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 mb-8">
        <div>
            <h1 class="text-2xl font-black text-white tracking-wide">اشتراک‌های V2Ray</h1>
            <p class="text-xs text-zinc-500 mt-1">مدیریت لینک‌های اشتراک مشتریان؛ هر لینک با توکن تصادفی و قابل ابطال ساخته می‌شود.</p>
        </div>
        <div class="flex flex-wrap items-center gap-3">
            <input wire:model.live.debounce.400ms="search" type="text" placeholder="جستجوی نام کاربری یا توکن…" class="bg-zinc-900 border border-zinc-800 rounded-xl text-white text-sm p-3 min-w-[220px]">
            <select wire:model.live="status" class="bg-zinc-900 border border-zinc-800 rounded-xl text-white text-sm p-3">
                <option value="all">همه</option>
                <option value="active">فعال</option>
                <option value="revoked">باطل‌شده</option>
            </select>
        </div>
    </div>

    <div class="bg-zinc-950 border border-zinc-800/80 rounded-2xl overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-zinc-900/60 text-zinc-400 text-xs">
                    <tr>
                        <th class="text-right px-4 py-3 font-bold">اکانت</th>
                        <th class="text-right px-4 py-3 font-bold">لینک</th>
                        <th class="text-right px-4 py-3 font-bold">وضعیت</th>
                        <th class="text-right px-4 py-3 font-bold">دسترسی</th>
                        <th class="text-right px-4 py-3 font-bold">آخرین دریافت</th>
                        <th class="text-right px-4 py-3 font-bold">عملیات</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-zinc-800/60">
                    @forelse($subscriptions as $subscription)
                        <tr class="hover:bg-zinc-900/40 transition-colors">
                            <td class="px-4 py-4">
                                <div class="font-bold text-white">{{ $subscription->account?->username ?? '—' }}</div>
                                <div class="text-[11px] text-zinc-500 mt-0.5">
                                    @if($subscription->account?->expire_date)
                                        انقضا: {{ $subscription->account->expire_date->diffForHumans() }}
                                    @else
                                        بدون انقضا
                                    @endif
                                </div>
                            </td>
                            <td class="px-4 py-4">
                                <div class="text-[10px] text-zinc-400 font-mono max-w-[280px] truncate" dir="ltr">{{ $subscription->url() }}</div>
                            </td>
                            <td class="px-4 py-4">
                                @if($subscription->enabled && !$subscription->revoked_at)
                                    <span class="px-2.5 py-1 rounded-lg text-[11px] font-bold bg-emerald-500/10 text-emerald-400 border border-emerald-500/20">فعال</span>
                                @else
                                    <span class="px-2.5 py-1 rounded-lg text-[11px] font-bold bg-zinc-800 text-zinc-400 border border-zinc-700">باطل</span>
                                @endif
                            </td>
                            <td class="px-4 py-4 text-zinc-300 text-xs">{{ number_format((int) $subscription->access_count) }} بار</td>
                            <td class="px-4 py-4 text-zinc-400 text-xs">{{ $subscription->last_access_at?->diffForHumans() ?? '—' }}</td>
                            <td class="px-4 py-4">
                                <div class="flex flex-wrap gap-2">
                                    <a href="{{ route('admin.accounts.show', $subscription->account_id) }}" wire:navigate class="px-3 py-1.5 text-[11px] font-bold rounded-lg bg-zinc-800 text-zinc-300 border border-zinc-700 hover:bg-zinc-700 transition">اکانت</a>
                                    <a href="{{ $subscription->statusUrl() }}" target="_blank" rel="noopener" class="px-3 py-1.5 text-[11px] font-bold rounded-lg bg-zinc-800 text-zinc-300 border border-zinc-700 hover:bg-zinc-700 transition">وضعیت</a>
                                    <button wire:click="rotate({{ $subscription->id }})" wire:confirm="لینک جدید ساخته شود؟ لینک قبلی از کار می‌افتد." class="px-3 py-1.5 text-[11px] font-bold rounded-lg bg-brand-500/10 text-brand-400 border border-brand-500/30 hover:bg-brand-500/20 transition">چرخش توکن</button>
                                    @if($subscription->enabled)
                                        <button wire:click="revoke({{ $subscription->id }})" wire:confirm="این اشتراک باطل شود؟" class="px-3 py-1.5 text-[11px] font-bold rounded-lg bg-red-500/10 text-red-400 border border-red-500/30 hover:bg-red-500/20 transition">ابطال</button>
                                    @else
                                        <button wire:click="enable({{ $subscription->id }})" class="px-3 py-1.5 text-[11px] font-bold rounded-lg bg-emerald-500/10 text-emerald-400 border border-emerald-500/30 hover:bg-emerald-500/20 transition">فعال‌سازی</button>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="px-4 py-16 text-center text-zinc-500">اشتراکی ثبت نشده است.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="p-4 border-t border-zinc-800/60">{{ $subscriptions->links() }}</div>
    </div>
</div>
