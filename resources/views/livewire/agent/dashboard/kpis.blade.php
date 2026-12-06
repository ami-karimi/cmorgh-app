<section aria-label="آمار کلیدی نمایندگی">
    <div class="dash-kpis">
        @foreach ($payload['metrics']['kpis'] as $kpi)
            <x-dashboard.kpi :kpi="$kpi" />
        @endforeach
    </div>
</section>
