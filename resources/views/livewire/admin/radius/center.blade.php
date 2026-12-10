@php
    $checks = $status['checks'] ?? [];
    $config = $status['config'] ?? [];
    $redis = $status['redis'] ?? [];
    $workers = $status['workers'] ?? [];
    $sessionCounts = $status['sessions'] ?? [];
    $isReady = (bool) ($status['ok'] ?? false);
    $tabs = [
        ['route' => 'admin.radius.overview', 'label' => 'داشبورد', 'match' => 'admin.radius.overview'],
        ['route' => 'admin.radius.sessions', 'label' => 'Sessionها', 'match' => 'admin.radius.sessions'],
        ['route' => 'admin.radius.authentication', 'label' => 'Authentication', 'match' => 'admin.radius.authentication'],
        ['route' => 'admin.radius.accounting', 'label' => 'Accounting', 'match' => 'admin.radius.accounting'],
        ['route' => 'admin.radius.nas', 'label' => 'NAS Activity', 'match' => 'admin.radius.nas'],
        ['route' => 'admin.radius.policies', 'label' => 'Policyها', 'match' => 'admin.radius.policies'],
        ['route' => 'admin.radius.multilogin', 'label' => 'Multi-Login', 'match' => 'admin.radius.multilogin'],
        ['route' => 'admin.radius.cache', 'label' => 'Redis/Cache', 'match' => 'admin.radius.cache'],
        ['route' => 'admin.radius.workers', 'label' => 'Workerها', 'match' => 'admin.radius.workers'],
        ['route' => 'admin.radius.health', 'label' => 'سلامت', 'match' => 'admin.radius.health'],
        ['route' => 'admin.radius.performance', 'label' => 'عملکرد', 'match' => 'admin.radius.performance'],
        ['route' => 'admin.radius.configuration', 'label' => 'تنظیمات', 'match' => 'admin.radius.configuration'],
        ['route' => 'admin.radius.audit', 'label' => 'Audit', 'match' => 'admin.radius.audit'],
    ];
@endphp

<div class="space-y-6">
    <div class="flex flex-col gap-4 lg:flex-row lg:items-center lg:justify-between">
        <div>
            <div class="flex items-center gap-3">
                <h1 class="text-2xl font-black text-white">مرکز مدیریت RADIUS</h1>
                <span class="px-3 py-1 rounded-full text-[11px] font-bold {{ $isReady ? 'bg-emerald-500/15 text-emerald-300' : 'bg-rose-500/15 text-rose-300' }}">
                    {{ $isReady ? 'سالم' : 'نیازمند بررسی' }}
                </span>
                @if(!empty($status['version']))
                    <span class="text-[11px] text-zinc-500 font-mono">{{ $status['version'] }}</span>
                @endif
            </div>
            <p class="text-xs text-zinc-400 mt-1">کنترل پلن مدیریتی Go RADIUS از داخل پنل آرتا کلود</p>
        </div>
        <div class="flex items-center gap-2">
            <button wire:click="refresh" wire:loading.attr="disabled" class="px-4 py-2.5 bg-zinc-800 hover:bg-zinc-700 text-white text-xs font-bold rounded-xl transition">
                <span wire:loading.remove wire:target="refresh">🔄 بروزرسانی</span>
                <span wire:loading wire:target="refresh">⏳ در حال دریافت...</span>
            </button>
            @can('radius.manage')
                <button wire:click="reloadNas" wire:confirm="NAS Cache از دیتابیس دوباره خوانده شود؟" class="px-4 py-2.5 bg-blue-600 hover:bg-blue-500 text-white text-xs font-bold rounded-xl transition">Reload NAS</button>
            @endcan
        </div>
    </div>

    @if(session()->has('radius_message'))
        <div class="p-4 rounded-2xl bg-emerald-500/10 border border-emerald-500/20 text-emerald-300 text-sm">✅ {{ session('radius_message') }}</div>
    @endif
    @if(session()->has('radius_error'))
        <div class="p-4 rounded-2xl bg-rose-500/10 border border-rose-500/20 text-rose-300 text-sm">❌ {{ session('radius_error') }}</div>
    @endif
    @if($statusError)
        <div class="p-4 rounded-2xl bg-amber-500/10 border border-amber-500/20 text-amber-200 text-sm">
            ⚠️ ارتباط با Go Admin API برقرار نشد: <span class="font-mono text-xs">{{ $statusError }}</span>
            <div class="text-[11px] mt-1 text-amber-300/70">RADIUS_ADMIN_URL و RADIUS_ADMIN_TOKEN را در .env لاراول بررسی کنید.</div>
        </div>
    @endif

    <nav class="flex gap-1 overflow-x-auto pb-2 border-b border-zinc-800/70" aria-label="RADIUS sections">
        @foreach($tabs as $tab)
            <a href="{{ route($tab['route']) }}" wire:navigate
               class="shrink-0 px-3 py-2 rounded-lg text-[11px] font-bold transition {{ request()->routeIs($tab['match']) ? 'bg-brand-500/15 text-brand-300' : 'text-zinc-400 hover:text-white hover:bg-zinc-800/70' }}">
                {{ $tab['label'] }}
            </a>
        @endforeach
    </nav>

    @if($section === 'overview')
        @php
            $counters = $counters ?? [];
            $cards = [
                ['label' => 'Session آنلاین', 'value' => number_format($counters['open_sessions'] ?? 0), 'hint' => 'از radacct باز', 'tone' => 'emerald'],
                ['label' => 'Authentication ۲۴ ساعت', 'value' => number_format($counters['auth_24h'] ?? 0), 'hint' => 'Accept + Reject + Error', 'tone' => 'blue'],
                ['label' => 'Accept Rate', 'value' => ($counters['accept_rate'] ?? null) === null ? '-' : ($counters['accept_rate'] . '%'), 'hint' => 'نرخ موفقیت', 'tone' => 'cyan'],
                ['label' => 'Accounting ۲۴ ساعت', 'value' => number_format($counters['accounting_24h'] ?? 0), 'hint' => 'رویدادهای Event Table', 'tone' => 'violet'],
                ['label' => 'NAS فعال', 'value' => number_format($counters['nas_enabled'] ?? 0) . ' / ' . number_format($counters['nas_total'] ?? 0), 'hint' => 'از جدول nas فعلی', 'tone' => 'amber'],
                ['label' => 'Session مشکوک/Stale', 'value' => number_format($counters['stale_sessions'] ?? 0), 'hint' => 'بدون Interim اخیر', 'tone' => 'rose'],
            ];
        @endphp

        <div class="grid grid-cols-2 xl:grid-cols-6 gap-3">
            @foreach($cards as $card)
                <div class="rounded-2xl border border-zinc-800/80 bg-zinc-950/40 p-4">
                    <div class="text-[11px] text-zinc-500">{{ $card['label'] }}</div>
                    <div class="text-xl font-black text-white mt-2">{{ $card['value'] }}</div>
                    <div class="text-[10px] text-zinc-600 mt-1">{{ $card['hint'] }}</div>
                </div>
            @endforeach
        </div>

        <div class="grid grid-cols-1 xl:grid-cols-3 gap-4">
            <div class="xl:col-span-2 rounded-2xl border border-zinc-800/80 bg-zinc-950/40 p-5">
                <h2 class="text-sm font-bold text-white mb-3">وضعیت لحظه‌ای سرویس</h2>
                <div class="grid grid-cols-2 md:grid-cols-4 gap-3 text-xs">
                    @foreach(['mysql' => 'MySQL', 'redis' => 'Redis', 'nas_cache' => 'NAS Cache'] as $key => $label)
                        <div class="rounded-xl bg-zinc-900/60 border border-zinc-800/60 p-3">
                            <div class="text-zinc-500">{{ $label }}</div>
                            <div class="mt-1 font-bold {{ ($checks[$key] ?? '') === 'ok' ? 'text-emerald-300' : 'text-rose-300' }}">{{ $checks[$key] ?? 'unknown' }}</div>
                        </div>
                    @endforeach
                    <div class="rounded-xl bg-zinc-900/60 border border-zinc-800/60 p-3">
                        <div class="text-zinc-500">Instance</div>
                        <div class="mt-1 font-bold text-white text-[11px] font-mono">{{ $status['instance'] ?? '-' }}</div>
                    </div>
                </div>
                <div class="grid grid-cols-2 md:grid-cols-4 gap-3 mt-3 text-xs">
                    <div class="rounded-xl bg-zinc-900/60 border border-zinc-800/60 p-3"><div class="text-zinc-500">Active Sessions (Redis)</div><div class="font-bold text-white mt-1">{{ number_format($sessionCounts['active'] ?? 0) }}</div></div>
                    <div class="rounded-xl bg-zinc-900/60 border border-zinc-800/60 p-3"><div class="text-zinc-500">Reservations</div><div class="font-bold text-white mt-1">{{ number_format($sessionCounts['reservations'] ?? 0) }}</div></div>
                    <div class="rounded-xl bg-zinc-900/60 border border-zinc-800/60 p-3"><div class="text-zinc-500">Reconnect Policy</div><div class="font-bold text-white mt-1 text-[11px]">{{ $config['reconnect_policy'] ?? '-' }}</div></div>
                    <div class="rounded-xl bg-zinc-900/60 border border-zinc-800/60 p-3"><div class="text-zinc-500">Account Table</div><div class="font-bold text-white mt-1 text-[11px]">{{ $config['account_table'] ?? '-' }}</div></div>
                </div>
                <div class="grid grid-cols-2 md:grid-cols-4 gap-3 mt-3 text-xs">
                    <div class="rounded-xl bg-zinc-900/60 border border-zinc-800/60 p-3"><div class="text-zinc-500">Auth RPS</div><div class="font-bold text-white mt-1">{{ number_format((float)($status['metrics']['auth_rps'] ?? 0), 2) }}</div></div>
                    <div class="rounded-xl bg-zinc-900/60 border border-zinc-800/60 p-3"><div class="text-zinc-500">Goroutines</div><div class="font-bold text-white mt-1">{{ number_format((int)($status['runtime']['goroutines'] ?? 0)) }}</div></div>
                    <div class="rounded-xl bg-zinc-900/60 border border-zinc-800/60 p-3"><div class="text-zinc-500">Cache Hit</div><div class="font-bold text-white mt-1">{{ number_format((float)($status['metrics']['cache_hits'] ?? 0)) }}</div></div>
                    <div class="rounded-xl bg-zinc-900/60 border border-zinc-800/60 p-3"><div class="text-zinc-500">Heap</div><div class="font-bold text-white mt-1">{{ number_format(((float)($status['runtime']['heap_alloc_bytes'] ?? 0)) / 1024 / 1024, 1) }} MB</div></div>
                </div>
            </div>
            <div class="rounded-2xl border border-zinc-800/80 bg-zinc-950/40 p-5">
                <h2 class="text-sm font-bold text-white mb-3">اقدامات سریع</h2>
                <div class="space-y-2">
                    <a href="{{ route('admin.radius.sessions') }}" wire:navigate class="block rounded-xl bg-zinc-900/70 border border-zinc-800 p-3 text-xs text-zinc-300 hover:border-brand-500/40">مشاهده Sessionهای آنلاین</a>
                    <a href="{{ route('admin.radius.authentication') }}" wire:navigate class="block rounded-xl bg-zinc-900/70 border border-zinc-800 p-3 text-xs text-zinc-300 hover:border-brand-500/40">بررسی لاگ ورود</a>
                    <a href="{{ route('admin.radius.health') }}" wire:navigate class="block rounded-xl bg-zinc-900/70 border border-zinc-800 p-3 text-xs text-zinc-300 hover:border-brand-500/40">سلامت کامل سرویس</a>
                    <a href="{{ route('admin.nas.list') }}" wire:navigate class="block rounded-xl bg-zinc-900/70 border border-zinc-800 p-3 text-xs text-zinc-300 hover:border-brand-500/40">مدیریت NAS موجود</a>
                </div>
            </div>
        </div>

        <div class="grid grid-cols-1 xl:grid-cols-2 gap-4">
            <div class="rounded-2xl border border-zinc-800/80 bg-zinc-950/40 overflow-hidden">
                <div class="px-5 py-3 border-b border-zinc-800/70 flex items-center justify-between"><h2 class="text-sm font-bold text-white">آخرین Authentication</h2><a href="{{ route('admin.radius.authentication') }}" wire:navigate class="text-[10px] text-brand-300">همه</a></div>
                <div class="overflow-x-auto"><table class="w-full text-[11px]"><thead class="text-zinc-500 bg-zinc-900/40"><tr><th class="text-right p-3">کاربر</th><th class="text-right p-3">نتیجه</th><th class="text-right p-3">زمان</th></tr></thead><tbody>
                    @forelse($recentAuth ?? [] as $row)
                        <tr class="border-t border-zinc-800/40"><td class="p-3 text-zinc-200">{{ $row->username }}</td><td class="p-3"><span class="px-2 py-0.5 rounded-full {{ $row->reply === 'Access-Accept' ? 'bg-emerald-500/15 text-emerald-300' : 'bg-rose-500/15 text-rose-300' }}">{{ $row->reply }}</span></td><td class="p-3 text-zinc-500">{{ $row->created_at ? \Carbon\Carbon::parse($row->created_at)->format('Y-m-d H:i') : '-' }}</td></tr>
                    @empty
                        <tr><td colspan="3" class="p-6 text-center text-zinc-500">داده‌ای موجود نیست.</td></tr>
                    @endforelse
                </tbody></table></div>
            </div>
            <div class="rounded-2xl border border-zinc-800/80 bg-zinc-950/40 overflow-hidden">
                <div class="px-5 py-3 border-b border-zinc-800/70 flex items-center justify-between"><h2 class="text-sm font-bold text-white">آخرین Sessionها</h2><a href="{{ route('admin.radius.sessions') }}" wire:navigate class="text-[10px] text-brand-300">همه</a></div>
                <div class="overflow-x-auto"><table class="w-full text-[11px]"><thead class="text-zinc-500 bg-zinc-900/40"><tr><th class="text-right p-3">کاربر</th><th class="text-right p-3">NAS</th><th class="text-right p-3">شروع</th></tr></thead><tbody>
                    @forelse($recentSessions ?? [] as $row)
                        <tr class="border-t border-zinc-800/40"><td class="p-3 text-zinc-200">{{ $row->username }}</td><td class="p-3 text-zinc-400 font-mono">{{ $row->nasipaddress }}</td><td class="p-3 text-zinc-500">{{ $row->acctstarttime ? \Carbon\Carbon::parse($row->acctstarttime)->format('Y-m-d H:i') : '-' }}</td></tr>
                    @empty
                        <tr><td colspan="3" class="p-6 text-center text-zinc-500">Session فعالی نیست.</td></tr>
                    @endforelse
                </tbody></table></div>
            </div>
        </div>

        <div class="rounded-2xl border border-zinc-800/80 bg-zinc-950/40 p-5" wire:ignore>
            <div class="flex items-center justify-between mb-3">
                <h2 class="text-sm font-bold text-white">Authentication Activity · ۱۲ ساعت</h2>
                <span class="text-[10px] text-zinc-500">Accept / Reject</span>
            </div>
            <div class="h-56"><canvas id="radiusAuthChart"></canvas></div>
        </div>
        @script
        <script>
            const series = @json($authSeries ?? []);
            const canvas = document.getElementById('radiusAuthChart');
            if (canvas && window.Chart) {
                const previousRadiusChart = Chart.getChart(canvas);
                if (previousRadiusChart) previousRadiusChart.destroy();
                new Chart(canvas.getContext('2d'), {
                    type: 'line',
                    data: {
                        labels: series.map(row => row.bucket.slice(11) + ':00'),
                        datasets: [
                            { label: 'Accept', data: series.map(row => row.accepted), borderColor: '#34d399', backgroundColor: 'rgba(52,211,153,.12)', fill: true, tension: .35, pointRadius: 2 },
                            { label: 'Reject', data: series.map(row => row.rejected), borderColor: '#fb7185', backgroundColor: 'rgba(251,113,133,.08)', fill: true, tension: .35, pointRadius: 2 }
                        ]
                    },
                    options: {
                        responsive: true, maintainAspectRatio: false,
                        plugins: { legend: { labels: { color: '#a1a1aa', font: { size: 10 } } } },
                        scales: {
                            x: { ticks: { color: '#71717a', font: { size: 9 } }, grid: { color: 'rgba(63,63,70,.25)' } },
                            y: { beginAtZero: true, ticks: { color: '#71717a', font: { size: 9 }, precision: 0 }, grid: { color: 'rgba(63,63,70,.25)' } }
                        }
                    }
                });
            }
        </script>
        @endscript
    @endif

    @if($section === 'sessions')
        <div class="rounded-2xl border border-zinc-800/80 bg-zinc-950/40 p-4">
            <div class="grid grid-cols-1 md:grid-cols-4 gap-3">
                <input wire:model.live.debounce.400ms="search" placeholder="جستجوی Username / NAS / Session ID" class="md:col-span-2 rounded-xl bg-zinc-900 border border-zinc-700/60 text-zinc-200 text-xs p-3">
                <select wire:model.live="nasFilter" class="rounded-xl bg-zinc-900 border border-zinc-700/60 text-zinc-200 text-xs p-3">
                    <option value="">همه NASها</option>
                    @foreach($nasOptions ?? [] as $nas)
                        <option value="{{ $nas->ipaddress }}">{{ $nas->name }} ({{ $nas->ipaddress }})</option>
                    @endforeach
                </select>
                <select wire:model.live="perPage" class="rounded-xl bg-zinc-900 border border-zinc-700/60 text-zinc-200 text-xs p-3">
                    <option value="25">۲۵ ردیف</option><option value="50">۵۰ ردیف</option><option value="100">۱۰۰ ردیف</option>
                </select>
            </div>
        </div>
        <div class="rounded-2xl border border-zinc-800/80 bg-zinc-950/40 overflow-hidden">
            <div class="overflow-x-auto">
                <table class="w-full text-[11px] whitespace-nowrap">
                    <thead class="bg-zinc-900/60 text-zinc-500"><tr>
                        <th class="text-right p-3">Username</th><th class="text-right p-3">NAS IP</th><th class="text-right p-3">Session ID</th><th class="text-right p-3">شروع</th><th class="text-right p-3">مدت</th><th class="text-right p-3">Input</th><th class="text-right p-3">Output</th><th class="text-right p-3">وضعیت</th><th class="text-right p-3">عملیات</th>
                    </tr></thead>
                    <tbody>
                    @forelse($sessions as $session)
                        @php
                            $start = $session->acctstarttime ? \Carbon\Carbon::parse($session->acctstarttime) : null;
                            $updated = $session->acctupdatetime ? \Carbon\Carbon::parse($session->acctupdatetime) : null;
                            $stale = !$updated || $updated->lt(now()->subMinutes($staleMinutes));
                        @endphp
                        <tr wire:key="rad-session-{{ $session->radacctid }}" class="border-t border-zinc-800/40 hover:bg-zinc-900/30">
                            <td class="p-3 font-bold text-zinc-100">{{ $session->username }}</td>
                            <td class="p-3 font-mono text-zinc-400">{{ $session->nasipaddress }}</td>
                            <td class="p-3 font-mono text-zinc-500">{{ $session->acctsessionid }}</td>
                            <td class="p-3 text-zinc-500">{{ $start?->format('Y-m-d H:i') ?? '-' }}</td>
                            <td class="p-3 text-zinc-400">{{ $start ? $start->diffForHumans(null, true) : '-' }}</td>
                            <td class="p-3 font-mono text-zinc-400">{{ number_format((int)($session->acctinputoctets ?? 0)) }}</td>
                            <td class="p-3 font-mono text-zinc-400">{{ number_format((int)($session->acctoutputoctets ?? 0)) }}</td>
                            <td class="p-3"><span title="آخرین Accounting Update بیش از {{ $staleMinutes }} دقیقه قبل" class="px-2 py-0.5 rounded-full {{ $stale ? 'bg-amber-500/15 text-amber-300' : 'bg-emerald-500/15 text-emerald-300' }}">{{ $stale ? 'Stale/بدون Interim' : 'فعال' }}</span></td>
                            <td class="p-3">
                                @can('radius.manage')
                                    <div class="flex flex-col gap-1">
                                        @if(($config['coa_enabled'] ?? false))
                                            <button wire:click='killSession(@js($session->username), @js($session->nasipaddress), @js($session->acctsessionid))'
                                                    wire:confirm="اتصال این Session روی NAS قطع شود؟ (Disconnect-Request)"
                                                    title="اتصال واقعی روی NAS با RFC 5176 قطع می‌شود."
                                                    class="px-2 py-1 rounded-lg bg-red-500/15 border border-red-500/30 text-red-300 text-[10px] font-bold hover:bg-red-500/25">
                                                قطع اتصال (Kill)
                                            </button>
                                        @endif
                                        <button wire:click='clearUserSessions(@js($session->username))'
                                                wire:confirm="همهٔ Sessionهای این کاربر در RADIUS پاک شوند؟ (تونل زنده قطع نمی‌شود)"
                                                title="همهٔ Sessionهای این کاربر از radacct و Redis پاک می‌شوند؛ تونل زنده قطع نمی‌شود."
                                                class="px-2 py-1 rounded-lg bg-zinc-800/60 border border-zinc-700/60 text-zinc-300 text-[10px] font-bold hover:bg-zinc-700/60">
                                            پاک‌سازی رکورد
                                        </button>
                                    </div>
                                @else
                                    <span class="text-zinc-600">-</span>
                                @endcan
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="9" class="p-10 text-center text-zinc-500">Session فعالی پیدا نشد.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
            <div class="p-4 border-t border-zinc-800/50">
                <div class="mb-2 text-[10px] text-zinc-500">«قطع اتصال (Kill)» با Disconnect-Request تونل را روی NAS می‌بندد (نیازمند <span class="font-mono">/radius incoming accept=yes</span> و <span class="font-mono">RADIUS_COA_PORT</span>). «پاک‌سازی رکورد» فقط radacct و Redis را پاک می‌کند و تونل زنده را قطع نمی‌کند.</div>
                {{ $sessions->links() }}
            </div>
        </div>
    @endif

    @if($section === 'authentication')
        <div class="rounded-2xl border border-zinc-800/80 bg-zinc-950/40 p-4 grid grid-cols-1 md:grid-cols-3 gap-3">
            <input wire:model.live.debounce.400ms="search" placeholder="جستجوی Username" class="rounded-xl bg-zinc-900 border border-zinc-700/60 text-zinc-200 text-xs p-3">
            <select wire:model.live="replyFilter" class="rounded-xl bg-zinc-900 border border-zinc-700/60 text-zinc-200 text-xs p-3">
                <option value="">همه نتایج</option><option value="Access-Accept">Access-Accept</option><option value="Access-Reject">Access-Reject</option>
            </select>
            <div class="text-[11px] text-zinc-500 flex items-center">رمز عبور و Secret هرگز در این جدول نمایش داده نمی‌شوند.</div>
        </div>
        <div class="rounded-2xl border border-zinc-800/80 bg-zinc-950/40 overflow-hidden">
            <div class="overflow-x-auto"><table class="w-full text-[11px]">
                <thead class="bg-zinc-900/60 text-zinc-500"><tr><th class="text-right p-3">Username</th><th class="text-right p-3">نتیجه</th><th class="text-right p-3">پیام</th><th class="text-right p-3">زمان</th></tr></thead>
                <tbody>
                @forelse($logs as $log)
                    <tr class="border-t border-zinc-800/40">
                        <td class="p-3 text-zinc-100 font-bold">{{ $log->username }}</td>
                        <td class="p-3"><span class="px-2 py-0.5 rounded-full {{ $log->reply === 'Access-Accept' ? 'bg-emerald-500/15 text-emerald-300' : ($log->reply === 'Access-Reject' ? 'bg-rose-500/15 text-rose-300' : 'bg-zinc-700/40 text-zinc-300') }}">{{ $log->reply }}</span></td>
                        <td class="p-3 text-zinc-400">{{ $log->message ?: '-' }}</td>
                        <td class="p-3 text-zinc-500">{{ $log->created_at ? \Carbon\Carbon::parse($log->created_at)->format('Y-m-d H:i:s') : '-' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="p-10 text-center text-zinc-500">لاگی پیدا نشد.</td></tr>
                @endforelse
                </tbody>
            </table></div>
            <div class="p-4 border-t border-zinc-800/50">{{ $logs->links() }}</div>
        </div>
    @endif

    @if($section === 'accounting')
        <div class="rounded-2xl border border-zinc-800/80 bg-zinc-950/40 p-4 grid grid-cols-1 md:grid-cols-3 gap-3">
            <input wire:model.live.debounce.400ms="search" placeholder="Username / Session ID / NAS" class="rounded-xl bg-zinc-900 border border-zinc-700/60 text-zinc-200 text-xs p-3">
            <select wire:model.live="eventFilter" class="rounded-xl bg-zinc-900 border border-zinc-700/60 text-zinc-200 text-xs p-3">
                <option value="">همه Eventها</option><option value="1">Start</option><option value="2">Stop</option><option value="3">Interim-Update</option>
            </select>
            <div class="text-[11px] text-zinc-500 flex items-center">{{ $eventTable ? 'منبع: radacct_event (Append-only)' : 'جدول radacct_event موجود نیست؛ نمایش از radacct' }}</div>
        </div>
        <div class="rounded-2xl border border-zinc-800/80 bg-zinc-950/40 overflow-hidden">
            <div class="overflow-x-auto"><table class="w-full text-[11px] whitespace-nowrap">
                <thead class="bg-zinc-900/60 text-zinc-500"><tr><th class="text-right p-3">Username</th><th class="text-right p-3">Session</th><th class="text-right p-3">NAS</th><th class="text-right p-3">Event</th><th class="text-right p-3">زمان</th><th class="text-right p-3">Input</th><th class="text-right p-3">Output</th><th class="text-right p-3">Session Time</th></tr></thead>
                <tbody>
                @forelse($events as $event)
                    @if($eventTable)
                        @php $statusLabel = [1 => 'Start', 2 => 'Stop', 3 => 'Interim'][(int)$event->status] ?? $event->status; @endphp
                        <tr class="border-t border-zinc-800/40"><td class="p-3 font-bold text-zinc-100">{{ $event->username }}</td><td class="p-3 font-mono text-zinc-500">{{ $event->acctsessionid }}</td><td class="p-3 font-mono text-zinc-400">{{ $event->nasipaddress }}</td><td class="p-3"><span class="px-2 py-0.5 rounded-full bg-blue-500/15 text-blue-300">{{ $statusLabel }}</span></td><td class="p-3 text-zinc-500">{{ $event->event_time ? \Carbon\Carbon::parse($event->event_time)->format('Y-m-d H:i:s') : '-' }}</td><td class="p-3 font-mono text-zinc-400">{{ number_format((int)$event->input_octets) }}</td><td class="p-3 font-mono text-zinc-400">{{ number_format((int)$event->output_octets) }}</td><td class="p-3 text-zinc-400">{{ (int)$event->session_time }}s</td></tr>
                    @else
                        <tr class="border-t border-zinc-800/40"><td class="p-3 font-bold text-zinc-100">{{ $event->username }}</td><td class="p-3 font-mono text-zinc-500">{{ $event->acctsessionid }}</td><td class="p-3 font-mono text-zinc-400">{{ $event->nasipaddress }}</td><td class="p-3 text-zinc-500">{{ $event->acctstoptime ? 'Stop' : 'Open' }}</td><td class="p-3 text-zinc-500">{{ $event->acctstarttime ? \Carbon\Carbon::parse($event->acctstarttime)->format('Y-m-d H:i:s') : '-' }}</td><td class="p-3 font-mono text-zinc-400">{{ number_format((int)($event->acctinputoctets ?? 0)) }}</td><td class="p-3 font-mono text-zinc-400">{{ number_format((int)($event->acctoutputoctets ?? 0)) }}</td><td class="p-3 text-zinc-400">-</td></tr>
                    @endif
                @empty
                    <tr><td colspan="8" class="p-10 text-center text-zinc-500">رویدادی پیدا نشد.</td></tr>
                @endforelse
                </tbody>
            </table></div>
            <div class="p-4 border-t border-zinc-800/50">{{ $events->links() }}</div>
        </div>
    @endif

    @if($section === 'nas')
        <div class="rounded-2xl border border-zinc-800/80 bg-zinc-950/40 overflow-hidden">
            <div class="px-5 py-3 border-b border-zinc-800/70 flex items-center justify-between">
                <h2 class="text-sm font-bold text-white">فعالیت NASهای موجود</h2>
                <a href="{{ route('admin.nas.list') }}" wire:navigate class="text-[10px] text-brand-300">مدیریت اصلی NAS</a>
            </div>
            <div class="overflow-x-auto"><table class="w-full text-[11px]">
                <thead class="bg-zinc-900/60 text-zinc-500"><tr><th class="text-right p-3">NAS</th><th class="text-right p-3">IP</th><th class="text-right p-3">وضعیت</th><th class="text-right p-3">Session فعال</th><th class="text-right p-3">آخرین Accounting</th><th class="text-right p-3">آخرین Session</th></tr></thead>
                <tbody>
                @forelse($nas as $row)
                    <tr class="border-t border-zinc-800/40">
                        <td class="p-3 font-bold text-zinc-100">{{ $row['name'] }}</td>
                        <td class="p-3 font-mono text-zinc-400">{{ $row['ipaddress'] }}</td>
                        <td class="p-3"><span class="px-2 py-0.5 rounded-full {{ $row['enabled'] ? 'bg-emerald-500/15 text-emerald-300' : 'bg-zinc-700/40 text-zinc-400' }}">{{ $row['enabled'] ? 'فعال' : 'غیرفعال' }}</span></td>
                        <td class="p-3 text-zinc-200">{{ number_format($row['active_sessions']) }}</td>
                        <td class="p-3 text-zinc-500">{{ $row['last_accounting'] ? \Carbon\Carbon::parse($row['last_accounting'])->format('Y-m-d H:i') : '-' }}</td>
                        <td class="p-3 text-zinc-500">{{ $row['last_session_start'] ? \Carbon\Carbon::parse($row['last_session_start'])->format('Y-m-d H:i') : '-' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="p-10 text-center text-zinc-500">NASای ثبت نشده است.</td></tr>
                @endforelse
                </tbody>
            </table></div>
        </div>
    @endif

    @if($section === 'policies')
        <div class="rounded-2xl border border-zinc-800/80 bg-zinc-950/40 overflow-hidden">
            <div class="px-5 py-3 border-b border-zinc-800/70 flex items-center justify-between"><h2 class="text-sm font-bold text-white">گروه‌های سرویس و Charge Rule</h2><a href="{{ route('admin.groups.list') }}" wire:navigate class="text-[10px] text-brand-300">مدیریت گروه‌ها</a></div>
            <div class="overflow-x-auto"><table class="w-full text-[11px]">
                <thead class="bg-zinc-900/60 text-zinc-500"><tr><th class="text-right p-3">گروه</th><th class="text-right p-3">نوع</th><th class="text-right p-3">مدت/حجم</th><th class="text-right p-3">Multi-Login</th><th class="text-right p-3">کاربران</th><th class="text-right p-3">Charge Rule</th><th class="text-right p-3">وضعیت</th></tr></thead>
                <tbody>
                @foreach($groups as $group)
                    @php $groupRules = $rules[$group->charge_id] ?? collect(); @endphp
                    <tr class="border-t border-zinc-800/40">
                        <td class="p-3 font-bold text-zinc-100">{{ $group->name }}</td>
                        <td class="p-3 text-zinc-400">{{ $group->group_type }}</td>
                        <td class="p-3 text-zinc-400">{{ $group->group_type === 'volume' ? number_format($group->group_volume) . ' GB' : ($group->expire_value . ' ' . $group->expire_type) }}</td>
                        <td class="p-3 text-zinc-300">{{ $group->multi_login }}</td>
                        <td class="p-3 text-zinc-300">{{ number_format($accountCounts[$group->id] ?? 0) }}</td>
                        <td class="p-3 text-zinc-500">
                            @forelse($groupRules as $rule)
                                <span class="inline-block m-0.5 px-2 py-0.5 rounded bg-zinc-800 text-[10px]">{{ $rule->rate_limit }}k · {{ $rule->start_at }}-{{ $rule->end_at }}</span>
                            @empty
                                -
                            @endforelse
                        </td>
                        <td class="p-3"><span class="px-2 py-0.5 rounded-full {{ $group->is_enabled ? 'bg-emerald-500/15 text-emerald-300' : 'bg-zinc-700/40 text-zinc-400' }}">{{ $group->is_enabled ? 'فعال' : 'غیرفعال' }}</span></td>
                    </tr>
                @endforeach
                </tbody>
            </table></div>
            <div class="p-4 border-t border-zinc-800/50">{{ $groups->links() }}</div>
        </div>
    @endif

    @if($section === 'multilogin')
        <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
            <div class="rounded-2xl border border-zinc-800/80 bg-zinc-950/40 p-4"><div class="text-[11px] text-zinc-500">Active Sessions</div><div class="text-2xl font-black text-white mt-1">{{ number_format($sessionCounts['active'] ?? 0) }}</div></div>
            <div class="rounded-2xl border border-zinc-800/80 bg-zinc-950/40 p-4"><div class="text-[11px] text-zinc-500">Reservations</div><div class="text-2xl font-black text-white mt-1">{{ number_format($sessionCounts['reservations'] ?? 0) }}</div></div>
            <div class="rounded-2xl border border-zinc-800/80 bg-zinc-950/40 p-4"><div class="text-[11px] text-zinc-500">Reconnect Policy</div><div class="text-sm font-bold text-white mt-2">{{ $config['reconnect_policy'] ?? '-' }} · {{ $config['reconnect_grace'] ?? '-' }}</div></div>
        </div>
        <div class="text-[11px] text-zinc-500">
            با سیاست <span class="font-mono">{{ $config['reconnect_policy'] ?? '-' }}</span>، هنگام پر شدن سقف، Sessionهایی که آخرین Interim آن‌ها قدیمی‌تر از
            <span class="font-mono">{{ $config['reconnect_kill_after'] ?? '-' }}</span> است با Disconnect-Request قطع و از دیتابیس/Redis حذف می‌شوند و همان Login دوباره بررسی می‌شود.
        </div>
        <div class="rounded-2xl border border-zinc-800/80 bg-zinc-950/40 overflow-hidden">
            <div class="px-5 py-3 border-b border-zinc-800/70"><h2 class="text-sm font-bold text-white">کاربران دارای بیش از یک Session</h2></div>
            <div class="overflow-x-auto"><table class="w-full text-[11px]"><thead class="bg-zinc-900/60 text-zinc-500"><tr><th class="text-right p-3">Username</th><th class="text-right p-3">Session فعال</th><th class="text-right p-3">حد مجاز</th><th class="text-right p-3">NASها</th><th class="text-right p-3">وضعیت</th><th class="text-right p-3">عملیات</th></tr></thead>
                <tbody>
                @forelse($rows as $row)
                    @php $limit = (int)($limits[$row->username] ?? 0); @endphp
                    <tr wire:key="ml-{{ $row->username }}" class="border-t border-zinc-800/40"><td class="p-3 font-bold text-zinc-100">{{ $row->username }}</td><td class="p-3 text-zinc-200">{{ $row->active }}</td><td class="p-3 text-zinc-400">{{ $limit ?: '-' }}</td><td class="p-3 text-zinc-400 font-mono text-[10px]">{{ $row->nas_list }}</td><td class="p-3"><span class="px-2 py-0.5 rounded-full {{ $limit && $row->active > $limit ? 'bg-rose-500/15 text-rose-300' : 'bg-amber-500/15 text-amber-300' }}">{{ $limit && $row->active > $limit ? 'بیش از سقف' : 'چند اتصال' }}</span></td>
                        <td class="p-3">
                            @can('radius.manage')
                                <div class="flex flex-col gap-1">
                                    @if(($config['coa_enabled'] ?? false))
                                        <button wire:click='killUserSessions(@js($row->username))'
                                                wire:confirm="همهٔ اتصال‌های این کاربر روی NAS قطع شوند؟ (Disconnect-Request)"
                                                class="px-2 py-1 rounded-lg bg-red-500/15 border border-red-500/30 text-red-300 text-[10px] font-bold hover:bg-red-500/25">
                                            قطع اتصال (Kill)
                                        </button>
                                    @endif
                                    <button wire:click='clearUserSessions(@js($row->username))'
                                            wire:confirm="همهٔ Sessionهای این کاربر در RADIUS پاک شوند؟ (تونل زنده قطع نمی‌شود)"
                                            class="px-2 py-1 rounded-lg bg-zinc-800/60 border border-zinc-700/60 text-zinc-300 text-[10px] font-bold hover:bg-zinc-700/60">
                                        پاک‌سازی رکورد
                                    </button>
                                </div>
                            @else
                                <span class="text-zinc-600">-</span>
                            @endcan
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="p-10 text-center text-zinc-500">کاربری با چند Session فعال پیدا نشد.</td></tr>
                @endforelse
                </tbody>
            </table></div>
            <div class="p-4 border-t border-zinc-800/50">{{ $rows->links() }}</div>
        </div>
    @endif

    @if(in_array($section, ['infrastructure', 'cache', 'workers', 'health', 'performance', 'configuration'], true))
        <div class="grid grid-cols-1 xl:grid-cols-3 gap-4">
            <div class="xl:col-span-2 rounded-2xl border border-zinc-800/80 bg-zinc-950/40 p-5">
                <h2 class="text-sm font-bold text-white mb-4">وضعیت اجزا</h2>
                <div class="grid grid-cols-2 md:grid-cols-3 gap-3 text-xs">
                    @foreach(['mysql' => 'MySQL', 'redis' => 'Redis', 'nas_cache' => 'NAS Cache'] as $key => $label)
                        <div class="rounded-xl bg-zinc-900/60 border border-zinc-800/60 p-3"><div class="text-zinc-500">{{ $label }}</div><div class="mt-1 font-bold {{ ($checks[$key] ?? '') === 'ok' ? 'text-emerald-300' : 'text-rose-300' }}">{{ $checks[$key] ?? 'unknown' }}</div></div>
                    @endforeach
                    <div class="rounded-xl bg-zinc-900/60 border border-zinc-800/60 p-3"><div class="text-zinc-500">Uptime</div><div class="mt-1 font-bold text-white">{{ number_format($status['uptime_seconds'] ?? 0) }}s</div></div>
                    <div class="rounded-xl bg-zinc-900/60 border border-zinc-800/60 p-3"><div class="text-zinc-500">Redis Memory</div><div class="mt-1 font-bold text-white">{{ $redis['used_memory_human'] ?? '-' }}</div></div>
                    <div class="rounded-xl bg-zinc-900/60 border border-zinc-800/60 p-3"><div class="text-zinc-500">Redis Clients</div><div class="mt-1 font-bold text-white">{{ number_format((int)($redis['connected_clients'] ?? 0)) }}</div></div>
                </div>
                <div class="mt-4 grid grid-cols-2 md:grid-cols-4 gap-3 text-xs">
                    <div class="rounded-xl bg-zinc-900/60 border border-zinc-800/60 p-3"><div class="text-zinc-500">Open Sessions</div><div class="font-bold text-white mt-1">{{ number_format($counters['open_sessions'] ?? 0) }}</div></div>
                    <div class="rounded-xl bg-zinc-900/60 border border-zinc-800/60 p-3"><div class="text-zinc-500">Accept Rate</div><div class="font-bold text-white mt-1">{{ ($counters['accept_rate'] ?? null) === null ? '-' : $counters['accept_rate'] . '%' }}</div></div>
                    <div class="rounded-xl bg-zinc-900/60 border border-zinc-800/60 p-3"><div class="text-zinc-500">Accounting 24h</div><div class="font-bold text-white mt-1">{{ number_format($counters['accounting_24h'] ?? 0) }}</div></div>
                    <div class="rounded-xl bg-zinc-900/60 border border-zinc-800/60 p-3"><div class="text-zinc-500">Stale</div><div class="font-bold text-white mt-1">{{ number_format($counters['stale_sessions'] ?? 0) }}</div></div>
                </div>
            </div>
            <div class="rounded-2xl border border-zinc-800/80 bg-zinc-950/40 p-5">
                <h2 class="text-sm font-bold text-white mb-3">اقدامات Cache</h2>
                @can('radius.manage')
                    <div class="space-y-2">
                        <button wire:click="clearResponseCache" wire:confirm="Response Cache پاک شود؟" class="w-full text-right rounded-xl bg-zinc-900/70 border border-zinc-800 p-3 text-xs text-zinc-300 hover:border-amber-500/40">پاک‌سازی Response Cache</button>
                        <button wire:click="invalidateAll" wire:confirm="Cache همه کاربران و NAS پاک شود؟" class="w-full text-right rounded-xl bg-rose-500/10 border border-rose-500/20 p-3 text-xs text-rose-300">Invalidate همه Cacheها</button>
                    </div>
                    <div class="mt-4 flex gap-2">
                        <input wire:model="invalidateUsername" placeholder="Username" class="flex-1 rounded-xl bg-zinc-900 border border-zinc-700/60 text-zinc-200 text-xs p-3">
                        <button wire:click="invalidateUser" class="px-3 py-2 bg-blue-600 text-white text-xs font-bold rounded-xl">پاک‌سازی کاربر</button>
                    </div>
                @endcan
                <div class="mt-4 text-[11px] text-zinc-500">Secretها و Admin Token هرگز نمایش داده نمی‌شوند.</div>
            </div>
        </div>
    @endif

    @if($section === 'workers')
        <div class="rounded-2xl border border-zinc-800/80 bg-zinc-950/40 overflow-hidden">
            <div class="px-5 py-3 border-b border-zinc-800/70"><h2 class="text-sm font-bold text-white">Worker Heartbeats</h2></div>
            <div class="overflow-x-auto"><table class="w-full text-[11px]"><thead class="bg-zinc-900/60 text-zinc-500"><tr><th class="text-right p-3">Instance</th><th class="text-right p-3">آخرین Heartbeat</th><th class="text-right p-3">TTL</th><th class="text-right p-3">وضعیت</th></tr></thead>
                <tbody>
                @forelse(($workers['heartbeats'] ?? []) as $worker)
                    <tr class="border-t border-zinc-800/40"><td class="p-3 font-mono text-zinc-200">{{ $worker['instance'] }}</td><td class="p-3 text-zinc-400">{{ $worker['timestamp'] ? \Carbon\Carbon::createFromTimestamp($worker['timestamp'])->format('Y-m-d H:i:s') : '-' }}</td><td class="p-3 text-zinc-400">{{ $worker['ttl_seconds'] }}s</td><td class="p-3"><span class="px-2 py-0.5 rounded-full bg-emerald-500/15 text-emerald-300">فعال</span></td></tr>
                @empty
                    <tr><td colspan="4" class="p-10 text-center text-zinc-500">Heartbeat فعالی ثبت نشده است.</td></tr>
                @endforelse
                </tbody>
            </table></div>
            <div class="p-4 text-[11px] text-zinc-500">Leader: <span class="font-mono">{{ $workers['leader'] ?? '-' }}</span></div>
        </div>
    @endif

    @if($section === 'configuration')
        <div class="rounded-2xl border border-zinc-800/80 bg-zinc-950/40 p-5">
            <h2 class="text-sm font-bold text-white mb-4">تنظیمات فعال (بدون Secret)</h2>
            <div class="grid grid-cols-1 md:grid-cols-2 gap-3 text-xs">
                @foreach([
                    'account_table' => 'Account Table',
                    'service_group' => 'Service Group',
                    'enforce_service_group' => 'Enforce Service Group',
                    'enforce_group_enabled' => 'Enforce Group Enabled',
                    'enforce_quota' => 'Enforce Quota',
                    'enforce_deleted' => 'Enforce Deleted',
                    'session_stale_after' => 'Session Stale After',
                    'reservation_ttl' => 'Reservation TTL',
                    'response_cache_ttl' => 'Response Cache TTL',
                    'reconnect_policy' => 'Reconnect Policy',
                    'reconnect_grace' => 'Reconnect Grace',
                    'reconnect_kill_after' => 'Reconnect Kill After',
                    'reconnect_kill_timeout' => 'Reconnect Kill Timeout',
                    'enforce_message_authenticator' => 'Enforce Message-Authenticator',
                    'coa_enabled' => 'CoA / Disconnect',
                    'coa_port' => 'CoA Port',
                ] as $key => $label)
                    <div class="flex items-center justify-between rounded-xl bg-zinc-900/60 border border-zinc-800/60 p-3">
                        <span class="text-zinc-500">{{ $label }}</span>
                        <span class="font-mono text-zinc-200">{{ is_bool($config[$key] ?? null) ? (($config[$key]) ? 'true' : 'false') : ($config[$key] ?? '-') }}</span>
                    </div>
                @endforeach
            </div>
            <div class="mt-4 p-3 rounded-xl bg-amber-500/10 border border-amber-500/20 text-amber-200 text-[11px]">
                تغییرات حساس باید از فایل Environment و با تأیید مدیر انجام شود؛ این صفحه فقط وضعیت فعال را نمایش می‌دهد. Admin Token و Secretها Mask شده‌اند.
            </div>
        </div>
    @endif

    @if($section === 'audit')
        <div class="rounded-2xl border border-zinc-800/80 bg-zinc-950/40 p-4">
            <input wire:model.live.debounce.400ms="search" placeholder="جستجوی Action" class="w-full rounded-xl bg-zinc-900 border border-zinc-700/60 text-zinc-200 text-xs p-3">
        </div>
        <div class="rounded-2xl border border-zinc-800/80 bg-zinc-950/40 overflow-hidden">
            <div class="overflow-x-auto"><table class="w-full text-[11px]"><thead class="bg-zinc-900/60 text-zinc-500"><tr><th class="text-right p-3">مدیر</th><th class="text-right p-3">عملیات</th><th class="text-right p-3">Entity</th><th class="text-right p-3">IP</th><th class="text-right p-3">زمان</th></tr></thead>
                <tbody>
                @forelse($logs as $log)
                    <tr class="border-t border-zinc-800/40"><td class="p-3 text-zinc-300">{{ $log->user?->name ?? 'سیستم' }}</td><td class="p-3 font-mono text-zinc-200">{{ $log->action }}</td><td class="p-3 text-zinc-500">{{ $log->entity }}</td><td class="p-3 font-mono text-zinc-500">{{ $log->ip }}</td><td class="p-3 text-zinc-500">{{ $log->created_at?->format('Y-m-d H:i:s') }}</td></tr>
                @empty
                    <tr><td colspan="5" class="p-10 text-center text-zinc-500">Audit Logی ثبت نشده است.</td></tr>
                @endforelse
                </tbody>
            </table></div>
            <div class="p-4 border-t border-zinc-800/50">{{ $logs->links() }}</div>
        </div>
    @endif
</div>
