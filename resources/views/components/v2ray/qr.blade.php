@props(['text' => null, 'size' => 168, 'title' => null])

@if($text)
    <div {{ $attributes->merge(['class' => 'inline-flex flex-col items-center gap-2']) }}>
        <div class="xui-qr-wrap bg-white p-2 rounded-xl" style="width: {{ (int) $size + 16 }}px; height: {{ (int) $size + 16 }}px;">
            <div class="xui-qr" data-text="{{ $text }}" data-size="{{ (int) $size }}" wire:ignore></div>
        </div>
        @if($title)
            <span class="text-[10px] text-zinc-500">{{ $title }}</span>
        @endif
    </div>
@endif
