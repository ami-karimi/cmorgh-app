<header class="commerce-heading">
    <div class="commerce-heading-main">
        <span class="commerce-mark"><x-ui.icon name="shield" /></span>
        <div>
            <span class="acct-eyebrow"><span class="acct-live-dot" aria-hidden="true"></span>{{ $roleLabel }} · ساخت سرویس</span>
            <h1>ساخت اکانت جدید</h1>
            <p>{{ $subtitle }}</p>
        </div>
    </div>
    <div class="acct-heading-side">
        <a href="{{ route($backRoute) }}" wire:navigate class="commerce-button commerce-button-secondary">
            <x-ui.icon name="arrow" />
            {{ $backLabel }}
        </a>
    </div>
</header>

@php
    $faDigits = ['۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹'];
    $fa = fn ($value) => str_replace(range(0, 9), $faDigits, (string) $value);
@endphp

<div class="acct-progress" aria-label="پیشرفت تکمیل فرم">
    <div class="acct-progress-head">
        <span>پیشرفت ساخت اکانت</span>
        <strong>{{ $fa($progress['completed']) }} از {{ $fa($progress['total']) }} بخش تکمیل شد</strong>
    </div>
    <div class="acct-progress-track" role="progressbar" aria-valuenow="{{ $progress['percent'] }}" aria-valuemin="0" aria-valuemax="100" aria-label="درصد تکمیل فرم">
        <span style="width: {{ $progress['percent'] }}%"></span>
    </div>
    <ol class="acct-progress-steps">
        @foreach ([1 => 'نوع سرویس', 2 => 'مشخصات اتصال', 3 => 'تعرفه و تحویل', 4 => 'بررسی نهایی'] as $stepNumber => $label)
            @php
                $state = $progress['states'][$stepNumber] ?? 'pending';
                $class = $state === 'completed' ? 'is-done' : ($state === 'error' ? 'is-error' : (($progress['current'] ?? 1) === $stepNumber ? 'is-current' : ''));
            @endphp
            <li class="acct-progress-step {{ $class }}" @if (($progress['current'] ?? 1) === $stepNumber) aria-current="step" @endif>
                <i>{{ $state === 'completed' ? '✓' : $fa($stepNumber) }}</i>
                <span>{{ $label }}</span>
            </li>
        @endforeach
    </ol>
</div>
