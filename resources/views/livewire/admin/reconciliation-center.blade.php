@php
    $latestRun = $stats["latest_run"] ?? null;
    $inProgress = $latestRun && in_array($latestRun->status->value, ["pending", "running"], true);
    $messageIcon = $messageType === "error" ? "alert" : ($messageType === "warning" ? "alert" : "check");
    $stateClass = function (?string $state) {
        $value = strtoupper((string) $state);
        return match (true) {
            str_contains($value, "ACTIVE"), str_contains($value, "ENABLED"), $value === "OK" => "border-emerald-500/30 bg-emerald-500/10 text-emerald-300",
            str_contains($value, "DISABLED") => "border-zinc-600 bg-zinc-800/60 text-zinc-300",
            str_contains($value, "MISSING"), str_contains($value, "ORPHAN"), str_contains($value, "CONFLICT") => "border-rose-500/30 bg-rose-500/10 text-rose-300",
            str_contains($value, "EXPIRED"), str_contains($value, "QUOTA") => "border-amber-500/30 bg-amber-500/10 text-amber-300",
            default => "border-sky-500/30 bg-sky-500/10 text-sky-300",
        };
    };
    $cards = [
        ["label" => "سرورهای بررسی‌شده", "value" => number_format($stats["servers_checked"]), "hint" => $stats["servers_failed"] ? $stats["servers_failed"] . " سرور با خطا" : "همه پاسخ دادند", "tone" => $stats["servers_failed"] ? "text-amber-300" : "text-white"],
        ["label" => "Peerهای دیتابیس", "value" => number_format($stats["db_peers"]), "hint" => "رکوردهای wireguard_users", "tone" => "text-white"],
        ["label" => "Peerهای سرورها", "value" => number_format($stats["server_peers"]), "hint" => "آخرین بررسی موفق", "tone" => "text-white"],
        ["label" => "کل مغایرت‌ها", "value" => number_format($stats["total_issues"]), "hint" => "حل‌نشده و در حال بررسی", "tone" => "text-white"],
        ["label" => "مغایرت‌های بحرانی", "value" => number_format($stats["critical_issues"]), "hint" => "نیازمند اقدام فوری", "tone" => "text-rose-300"],
        ["label" => "نیازمند بررسی", "value" => number_format($stats["needs_review"]), "hint" => "در حال بررسی یا علامت‌خورده", "tone" => "text-amber-300"],
        ["label" => "قابل اصلاح خودکار", "value" => number_format($stats["auto_fixable"]), "hint" => "دارای Action معتبر", "tone" => "text-emerald-300"],
        ["label" => "آخرین بررسی", "value" => $stats["last_checked_at"] ? recon_jalali($stats["last_checked_at"], "H:i") : "—", "hint" => $stats["last_checked_at"] ? recon_jalali($stats["last_checked_at"], "Y/m/d") : "هنوز بررسی‌ای ثبت نشده", "tone" => "text-white"],
    ];
@endphp

<div class="space-y-6" dir="rtl" @if($inProgress || $activeRun) wire:poll.4s @endif>
    <div class="flex flex-col xl:flex-row xl:items-end justify-between gap-4">
        <div>
            <span class="text-xs font-bold text-brand-400">System Reconciliation &amp; Cleanup Center</span>
            <h1 class="text-2xl sm:text-3xl font-black text-white mt-2">بررسی مغایرت‌ها <span class="text-zinc-500 text-lg font-bold">| Reconciliation Center</span></h1>
            <p class="text-sm text-zinc-400 mt-2 max-w-3xl leading-7">مقایسه دوطرفه دیتابیس و Peerهای واقعی WireGuard با شناسایی ترکیبی Public Key، IP و سرور؛ هیچ Peer ناشناسی بدون تطبیق کامل حذف نمی‌شود.</p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <button type="button" wire:click="runScan" wire:loading.attr="disabled" class="ui-button gap-2"><x-ui.icon name="refresh" class="w-4 h-4" /><span wire:loading.remove wire:target="runScan">اجرای بررسی همه سرورها</span><span wire:loading wire:target="runScan">در حال ایجاد...</span></button>
            <a href="{{ route("admin.reconciliation.settings") }}" wire:navigate class="ui-button ui-button-secondary gap-2"><x-ui.icon name="sliders" class="w-4 h-4" /> تنظیمات</a>
            <a href="{{ $exportUrl }}" class="ui-button ui-button-secondary gap-2"><x-ui.icon name="download" class="w-4 h-4" /> خروجی CSV</a>
        </div>
    </div>

    @if($message)
        <div class="rounded-xl border px-4 py-3 text-sm flex items-start gap-3 {{ $messageType === "error" ? "border-rose-500/30 bg-rose-500/10 text-rose-200" : ($messageType === "warning" ? "border-amber-500/30 bg-amber-500/10 text-amber-200" : "border-emerald-500/30 bg-emerald-500/10 text-emerald-200") }}">
            <x-ui.icon :name="$messageIcon" class="w-4 h-4 mt-0.5 shrink-0" />
            <span class="leading-6">{{ $message }}</span>
            <button type="button" wire:click="clearMessage" class="mr-auto opacity-70 hover:opacity-100"><x-ui.icon name="close" class="w-4 h-4" /></button>
        </div>
    @endif

    <div class="grid grid-cols-2 lg:grid-cols-4 gap-3">
        @foreach($cards as $card)
            <div class="rounded-2xl border border-zinc-800 bg-zinc-900/70 p-4 shadow-lg">
                <div class="text-[11px] font-bold text-zinc-500">{{ $card["label"] }}</div>
                <div class="font-mono-digit text-2xl font-black mt-2 {{ $card["tone"] }}">{{ $card["value"] }}</div>
                <div class="text-[10px] text-zinc-600 mt-1 leading-5">{{ $card["hint"] }}</div>
            </div>
        @endforeach
    </div>

    @if($inProgress)
        <div class="rounded-2xl border border-sky-500/30 bg-sky-500/5 p-5">
            <div class="flex flex-wrap items-center justify-between gap-3"><div class="flex items-center gap-3"><span class="w-3 h-3 rounded-full bg-sky-400 animate-pulse"></span><b class="text-white text-sm">بررسی در حال اجراست</b><span class="text-xs text-zinc-400">Run #{{ $latestRun->id }}</span></div><span class="font-mono-digit text-sm font-bold text-sky-300">{{ $latestRun->progressPercent() }}%</span></div>
            <div class="mt-3 h-2 rounded-full bg-zinc-800 overflow-hidden"><div class="h-full bg-gradient-to-l from-sky-500 to-brand-500 transition-all" style="width: {{ $latestRun->progressPercent() }}%"></div></div>
            <div class="mt-2 text-[11px] text-zinc-500">{{ $latestRun->processed_servers }} از {{ $latestRun->total_servers }} سرور — این صفحه خودکار به‌روزرسانی می‌شود.</div>
        </div>
    @elseif($latestRun && $latestRun->errors)
        <details class="rounded-2xl border border-amber-500/20 bg-amber-500/5 p-4 text-xs text-amber-200"><summary class="font-bold cursor-pointer">خطاهای آخرین اجرا ({{ count($latestRun->errors) }})</summary><ul class="mt-3 space-y-1 list-disc pr-5">@foreach($latestRun->errors as $error)<li>{{ $error["message"] ?? "" }}</li>@endforeach</ul></details>
    @endif

    <div class="flex items-center gap-2 border-b border-zinc-800 pb-3">
        <button type="button" wire:click="setTab(&quot;issues&quot;)" class="px-4 py-2 rounded-xl text-sm font-bold {{ $tab === "issues" ? "bg-brand-500 text-white" : "bg-zinc-900 text-zinc-400 hover:text-white" }}">مغایرت‌ها <span class="text-[10px] opacity-70">({{ number_format($stats["total_issues"]) }})</span></button>
        <button type="button" wire:click="setTab(&quot;runs&quot;)" class="px-4 py-2 rounded-xl text-sm font-bold {{ $tab === "runs" ? "bg-brand-500 text-white" : "bg-zinc-900 text-zinc-400 hover:text-white" }}">تاریخچه اجراها</button>
        <span class="mr-auto text-[11px] text-zinc-600 hidden sm:block">شناسایی بر اساس Public Key و IP، نه نام کاربری</span>
    </div>

    @if($tab === "issues")
        <div class="rounded-2xl border border-zinc-800 bg-zinc-900/60 p-4 sm:p-5">
            <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-6 gap-3">
                <div class="xl:col-span-2"><label class="block text-[11px] font-bold text-zinc-400 mb-2">جستجو (کاربر، یوزرنیم، IP یا Public Key)</label><input type="text" wire:model.live.debounce.400ms="search" placeholder="نام، شماره، یوزرنیم، IP..." class="w-full bg-zinc-950 border border-zinc-800 rounded-xl text-sm text-zinc-200 px-3"></div>
                <div><label class="block text-[11px] font-bold text-zinc-400 mb-2">سرور</label><select wire:model.live="serverId" class="w-full bg-zinc-950 border border-zinc-800 rounded-xl text-sm text-zinc-200 px-3"><option value="">همه سرورها</option>@foreach($servers as $server)<option value="{{ $server->id }}">{{ $server->name }}</option>@endforeach</select></div>
                <div><label class="block text-[11px] font-bold text-zinc-400 mb-2">نوع مغایرت</label><select wire:model.live="issueType" class="w-full bg-zinc-950 border border-zinc-800 rounded-xl text-sm text-zinc-200 px-3"><option value="">همه انواع</option>@foreach($issueTypes as $value => $label)<option value="{{ $value }}">{{ $label }}</option>@endforeach</select></div>
                <div><label class="block text-[11px] font-bold text-zinc-400 mb-2">شدت</label><select wire:model.live="severity" class="w-full bg-zinc-950 border border-zinc-800 rounded-xl text-sm text-zinc-200 px-3"><option value="">همه شدت‌ها</option>@foreach($severities as $value => $label)<option value="{{ $value }}">{{ $label }}</option>@endforeach</select></div>
                <div><label class="block text-[11px] font-bold text-zinc-400 mb-2">وضعیت بررسی</label><select wire:model.live="status" class="w-full bg-zinc-950 border border-zinc-800 rounded-xl text-sm text-zinc-200 px-3"><option value="unresolved">فقط حل‌نشده‌ها</option><option value="all">همه</option>@foreach($issueStatuses as $value => $label)<option value="{{ $value }}">{{ $label }}</option>@endforeach</select></div>
                <div><label class="block text-[11px] font-bold text-zinc-400 mb-2">از تاریخ</label><input type="date" dir="ltr" wire:model.live="from" class="w-full bg-zinc-950 border border-zinc-800 rounded-xl text-sm text-zinc-200 px-3"></div>
                <div><label class="block text-[11px] font-bold text-zinc-400 mb-2">تا تاریخ</label><input type="date" dir="ltr" wire:model.live="to" class="w-full bg-zinc-950 border border-zinc-800 rounded-xl text-sm text-zinc-200 px-3"></div>
                <label class="flex items-center gap-2 text-xs text-zinc-300 bg-zinc-950/60 border border-zinc-800 rounded-xl px-3 py-2.5 mt-5 sm:mt-0"><input type="checkbox" wire:model.live="fixableOnly" class="rounded border-zinc-700 bg-zinc-950 text-brand-600"> فقط قابل اصلاح</label>
                <div class="flex items-end"><button type="button" wire:click="resetFilters" class="ui-button ui-button-secondary w-full">حذف فیلترها</button></div>
                <div class="flex items-end"><a href="{{ $exportUrl }}" class="ui-button ui-button-secondary w-full gap-2"><x-ui.icon name="download" class="w-4 h-4" /> CSV</a></div>
            </div>
            @if($serverId)
                <div class="mt-3 flex items-center gap-2"><span class="text-[11px] text-zinc-500">بررسی مستقل سرور انتخاب‌شده:</span><button type="button" wire:click="runServerScan({{ $serverId }})" class="ui-button ui-button-secondary !min-h-9 !text-[11px]">اجرای بررسی این سرور</button></div>
            @endif
        </div>

        @if(count($selected) > 0)
            <div class="rounded-2xl border border-brand-500/30 bg-brand-500/5 p-4 space-y-3">
                <div class="flex flex-col lg:flex-row lg:items-center gap-3">
                    <div class="text-sm font-bold text-brand-200 whitespace-nowrap">{{ count($selected) }} مورد انتخاب شده</div>
                    <select wire:model.live="bulkAction" class="bg-zinc-950 border border-zinc-700 rounded-xl text-xs text-zinc-200 px-3 py-2.5 min-w-56"><option value="">عملیات گروهی...</option>@foreach($bulkActions as $value => $label)<option value="{{ $value }}">{{ $label }}</option>@endforeach</select>
                    <label class="flex items-center gap-2 text-xs text-zinc-300"><input type="checkbox" wire:model.live="bulkDryRun" class="rounded border-zinc-700 bg-zinc-950 text-brand-600"> Dry Run</label>
                    <button type="button" wire:click="runBulk" class="ui-button text-xs">{{ $bulkConfirm ? "تأیید و اجرا" : "اجرای عملیات" }}</button>
                    <button type="button" wire:click="clearSelection" class="text-xs text-zinc-400 hover:text-white">لغو انتخاب</button>
                    <button type="button" wire:click="selectAllVisible" class="mr-auto text-[11px] text-zinc-500 hover:text-brand-300">انتخاب همه صفحه</button>
                </div>
                @if($bulkConfirm)<div class="rounded-xl border border-rose-500/30 bg-rose-500/10 px-4 py-3 text-xs text-rose-200 leading-6">عملیات انتخاب‌شده حساس است. برای اجرای نهایی دوباره روی «تأیید و اجرا» بزنید.</div>@endif
                @if($bulkResults)
                    <div class="rounded-xl border border-zinc-800 bg-zinc-950/60 overflow-x-auto"><table class="w-full text-right text-xs"><thead class="bg-zinc-900 text-zinc-400"><tr><th class="p-2">مغایرت</th><th class="p-2">سرور</th><th class="p-2">نتیجه</th><th class="p-2">پیام</th></tr></thead><tbody>
                    @foreach($bulkResults["items"] as $row)<tr class="border-t border-zinc-800/70"><td class="p-2">{{ $row["issue"] ?? "#" . $row["id"] }}</td><td class="p-2">{{ $row["server"] ?? "—" }}</td><td class="p-2 {{ $row["ok"] ? "text-emerald-300" : "text-rose-300" }}">{{ $row["ok"] ? "موفق" : "ناموفق" }}</td><td class="p-2 text-zinc-400">{{ $row["message"] }}</td></tr>@endforeach
                    </tbody></table></div>
                @endif
            </div>
        @endif

        <div class="hidden lg:block rounded-2xl border border-zinc-800 bg-zinc-900/60 overflow-hidden">
            <div class="overflow-x-auto"><table class="w-full text-right border-collapse"><thead><tr class="bg-zinc-950/80 border-b border-zinc-800 text-zinc-400 text-[11px] font-bold">
                <th class="p-4 w-10"><input type="checkbox" class="rounded border-zinc-700 bg-zinc-950 text-brand-600" aria-label="انتخاب همه"></th><th class="p-4">سرویس / سرور</th><th class="p-4">کاربر</th><th class="p-4">مغایرت</th><th class="p-4">دیتابیس ↔ سرور</th><th class="p-4">شدت</th><th class="p-4">شناسایی / Handshake</th><th class="p-4">عملیات</th>
            </tr></thead><tbody class="divide-y divide-zinc-800/70 text-sm">
            @forelse($issues as $issue)
                <tr class="hover:bg-zinc-800/20 transition-colors align-top">
                    <td class="p-4"><input type="checkbox" wire:model.live="selected" value="{{ $issue->id }}" class="rounded border-zinc-700 bg-zinc-950 text-brand-600"></td>
                    <td class="p-4"><div class="text-[11px] font-bold text-brand-300">WireGuard</div><div class="text-xs font-bold text-zinc-200 mt-1">{{ $issue->server?->name ?? "سرور #" . $issue->server_id }}</div><div class="text-[10px] text-zinc-600 mt-0.5">#{{ $issue->id }} · {{ $issue->protocol }}</div></td>
                    <td class="p-4">@if($issue->owner)<div class="text-xs font-bold text-zinc-200">{{ $issue->owner->name }}</div><div class="text-[10px] text-zinc-500 mt-1">{{ $issue->account?->username ?: "—" }}</div>@elseif($issue->account)<div class="text-xs font-bold text-zinc-200">{{ $issue->account->username ?: "اکانت #" . $issue->account_id }}</div><div class="text-[10px] text-amber-400 mt-1">بدون مالک مشخص</div>@else<div class="text-xs font-bold text-rose-300">بدون رکورد دیتابیس</div><div class="text-[10px] text-zinc-500 mt-1">{{ $issue->peer_ip ?: "—" }}</div>@endif</td>
                    <td class="p-4 max-w-64"><div class="text-xs font-bold text-white">{{ $issue->issue_type->label() }}</div><div dir="ltr" class="text-[9px] text-zinc-500 mt-1 font-mono-digit">{{ $issue->issue_type->value }}</div><div class="text-[10px] text-zinc-500 mt-1 leading-5">{{ $issue->summary }}</div></td>
                    <td class="p-4"><div class="flex flex-wrap items-center gap-1.5"><span class="px-2 py-1 rounded-lg border text-[10px] font-bold {{ $stateClass($issue->db_state) }}">DB: {{ $issue->db_state ?: "—" }}</span><x-ui.icon name="arrow" class="w-3 h-3 text-zinc-600" /><span class="px-2 py-1 rounded-lg border text-[10px] font-bold {{ $stateClass($issue->server_state) }}">Server: {{ $issue->server_state ?: "—" }}</span></div></td>
                    <td class="p-4"><span class="px-2 py-1 rounded-lg border text-[10px] font-bold {{ $issue->severity->badgeClass() }}">{{ $issue->severity->label() }}</span></td>
                    <td class="p-4"><div class="text-[10px] text-zinc-300">{{ recon_jalali($issue->last_detected_at) }}</div><div class="text-[10px] text-zinc-500 mt-1">{{ $issue->last_handshake_at ? "Handshake: " . recon_jalali($issue->last_handshake_at) : "Handshake: —" }}</div></td>
                    <td class="p-4"><div class="flex items-center gap-1.5"><button type="button" wire:click="openIssue({{ $issue->id }})" class="ui-icon-button !w-9 !h-9" title="جزئیات"><x-ui.icon name="eye" class="w-4 h-4" /></button>@if($issue->status->value === "ignored")<button type="button" wire:click="restoreIssue({{ $issue->id }})" class="text-[10px] font-bold text-emerald-300">بازگردانی</button>@elseif($issue->isOpen())<button type="button" wire:click="requestAction({{ $issue->id }}, &quot;{{ $issue->issue_type->recommendedAction()->value }}&quot;)" class="text-[10px] font-bold text-brand-300">{{ $issue->issue_type->recommendedAction()->label() }}</button>@endif</div></td>
                </tr>
            @empty
                <tr><td colspan="8" class="p-10 text-center text-sm text-zinc-500">مغایرتی با این فیلترها پیدا نشد. با اجرای بررسی، داده‌ها به‌روزرسانی می‌شوند.</td></tr>
            @endforelse
            </tbody></table></div>
            <div class="p-4 border-t border-zinc-800">{{ $issues->links() }}</div>
        </div>

        <div class="lg:hidden space-y-3">
            @forelse($issues as $issue)
                <div class="rounded-2xl border border-zinc-800 bg-zinc-900/70 p-4"><div class="flex items-start gap-2"><input type="checkbox" wire:model.live="selected" value="{{ $issue->id }}" class="mt-1 rounded border-zinc-700 bg-zinc-950 text-brand-600"><div class="flex-1"><div class="flex items-start justify-between gap-2"><div><div class="text-xs font-bold text-brand-300">{{ $issue->server?->name }}</div><div class="text-[10px] text-zinc-500">{{ $issue->owner?->name ?? $issue->account?->username ?? "بدون مالک" }}</div></div><span class="px-2 py-1 rounded-lg border text-[10px] font-bold {{ $issue->severity->badgeClass() }}">{{ $issue->severity->label() }}</span></div><div class="mt-2 text-sm font-bold text-white">{{ $issue->issue_type->label() }}</div><div class="flex flex-wrap items-center gap-1.5 mt-2"><span class="px-2 py-1 rounded-lg border text-[10px] {{ $stateClass($issue->db_state) }}">DB: {{ $issue->db_state ?: "—" }}</span><x-ui.icon name="arrow" class="w-3 h-3 text-zinc-600" /><span class="px-2 py-1 rounded-lg border text-[10px] {{ $stateClass($issue->server_state) }}">Server: {{ $issue->server_state ?: "—" }}</span></div><div class="flex items-center justify-between mt-3 gap-2"><span class="text-[10px] text-zinc-500">{{ recon_jalali($issue->last_detected_at) }}</span><button type="button" wire:click="openIssue({{ $issue->id }})" class="ui-button ui-button-secondary !min-h-9 !text-[11px]">جزئیات</button></div></div></div></div>
            @empty
                <div class="p-8 text-center text-sm text-zinc-500 border border-zinc-800 rounded-2xl">مغایرتی پیدا نشد.</div>
            @endforelse
            <div>{{ $issues->links() }}</div>
        </div>
    @else
        <div class="rounded-2xl border border-zinc-800 bg-zinc-900/60 overflow-hidden"><div class="overflow-x-auto"><table class="w-full text-right border-collapse text-sm"><thead><tr class="bg-zinc-950/80 border-b border-zinc-800 text-zinc-400 text-[11px] font-bold"><th class="p-4">Run</th><th class="p-4">نوع</th><th class="p-4">وضعیت</th><th class="p-4">پیشرفت</th><th class="p-4">آمار</th><th class="p-4">زمان</th></tr></thead><tbody class="divide-y divide-zinc-800/70">
        @forelse($runs as $run)
            <tr class="align-top hover:bg-zinc-800/20"><td class="p-4"><div class="font-mono-digit text-xs text-zinc-200">#{{ $run->id }}</div><div class="text-[10px] text-zinc-500">{{ $run->trigger }}</div></td><td class="p-4 text-xs text-zinc-300">{{ $run->type->label() }}</td><td class="p-4"><span class="px-2 py-1 rounded-lg border text-[10px] font-bold {{ $run->status->badgeClass() }}">{{ $run->status->label() }}</span></td><td class="p-4 min-w-32"><div class="h-1.5 rounded-full bg-zinc-800 overflow-hidden"><div class="h-full bg-brand-500" style="width: {{ $run->progressPercent() }}%"></div></div><div class="text-[10px] text-zinc-500 mt-1">{{ $run->progressPercent() }}% — {{ $run->processed_servers }}/{{ $run->total_servers }} سرور</div></td><td class="p-4 text-[10px] text-zinc-400 leading-5"><div>دیتابیس: {{ number_format($run->stat("db_peers")) }} · سرور: {{ number_format($run->stat("server_peers")) }}</div><div>مغایرت: {{ number_format($run->stat("issues_found")) }} · جدید: {{ number_format($run->stat("new_issues")) }} · رفع‌شده: {{ number_format($run->stat("resolved_issues")) }}</div>@if($run->errors)<div class="text-rose-300">خطاها: {{ count($run->errors) }}</div>@endif<div class="{{ $run->stat("servers_failed") ? "text-rose-300" : "text-emerald-300" }}">موفق: {{ $run->stat("servers_ok") }} · ناموفق: {{ $run->stat("servers_failed") }}</div></td><td class="p-4 text-[10px] text-zinc-400"><div>شروع: {{ recon_jalali($run->started_at) }}</div><div>پایان: {{ recon_jalali($run->finished_at) }}</div>@if($run->duration_ms)<div>{{ number_format($run->duration_ms / 1000, 1) }} ثانیه</div>@endif</td></tr>
        @empty
            <tr><td colspan="6" class="p-10 text-center text-sm text-zinc-500">هنوز اجرایی ثبت نشده است.</td></tr>
        @endforelse
        </tbody></table></div></div>
        @if($latestScans->count())
            <div class="rounded-2xl border border-zinc-800 bg-zinc-900/60 p-4">
                <div class="text-xs font-bold text-zinc-300 mb-3">وضعیت Probe سرورها در آخرین بررسی</div>
                <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-3 gap-2">
                    @foreach($latestScans as $scan)
                        <div class="rounded-xl border border-zinc-800 bg-zinc-950/60 p-3 text-[10px]">
                            <div class="flex items-center justify-between gap-2"><b class="text-zinc-200">{{ $scan->server?->name ?? "سرور #" . $scan->server_id }}</b><span class="px-1.5 py-0.5 rounded border {{ $scan->status->value === "ok" ? "border-emerald-500/30 bg-emerald-500/10 text-emerald-300" : "border-rose-500/30 bg-rose-500/10 text-rose-300" }}">{{ $scan->status->label() }}</span></div>
                            <div class="mt-1 text-zinc-500">Peer سرور: {{ number_format($scan->peers_count) }} · دیتابیس: {{ number_format($scan->db_peers_count) }} · یافته: {{ number_format($scan->issues_found) }}</div>
                            @if($scan->error_message)<div class="mt-1 text-rose-300 leading-5">{{ $scan->error_message }}</div>@endif
                        </div>
                    @endforeach
                </div>
            </div>
        @endif
    @endif

    @if($selectedIssue)
        <div class="fixed inset-0 z-[100]" role="dialog" aria-modal="true"><div class="absolute inset-0 bg-zinc-950/80 backdrop-blur-sm" wire:click="closeDrawer"></div><aside class="absolute inset-y-0 left-0 w-full max-w-2xl bg-zinc-950 border-r border-zinc-800 shadow-2xl flex flex-col">
            <header class="p-5 border-b border-zinc-800 flex items-start justify-between gap-3"><div><div class="text-[11px] font-bold text-brand-400">جزئیات مغایرت #{{ $selectedIssue->id }}</div><h2 class="text-lg font-black text-white mt-1">{{ $selectedIssue->issue_type->label() }}</h2><p class="text-xs text-zinc-500 mt-1">{{ $selectedIssue->server?->name }} · {{ $selectedIssue->owner?->name ?? $selectedIssue->account?->username ?? "بدون مالک" }}</p></div><button type="button" wire:click="closeDrawer" class="ui-icon-button" aria-label="بستن"><x-ui.icon name="close" class="w-4 h-4" /></button></header>
            <div class="p-5 space-y-5 overflow-y-auto">
                @if($message)<div class="rounded-xl border px-4 py-3 text-xs leading-6 {{ $messageType === "error" ? "border-rose-500/30 bg-rose-500/10 text-rose-200" : "border-emerald-500/30 bg-emerald-500/10 text-emerald-200" }}">{{ $message }}</div>@endif
                <div class="grid grid-cols-2 gap-3"><div class="rounded-xl border border-zinc-800 bg-zinc-900/70 p-4"><div class="text-[10px] text-zinc-500 font-bold">وضعیت دیتابیس</div><div class="mt-2"><span class="px-2 py-1 rounded-lg border text-[11px] font-bold {{ $stateClass($selectedIssue->db_state) }}">{{ $selectedIssue->db_state ?: "—" }}</span></div></div><div class="rounded-xl border border-zinc-800 bg-zinc-900/70 p-4"><div class="text-[10px] text-zinc-500 font-bold">وضعیت سرور</div><div class="mt-2"><span class="px-2 py-1 rounded-lg border text-[11px] font-bold {{ $stateClass($selectedIssue->server_state) }}">{{ $selectedIssue->server_state ?: "—" }}</span></div></div></div>
                <div class="rounded-xl border border-brand-500/30 bg-brand-500/5 p-4"><div class="text-[10px] font-bold text-brand-300">پیشنهاد اصلاح</div><div class="text-sm font-bold text-white mt-1">{{ $selectedIssue->issue_type->recommendedAction()->label() }}</div><p class="text-xs text-zinc-400 mt-2 leading-6">{{ $selectedIssue->summary }}</p></div>
                <dl class="grid grid-cols-2 gap-3 text-xs"><div class="rounded-lg bg-zinc-900/60 p-3"><dt class="text-zinc-500">Public Key</dt><dd dir="ltr" class="text-zinc-300 mt-1 break-all text-[10px]">{{ $selectedIssue->peer_public_key ?: "—" }}</dd></div><div class="rounded-lg bg-zinc-900/60 p-3"><dt class="text-zinc-500">IP / Allowed Address</dt><dd dir="ltr" class="text-zinc-300 mt-1">{{ $selectedIssue->peer_ip ?: "—" }}</dd></div><div class="rounded-lg bg-zinc-900/60 p-3"><dt class="text-zinc-500">شناسه Peer روی سرور</dt><dd dir="ltr" class="text-zinc-300 mt-1">{{ $selectedIssue->server_peer_id ?: "—" }}</dd></div><div class="rounded-lg bg-zinc-900/60 p-3"><dt class="text-zinc-500">آخرین Handshake</dt><dd class="text-zinc-300 mt-1">{{ $selectedIssue->last_handshake_at ? recon_jalali($selectedIssue->last_handshake_at) : "—" }}</dd></div><div class="rounded-lg bg-zinc-900/60 p-3"><dt class="text-zinc-500">اولین شناسایی</dt><dd class="text-zinc-300 mt-1">{{ recon_jalali($selectedIssue->first_detected_at) }}</dd></div><div class="rounded-lg bg-zinc-900/60 p-3"><dt class="text-zinc-500">آخرین شناسایی</dt><dd class="text-zinc-300 mt-1">{{ recon_jalali($selectedIssue->last_detected_at) }} ({{ $selectedIssue->detection_count }} بار)</dd></div></dl>
                <details class="rounded-xl border border-zinc-800 bg-zinc-900/50 p-4"><summary class="text-xs font-bold text-zinc-300 cursor-pointer">شواهد فنی (بدون کلید خصوصی)</summary><pre dir="ltr" class="mt-3 text-[10px] text-zinc-400 whitespace-pre-wrap break-all max-h-72 overflow-auto">{{ json_encode($selectedIssue->evidence, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) }}</pre></details>
                @if($selectedIssue->status->value === "ignored")
                    <button type="button" wire:click="restoreIssue({{ $selectedIssue->id }})" class="ui-button w-full">بازگرداندن به لیست بررسی</button>
                @elseif($selectedIssue->isOpen())
                    <div class="space-y-2"><div class="text-[11px] font-bold text-zinc-400">اقدامات مجاز برای این مغایرت</div><div class="flex flex-wrap gap-2">@foreach($selectedIssue->allowedActions() as $action)@if($action->value !== "CHANGE_SERVER")<button type="button" wire:click="requestAction({{ $selectedIssue->id }}, &quot;{{ $action->value }}&quot;)" class="px-3 py-2 rounded-xl border text-[11px] font-bold {{ $action->isDestructive() ? "border-rose-500/30 bg-rose-500/10 text-rose-300" : "border-zinc-700 bg-zinc-900 text-zinc-300" }}">{{ $action->label() }}</button>@endif@endforeach</div>@if($selectedIssue->issue_type->value === "DATABASE_ONLY_PEER")<div class="mt-3 rounded-xl border border-zinc-800 bg-zinc-900/60 p-3"><label class="block text-[10px] font-bold text-zinc-400 mb-2">تغییر سرور مقصد (کلید و کانفیگ جدید ساخته می‌شود)</label><div class="flex flex-wrap gap-2"><select wire:model.live="changeServerId" class="bg-zinc-950 border border-zinc-700 rounded-lg text-xs text-zinc-200 px-3 py-2 min-w-44"><option value="">انتخاب سرور...</option>@foreach($changeTargets as $target)<option value="{{ $target->id }}">{{ $target->name }}</option>@endforeach</select><button type="button" wire:click="requestChangeServer({{ $selectedIssue->id }})" class="px-3 py-2 rounded-lg border border-rose-500/30 bg-rose-500/10 text-[11px] font-bold text-rose-300">انتقال به سرور</button></div></div>@endif<div class="flex flex-wrap gap-2 pt-1"><button type="button" wire:click="markReview({{ $selectedIssue->id }})" class="text-[11px] text-amber-300">بررسی بعدی</button><button type="button" wire:click="ignoreIssue({{ $selectedIssue->id }})" class="text-[11px] text-zinc-400">نادیده گرفتن</button><button type="button" wire:click="resolveManually({{ $selectedIssue->id }})" class="text-[11px] text-emerald-300">ثبت رفع دستی</button><button type="button" wire:click="recheckIssue({{ $selectedIssue->id }})" class="text-[11px] text-brand-300">بررسی مجدد سرور</button></div></div>
                @endif
                <div class="rounded-xl border border-zinc-800 bg-zinc-900/50 p-4"><label class="block text-[11px] font-bold text-zinc-400 mb-2">یادداشت مدیریتی</label><textarea wire:model="note" rows="3" class="w-full bg-zinc-950 border border-zinc-800 rounded-xl text-sm text-zinc-200 p-3" placeholder="توضیح، تصمیم یا دلیل نادیده گرفتن..."></textarea><button type="button" wire:click="saveNote" class="ui-button ui-button-secondary mt-2 !min-h-9 !text-[11px]">ثبت یادداشت</button></div>
                <div><div class="text-[11px] font-bold text-zinc-400 mb-2">تاریخچه اقدامات</div><div class="space-y-2">@forelse($issueHistory as $entry)<div class="rounded-lg border border-zinc-800 bg-zinc-900/50 p-3 text-[10px] text-zinc-400"><div class="flex items-center justify-between gap-2"><b class="text-zinc-200">{{ $entry->action?->label() ?? $entry->action }}</b><span class="px-2 py-0.5 rounded border {{ $entry->status?->badgeClass() ?? "" }}">{{ $entry->status?->label() ?? $entry->status }}</span></div><div class="mt-1">{{ $entry->actor?->name ?? "سیستم" }} · {{ recon_jalali($entry->created_at) }}</div>@if($entry->error_message)<div class="text-rose-300 mt-1">{{ $entry->error_message }}</div>@endif</div>@empty<div class="text-xs text-zinc-600">اقدامی ثبت نشده است.</div>@endforelse</div></div>
            </div>
        </aside></div>
    @endif

    @if($confirmIssue && $confirmAction)
        <div class="fixed inset-0 z-[120] flex items-center justify-center p-4" role="dialog" aria-modal="true"><div class="absolute inset-0 bg-zinc-950/85 backdrop-blur-sm" wire:click="cancelConfirm"></div><div class="relative w-full max-w-lg rounded-2xl border border-zinc-700 bg-zinc-900 p-5 shadow-2xl">
            <div class="flex items-start gap-3"><div class="w-10 h-10 rounded-xl bg-rose-500/10 text-rose-300 flex items-center justify-center"><x-ui.icon name="alert" class="w-5 h-5" /></div><div><h3 class="font-black text-white">تأیید عملیات حساس</h3><p class="text-xs text-zinc-400 mt-1 leading-6">عملیات «{{ $confirmAction }}» روی مغایرت «{{ $confirmIssue->issue_type->label() }}» برای سرور «{{ $confirmIssue->server?->name }}» اجرا می‌شود.</p></div></div>
            <div class="mt-4 rounded-xl border border-amber-500/20 bg-amber-500/5 p-3 text-[11px] text-amber-200 leading-6">پیش از اجرا وضعیت سرور مجدداً خوانده می‌شود؛ اگر تغییر کرده باشد عملیات متوقف می‌شود. این اقدام در Audit Log ثبت خواهد شد.</div>
            <label class="mt-4 flex items-start gap-2 text-xs text-zinc-300"><input type="checkbox" wire:model="confirmChecked" class="mt-0.5 rounded border-zinc-700 bg-zinc-950 text-brand-600"> اجرای این عملیات را بررسی کردم و تأیید می‌کنم.</label>
            @if($confirmError)<div class="mt-3 rounded-xl border border-rose-500/30 bg-rose-500/10 px-3 py-2 text-[11px] text-rose-200">{{ $confirmError }}</div>@endif
            <div class="mt-5 flex items-center gap-2 justify-end"><button type="button" wire:click="cancelConfirm" class="ui-button ui-button-secondary">لغو</button><button type="button" wire:click="executeConfirmedAction" wire:loading.attr="disabled" wire:target="executeConfirmedAction" class="ui-button bg-rose-600 hover:bg-rose-500"><span wire:loading.remove wire:target="executeConfirmedAction">تأیید و اجرا</span><span wire:loading wire:target="executeConfirmedAction">در حال اجرا...</span></button></div>
        </div></div>
    @endif
</div>

