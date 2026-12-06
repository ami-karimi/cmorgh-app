@props(['title', 'description' => null, 'icon' => 'check', 'tone' => 'success'])
<div {{ $attributes->merge(['class' => 'dash-empty']) }}>
    <span class="dash-empty-icon" @if ($tone === 'success') style="border-color:#34d39945;background:#34d39914;color:#6ee7b7" @endif>
        <x-dashboard.icon :name="$icon" style="width:1.1rem;height:1.1rem" />
    </span>
    <strong>{{ $title }}</strong>
    @if ($description)
        <p>{{ $description }}</p>
    @endif
</div>
