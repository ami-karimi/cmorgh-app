@props([
    'options' => [],
    'selected' => null,
    'pending' => null,
    'disabled' => false,
])
<div class="grid gap-3">
    <div class="acct-protocols" role="group" aria-label="نوع سرویس">
        @foreach ($options as $key => $protocol)
            <button type="button"
                    class="acct-protocol"
                    wire:click="requestProtocolChange('{{ $key }}')"
                    aria-pressed="{{ $selected === $key ? 'true' : 'false' }}"
                    @disabled($disabled || ! $protocol['enabled'])
                    wire:key="protocol-{{ $key }}">
                <span class="acct-protocol-icon"><x-ui.icon :name="$protocol['icon']" class="w-5 h-5" /></span>
                <span class="acct-protocol-copy">
                    <span class="acct-protocol-name">
                        {{ $protocol['name'] }}
                        <small>{{ match ($key) { 'wireguard' => 'WG', 'l2tp_cisco' => 'RADIUS', 'v2ray' => 'XRAY', default => strtoupper($key) } }}</small>
                    </span>
                    <span class="acct-protocol-desc">{{ $protocol['description'] }}</span>
                    <span class="acct-protocol-tag">
                        {{ $protocol['tag'] }}
                        @unless ($protocol['enabled'])
                            · غیرفعال
                        @endunless
                    </span>
                </span>
                <span class="acct-protocol-check" aria-hidden="true"><x-ui.icon name="check" class="w-2.5 h-2.5" /></span>
            </button>
        @endforeach
    </div>

    @if ($pending && isset($options[$pending]))
        <div class="acct-confirm" role="alert">
            <p>
                <strong>تغییر پروتکل به {{ $options[$pending]['name'] }}</strong> —
                با این کار تعرفه و مشخصات اتصال فعلی پاک می‌شود. مشخصات مشتری حفظ خواهد شد.
            </p>
            <div class="acct-confirm-actions">
                <button type="button" wire:click="confirmProtocolChange" class="commerce-button" style="min-height: 34px; padding: 6px 12px; font-size: 10px;">
                    تغییر و پاک‌سازی
                </button>
                <button type="button" wire:click="cancelProtocolChange" class="commerce-button commerce-button-quiet" style="min-height: 34px; padding: 6px 12px; font-size: 10px;">
                    انصراف
                </button>
            </div>
        </div>
    @endif

    @error('service_group')
        <p class="commerce-field-error">{{ $message }}</p>
    @enderror
</div>
