@if($popup)
    @php
        $popupLayout = $popup['layout'];
        $imageFirst = $popup['image'] && $popupLayout !== 'text_only';
    @endphp
    <div class="ann-popup-root"
         x-data="annPopup({ id: {{ $popup['id'] }}, delay: {{ $popup['delay'] }}, closeOnCta: {{ $popup['close_on_cta'] ? 'true' : 'false' }}, mode: '{{ $popup['mode'] }}', cooldown: {{ $popup['cooldown_hours'] }}, maxViews: {{ $popup['max_views'] }}, eventUrl: '{{ route('announcements.event', $popup['id']) }}' })"
         x-init="boot()"
         x-show="open"
         x-cloak
         data-ann-popup
         data-ann-id="{{ $popup['id'] }}"
         data-ann-event-url="{{ route('announcements.event', $popup['id']) }}"
         style="--ann-popup-bg: {{ $popup['bg'] }}; --ann-popup-text: {{ $popup['text'] }}; --ann-popup-accent: {{ $popup['accent'] }}; --ann-popup-radius: {{ $popup['radius'] }}px; --ann-popup-width: {{ $popup['width'] }}px;">
        <div class="ann-popup-backdrop {{ $popup['overlay'] ? '' : 'is-transparent' }}" @click="dismiss()" aria-hidden="true"></div>

        <div class="ann-popup-panel ann-popup-panel--{{ $popupLayout }}"
             :class="motionClass"
             role="dialog"
             aria-modal="true"
             aria-labelledby="ann-popup-title"
             @keydown.escape.window="dismiss()"
             @click="onPanelClick($event)">
            <button type="button" class="ann-popup-close" @click="dismiss()" aria-label="بستن پنجره اطلاعیه">
                <x-ui.icon name="close" />
            </button>

            @php($mediaLink = $popup['image_link'] ?: $popup['link'])
            @if($imageFirst && $popupLayout === 'image_side')
                <div class="ann-popup-side">
                    @if($mediaLink)
                        <a href="{{ $mediaLink }}" class="ann-popup-media" data-ann-click="banner_click">
                            <img src="{{ $popup['image'] }}" alt="{{ $popup['image_alt'] }}" loading="lazy">
                        </a>
                    @else
                        <div class="ann-popup-media">
                            <img src="{{ $popup['image'] }}" alt="{{ $popup['image_alt'] }}" loading="lazy">
                        </div>
                    @endif
                    <div class="ann-popup-copy">
                        <x-announcements.popup-copy :popup="$popup" />
                    </div>
                </div>
            @else
                @if($imageFirst)
                    @if($mediaLink)
                        <a href="{{ $mediaLink }}" class="ann-popup-hero" data-ann-click="banner_click">
                            <img src="{{ $popup['image'] }}" alt="{{ $popup['image_alt'] }}" loading="lazy">
                        </a>
                    @else
                        <div class="ann-popup-hero">
                            <img src="{{ $popup['image'] }}" alt="{{ $popup['image_alt'] }}" loading="lazy">
                        </div>
                    @endif
                @endif
                <div class="ann-popup-copy">
                    <x-announcements.popup-copy :popup="$popup" />
                </div>
            @endif
        </div>
    </div>
@endif
