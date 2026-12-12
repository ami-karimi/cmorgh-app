@props([
    'model',
    'value' => '',
    'options' => [],
    'placeholder' => 'انتخاب کنید',
    'clearLabel' => null,
    'searchPlaceholder' => 'جستجو…',
    'searchable' => true,
])

@php
    $selected = (string) $value;
    $clearLabel = $clearLabel ?? $placeholder;
    $jsOptions = collect($options)
        ->map(fn ($label, $key) => ['v' => (string) $key, 'l' => (string) $label])
        ->values()
        ->all();
    $uid = 'ss-' . substr(md5($model . '|' . $placeholder), 0, 10);
@endphp

<div
    x-data="{
        open: false,
        search: '',
        value: @entangle($model).live,
        options: @js($jsOptions),
        menuStyle: '',
        init() {
            this.$watch('open', (isOpen) => { if (isOpen) { this.position(); this.$nextTick(() => this.$refs.search?.focus()); } });
        },
        position() {
            const rect = this.$refs.trigger.getBoundingClientRect();
            const width = Math.max(rect.width, 200);
            const spaceBelow = window.innerHeight - rect.bottom;
            const openUp = spaceBelow < 220 && rect.top > 220;
            const top = openUp ? (rect.top - Math.min(260, rect.height + 220)) : (rect.bottom + 6);
            const left = Math.min(Math.max(8, rect.left), window.innerWidth - width - 8);
            this.menuStyle = 'position:fixed;top:' + Math.max(8, top) + 'px;left:' + left + 'px;width:' + width + 'px;z-index:200;';
        },
        get filtered() {
            const q = this.search.trim().toLowerCase();
            return q === '' ? this.options : this.options.filter(o => o.l.toLowerCase().includes(q));
        },
        label() {
            if (this.value === null || this.value === '') return null;
            const found = this.options.find(o => o.v === String(this.value));
            return found ? found.l : null;
        },
        choose(v) {
            // entangle(.live) pushes the new value to the Livewire property,
            // and keeps the button label in sync when the server resets it
            // (clear filters, applying a saved view, etc.).
            this.value = v;
            this.open = false;
            this.search = '';
        }
    }"
    @keydown.escape.stop="open = false"
    @scroll.window.passive="open && position()"
    @resize.window.passive="open && position()"
    {{ $attributes->class(['relative']) }}
>
    <button type="button" x-ref="trigger" @click="open = !open"
            :aria-expanded="open ? 'true' : 'false'" aria-haspopup="listbox"
            class="w-full flex items-center justify-between gap-2 bg-zinc-950 border border-zinc-800 text-xs rounded-xl px-3 py-2.5 text-right min-h-[42px] focus:outline-none focus:ring-1 focus:ring-brand-500 hover:border-zinc-700">
        <span x-text="label() || @js($placeholder)" :class="label() ? 'text-zinc-200' : 'text-zinc-500'" class="truncate"></span>
        <svg class="w-3.5 h-3.5 shrink-0 text-zinc-500 transition-transform" :class="open ? 'rotate-180' : ''" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/>
        </svg>
    </button>

    <div x-show="open" x-cloak x-transition.opacity.duration.120ms
         x-bind:style="menuStyle"
         @click.away="open = false"
         class="bg-[#0b1220] border border-zinc-800 rounded-xl shadow-2xl shadow-black/60 overflow-hidden"
         role="listbox" aria-label="{{ $placeholder }}">
        @if($searchable)
            <div class="p-2 border-b border-zinc-800">
                <input x-ref="search" x-model="search" type="search" placeholder="{{ $searchPlaceholder }}"
                       class="w-full bg-zinc-950 border border-zinc-800 rounded-lg px-2.5 py-1.5 text-[11px] text-zinc-200 focus:outline-none focus:ring-1 focus:ring-brand-500">
            </div>
        @endif

        <ul class="max-h-56 overflow-y-auto py-1">
            <li>
                <button type="button" @click="choose('')"
                        class="w-full text-right px-3 py-2 text-[11px] text-zinc-500 hover:bg-zinc-900">
                    {{ $clearLabel }}
                </button>
            </li>
            <template x-for="option in filtered" :key="option.v">
                <li role="option" :aria-selected="value === option.v ? 'true' : 'false'">
                    <button type="button" @click="choose(option.v)"
                            class="w-full text-right px-3 py-2 text-[11px] transition-colors"
                            :class="value === option.v ? 'text-brand-300 bg-brand-500/10 font-bold' : 'text-zinc-300 hover:bg-zinc-900'">
                        <span x-text="option.l"></span>
                    </button>
                </li>
            </template>
            <li x-show="filtered.length === 0" class="px-3 py-3 text-center text-[10px] text-zinc-600">موردی پیدا نشد</li>
        </ul>
    </div>
</div>
