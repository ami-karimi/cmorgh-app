@php
    $actionCenter = $payload['action_center'];
    $counts = $actionCenter['counts'];
    $severityLabels = ['critical' => 'بحرانی', 'high' => 'مهم', 'medium' => 'متوسط', 'low' => 'اطلاعی'];
@endphp

<section class="dash-action-center" aria-labelledby="agent-action-title">
    <div class="dash-ac-head">
        <div>
            <h2 class="dash-ac-title" id="agent-action-title">
                <x-dashboard.icon name="alert" style="width:1rem;height:1rem;color:#fbbf24" />
                نیازمند بررسی و اقدام
            </h2>
            <p class="dash-panel-sub">فقط موارد حساب شما: سفارش‌ها، سرویس‌ها، تیکت‌ها و موجودی کیف پول.</p>
        </div>
        <div class="dash-ac-counts">
            @foreach ($severityLabels as $severity => $label)
                @continue($counts[$severity] === 0)
                <span class="dash-sev-chip">
                    <i class="dash-sev-dot dash-sev-dot--{{ $severity }}"></i>
                    {{ $label }}: {{ number_format($counts[$severity]) }}
                </span>
            @endforeach
        </div>
    </div>

    @if ($actionCenter['healthy'])
        <div class="dash-healthy">
            <span class="dash-healthy-icon"><x-dashboard.icon name="check" style="width:1.15rem;height:1.15rem" /></span>
            <strong>همه‌چیز مرتب است</strong>
            <span>سفارش بدون اکانت، سرویس نزدیک انقضا، تیکت بی‌پاسخ یا مشکل موجودی وجود ندارد.</span>
        </div>
    @else
        <div class="dash-alerts">
            @foreach ($actionCenter['alerts'] as $alert)
                <x-dashboard.alert :alert="$alert" />
            @endforeach
        </div>
    @endif
</section>
