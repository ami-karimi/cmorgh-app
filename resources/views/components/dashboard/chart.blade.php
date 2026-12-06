@props(['id', 'type' => 'line', 'tall' => false, 'empty' => false, 'emptyTitle' => 'داده‌ای برای نمایش در این بازه ثبت نشده است.'])
@if ($empty)
    <div class="dash-empty">
        <span class="dash-empty-icon"><x-dashboard.icon name="chart" style="width:1.1rem;height:1.1rem" /></span>
        <strong>نموداری برای نمایش نیست</strong>
        <p>{{ $emptyTitle }}</p>
    </div>
@else
    <div class="dash-chart {{ $tall ? 'dash-chart--tall' : '' }} {{ $type === 'doughnut' ? 'dash-chart--donut' : '' }}">
        <canvas data-dash-chart="{{ $id }}" aria-label="نمودار {{ $id }}" role="img"></canvas>
    </div>
@endif
