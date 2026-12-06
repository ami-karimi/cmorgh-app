@props([
    'value' => '',
    'label' => 'متن',
])
<button type="button" class="acct-copy-button"
        title="کپی {{ $label }}" aria-label="کپی {{ $label }}"
        data-copy="{{ $value }}" data-label="{{ $label }}"
        onclick="window.copyToClipboard(this.dataset.copy, this.dataset.label)">
    <x-ui.icon name="copy" />
</button>
