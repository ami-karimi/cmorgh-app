<div>
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 mb-8">
        <div>
            <div class="flex items-center gap-2 text-xs text-zinc-500 mb-2">
                <a href="{{ route('admin.v2ray.servers') }}" wire:navigate class="hover:text-brand-400 transition">سرورهای V2Ray</a>
                <span>/</span>
                <span class="text-zinc-300">{{ $server->name }}</span>
            </div>
            <h1 class="text-2xl font-black text-white tracking-wide">Inboundهای {{ $server->name }}</h1>
            <p class="text-xs text-zinc-500 mt-1" dir="ltr">{{ $server->apiBaseUrl() }} — {{ $server->version ?: 'نسخه نامشخص' }}</p>
        </div>
        <div class="flex items-center gap-3">
            <button wire:click="sync" wire:loading.attr="disabled" class="inline-flex items-center gap-2 px-5 py-3 bg-brand-600 hover:bg-brand-500 text-white font-bold text-sm rounded-xl shadow-lg transition disabled:opacity-60">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"></path></svg>
                <span wire:loading.remove wire:target="sync">دریافت Inboundها</span>
                <span wire:loading wire:target="sync">در حال دریافت…</span>
            </button>
        </div>
    </div>

    @if($flash)
        <div class="p-4 mb-6 text-sm text-zinc-200 bg-zinc-900 border border-zinc-800 rounded-xl">{{ $flash }}</div>
    @endif

    @if($server->last_error)
        <div class="p-4 mb-6 text-sm text-red-400 bg-red-500/10 border border-red-500/20 rounded-xl">
            آخرین خطا: {{ $server->last_error }}
        </div>
    @endif

    <div class="bg-zinc-950 border border-zinc-800/80 rounded-2xl overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-zinc-900/60 text-zinc-400 text-xs">
                    <tr>
                        <th class="text-right px-4 py-3 font-bold">Inbound</th>
                        <th class="text-right px-4 py-3 font-bold">پروتکل</th>
                        <th class="text-right px-4 py-3 font-bold">شبکه / امنیت</th>
                        <th class="text-right px-4 py-3 font-bold">پورت</th>
                        <th class="text-right px-4 py-3 font-bold">کلاینت</th>
                        <th class="text-right px-4 py-3 font-bold">مصرف</th>
                        <th class="text-right px-4 py-3 font-bold">وضعیت پنل</th>
                        <th class="text-right px-4 py-3 font-bold">قابل فروش</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-zinc-800/60">
                    @forelse($inbounds as $inbound)
                        <tr class="hover:bg-zinc-900/40 transition-colors">
                            <td class="px-4 py-4">
                                <div class="font-bold text-white">{{ $inbound->remark ?: ('Inbound #' . $inbound->remote_id) }}</div>
                                <div class="text-[11px] text-zinc-500 mt-0.5" dir="ltr">remote id: {{ $inbound->remote_id }}{{ $inbound->tag ? ' • ' . $inbound->tag : '' }}</div>
                            </td>
                            <td class="px-4 py-4">
                                <span class="inline-flex px-2.5 py-1 rounded-lg text-[11px] font-bold bg-zinc-800 text-zinc-200 border border-zinc-700" dir="ltr">{{ strtoupper($inbound->protocol) }}</span>
                            </td>
                            <td class="px-4 py-4 text-zinc-300 text-xs" dir="ltr">{{ $inbound->networkLabel() }} / {{ $inbound->security ?: 'none' }}</td>
                            <td class="px-4 py-4 text-zinc-300 font-mono text-xs" dir="ltr">{{ $inbound->port }}</td>
                            <td class="px-4 py-4 text-zinc-300">{{ $inbound->clients_count }}</td>
                            <td class="px-4 py-4 text-zinc-400 text-xs" dir="ltr">{{ $inbound->usageLabel() }}</td>
                            <td class="px-4 py-4">
                                <button wire:click="toggleEnable({{ $inbound->id }})" class="inline-flex px-2.5 py-1 rounded-lg text-[11px] font-bold border transition {{ $inbound->enable ? 'bg-emerald-500/10 text-emerald-400 border-emerald-500/20 hover:bg-emerald-500/20' : 'bg-zinc-800 text-zinc-400 border-zinc-700 hover:bg-zinc-700' }}">
                                    {{ $inbound->enable ? 'فعال' : 'غیرفعال' }}
                                </button>
                            </td>
                            <td class="px-4 py-4">
                                <button wire:click="toggleSaleable({{ $inbound->id }})" class="inline-flex px-2.5 py-1 rounded-lg text-[11px] font-bold border transition {{ $inbound->is_saleable ? 'bg-brand-500/10 text-brand-400 border-brand-500/30 hover:bg-brand-500/20' : 'bg-zinc-800 text-zinc-400 border-zinc-700 hover:bg-zinc-700' }}">
                                    {{ $inbound->is_saleable ? 'در فروش' : 'خارج از فروش' }}
                                </button>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="px-4 py-16 text-center text-zinc-500">
                                هنوز Inboundی دریافت نشده است. دکمه «دریافت Inboundها» را بزنید.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <p class="text-[11px] text-zinc-500 mt-4 leading-6">
        نکته: فعال/غیرفعال کردن Inbound مستقیماً روی پنل اعمال می‌شود. «قابل فروش» فقط در آرتا اثر دارد و مشخص می‌کند این Inbound به پلن‌ها قابل تخصیص است.
    </p>
</div>
