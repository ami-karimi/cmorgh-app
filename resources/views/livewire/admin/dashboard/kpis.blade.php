<section aria-label="آمار کلیدی">
    <div class="dash-kpis">
        @foreach ($payload['metrics']['kpis'] as $kpi)
            <x-dashboard.kpi :kpi="$kpi" />
        @endforeach
    </div>
</section>
