@props(['step' => 1, 'state' => 'pending'])
@if ($step < 4)
    <div class="acct-step-actions">
        <button type="button" wire:click="advanceCurrentStep" @class(['commerce-button', 'commerce-button-secondary' => $state !== 'completed']) >
            <span>ادامه به مرحله {{ $step + 1 }}</span>
            <x-ui.icon name="arrow" />
        </button>
        <span class="acct-hint">
            @if ($state === 'completed')
                این مرحله تکمیل شده است؛ به مرحله بعد می‌رویم.
            @else
                برای ادامه، فیلدهای همین مرحله را تکمیل کنید.
            @endif
        </span>
    </div>
@endif
