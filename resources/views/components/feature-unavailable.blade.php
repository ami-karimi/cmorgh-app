@props(['feature'])
@if(! \App\Services\SiteFeatures::enabled($feature))
    <div role="status" class="my-4 rounded-xl border border-amber-500/30 bg-amber-500/10 p-4 text-sm text-amber-400">
        {{ \App\Services\SiteFeatures::message($feature) }}
    </div>
@endif
