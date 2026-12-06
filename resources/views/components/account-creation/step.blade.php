@props([
    'number' => 1,
    'title' => '',
    'description' => null,
    'state' => 'pending',
    'errorKeys' => [],
    'open' => false,
    'summary' => null,
])
@php
    $labels = [
        'completed' => 'تکمیل شد',
        'in_progress' => 'در حال تکمیل',
        'error' => 'نیاز به بررسی',
        'pending' => 'در انتظار',
    ];
    $hasError = collect($errorKeys)->contains(fn ($key) => $errors->has($key));
    if ($hasError) {
        $state = 'error';
    }
    $numbers = ['۱', '۲', '۳', '۴', '۵'];
    $isCompleted = $state === 'completed';
    $showSummary = ! $open && $isCompleted && filled($summary);
    $closedHint = match ($state) {
        'error' => 'برای رفع خطا این مرحله را باز کنید.',
        'completed' => 'تکمیل شده؛ برای ویرایش باز کنید.',
        default => 'پس از تکمیل مرحله قبل باز می‌شود.',
    };
@endphp
<section id="step-{{ $number }}" class="acct-step" data-state="{{ $state }}" data-open="{{ $open ? 'true' : 'false' }}" aria-labelledby="step-{{ $number }}-title">
    <button type="button" class="acct-step-head" wire:click="openStep({{ $number }})" aria-expanded="{{ $open ? 'true' : 'false' }}" @if ($open) aria-current="step" @endif>
        <span class="acct-step-number" aria-hidden="true">{{ $numbers[$number - 1] ?? $number }}</span>
        <span class="acct-step-head-text">
            <span id="step-{{ $number }}-title" class="acct-step-title">{{ $title }}</span>
            @if ($open)
                @if ($description)
                    <span class="acct-step-desc">{{ $description }}</span>
                @endif
            @elseif ($showSummary)
                <span class="acct-step-summary">{{ $summary }}</span>
            @else
                <span class="acct-step-desc">{{ $closedHint }}</span>
            @endif
        </span>
        <span class="acct-step-status is-{{ $state }}">
            @if ($state === 'completed')
                <x-ui.icon name="check" class="w-3 h-3" />
            @elseif ($state === 'error')
                <x-ui.icon name="alert" class="w-3 h-3" />
            @endif
            {{ $labels[$state] ?? '' }}
        </span>
        @if ($showSummary)
            <span class="acct-step-edit">ویرایش</span>
        @endif
        <span class="acct-step-chevron" aria-hidden="true"><x-ui.icon name="chevron" class="w-3.5 h-3.5" /></span>
    </button>
    @if ($open)
        <div class="acct-step-body">
            {{ $slot }}
        </div>
    @endif
</section>
