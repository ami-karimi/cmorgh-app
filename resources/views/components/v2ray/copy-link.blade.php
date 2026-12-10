@props(['url' => null, 'label' => 'لینک اشتراک'])

@if($url)
    <div {{ $attributes->merge(['class' => 'w-full']) }} x-data="{ copied: false }">
        <label class="block text-[11px] font-bold text-zinc-400 mb-1.5">{{ $label }}</label>
        <div class="flex items-center gap-2">
            <input type="text" readonly value="{{ $url }}" dir="ltr" class="flex-1 min-w-0 bg-zinc-900 border border-zinc-800 rounded-xl text-zinc-300 text-xs p-2.5 font-mono">
            <button type="button"
                    @click="navigator.clipboard.writeText('{{ $url }}').then(() => { copied = true; setTimeout(() => copied = false, 1500); })"
                    class="shrink-0 px-3 py-2.5 text-[11px] font-bold rounded-xl bg-brand-500/10 text-brand-400 border border-brand-500/30 hover:bg-brand-500/20 transition">
                <span x-show="!copied">کپی</span>
                <span x-show="copied" x-cloak>کپی شد</span>
            </button>
        </div>
    </div>
@endif
