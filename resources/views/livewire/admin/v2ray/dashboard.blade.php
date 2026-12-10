<div class="space-y-6">
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
            <h1 class="text-2xl font-black text-white tracking-wide">داشبورد مانیتورینگ V2Ray</h1>
            <p class="text-xs text-zinc-500 mt-1">وضعیت سرورهای 3x-ui، اکانت‌ها و هشدارهای ماژول V2Ray بر پایه داده‌های واقعی همگام‌سازی‌شده.</p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <button wire:click="refreshData" class="inline-flex items-center gap-2 px-4 py-2.5 bg-zinc-800 text-zinc-200 border border-zinc-700 hover:bg-zinc-700 font-bold text-xs rounded-xl transition">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"></path></svg>
                بازخوانی
            </button>
            <a href="{{ route('admin.v2ray.servers') }}" wire:navigate class="inline-flex items-center gap-2 px-4 py-2.5 bg-brand-500/10 text-brand-400 border border-brand-500/30 hover:bg-brand-500/20 font-bold text-xs rounded-xl transition">سرورها</a>
            <a href="{{ route('admin.v2ray.plans') }}" wire:navigate class="inline-flex items-center gap-2 px-4 py-2.5 bg-zinc-800 text-zinc-300 border border-zinc-700 hover:bg-zinc-700 font-bold text-xs rounded-xl transition">پلن‌ها</a>
        </div>
    </div>

    {{-- KPI row 1 --}}
    <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4">
        <div class="rounded-2xl border border-zinc-800/80 bg-zinc-950/40 p-5">
            <div class="flex items-center justify-between gap-3">
                <p class="text-[11px] font-bold text-zinc-500">سرورهای 3x-ui</p>
                <span class="w-9 h-9 rounded-xl bg-brand-500/10 text-brand-400 border border-brand-500/20 flex items-center justify-center">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M5 12h14M5 12a7 7 0 0114 0M5 12a7 7 0 0014 0M12 5v14"></path></svg>
                </span>
            </div>
            <p class="text-2xl font-black text-white mt-3">{{ number_format($totalServers) }}</p>
            <p class="text-[11px] mt-1">
                <span class="text-emerald-400">{{ number_format($onlineServers) }} آنلاین</span>
                <span class="text-zinc-600"> • </span>
                <span class="text-red-400">{{ number_format($offlineServers) }} آفلاین</span>
            </p>
        </div>

        <div class="rounded-2xl border border-zinc-800/80 bg-zinc-950/40 p-5">
            <div class="flex items-center justify-between gap-3">
                <p class="text-[11px] font-bold text-zinc-500">اکانت‌های V2Ray</p>
                <span class="w-9 h-9 rounded-xl bg-cyan-500/10 text-cyan-400 border border-cyan-500/20 flex items-center justify-center">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z"></path></svg>
                </span>
            </div>
            <p class="text-2xl font-black text-white mt-3">{{ number_format($totalAccounts) }}</p>
            <p class="text-[11px] mt-1 text-emerald-400">{{ number_format($activeAccounts) }} فعال</p>
        </div>

        <div class="rounded-2xl border border-zinc-800/80 bg-zinc-950/40 p-5">
            <div class="flex items-center justify-between gap-3">
                <p class="text-[11px] font-bold text-zinc-500">ترافیک مصرفی</p>
                <span class="w-9 h-9 rounded-xl bg-violet-500/10 text-violet-400 border border-violet-500/20 flex items-center justify-center">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M7 16V4m0 0L3 8m4-4l4 4m6 0v12m0 0l4-4m-4 4l-4-4"></path></svg>
                </span>
            </div>
            <p class="text-2xl font-black text-white mt-3" dir="ltr">{{ \App\Modules\V2ray\Support\Units::formatBytes($totalTraffic) }}</p>
            <p class="text-[11px] mt-1 text-zinc-500">مجموع مصرف اکانت‌های V2Ray</p>
        </div>

        <div class="rounded-2xl border border-zinc-800/80 bg-zinc-950/40 p-5">
            <div class="flex items-center justify-between gap-3">
                <p class="text-[11px] font-bold text-zinc-500">ظرفیت فروخته‌شده</p>
                <span class="w-9 h-9 rounded-xl bg-amber-500/10 text-amber-400 border border-amber-500/20 flex items-center justify-center">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4"></path></svg>
                </span>
            </div>
            <p class="text-2xl font-black text-white mt-3" dir="ltr">{{ \App\Modules\V2ray\Support\Units::formatBytes($totalCapacity) }}</p>
            <p class="text-[11px] mt-1 text-zinc-500">مجموع max_usage اکانت‌ها (۰ = نامحدود)</p>
        </div>
    </div>

    {{-- KPI row 2 --}}
    <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4">
        <div class="rounded-2xl border border-zinc-800/80 bg-zinc-950/40 p-5">
            <p class="text-[11px] font-bold text-zinc-500">فروش امروز (V2Ray)</p>
            <p class="text-2xl font-black text-white mt-3">{{ number_format($todaySales) }} <span class="text-xs text-zinc-500 font-bold">تومان</span></p>
            <p class="text-[11px] mt-1 text-zinc-500">تراکنش‌های منفی تأییدشده با اکانت V2Ray</p>
        </div>
        <div class="rounded-2xl border border-zinc-800/80 bg-zinc-950/40 p-5">
            <p class="text-[11px] font-bold text-zinc-500">فروش این ماه (V2Ray)</p>
            <p class="text-2xl font-black text-white mt-3">{{ number_format($monthSales) }} <span class="text-xs text-zinc-500 font-bold">تومان</span></p>
            <p class="text-[11px] mt-1 text-zinc-500">از ابتدای ماه میلادی جاری</p>
        </div>
        <div class="rounded-2xl border border-zinc-800/80 bg-zinc-950/40 p-5 sm:col-span-2">
            <div class="flex items-center justify-between gap-3">
                <p class="text-[11px] font-bold text-zinc-500">وضعیت اکانت‌ها</p>
                <a href="#v2ray-alerts" class="text-[10px] text-brand-400 hover:text-brand-300">هشدارهای باز: {{ number_format($openAlertsCount) }}</a>
            </div>
            <div class="grid grid-cols-2 sm:grid-cols-4 gap-2 mt-3">
                <div class="rounded-xl bg-emerald-500/10 border border-emerald-500/20 px-3 py-2">
                    <p class="text-[10px] text-emerald-300 font-bold">فعال</p>
                    <p class="text-lg font-black text-white">{{ number_format($activeAccounts) }}</p>
                </div>
                <div class="rounded-xl bg-red-500/10 border border-red-500/20 px-3 py-2">
                    <p class="text-[10px] text-red-300 font-bold">منقضی</p>
                    <p class="text-lg font-black text-white">{{ number_format($expiredAccounts) }}</p>
                </div>
                <div class="rounded-xl bg-amber-500/10 border border-amber-500/20 px-3 py-2">
                    <p class="text-[10px] text-amber-300 font-bold">مسدود</p>
                    <p class="text-lg font-black text-white">{{ number_format($suspendedAccounts) }}</p>
                </div>
                <div class="rounded-xl bg-zinc-800/60 border border-zinc-700 px-3 py-2">
                    <p class="text-[10px] text-zinc-400 font-bold">در انتظار / خطا</p>
                    <p class="text-lg font-black text-white">{{ number_format($pendingFailedAccounts) }}</p>
                </div>
            </div>
        </div>
    </div>

    {{-- Charts --}}
    <div class="grid grid-cols-1 xl:grid-cols-3 gap-4">
        <div class="xl:col-span-2 rounded-2xl border border-zinc-800/80 bg-zinc-950/40 p-5" wire:ignore>
            <div class="flex items-center justify-between mb-3">
                <h2 class="text-sm font-bold text-white">مصرف روزانه ۱۴ روز اخیر</h2>
                <span class="text-[10px] text-zinc-500">GB</span>
            </div>
            <div class="h-64"><canvas id="v2rayUsageChart"></canvas></div>
        </div>
        <div class="rounded-2xl border border-zinc-800/80 bg-zinc-950/40 p-5" wire:ignore>
            <div class="flex items-center justify-between mb-3">
                <h2 class="text-sm font-bold text-white">توزیع وضعیت اکانت‌ها</h2>
                <span class="text-[10px] text-zinc-500">تعداد</span>
            </div>
            <div class="h-64"><canvas id="v2rayStatusChart"></canvas></div>
        </div>
    </div>

    {{-- Servers health --}}
    <div class="rounded-2xl border border-zinc-800/80 bg-zinc-950/40 overflow-hidden">
        <div class="px-5 py-4 border-b border-zinc-800/70 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2">
            <div>
                <h2 class="text-sm font-bold text-white">سلامت سرورها</h2>
                <p class="text-[11px] text-zinc-500 mt-0.5">آخرین متریک ثبت‌شده توسط <span dir="ltr">vpn:xui-poll</span>؛ متریک‌های ناموجود «ناموجود» نمایش داده می‌شوند.</p>
            </div>
            <a href="{{ route('admin.v2ray.servers') }}" wire:navigate class="text-[11px] font-bold text-brand-400 hover:text-brand-300">مدیریت سرورها ←</a>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-zinc-900/60 text-zinc-400 text-xs">
                    <tr>
                        <th class="text-right px-4 py-3 font-bold">سرور</th>
                        <th class="text-right px-4 py-3 font-bold">وضعیت</th>
                        <th class="text-right px-4 py-3 font-bold">CPU</th>
                        <th class="text-right px-4 py-3 font-bold">RAM</th>
                        <th class="text-right px-4 py-3 font-bold">دیسک</th>
                        <th class="text-right px-4 py-3 font-bold">Uptime</th>
                        <th class="text-right px-4 py-3 font-bold">Xray</th>
                        <th class="text-right px-4 py-3 font-bold">Inbound</th>
                        <th class="text-right px-4 py-3 font-bold">کلاینت</th>
                        <th class="text-right px-4 py-3 font-bold">آخرین Sync</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-zinc-800/60">
                    @forelse($health as $row)
                        <tr wire:key="v2ray-health-{{ $row['id'] }}" class="hover:bg-zinc-900/40 transition-colors">
                            <td class="px-4 py-4">
                                <div class="font-bold text-white">{{ $row['name'] }}</div>
                                <div class="text-[11px] text-zinc-500 mt-0.5">
                                    {{ $row['region'] ?: 'بدون منطقه' }}
                                    @if(!$row['enabled'])<span class="text-zinc-600"> • غیرفعال</span>@endif
                                </div>
                            </td>
                            <td class="px-4 py-4">
                                @if($row['online'])
                                    <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg text-[11px] font-bold bg-emerald-500/10 text-emerald-400 border border-emerald-500/20">آنلاین</span>
                                @else
                                    <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg text-[11px] font-bold bg-red-500/10 text-red-400 border border-red-500/20">آفلاین</span>
                                @endif
                                @if($row['last_error'])
                                    <div class="text-[10px] text-red-400 mt-1 max-w-[160px] truncate" title="{{ $row['last_error'] }}">{{ $row['last_error'] }}</div>
                                @elseif($row['last_ok_at'])
                                    <div class="text-[10px] text-zinc-500 mt-1">{{ $row['last_ok_at']->diffForHumans() }}</div>
                                @endif
                            </td>
                            <td class="px-4 py-4">
                                @if($row['cpu'] === null)
                                    <span class="text-[11px] text-zinc-600">ناموجود</span>
                                @else
                                    @php $cpuTone = $row['cpu'] > 90 ? 'bg-red-500' : ($row['cpu'] > 75 ? 'bg-amber-500' : 'bg-emerald-500'); @endphp
                                    <div class="flex items-center gap-2">
                                        <div class="w-12 h-1.5 bg-zinc-800 rounded-full overflow-hidden"><div class="h-full {{ $cpuTone }}" style="width: {{ min(100, max(0, $row['cpu'])) }}%"></div></div>
                                        <span class="text-[11px] text-zinc-300" dir="ltr">{{ rtrim(rtrim(number_format($row['cpu'], 1, '.', ''), '0'), '.') }}%</span>
                                    </div>
                                @endif
                            </td>
                            <td class="px-4 py-4">
                                @if($row['ram'] === null)
                                    <span class="text-[11px] text-zinc-600">ناموجود</span>
                                @else
                                    @php $ramTone = $row['ram'] > 90 ? 'bg-red-500' : ($row['ram'] > 75 ? 'bg-amber-500' : 'bg-emerald-500'); @endphp
                                    <div class="flex items-center gap-2">
                                        <div class="w-12 h-1.5 bg-zinc-800 rounded-full overflow-hidden"><div class="h-full {{ $ramTone }}" style="width: {{ min(100, max(0, $row['ram'])) }}%"></div></div>
                                        <span class="text-[11px] text-zinc-300" dir="ltr">{{ rtrim(rtrim(number_format($row['ram'], 1, '.', ''), '0'), '.') }}%</span>
                                    </div>
                                @endif
                            </td>
                            <td class="px-4 py-4">
                                @if($row['disk'] === null)
                                    <span class="text-[11px] text-zinc-600">ناموجود</span>
                                @else
                                    @php $diskTone = $row['disk'] > 90 ? 'bg-red-500' : ($row['disk'] > 75 ? 'bg-amber-500' : 'bg-emerald-500'); @endphp
                                    <div class="flex items-center gap-2">
                                        <div class="w-12 h-1.5 bg-zinc-800 rounded-full overflow-hidden"><div class="h-full {{ $diskTone }}" style="width: {{ min(100, max(0, $row['disk'])) }}%"></div></div>
                                        <span class="text-[11px] text-zinc-300" dir="ltr">{{ rtrim(rtrim(number_format($row['disk'], 1, '.', ''), '0'), '.') }}%</span>
                                    </div>
                                @endif
                            </td>
                            <td class="px-4 py-4 text-[11px] text-zinc-400">{{ $row['uptime'] ?? 'ناموجود' }}</td>
                            <td class="px-4 py-4">
                                @if($row['xray_state'])
                                    <span class="px-2 py-0.5 rounded-lg text-[10px] font-bold {{ $row['xray_state'] === 'running' ? 'bg-emerald-500/10 text-emerald-400 border border-emerald-500/20' : 'bg-amber-500/10 text-amber-400 border border-amber-500/20' }}" dir="ltr">{{ $row['xray_state'] }}</span>
                                @else
                                    <span class="text-[11px] text-zinc-600">ناموجود</span>
                                @endif
                            </td>
                            <td class="px-4 py-4 text-zinc-300">{{ number_format($row['inbounds']) }}</td>
                            <td class="px-4 py-4 text-zinc-300">{{ number_format($row['clients']) }}</td>
                            <td class="px-4 py-4 text-[11px] text-zinc-400">{{ $row['last_sync']?->diffForHumans() ?? 'ناموجود' }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="10" class="px-4 py-16 text-center text-zinc-500">هنوز سرور 3x-ui ثبت نشده است.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    {{-- Open alerts --}}
    <div id="v2ray-alerts" class="rounded-2xl border border-zinc-800/80 bg-zinc-950/40 overflow-hidden">
        <div class="px-5 py-4 border-b border-zinc-800/70 flex items-center justify-between gap-3">
            <div>
                <h2 class="text-sm font-bold text-white">هشدارهای باز</h2>
                <p class="text-[11px] text-zinc-500 mt-0.5">هشدارها به‌صورت خودکار توسط <span dir="ltr">vpn:xui-alerts</span> ایجاد و در صورت رفع شرط، بسته می‌شوند.</p>
            </div>
            <span class="px-2.5 py-1 rounded-lg text-[11px] font-bold {{ $openAlertsCount > 0 ? 'bg-red-500/10 text-red-400 border border-red-500/20' : 'bg-emerald-500/10 text-emerald-400 border border-emerald-500/20' }}">{{ number_format($openAlertsCount) }} باز</span>
        </div>
        <div class="divide-y divide-zinc-800/60">
            @forelse($openAlerts as $alert)
                @php
                    $isCritical = $alert->severity === 'critical';
                    $badge = $isCritical ? 'bg-red-500/15 text-red-300 border-red-500/30' : 'bg-amber-500/15 text-amber-300 border-amber-500/30';
                @endphp
                <div wire:key="v2ray-alert-{{ $alert->id }}" class="px-5 py-4 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                    <div class="min-w-0 flex-1">
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="px-2 py-0.5 rounded-lg text-[10px] font-bold border {{ $badge }}">{{ $isCritical ? 'بحرانی' : 'اخطار' }}</span>
                            <span class="text-xs font-bold text-white">{{ $alert->title }}</span>
                        </div>
                        @if($alert->message)
                            <p class="text-[11px] text-zinc-400 mt-1 leading-6">{{ $alert->message }}</p>
                        @endif
                        <div class="flex flex-wrap items-center gap-3 mt-1 text-[10px] text-zinc-600">
                            @if($alert->server_name)<span>سرور: {{ $alert->server_name }}</span>@endif
                            @if($alert->account_username)<span>اکانت: {{ $alert->account_username }}</span>@endif
                            <span>{{ \Carbon\Carbon::parse($alert->created_at)->diffForHumans() }}</span>
                        </div>
                    </div>
                    <div class="flex items-center gap-2 shrink-0">
                        <a href="{{ route('admin.v2ray.servers') }}" wire:navigate class="px-3 py-1.5 text-[11px] font-bold rounded-lg bg-zinc-800 text-zinc-300 border border-zinc-700 hover:bg-zinc-700 transition">سرورها</a>
                        @if($alert->xui_server_id)
                            <a href="{{ route('admin.v2ray.inbounds', $alert->xui_server_id) }}" wire:navigate class="px-3 py-1.5 text-[11px] font-bold rounded-lg bg-brand-500/10 text-brand-400 border border-brand-500/30 hover:bg-brand-500/20 transition">Inboundها</a>
                        @endif
                    </div>
                </div>
            @empty
                <div class="px-5 py-12 text-center text-zinc-500 text-sm">هشدار بازی وجود ندارد.</div>
            @endforelse
        </div>
    </div>

    @script
    <script>
        const usageSeries = @json($usageSeries);
        const statusSeries = @json($statusSeries);

        function initV2rayCharts() {
            if (!window.Chart) return false;

            const usageCanvas = document.getElementById('v2rayUsageChart');
            if (usageCanvas) {
                const previous = Chart.getChart(usageCanvas);
                if (previous) previous.destroy();
                new Chart(usageCanvas.getContext('2d'), {
                    type: 'bar',
                    data: {
                        labels: usageSeries.map(row => row.label),
                        datasets: [{
                            label: 'مصرف (GB)',
                            data: usageSeries.map(row => row.gb),
                            backgroundColor: 'rgba(56, 189, 248, .35)',
                            borderColor: '#38bdf8',
                            borderWidth: 1,
                            borderRadius: 6
                        }]
                    },
                    options: {
                        responsive: true, maintainAspectRatio: false,
                        plugins: { legend: { display: false } },
                        scales: {
                            x: { ticks: { color: '#71717a', font: { size: 9 } }, grid: { display: false } },
                            y: { beginAtZero: true, ticks: { color: '#71717a', font: { size: 9 } }, grid: { color: 'rgba(63,63,70,.25)' } }
                        }
                    }
                });
            }

            const statusCanvas = document.getElementById('v2rayStatusChart');
            if (statusCanvas) {
                const previousStatus = Chart.getChart(statusCanvas);
                if (previousStatus) previousStatus.destroy();
                new Chart(statusCanvas.getContext('2d'), {
                    type: 'doughnut',
                    data: {
                        labels: statusSeries.labels,
                        datasets: [{
                            data: statusSeries.values,
                            backgroundColor: ['#34d399', '#f87171', '#fbbf24', '#71717a'],
                            borderColor: '#09090b',
                            borderWidth: 2
                        }]
                    },
                    options: {
                        responsive: true, maintainAspectRatio: false, cutout: '62%',
                        plugins: { legend: { position: 'bottom', labels: { color: '#a1a1aa', font: { size: 10 }, padding: 12 } } }
                    }
                });
            }

            return true;
        }

        if (!initV2rayCharts()) {
            window.addEventListener('load', initV2rayCharts, { once: true });
        }
    </script>
    @endscript
</div>