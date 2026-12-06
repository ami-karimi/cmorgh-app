@props([
    'message' => '',
    'details' => null,
])
<div class="acct-modal" role="dialog" aria-modal="true" aria-labelledby="acct-error-title"
     x-data
     x-init="document.body.style.overflow = 'hidden'; $nextTick(() => $refs.closeButton?.focus())"
     x-destroy="document.body.style.overflow = ''"
     @keydown.escape.window="$wire.closeErrorModal()">
    <div class="acct-modal-panel" style="max-width: 520px;">
        <div class="acct-modal-head">
            <span class="acct-modal-icon is-error"><x-ui.icon name="alert" /></span>
            <div>
                <h2 id="acct-error-title">ساخت اکانت انجام نشد</h2>
                <p>هیچ اکانتی در این عملیات ثبت نشد؛ می‌توانید فرم را اصلاح کنید.</p>
            </div>
            <button type="button" wire:click="closeErrorModal" class="acct-modal-close" aria-label="بستن پیام" x-ref="closeButton">
                <x-ui.icon name="close" />
            </button>
        </div>
        <div class="acct-modal-body">
            <div class="commerce-alert commerce-alert-error" role="alert">
                <x-ui.icon name="alert" />
                <div>
                    <strong>پیام سیستم</strong>
                    <p>{{ $message ?: 'خطای نامشخصی رخ داد. لطفاً دوباره تلاش کنید.' }}</p>
                </div>
            </div>
            @if ($details)
                <details class="acct-error-details">
                    <summary>جزئیات فنی برای پیگیری با پشتیبانی</summary>
                    <pre>{{ $details }}</pre>
                </details>
            @endif
        </div>
        <div class="acct-modal-foot">
            <button type="button" wire:click="closeErrorModal" class="commerce-button commerce-button-secondary">
                متوجه شدم
            </button>
        </div>
    </div>
</div>
