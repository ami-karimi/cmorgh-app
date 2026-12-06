@props(['name', 'title' => null, 'subtitle' => null, 'icon' => null])
<div x-data="mobileSheet('{{ $name }}')"
     @mobile-sheet:open.window="onOpen($event)"
     @mobile-sheet:close.window="onClose($event)"
     @keydown.escape.window="hide()">
    <div x-show="open" x-cloak class="m-sheet-overlay" @click.self="hide()" role="presentation" x-transition.opacity>
        <section x-ref="panel"
                 x-show="open"
                 x-transition:enter="m-sheet-enter"
                 x-transition:enter-start="m-sheet-enter-start"
                 x-transition:enter-end="m-sheet-enter-end"
                 x-transition:leave="m-sheet-leave"
                 x-transition:leave-start="m-sheet-leave-start"
                 x-transition:leave-end="m-sheet-leave-end"
                 :style="dragOffset > 0 ? 'transform: translateY(' + dragOffset + 'px); transition: none' : ''"
                 class="m-sheet-panel"
                 role="dialog"
                 aria-modal="true"
                 aria-label="{{ $title ?? 'پنل موبایل' }}"
                 tabindex="-1">
            <div class="m-sheet-drag"
                 @touchstart.passive="startDrag($event)"
                 @touchmove="drag($event)"
                 @touchend="endDrag()"
                 @touchcancel="endDrag()"
                 aria-hidden="true"><span></span></div>

            <header class="m-sheet-head">
                <div class="min-w-0">
                    @if($title)
                        <h2 class="m-sheet-title">
                            @if($icon)<x-ui.icon :name="$icon" class="m-sheet-title-icon" />@endif
                            {{ $title }}
                        </h2>
                    @endif
                    @if($subtitle)<p class="m-sheet-subtitle">{{ $subtitle }}</p>@endif
                </div>
                <button type="button" class="m-sheet-close" @click="hide()" aria-label="بستن">
                    <x-ui.icon name="close" />
                </button>
            </header>

            <div class="m-sheet-body">
                {{ $slot }}
            </div>
        </section>
    </div>
</div>
