@props(['title' => 'تنظیمات پیشرفته', 'badge' => null, 'open' => false])
<details class="acct-advanced" @if ($open) open @endif>
    <summary>
        <x-ui.icon name="sliders" />
        <span>{{ $title }}</span>
        @if ($badge)
            <small>{{ $badge }}</small>
        @endif
    </summary>
    <div class="acct-advanced-body">
        {{ $slot }}
    </div>
</details>
