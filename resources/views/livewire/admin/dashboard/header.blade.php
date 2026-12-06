@php
    $metrics = $payload['metrics'] ?? null;
    $actionCenter = $payload['action_center'] ?? null;
    $hour = (int) now()->format('H');
    $greeting = $hour < 12 ? 'صبح بخیر' : ($hour < 17 ? 'ظهر بخیر' : ($hour < 20 ? 'عصر بخیر' : 'شب بخیر'));
    $userName = auth()->user()->name ?? 'مدیر';
@endphp

<header class="dash-header">
    <div class="dash-header-glow" aria-hidden="true"></div>

    <div class="dash-header-main">
        <div>
            <span class="dash-eyebrow"><span class="dash-eyebrow-dot"></span>مرکز کنترل کسب‌وکار</span>
            <h1 class="dash-title">{{ $greeting }}، {{ $userName }}</h1>
            <p class="dash-subtitle">
                وضعیت فروش، پشتیبانی، اکانت‌ها و زیرساخت در یک نگاه
                @if ($metrics)
                    — آخرین به‌روزرسانی
                    <b>{{ \Morilog\Jalali\Jalalian::fromCarbon($metrics['generated_at'])->format('H:i') }}</b>
                    ({{ \Morilog\Jalali\Jalalian::fromCarbon($metrics['generated_at'])->ago() }})
                @endif
            </p>
        </div>

        <div class="dash-header-tools">
            @if ($metrics)
                @if ($actionCenter && ! $actionCenter['healthy'])
                    <span class="dash-pill dash-pill--danger">
                        <i class="dash-dot"></i>
                        {{ number_format(count($actionCenter['alerts'])) }} دسته نیازمند اقدام
                    </span>
                @else
                    <span class="dash-pill dash-pill--success">
                        <i class="dash-dot"></i>
                        وضعیت عملیاتی عادی است
                    </span>
                @endif

                @if ($metrics['online']['fresh'])
                    <span class="dash-pill dash-pill--info">
                        <i class="dash-dot"></i>
                        {{ number_format($metrics['online']['online']) }} کاربر آنلاین
                    </span>
                @else
                    <span class="dash-pill dash-pill--warning" title="فید حسابداری RADIUS به‌روز نیست؛ عدد آنلاین قابل اعتماد نیست">
                        <i class="dash-dot"></i>
                        آمار نشست‌ها قدیمی است
                    </span>
                @endif
            @endif

            <a href="{{ route('admin.accounts.create') }}" wire:navigate class="ui-button text-xs">
                <x-dashboard.icon name="plus" style="width:.85rem;height:.85rem" />
                ایجاد اکانت
            </a>

            <button type="button" wire:click="refresh" wire:loading.attr="disabled" wire:target="refresh" class="dash-refresh" title="بازخوانی اطلاعات از سرور">
                <x-dashboard.icon name="refresh" />
                <span wire:loading.remove wire:target="refresh">به‌روزرسانی</span>
                <span wire:loading wire:target="refresh">در حال دریافت…</span>
            </button>
        </div>
    </div>

    <div class="dash-filters" role="group" aria-label="انتخاب بازه زمانی">
        @foreach (\App\Dashboard\Period::PRESETS as $key => $label)
            <button type="button"
                    wire:click="setPeriod('{{ $key }}')"
                    wire:loading.attr="disabled"
                    class="dash-chip"
                    aria-pressed="{{ $range->key === $key ? 'true' : 'false' }}">
                {{ $label }}
            </button>
        @endforeach
    </div>

    @if ($range->key === 'custom')
        <div class="dash-custom-range">
            <div x-data x-init="if (window.jQuery && jQuery.fn.persianDatepicker) { jQuery($refs.from).persianDatepicker({ format: 'YYYY/MM/DD', initialValue: false, autoClose: true, persianDigit: false, cssClass: 'persian-datepicker-cheetah', onSelect: function () { $wire.set('customFrom', $refs.from.value, true); } }); }">
                <input x-ref="from" type="text" readonly dir="ltr" inputmode="numeric"
                       wire:model="customFrom"
                       class="dash-range-input"
                       placeholder="از تاریخ {{ $range->jalaliFrom() }}"
                       aria-label="تاریخ شروع بازه">
            </div>
            <div x-data x-init="if (window.jQuery && jQuery.fn.persianDatepicker) { jQuery($refs.to).persianDatepicker({ format: 'YYYY/MM/DD', initialValue: false, autoClose: true, persianDigit: false, cssClass: 'persian-datepicker-cheetah', onSelect: function () { $wire.set('customTo', $refs.to.value, true); } }); }">
                <input x-ref="to" type="text" readonly dir="ltr" inputmode="numeric"
                       wire:model="customTo"
                       class="dash-range-input"
                       placeholder="تا تاریخ {{ $range->jalaliTo() }}"
                       aria-label="تاریخ پایان بازه">
            </div>
            <button type="button" wire:click="applyCustomRange" wire:loading.attr="disabled" class="ui-button text-xs">اعمال بازه</button>
            @error('customRange')
                <span class="text-rose-300 text-[.68rem]">{{ $message }}</span>
            @enderror
        </div>
    @endif
</header>