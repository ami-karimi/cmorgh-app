@php
    $metrics = $payload['metrics'] ?? null;
    $actionCenter = $payload['action_center'] ?? null;
    $wallet = $metrics['wallet'] ?? null;
    $hour = (int) now()->format('H');
    $greeting = $hour < 12 ? 'صبح بخیر' : ($hour < 17 ? 'ظهر بخیر' : ($hour < 20 ? 'عصر بخیر' : 'شب بخیر'));
@endphp

<header class="dash-header">
    <div class="dash-header-glow" aria-hidden="true"></div>

    <div class="dash-header-main">
        <div>
            <span class="dash-eyebrow"><span class="dash-eyebrow-dot"></span>داشبورد نمایندگی</span>
            <h1 class="dash-title">{{ $greeting }}، {{ auth()->user()->name ?? 'همکار گرامی' }}</h1>
            <p class="dash-subtitle">
                فروش، مشتریان، اکانت‌ها و تیکت‌های شما در یک نگاه
                @if ($metrics)
                    — آخرین به‌روزرسانی
                    <b>{{ \Morilog\Jalali\Jalalian::fromCarbon($metrics['generated_at'])->format('H:i') }}</b>
                    ({{ \Morilog\Jalali\Jalalian::fromCarbon($metrics['generated_at'])->ago() }})
                @endif
            </p>
        </div>

        <div class="dash-header-tools">
            @if ($wallet)
                <span class="dash-pill {{ $wallet['low'] ? 'dash-pill--warning' : 'dash-pill--success' }}" title="موجودی قابل استفاده">
                    <i class="dash-dot"></i>
                    {{ number_format($wallet['balance']) }} تومان
                </span>
            @endif

            @if ($actionCenter && ! $actionCenter['healthy'])
                <span class="dash-pill dash-pill--danger">
                    <i class="dash-dot"></i>
                    {{ number_format(count($actionCenter['alerts'])) }} دسته نیازمند اقدام
                </span>
            @else
                <span class="dash-pill dash-pill--success">
                    <i class="dash-dot"></i>
                    وضعیت عادی است
                </span>
            @endif

            <a href="{{ route('reseller.accounts.create') }}" wire:navigate class="ui-button text-xs">
                <x-dashboard.icon name="plus" style="width:.85rem;height:.85rem" />
                صدور اکانت
            </a>

            <button type="button" wire:click="refresh" wire:loading.attr="disabled" wire:target="refresh" class="dash-refresh" title="بازخوانی اطلاعات">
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
            <input type="text" dir="ltr" inputmode="numeric" wire:model="customFrom" class="dash-range-input" placeholder="از {{ $range->jalaliFrom() }}" aria-label="تاریخ شروع بازه">
            <input type="text" dir="ltr" inputmode="numeric" wire:model="customTo" class="dash-range-input" placeholder="تا {{ $range->jalaliTo() }}" aria-label="تاریخ پایان بازه">
            <button type="button" wire:click="applyCustomRange" wire:loading.attr="disabled" class="ui-button text-xs">اعمال بازه</button>
            @error('customRange')
                <span class="text-rose-300 text-[.68rem]">{{ $message }}</span>
            @enderror
        </div>
    @endif
</header>