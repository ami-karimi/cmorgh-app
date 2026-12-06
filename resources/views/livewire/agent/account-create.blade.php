<div class="acct-page"
     x-data
     @scroll-to-step.window="const detail = $event.detail || {}; const step = detail.step || (Array.isArray(detail) ? detail[0] : 1); const target = document.getElementById('step-' + step); if (target) { target.scrollIntoView({ behavior: 'smooth', block: 'start' }); setTimeout(() => target.querySelector('.acct-step-head')?.focus({ preventScroll: true }), 120); }"
     @scroll-to-first-error.window="setTimeout(() => { const target = document.querySelector('.acct-step[data-state=\'error\']') || document.querySelector('.commerce-field-error'); if (target) target.scrollIntoView({ behavior: 'smooth', block: 'center' }); }, 80)">
    @include('partials.account-creation.header', [
        'roleLabel' => 'پنل نمایندگی',
        'backRoute' => $backRoute,
        'backLabel' => $backLabel,
        'subtitle' => $subtitle,
        'progress' => $progress,
    ])

    @include('partials.account-creation.form-body', [
        'role' => 'agent',
        'submitLabel' => $submitLabel,
    ])

    @if ($isSuccessModalOpen)
        <x-account-creation.result-modal :accounts="$createdAccountsList" role="agent" :list-route="$listRoute" :detail-route="$detailRoute" />
    @endif

    @if ($isErrorModalOpen)
        <x-account-creation.error-modal :message="$errorMessage" :details="$errorDetails" />
    @endif
</div>
