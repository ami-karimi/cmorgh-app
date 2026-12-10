<div>
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 mb-8">
        <div>
            <h1 class="text-2xl font-black text-white tracking-wide">گزارش‌های V2Ray</h1>
            <p class="text-xs text-zinc-500 mt-1">فروش، مصرف، خطاها و وضعیت همگام‌سازی — همه از داده واقعی سیستم.</p>
        </div>
        <div class="flex flex-wrap gap-2">
            @foreach(['sales' => 'فروش', 'usage' => 'مصرف', 'errors' => 'خطاها', 'sync' => 'همگام‌سازی'] as $key => $label)
                <button wire:click="setTab('{{ $key }}')" class="px-4 py-2.5 text-xs font-bold rounded-xl border transition {{ $tab === $key ? 'bg-brand-500/15 text-brand-300 border-brand-500/40' : 'bg-zinc-900 text-zinc-400 border-zinc-800 hover:text-white' }}">{{ $label }}</button>
            @endforeach
        </div>
    </div>

    @if($tab === 'sales')
        <div class="grid grid-cols-1 sm:grid-cols-3 gap-4 mb-6">
            <div class="bg-zinc-950 border border-zinc-800/80 rounded-2xl p-5">
                <p class="text-[11px] text-zinc-500 mb-1">فروش امروز</p>
                <p class="text-2xl font-black text-white">{{ number_format($todaySales) }} <span class="text-xs text-zinc-500">تومان</span></p>
            </div>
            <div class="bg-zinc-950 border border-zinc-800/80 rounded-2xl p-5">
                <p class="text-[11px] text-zinc-500 mb-1">فروش ماه جاری</p>
                <p class="text-2xl font-black text-white">{{ number_format($monthSales) }} <span class="text-xs text-zinc-500">تومان</span></p>
            </div>
            <div class="bg-zinc-950 border border-zinc-800/80 rounded-2xl p-5">
                <p class="text-[11px] text-zinc-500 mb-1">سرویس جدید (۳۰ روز)</p>
                <p class="text-2xl font-black text-white">{{ number_format($newServices) }}</p>
            </div>
        </div>

        <div class="bg-zinc-950 border border-zinc-800/80 rounded-2xl overflow-hidden">
            <table class="w-full text-sm">
                <thead class="bg-zinc-900/60 text-zinc-400 text-xs"><tr>
                    <th class="text-right px-4 py-3">سفارش</th><th class="text-right px-4 py-3">پلن</th><th class="text-right px-4 py-3">مبلغ</th><th class="text-right px-4 py-3">وضعیت</th><th class="text-right px-4 py-3">پرداخت</th>
                </tr></thead>
                <tbody class="divide-y divide-zinc-800/60">
                    @forelse($orders as $order)
                        <tr>
                            <td class="px-4 py-3 text-zinc-300 font-mono text-xs" dir="ltr">#{{ $order->id }}</td>
                            <td class="px-4 py-3 text-zinc-300 text-xs">{{ $order->group_name }}</td>
                            <td class="px-4 py-3 text-zinc-300 text-xs">{{ number_format((int) $order->price) }}</td>
                            <td class="px-4 py-3 text-zinc-400 text-xs">{{ $order->status }}</td>
                            <td class="px-4 py-3 text-zinc-500 text-xs">{{ $order->paid_at ? 'پرداخت‌شده' : '—' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="px-4 py-12 text-center text-zinc-500">سفارش V2Ray ثبت نشده است.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    @endif

    @if($tab === 'usage')
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
            <div class="bg-zinc-950 border border-zinc-800/80 rounded-2xl p-5">
                <p class="text-[11px] text-zinc-500 mb-1">مجموع مصرف همه سرویس‌ها</p>
                <p class="text-2xl font-black text-white mb-4">{{ \App\Modules\V2ray\Support\Units::formatBytes($totalUsage) }}</p>
                <p class="text-[11px] text-zinc-500 mb-2">مصرف روزانه (۳۰ روز اخیر)</p>
                <div class="flex items-end gap-1 h-28">
                    @forelse($series as $date => $bytes)
                        <div class="flex-1 bg-brand-500/60 hover:bg-brand-400 rounded-t transition" style="height: {{ max(3, round(($bytes / $seriesMax) * 100)) }}%" title="{{ $date }}: {{ \App\Modules\V2ray\Support\Units::formatBytes($bytes) }}"></div>
                    @empty
                        <p class="text-xs text-zinc-500">داده‌ای ثبت نشده است.</p>
                    @endforelse
                </div>
            </div>
            <div class="bg-zinc-950 border border-zinc-800/80 rounded-2xl p-5">
                <p class="text-[11px] text-zinc-500 mb-3">پرمصرف‌ترین سرویس‌ها</p>
                <div class="space-y-3">
                    @foreach($topAccounts as $row)
                        <div>
                            <div class="flex justify-between text-[11px] mb-1">
                                <span class="text-zinc-300 font-mono" dir="ltr">{{ $row['username'] }}</span>
                                <span class="text-zinc-500" dir="ltr">{{ $row['usage_label'] }} / {{ $row['max_label'] }}</span>
                            </div>
                            <div class="h-1.5 bg-zinc-800 rounded-full overflow-hidden"><div class="h-full bg-brand-500" style="width: {{ $row['percent'] }}%"></div></div>
                        </div>
                    @endforeach
                </div>
            </div>
        </div>
    @endif

    @if($tab === 'errors')
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
            <div class="bg-zinc-950 border border-zinc-800/80 rounded-2xl p-5">
                <p class="text-sm font-bold text-white mb-3">خطاهای اخیر پنل</p>
                <div class="space-y-2 max-h-[420px] overflow-y-auto">
                    @forelse($operations as $op)
                        <div class="p-3 rounded-xl bg-zinc-900/60 border border-zinc-800">
                            <div class="flex justify-between text-[11px] mb-1"><span class="text-zinc-300" dir="ltr">{{ $op->type }}</span><span class="text-zinc-500">{{ $op->created_at?->diffForHumans() }}</span></div>
                            <p class="text-[10px] text-rose-400">{{ $op->error }}</p>
                        </div>
                    @empty
                        <p class="text-xs text-zinc-500">خطایی ثبت نشده است.</p>
                    @endforelse
                </div>
            </div>
            <div class="bg-zinc-950 border border-zinc-800/80 rounded-2xl p-5">
                <p class="text-sm font-bold text-white mb-3">سرویس‌های دارای اختلاف همگام‌سازی</p>
                <div class="space-y-2 max-h-[420px] overflow-y-auto">
                    @forelse($brokenClients as $client)
                        <div class="p-3 rounded-xl bg-zinc-900/60 border border-zinc-800 flex justify-between gap-3">
                            <div>
                                <p class="text-[11px] text-zinc-300 font-mono" dir="ltr">{{ $client->account?->username ?? $client->email }}</p>
                                <p class="text-[10px] text-zinc-500">{{ $client->server?->name }} • {{ $client->sync_state }}</p>
                            </div>
                            <a href="{{ route('admin.accounts.show', $client->account_id) }}" wire:navigate class="text-[10px] text-brand-400 font-bold">بررسی</a>
                        </div>
                    @empty
                        <p class="text-xs text-zinc-500">همه سرویس‌ها همگام هستند.</p>
                    @endforelse
                </div>
            </div>
        </div>
    @endif

    @if($tab === 'sync')
        <div class="bg-zinc-950 border border-zinc-800/80 rounded-2xl overflow-hidden">
            <table class="w-full text-sm">
                <thead class="bg-zinc-900/60 text-zinc-400 text-xs"><tr>
                    <th class="text-right px-4 py-3">سرور</th><th class="text-right px-4 py-3">Inbound</th><th class="text-right px-4 py-3">کلاینت</th><th class="text-right px-4 py-3">همگام</th><th class="text-right px-4 py-3">خطا</th><th class="text-right px-4 py-3">آخرین همگام‌سازی</th><th class="text-right px-4 py-3">آخرین خطا</th>
                </tr></thead>
                <tbody class="divide-y divide-zinc-800/60">
                    @foreach($servers as $server)
                        <tr>
                            <td class="px-4 py-3 text-zinc-200 text-xs font-bold">{{ $server->name }}</td>
                            <td class="px-4 py-3 text-zinc-300 text-xs">{{ $server->inbounds_count }}</td>
                            <td class="px-4 py-3 text-zinc-300 text-xs">{{ $server->clients_count }}</td>
                            <td class="px-4 py-3 text-emerald-400 text-xs">{{ $server->active_clients }}</td>
                            <td class="px-4 py-3 text-rose-400 text-xs">{{ $server->error_clients }}</td>
                            <td class="px-4 py-3 text-zinc-400 text-xs">{{ $server->last_synced_at?->diffForHumans() ?? '—' }}</td>
                            <td class="px-4 py-3 text-[10px] text-rose-400 max-w-[220px] truncate" title="{{ $server->last_error }}">{{ $server->last_error ?? '—' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</div>
