@if($bar)
    @php
        $barLink = $bar['link'];
        $barCta = $bar['cta'];
        $hasCta = $barCta !== null;
        $canOpen = $barLink !== null;
    @endphp
    <div class="ann-bar ann-bar--{{ $bar['size'] }}"
         data-ann-bar
         data-ann-id="{{ $bar['id'] }}"
         data-ann-event-url="{{ route('announcements.event', $bar['id']) }}"
         @if($canOpen) data-ann-link="{{ $barLink }}" @if(! $hasCta) role="link" tabindex="0" @endif @endif
         style="--ann-bar-bg: {{ $bar['bg'] }}; --ann-bar-text: {{ $bar['text'] }}; --ann-bar-btn-bg: {{ $bar['button_bg'] }}; --ann-bar-btn-text: {{ $bar['button_text'] }};"
         dir="rtl">
        <div class="ann-bar-inner">
            @if($bar['show_image'] && $bar['image'])
                <img src="{{ $bar['image'] }}" alt="" class="ann-bar-image" loading="lazy" width="48" height="32">
            @else
                <span class="ann-bar-icon" aria-hidden="true"><x-ui.icon :name="$bar['icon']" /></span>
            @endif

            <div class="ann-bar-copy">
                <strong class="ann-bar-title">{{ $bar['title'] }}</strong>
                @if($bar['message'])<span class="ann-bar-message">{{ $bar['message'] }}</span>@endif
            </div>

            @if($hasCta)
                <a href="{{ $barCta['url'] }}" class="ann-bar-cta" data-ann-click="cta_click">{{ $barCta['text'] }}</a>
            @elseif($barLink)
                <span class="ann-bar-cta" aria-hidden="true">{{ $bar['title'] ? 'مشاهده' : 'بازکردن' }}</span>
            @endif

            @if($bar['dismissible'])
                <button type="button" class="ann-bar-close" data-ann-bar-close aria-label="بستن اطلاعیه">
                    <x-ui.icon name="close" />
                </button>
            @endif
        </div>
    </div>
@endif
