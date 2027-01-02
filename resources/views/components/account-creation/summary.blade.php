@props([
    'summary' => [],
    'role' => 'agent',
    'showWallet' => false,
    'cta' => true,
    'isSubmitting' => false,
])
@php
    $s = $summary;
    $protocol = $s['protocol'] ?? null;
    $rows = $s['rows'] ?? [];
    $missing = $s['missing'] ?? [];
    $count = $s['count'] ?? 1;
    $ready = (bool) ($s['ready'] ?? false);
@endphp
<div class="acct-summary">
    <div class="acct-summary-head">
        <div>
            <h2>خلاصه اکانت</h2>
            <p>{{ $ready ? 'همه اطلاعات آماده است' : 'با هر تغییر، زنده به‌روز می‌شود' }}</p>
        </div>
        <span class="acct-live-dot" aria-hidden="true"></span>
    </div>

    <div class="acct-summary-body">
        <dl class="m-0 grid gap-2.5">
            <div class="acct-summary-row">
                <dt>نوع سرویس</dt>
                <dd>
                    @if ($protocol)
                        <span class="acct-protocol-tag" style="margin-top: 0;">{{ $protocol['name'] }}</span>
                    @else
                        <span class="is-muted">انتخاب نشده</span>
                    @endif
                </dd>
            </div>
            <div class="acct-summary-row">
                <dt>نام کاربری</dt>
                <dd dir="ltr">{{ $s['username'] ?: '—' }}</dd>
            </div>
            <div class="acct-summary-row">
                <dt>سرور</dt>
                <dd>{{ ($s['server'] ?? null) ?: 'انتخاب نشده' }}</dd>
            </div>
            <div class="acct-summary-row">
                <dt>تعرفه</dt>
                <dd>{{ $s['plan'] ?: 'انتخاب نشده' }}</dd>
            </div>
            <div class="acct-summary-row">
                <dt>{{ $s['mode'] === 'bulk' ? 'تحویل گروهی' : 'تحویل به' }}</dt>
                <dd>{{ $s['target'] ?: '—' }}</dd>
            </div>
            @if (($s['mode'] ?? 'single') === 'bulk')
                <div class="acct-summary-row">
                    <dt>تعداد اکانت</dt>
                    <dd>{{ number_format($count) }}</dd>
                </div>
            @endif
        </dl>

        @if (count($rows) > 0)
            <hr class="acct-summary-sep">
            <dl class="m-0 grid gap-2">
                @foreach ($rows as $row)
                    <div class="acct-summary-row">
                        <dt>{{ $row['label'] }}</dt>
                        <dd>{{ $row['value'] }}</dd>
                    </div>
                @endforeach
            </dl>
        @endif

        <hr class="acct-summary-sep">
        <div class="acct-summary-total" aria-live="polite">
            <span>{{ $s['total_label'] ?? 'هزینه نهایی' }}</span>
            <b>
                @if ($s['has_quote'] ?? false)
                    {{ number_format($s['total'] ?? 0) }} <small>تومان</small>
                @else
                    <span class="is-muted" style="font-size: 12px; font-weight: 500;">پس از انتخاب تعرفه</span>
                @endif
            </b>
        </div>

        @if ($showWallet && isset($s['balance']) && $s['balance'] !== null)
            <div class="acct-summary-wallet {{ ($s['sufficient'] ?? true) ? '' : 'is-low' }}">
                <span>موجودی: <b>{{ number_format($s['balance']) }}</b> تومان</span>
                @if (isset($s['balance_after']))
                    <span>باقی‌مانده: <b>{{ number_format($s['balance_after']) }}</b></span>
                @endif
            </div>
        @endif
    </div>

    <div class="acct-summary-foot">
        @if (count($missing) > 0)
            <div class="acct-summary-pending">
                <x-ui.icon name="alert" />
                <div>
                    <strong>{{ number_format(count($missing)) }} مورد برای تکمیل باقی مانده</strong>
                    <ul class="mt-0.5 grid gap-0.5">
                        @foreach (array_slice($missing, 0, 3) as $item)
                            <li>· {{ $item['text'] }}</li>
                        @endforeach
                    </ul>
                </div>
            </div>
        @else
            <p class="flex items-center gap-1.5 text-[9px] font-bold text-emerald-300">
                <x-ui.icon name="check" class="w-3 h-3" />
                همه اطلاعات لازم تکمیل شده است.
            </p>
        @endif

        @if ($showWallet && isset($s['sufficient']) && $s['sufficient'] === false)
            <p class="acct-summary-pending" style="color: #fda4af;">
                <x-ui.icon name="alert" />
                موجودی کیف پول برای این تعداد کافی نیست؛ ابتدا حساب را شارژ کنید.
            </p>
        @endif

        @if ($cta)
            <button type="button" wire:click="primaryAction" wire:loading.attr="disabled" wire:target="primaryAction"
                    class="commerce-button w-full" @disabled($isSubmitting || app(\App\Services\AccountInventory::class)->remaining() === 0)>
                <span wire:loading.remove wire:target="primaryAction" class="inline-flex items-center gap-1.5">
                    <x-ui.icon name="check" />
                    {{ $ready ? 'ساخت اکانت' : 'تکمیل و ساخت اکانت' }}
                </span>
                <span wire:loading wire:target="primaryAction">در حال ساخت…</span>
            </button>
        @endif

        <p class="acct-hint">
            @if ($role === 'admin')
                قیمت‌ها از سیستم گرفته می‌شود؛ کسر هزینه و مالکیت در «تنظیمات پیشرفته» قابل تغییر است.
            @else
                هزینه از کیف پول شما کسر می‌شود و قیمت نهایی مطابق تعرفه فروش شما محاسبه شده است.
            @endif
        </p>
    </div>
</div>
