@props([
    'servers' => [],
    'selected' => 'auto',
])
@php
    $selectedServer = collect($servers)->firstWhere('id', (int) $selected);
@endphp
<div class="grid gap-2">
    <div class="flex flex-wrap items-center justify-between gap-2">
        <label class="text-[11px] font-bold text-zinc-300">سرور وایرگارد</label>
        <span class="commerce-badge commerce-badge-muted">WireGuard Node</span>
    </div>

    @if (count($servers) === 0)
        <div class="acct-note is-warning" role="status">
            <x-ui.icon name="alert" />
            <div>
                <strong>سرور وایرگارد فعالی موجود نیست</strong>
                تا زمان افزودن یا فعال‌سازی سرور، امکان ساخت اکانت وایرگارد وجود ندارد. سایر پروتکل‌ها در دسترس هستند.
            </div>
        </div>
    @else
        <div class="acct-skeleton" wire:loading wire:target="requestProtocolChange,confirmProtocolChange,setServiceGroup">
            <span></span><span></span>
        </div>
        <div wire:loading.remove wire:target="requestProtocolChange,confirmProtocolChange,setServiceGroup"
             x-data="{ open: window.innerWidth >= 720 }">
            <button type="button" class="acct-server-toggle" @click="open = !open" :aria-expanded="open">
                <x-ui.icon name="server" />
                <span>انتخاب دستی سرور ({{ number_format(count($servers)) }})</span>
                @if ($selectedServer)
                    <b>{{ $selectedServer['name'] }}</b>
                @endif
                <x-ui.icon name="chevron" class="acct-chevron ms-auto" ::class="open ? 'rotate-180' : ''" />
            </button>

            <div class="acct-servers" :class="open ? 'is-open' : ''">
                <button type="button" class="acct-server" wire:click="$set('wg_server_id', 'auto')"
                        aria-pressed="{{ (string) $selected === 'auto' ? 'true' : 'false' }}"
                        wire:key="wg-server-auto">
                    <span class="acct-server-head">
                        <span class="acct-server-icon"><x-ui.icon name="sparkles" class="w-4 h-4" /></span>
                        <span class="min-w-0">
                            <span class="acct-server-name">انتخاب هوشمند</span>
                            <span class="acct-server-host">کم‌بارترین سرور به‌صورت خودکار</span>
                        </span>
                    </span>
                    <span class="acct-server-meta">
                        <span>سیستم در زمان ساخت، مناسب‌ترین سرور را انتخاب می‌کند.</span>
                    </span>
                </button>

                @foreach ($servers as $server)
                    <button type="button" class="acct-server acct-server-manual"
                            wire:click="$set('wg_server_id', {{ $server['id'] }})"
                            aria-pressed="{{ (string) $selected === (string) $server['id'] ? 'true' : 'false' }}"
                            @click="open = false"
                            wire:key="wg-server-{{ $server['id'] }}">
                        <span class="acct-server-head">
                            <span class="acct-server-icon"><x-ui.icon name="server" class="w-4 h-4" /></span>
                            <span class="min-w-0 flex-1">
                                <span class="acct-server-name">{{ $server['name'] }}</span>
                                @if ($server['host'] !== '')
                                    <span class="acct-server-host">{{ $server['host'] }}</span>
                                @endif
                            </span>
                            <span class="acct-server-capacity">ظرفیت {{ number_format($server['capacity']) }}</span>
                        </span>
                        <span class="acct-server-meta">
                            @if ($server['location'] !== '')
                                <span class="acct-server-flag">{{ $server['location'] }}</span>
                            @endif
                            <span>فعال: <b>{{ number_format($server['active']) }}</b></span>
                            <span>باقی‌مانده: <b>{{ number_format($server['remaining']) }}</b></span>
                            @if ($server['protocols'] !== '')
                                <span class="ms-auto">{{ $server['protocols'] }}</span>
                            @endif
                        </span>
                        <span class="acct-server-bar" aria-hidden="true">
                            <span style="width: {{ $server['usage'] }}%; background: {{ $server['bar_color'] }}"></span>
                        </span>
                    </button>
                @endforeach
            </div>
        </div>
    @endif

    @error('wg_server_id')
        <p class="commerce-field-error">{{ $message }}</p>
    @enderror
</div>
