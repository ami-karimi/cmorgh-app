@php
    $actionCenter = $payload['action_center'];
    $counts = $actionCenter['counts'];
    $severityLabels = ['critical' => 'بحرانی', 'high' => 'مهم', 'medium' => 'متوسط', 'low' => 'اطلاعی'];
@endphp

<section class="dash-action-center" aria-labelledby="dash-action-title">
    <div class="dash-ac-head">
        <div>
            <h2 class="dash-ac-title" id="dash-action-title">
                <x-dashboard.icon name="alert" style="width:1rem;height:1rem;color:#fbbf24" />
                نیازمند بررسی و اقدام
            </h2>
            <p class="dash-panel-sub">
                موارد واقعی استخراج‌شده از تیکت‌ها، سفارش‌ها، اکانت‌ها، سرورها و مالی — هر مورد یک بار و گروه‌بندی‌شده.
            </p>
        </div>
        <div class="dash-ac-counts">
            @foreach ($severityLabels as $severity => $label)
                @continue($counts[$severity] === 0)
                <span class="dash-sev-chip">
                    <i class="dash-sev-dot dash-sev-dot--{{ $severity }}"></i>
                    {{ $label }}: {{ number_format($counts[$severity]) }}
                </span>
            @endforeach
            @if ($actionCenter['healthy'])
                <span class="dash-sev-chip"><i class="dash-sev-dot" style="background:#34d399"></i>بدون هشدار</span>
            @endif
        </div>
    </div>

    @if ($actionCenter['healthy'])
        <div class="dash-healthy">
            <span class="dash-healthy-icon"><x-dashboard.icon name="check" style="width:1.15rem;height:1.15rem" /></span>
            <strong>هیچ موردی نیازمند اقدام فوری نیست</strong>
            <span>تیکت منتظر پاسخ، سفارش بدون اکانت، سرور offline و تراکنش تأییدنشده‌ای وجود ندارد.</span>
        </div>
    @else
        <div class="dash-alerts">
            @foreach ($actionCenter['alerts'] as $alert)
                <x-dashboard.alert :alert="$alert" />
            @endforeach
        </div>
    @endif
</section>
