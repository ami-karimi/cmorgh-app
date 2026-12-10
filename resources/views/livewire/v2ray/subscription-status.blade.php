<div class="container mx-auto px-4 sm:px-6 py-8 sm:py-12 max-w-3xl" dir="rtl">
    <div class="bg-zinc-900/80 border border-zinc-800 rounded-[2rem] overflow-hidden shadow-2xl">
        <div class="p-6 sm:p-8 border-b border-zinc-800/80 bg-gradient-to-l from-brand-500/10 to-transparent">
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                <div>
                    <p class="text-[10px] font-bold text-zinc-500 uppercase tracking-widest mb-1">وضعیت اشتراک V2Ray</p>
                    <h1 class="text-xl sm:text-2xl font-black text-white">{{ $state['service_name'] }}</h1>
                    <p class="text-[11px] text-zinc-400 mt-1">
                        @if($state['server_name']) سرور: {{ $state['server_name'] }} @endif
                        @if($state['protocol']) • {{ strtoupper($state['protocol']) }} @endif
                    </p>
                </div>
                <div class="flex items-center gap-2">
                    @php
                        $badge = match($state['status']) {
                            'active' => 'bg-emerald-500/10 text-emerald-400 border-emerald-500/20',
                            'expired', 'exhausted' => 'bg-rose-500/10 text-rose-400 border-rose-500/20',
                            'disabled' => 'bg-zinc-800 text-zinc-400 border-zinc-700',
                            default => 'bg-amber-500/10 text-amber-400 border-amber-500/20',
                        };
                    @endphp
                    <span class="px-3 py-1.5 rounded-xl text-xs font-black border {{ $badge }}">{{ $state['status_label'] }}</span>
                    @if($state['is_online'])
                        <span class="px-3 py-1.5 rounded-xl text-xs font-bold bg-emerald-500/10 text-emerald-400 border border-emerald-500/20">آنلاین</span>
                    @endif
                </div>
            </div>
        </div>

        <div class="p-6 sm:p-8 space-y-6">
            {{-- Traffic --}}
            <div>
                <div class="flex items-center justify-between mb-2">
                    <span class="text-xs font-bold text-zinc-300">حجم اشتراک</span>
                    <span class="text-[11px] text-zinc-400" dir="ltr">{{ $state['used_label'] }} / {{ $state['total_label'] }}</span>
                </div>
                <div class="h-2.5 bg-zinc-800 rounded-full overflow-hidden">
                    <div class="h-full rounded-full {{ $state['used_percent'] >= 90 ? 'bg-rose-500' : ($state['used_percent'] >= 70 ? 'bg-amber-500' : 'bg-emerald-500') }}" style="width: {{ min(100, max(2, $state['used_percent'])) }}%"></div>
                </div>
                <div class="flex flex-wrap justify-between gap-2 mt-2 text-[11px] text-zinc-500">
                    <span>مصرف‌شده: {{ $state['used_label'] }} ({{ $state['used_percent'] }}٪)</span>
                    <span>باقی‌مانده: {{ $state['remaining_label'] }} ({{ $state['remaining_percent'] }}٪)</span>
                </div>
            </div>

            {{-- Uplink / downlink --}}
            <div class="grid grid-cols-2 gap-3">
                <div class="rounded-2xl border border-zinc-800 bg-zinc-950 p-4">
                    <p class="text-[10px] text-zinc-500 mb-1">آپلود</p>
                    <p class="text-sm font-black text-white" dir="ltr">{{ $state['upload_label'] }}</p>
                </div>
                <div class="rounded-2xl border border-zinc-800 bg-zinc-950 p-4">
                    <p class="text-[10px] text-zinc-500 mb-1">دانلود</p>
                    <p class="text-sm font-black text-white" dir="ltr">{{ $state['download_label'] }}</p>
                </div>
            </div>

            {{-- Time --}}
            <div>
                <div class="flex items-center justify-between mb-2">
                    <span class="text-xs font-bold text-zinc-300">زمان اشتراک</span>
                    <span class="text-[11px] text-zinc-400">{{ $state['no_expiry'] ? 'بدون محدودیت زمانی' : $state['days_left_label'] . ' باقی‌مانده' }}</span>
                </div>
                @if(!$state['no_expiry'])
                    <div class="h-2.5 bg-zinc-800 rounded-full overflow-hidden">
                        <div class="h-full rounded-full {{ $state['time_percent'] >= 90 ? 'bg-rose-500' : ($state['time_percent'] >= 70 ? 'bg-amber-500' : 'bg-brand-500') }}" style="width: {{ min(100, max(2, $state['time_percent'])) }}%"></div>
                    </div>
                @endif
                <div class="grid grid-cols-2 gap-3 mt-3 text-[11px]">
                    <div class="rounded-xl border border-zinc-800 bg-zinc-950 p-3">
                        <p class="text-zinc-500">شروع</p>
                        <p class="text-zinc-200 font-bold mt-1">{{ $state['started_at'] ? \Morilog\Jalali\Jalalian::forge($state['started_at'])->format('Y/m/d H:i') : '—' }}</p>
                    </div>
                    <div class="rounded-xl border border-zinc-800 bg-zinc-950 p-3">
                        <p class="text-zinc-500">انقضا</p>
                        <p class="text-zinc-200 font-bold mt-1">{{ $state['expires_at'] ? \Morilog\Jalali\Jalalian::forge($state['expires_at'])->format('Y/m/d H:i') : 'بدون انقضا' }}</p>
                    </div>
                </div>
            </div>

            <div class="flex flex-col sm:flex-row gap-3 pt-2">
                <button wire:click="refreshState" class="flex-1 py-3 rounded-xl bg-brand-600 hover:bg-brand-500 text-white text-xs font-black transition">به‌روزرسانی وضعیت</button>
                <p class="text-[10px] text-zinc-500 leading-5 flex-1">
                    این صفحه فقط وضعیت مصرف و اعتبار را نشان می‌دهد؛ کانفیگ‌ها از طریق لینک Subscription در کلاینت شما به‌روز می‌شوند.
                </p>
            </div>
        </div>
    </div>

    <p class="text-center text-[10px] text-zinc-600 mt-6">اطلاعات از سرویس‌دهی واقعی و آخرین همگام‌سازی با پنل محاسبه شده است.</p>
</div>
