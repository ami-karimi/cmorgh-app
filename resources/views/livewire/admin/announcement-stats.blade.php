@php
    use App\Support\JalaliDateTime;
    use App\Support\PersianNumber;
    $fa = fn ($value) => PersianNumber::format($value);
    $eventLabels = config('announcements.events', []);
    $totals = $summary['totals'];
    $counters = $summary['counters'];

    $cards = [
        ['label' => 'نمایش (Impression)', 'value' => $fa($counters['impressions']), 'icon' => 'eye', 'tone' => 'brand'],
        ['label' => 'کاربران یکتا', 'value' => $fa($summary['unique_viewers']), 'icon' => 'users', 'tone' => 'success'],
        ['label' => 'کلیک روی بنر', 'value' => $fa($counters['banner_clicks']), 'icon' => 'arrow', 'tone' => 'brand'],
        ['label' => 'کلیک روی دکمه', 'value' => $fa($counters['cta_clicks']), 'icon' => 'zap', 'tone' => 'success'],
        ['label' => 'نرخ کلیک (CTR)', 'value' => PersianNumber::percent($summary['ctr']), 'icon' => 'chart', 'tone' => 'warning'],
        ['label' => 'بستن پاپ‌آپ/بنر', 'value' => $fa($counters['dismissals']), 'icon' => 'close', 'tone' => 'danger'],
        ['label' => 'خواندن محتوا', 'value' => $fa($counters['reads']), 'icon' => 'book', 'tone' => 'muted'],
        ['label' => 'نمایش پاپ‌آپ', 'value' => $fa($totals['popup_view'] ?? 0), 'icon' => 'grid', 'tone' => 'brand'],
    ];
@endphp

<div class="ann-page">
    <header class="ann-heading">
        <div class="ann-heading-main">
            <a href="{{ route('admin.announcements') }}" class="ann-back" aria-label="بازگشت"><x-ui.icon name="arrow" /></a>
            <div>
                <h1>آمار «{{ $announcement->title }}»</h1>
                <p>{{ $announcement->category?->name ?: 'بدون دسته' }} · {{ $announcement->state_label }} · {{ $announcement->published_at ? JalaliDateTime::display($announcement->published_at, 'Y/m/d H:i') : 'منتشر نشده' }}</p>
            </div>
        </div>
        <div class="ann-heading-actions">
            <select wire:model.live="days" class="commerce-input ann-filter-select" aria-label="بازه زمانی"><option value="7">۷ روز</option><option value="30">۳۰ روز</option><option value="90">۹۰ روز</option><option value="180">۱۸۰ روز</option></select>
            <a href="{{ route('admin.announcements.edit', $announcement->id) }}" class="commerce-button commerce-button-secondary">ویرایش اطلاعیه</a>
            <a href="{{ route('announcements.center') }}" class="commerce-button commerce-button-quiet">مرکز اطلاعیه‌ها</a>
        </div>
    </header>

    <section class="ann-stat-grid ann-stat-grid--four" aria-label="آمار اطلاعیه">
        @foreach($cards as $card)
            <article class="ann-stat-card ann-stat-card--{{ $card['tone'] }}">
                <span class="ann-stat-icon"><x-ui.icon :name="$card['icon']" /></span>
                <div><span>{{ $card['label'] }}</span><strong>{{ $card['value'] }}</strong></div>
            </article>
        @endforeach
    </section>

    <section class="commerce-panel">
        <div class="commerce-panel-head"><div><h2>روند روزانه</h2><p>نمایش‌ها و کلیک‌های ثبت‌شده در {{ $fa($days) }} روز گذشته.</p></div><span class="commerce-badge">{{ PersianNumber::percent($summary['ctr']) }} CTR</span></div>
        <div class="ann-chart-body">
            @if(array_sum($impressions) === 0 && array_sum($clicks) === 0)
                <div class="ann-empty-inline"><x-ui.icon name="chart" /><p>در این بازه، نمایش یا کلیکی ثبت نشده است.</p></div>
            @else
                <div class="ann-chart-canvas"><canvas id="annStatsChart" role="img" aria-label="نمودار روزانه نمایش و کلیک"></canvas></div>
            @endif
        </div>
    </section>

    <div class="ann-dashboard-columns">
        <section class="commerce-panel">
            <div class="commerce-panel-head"><div><h2>تفکیک بر اساس نقش</h2><p>کدام گروه بیشتر دیده و کلیک کرده است.</p></div></div>
            <div class="ann-table-wrap">
                <table class="ann-table">
                    <thead><tr><th>نقش</th><th>نمایش</th><th>کلیک</th><th>خواندن</th><th>CTR</th></tr></thead>
                    <tbody>
                        @forelse($roles as $role)
                            <tr><td>{{ $role['role'] }}</td><td>{{ $fa($role['impressions']) }}</td><td>{{ $fa($role['clicks']) }}</td><td>{{ $fa($role['reads']) }}</td><td>{{ $role['impressions'] > 0 ? PersianNumber::percent(round($role['clicks'] / $role['impressions'] * 100, 1)) : '—' }}</td></tr>
                        @empty
                            <tr><td colspan="5"><div class="ann-empty-inline"><x-ui.icon name="users" /><p>داده‌ای برای تفکیک نقش ثبت نشده است.</p></div></td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>

        <section class="commerce-panel">
            <div class="commerce-panel-head"><div><h2>رخدادهای اخیر</h2><p>۲۰ رخداد آخر با زمان شمسی.</p></div></div>
            <div class="ann-event-list">
                @forelse($recentEvents as $event)
                    <div class="ann-event-row">
                        <span class="ann-event-dot"></span>
                        <span class="ann-event-name">{{ $eventLabels[$event->event] ?? $event->event }}</span>
                        <span class="ann-event-role">{{ config('announcements.roles.' . $event->role, $event->role === 'guest' ? 'مهمان' : $event->role) }}</span>
                        <time>{{ JalaliDateTime::display($event->occurred_at, 'm/d H:i') }}</time>
                    </div>
                @empty
                    <div class="ann-empty-inline"><x-ui.icon name="activity" /><p>هنوز رخدادی ثبت نشده است.</p></div>
                @endforelse
            </div>
        </section>
    </div>

    <div class="commerce-alert"><x-ui.icon name="shield" /><div><strong>دقت آمار</strong><p>هر رخداد با کلید یکتا در پایگاه داده ثبت می‌شود؛ نمایش تکراری در رندر مجدد، رفرش یا چند تب، آمار را چند برابر نمی‌کند. برای هر کاربر، هر رخداد روزانه یک‌بار و بستن/خواندن یک‌بار در عمر اطلاعیه شمرده می‌شود.</p></div></div>

    @if(array_sum($impressions) > 0 || array_sum($clicks) > 0)
        @script
        <script>
            (function () {
                const canvas = document.getElementById('annStatsChart');
                if (!canvas || !window.Chart) return;
                const previous = Chart.getChart(canvas);
                if (previous) previous.destroy();
                new Chart(canvas.getContext('2d'), {
                    type: 'bar',
                    data: {
                        labels: @json($labels),
                        datasets: [
                            { label: 'نمایش', data: @json($impressions), backgroundColor: 'rgba(59,130,246,.35)', borderColor: '#60a5fa', borderWidth: 1, borderRadius: 6 },
                            { label: 'کلیک', data: @json($clicks), backgroundColor: 'rgba(16,185,129,.30)', borderColor: '#34d399', borderWidth: 1, borderRadius: 6 }
                        ]
                    },
                    options: {
                        responsive: true, maintainAspectRatio: false,
                        plugins: { legend: { position: 'bottom', labels: { color: '#a5b4c9', font: { size: 11 }, usePointStyle: true, padding: 16 } } },
                        scales: {
                            x: { ticks: { color: '#64748b', font: { size: 9 } }, grid: { display: false } },
                            y: { beginAtZero: true, ticks: { color: '#64748b', font: { size: 9 }, precision: 0 }, grid: { color: 'rgba(36,50,71,.5)' } }
                        }
                    }
                });
            })();
        </script>
        @endscript
    @endif
</div>
