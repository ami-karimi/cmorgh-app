@php
    use App\Support\JalaliDateTime;
    use App\Support\PersianNumber;
    $fa = fn ($value) => PersianNumber::format($value);
    $roleLabels = config('announcements.roles', []);
    $channelLabels = config('announcements.channels', []);
    $statusLabels = config('announcements.statuses', []);
    $counts = $dashboard['counts'];
    $totals = $dashboard['totals'];

    $statCards = [
        ['label' => 'کل اطلاعیه‌ها', 'value' => $fa($counts['total']), 'icon' => 'bell', 'tone' => 'brand'],
        ['label' => 'اطلاعیه‌های فعال', 'value' => $fa($counts['active']), 'icon' => 'eye', 'tone' => 'success'],
        ['label' => 'پیش‌نویس‌ها', 'value' => $fa($counts['draft']), 'icon' => 'book', 'tone' => 'muted'],
        ['label' => 'زمان‌بندی‌شده', 'value' => $fa($counts['scheduled']), 'icon' => 'clock', 'tone' => 'warning'],
        ['label' => 'منقضی‌شده', 'value' => $fa($counts['expired']), 'icon' => 'alert', 'tone' => 'danger'],
        ['label' => 'کل بازدیدها', 'value' => $fa($totals['impressions']), 'icon' => 'activity', 'tone' => 'brand'],
        ['label' => 'کاربران مشاهده‌کننده', 'value' => $fa($totals['unique']), 'icon' => 'users', 'tone' => 'success'],
        ['label' => 'کلیک روی بنر و دکمه', 'value' => $fa($totals['banner_clicks'] + $totals['cta_clicks']), 'icon' => 'arrow', 'tone' => 'brand'],
        ['label' => 'نرخ کلیک (CTR)', 'value' => PersianNumber::percent($totals['ctr']), 'icon' => 'chart', 'tone' => 'warning'],
        ['label' => 'خوانده‌شده و بسته‌شده', 'value' => $fa($totals['reads'] + $totals['dismissals']), 'icon' => 'check', 'tone' => 'muted'],
    ];

    $chartLabels = [];
    $chartImpressions = [];
    $chartClicks = [];
    foreach ($dashboard['series'] as $date => $point) {
        $chartLabels[] = JalaliDateTime::display($date, 'm/d');
        $chartImpressions[] = (int) $point['impressions'];
        $chartClicks[] = (int) $point['clicks'];
    }
@endphp

<div class="ann-page">
    <header class="ann-heading">
        <div class="ann-heading-main">
            <span class="ann-mark"><x-ui.icon name="bell" /></span>
            <div>
                <h1>مدیریت اطلاعیه‌ها و تبلیغات</h1>
                <p>بنر، پاپ‌آپ و مرکز اطلاعیه؛ مخاطب و محل نمایش را دقیق انتخاب کنید.</p>
            </div>
        </div>
        <div class="ann-heading-actions">
            <a href="{{ route('announcements.center') }}" class="commerce-button commerce-button-secondary">
                <x-ui.icon name="eye" /><span>مرکز اطلاعیه‌ها</span>
            </a>
            <a href="{{ route('admin.announcements.create') }}" class="commerce-button">
                <x-ui.icon name="plus" /><span>اطلاعیه جدید</span>
            </a>
        </div>
    </header>

    @if(session('success'))
        <div role="status" class="commerce-alert commerce-alert-success"><x-ui.icon name="check" /><div>{{ session('success') }}</div></div>
    @endif
    @if(session('error'))
        <div role="alert" class="commerce-alert commerce-alert-error"><x-ui.icon name="alert" /><div>{{ session('error') }}</div></div>
    @endif

    <nav class="ann-tabs" role="tablist" aria-label="بخش‌های مدیریت اطلاعیه">
        @foreach(['dashboard' => ['داشبورد', 'chart'], 'list' => ['همه اطلاعیه‌ها', 'layers'], 'categories' => ['دسته‌بندی‌ها', 'grid'], 'media' => ['کتابخانه تصاویر', 'download']] as $key => $details)
            <button type="button" role="tab" wire:click="setTab('{{ $key }}')" class="ann-tab {{ $tab === $key ? 'is-active' : '' }}" aria-selected="{{ $tab === $key ? 'true' : 'false' }}">
                <x-ui.icon :name="$details[1]" /><span>{{ $details[0] }}</span>
            </button>
        @endforeach
    </nav>

    @if($tab === 'dashboard')
        <section class="ann-stat-grid" aria-label="آمار کلی اطلاعیه‌ها">
            @foreach($statCards as $card)
                <article class="ann-stat-card ann-stat-card--{{ $card['tone'] }}">
                    <span class="ann-stat-icon"><x-ui.icon :name="$card['icon']" /></span>
                    <div><span>{{ $card['label'] }}</span><strong>{{ $card['value'] }}</strong></div>
                </article>
            @endforeach
        </section>

        <div class="ann-dashboard-columns">
            <section class="commerce-panel ann-chart-panel">
                <div class="commerce-panel-head">
                    <div><h2>روند نمایش و کلیک</h2><p>۱۴ روز اخیر؛ نمایش‌ها با گزارش واقعی کاربران محاسبه می‌شوند.</p></div>
                    <span class="commerce-badge">{{ PersianNumber::percent($totals['ctr']) }} CTR</span>
                </div>
                <div class="ann-chart-body">
                    @if(array_sum($chartImpressions) === 0 && array_sum($chartClicks) === 0)
                        <div class="ann-empty-inline"><x-ui.icon name="chart" /><p>هنوز نمایشی ثبت نشده است. پس از انتشار اولین اطلاعیه، نمودار اینجا ساخته می‌شود.</p></div>
                    @else
                        <div class="ann-chart-canvas"><canvas id="annDashboardChart" role="img" aria-label="نمودار نمایش و کلیک ۱۴ روز اخیر"></canvas></div>
                    @endif
                </div>
            </section>

            <section class="commerce-panel">
                <div class="commerce-panel-head"><div><h2>پربازدیدترین‌ها</h2><p>بر اساس تعداد نمایش ثبت‌شده</p></div></div>
                <div class="ann-mini-list">
                    @forelse($dashboard['top'] as $top)
                        <a href="{{ route('admin.announcements.stats', $top->id) }}" class="ann-mini-row">
                            <span class="ann-mini-rank">{{ $fa($loop->iteration) }}</span>
                            <span class="ann-mini-title">{{ $top->title }}</span>
                            <span class="ann-mini-value">{{ $fa($top->impressions_count) }} <small>نمایش</small></span>
                        </a>
                    @empty
                        <div class="ann-empty-inline"><x-ui.icon name="chart" /><p>هنوز داده‌ای برای مقایسه وجود ندارد.</p></div>
                    @endforelse
                </div>
            </section>
        </div>

        <section class="commerce-panel">
            <div class="commerce-panel-head">
                <div><h2>آخرین اطلاعیه‌ها</h2><p>مدیریت سریع وضعیت و ورود به ویرایش</p></div>
                <button type="button" wire:click="setTab('list')" class="commerce-button commerce-button-quiet">همه اطلاعیه‌ها</button>
            </div>
            <div class="ann-recent-list">
                @forelse($dashboard['recent'] as $announcement)
                    <article class="ann-recent-row" wire:key="recent-{{ $announcement->id }}">
                        <div class="ann-recent-main">
                            @if($announcement->cover_url)
                                <img src="{{ $announcement->cover_url }}" alt="" class="ann-thumb" loading="lazy" width="64" height="44">
                            @else
                                <span class="ann-thumb ann-thumb--placeholder"><x-ui.icon :name="$announcement->category?->icon_name ?: 'bell'" /></span>
                            @endif
                            <div>
                                <strong>{{ $announcement->title }}</strong>
                                <small>{{ $announcement->category?->name ?: 'بدون دسته' }} · {{ $announcement->created_at ? JalaliDateTime::display($announcement->created_at, 'Y/m/d') : '—' }}</small>
                            </div>
                        </div>
                        <span class="ann-badge ann-badge--{{ $announcement->state_tone }}">{{ $announcement->state_label }}</span>
                        <div class="ann-row-actions">
                            <a href="{{ route('admin.announcements.edit', $announcement->id) }}" class="ann-action">ویرایش</a>
                            <a href="{{ route('admin.announcements.stats', $announcement->id) }}" class="ann-action">آمار</a>
                            <button type="button" wire:click="toggleStatus({{ $announcement->id }})" class="ann-action">{{ $announcement->status === 'published' ? 'توقف' : 'انتشار' }}</button>
                        </div>
                    </article>
                @empty
                    <div class="ann-empty">
                        <span class="ann-mark"><x-ui.icon name="bell" /></span>
                        <strong>اولین اطلاعیه خود را بسازید</strong>
                        <p>با قالب‌های آماده، بنر و پاپ‌آپ حرفه‌ای بسازید و مخاطب آن را دقیق انتخاب کنید.</p>
                        <a href="{{ route('admin.announcements.create') }}" class="commerce-button">ساخت اطلاعیه</a>
                    </div>
                @endforelse
            </div>
        </section>

        @if(array_sum($chartImpressions) > 0 || array_sum($chartClicks) > 0)
            @script
            <script>
                (function () {
                    const canvas = document.getElementById('annDashboardChart');
                    if (!canvas || !window.Chart) return;
                    const previous = Chart.getChart(canvas);
                    if (previous) previous.destroy();
                    new Chart(canvas.getContext('2d'), {
                        type: 'line',
                        data: {
                            labels: @json($chartLabels),
                            datasets: [
                                { label: 'نمایش', data: @json($chartImpressions), borderColor: '#60a5fa', backgroundColor: 'rgba(59,130,246,.14)', fill: true, tension: .35, borderWidth: 2, pointRadius: 2 },
                                { label: 'کلیک', data: @json($chartClicks), borderColor: '#34d399', backgroundColor: 'rgba(16,185,129,.10)', fill: true, tension: .35, borderWidth: 2, pointRadius: 2 }
                            ]
                        },
                        options: {
                            responsive: true, maintainAspectRatio: false,
                            interaction: { mode: 'index', intersect: false },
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
    @endif

    @if($tab === 'list')
        <section class="commerce-panel">
            <div class="ann-filter-bar">
                <div class="ann-search">
                    <x-ui.icon name="search" />
                    <input type="search" wire:model.live.debounce.400ms="search" placeholder="جستجوی عنوان یا متن اطلاعیه…" aria-label="جستجوی اطلاعیه">
                </div>
                <select wire:model.live="statusFilter" aria-label="فیلتر وضعیت" class="commerce-input ann-filter-select">
                    <option value="all">همه وضعیت‌ها</option>
                    <option value="active">فعال</option>
                    <option value="published">منتشرشده</option>
                    <option value="draft">پیش‌نویس</option>
                    <option value="scheduled">زمان‌بندی‌شده</option>
                    <option value="expired">منقضی‌شده</option>
                    <option value="archived">بایگانی</option>
                </select>
                <select wire:model.live="channelFilter" aria-label="فیلتر روش نمایش" class="commerce-input ann-filter-select">
                    <option value="all">همه روش‌های نمایش</option>
                    @foreach($channelLabels as $key => $channel)
                        <option value="{{ $key }}">{{ $channel['label'] }}</option>
                    @endforeach
                </select>
                <select wire:model.live="categoryFilter" aria-label="فیلتر دسته" class="commerce-input ann-filter-select">
                    <option value="all">همه دسته‌ها</option>
                    <option value="none">بدون دسته</option>
                    @foreach($categories as $category)
                        <option value="{{ $category->id }}">{{ $category->name }}</option>
                    @endforeach
                </select>
                <select wire:model.live="sort" aria-label="ترتیب" class="commerce-input ann-filter-select">
                    <option value="priority">اولویت</option>
                    <option value="newest">جدیدترین</option>
                    <option value="oldest">قدیمی‌ترین</option>
                    <option value="views">پربازدیدترین</option>
                    <option value="title">عنوان</option>
                </select>
            </div>

            <div class="ann-table-wrap">
                <table class="ann-table">
                    <thead>
                        <tr>
                            <th>اطلاعیه</th>
                            <th>دسته</th>
                            <th>نمایش</th>
                            <th>مخاطب</th>
                            <th>زمان‌بندی</th>
                            <th>وضعیت</th>
                            <th>آمار</th>
                            <th>عملیات</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($announcements as $announcement)
                            <tr wire:key="announcement-{{ $announcement->id }}">
                                <td>
                                    <div class="ann-cell-main">
                                        @if($announcement->cover_url)
                                            <img src="{{ $announcement->cover_url }}" alt="" class="ann-thumb" loading="lazy" width="64" height="44">
                                        @else
                                            <span class="ann-thumb ann-thumb--placeholder"><x-ui.icon :name="$announcement->category?->icon_name ?: 'bell'" /></span>
                                        @endif
                                        <div class="ann-cell-copy">
                                            <strong>{{ $announcement->title }}</strong>
                                            <small>{{ \Illuminate\Support\Str::limit($announcement->short_description ?: $announcement->excerpt, 60) }}</small>
                                            <span class="ann-priority">اولویت {{ $fa($announcement->priority) }}</span>
                                        </div>
                                    </div>
                                </td>
                                <td>
                                    @if($announcement->category)
                                        <span class="ann-category-chip" style="--ann-cat: {{ $announcement->category->color }}; --ann-cat-bg: {{ $announcement->category->bg_color }};">
                                            <x-ui.icon :name="$announcement->category->icon_name" />{{ $announcement->category->name }}
                                        </span>
                                    @else
                                        <span class="ann-muted">بدون دسته</span>
                                    @endif
                                </td>
                                <td>
                                    <div class="ann-chip-row">
                                        @foreach(array_slice($announcement->channelList(), 0, 2) as $channel)
                                            <span class="ann-chip">{{ $channelLabels[$channel]['label'] ?? $channel }}</span>
                                        @endforeach
                                        @if(count($announcement->channelList()) > 2)
                                            <span class="ann-chip ann-chip--more">+{{ $fa(count($announcement->channelList()) - 2) }}</span>
                                        @endif
                                    </div>
                                </td>
                                <td>
                                    <span class="ann-audience">
                                        @foreach(array_slice($announcement->roleList(), 0, 2) as $role)
                                            {{ $roleLabels[$role] ?? $role }}@if(! $loop->last) · @endif
                                        @endforeach
                                        @if(count($announcement->roleList()) > 2) · +{{ $fa(count($announcement->roleList()) - 2) }} @endif
                                    </span>
                                </td>
                                <td class="ann-nowrap">
                                    <span class="ann-date">از {{ $announcement->starts_at ? JalaliDateTime::display($announcement->starts_at, 'Y/m/d H:i') : 'انتشار فوری' }}</span>
                                    <span class="ann-date">تا {{ $announcement->ends_at ? JalaliDateTime::display($announcement->ends_at, 'Y/m/d H:i') : 'بدون پایان' }}</span>
                                </td>
                                <td><span class="ann-badge ann-badge--{{ $announcement->state_tone }}">{{ $announcement->state_label }}</span></td>
                                <td class="ann-nowrap">
                                    <span class="ann-stat-mini"><x-ui.icon name="eye" />{{ $fa($announcement->impressions_count) }}</span>
                                    <span class="ann-stat-mini"><x-ui.icon name="arrow" />{{ $fa($announcement->banner_clicks_count + $announcement->cta_clicks_count) }}</span>
                                    <span class="ann-stat-mini ann-stat-mini--ctr">{{ PersianNumber::percent($announcement->ctr) }}</span>
                                </td>
                                <td>
                                    <div class="ann-row-actions">
                                        <a href="{{ route('admin.announcements.edit', $announcement->id) }}" class="ann-action">ویرایش</a>
                                        <a href="{{ route('admin.announcements.stats', $announcement->id) }}" class="ann-action">آمار</a>
                                        <button type="button" wire:click="toggleStatus({{ $announcement->id }})" class="ann-action">{{ $announcement->status === 'published' ? 'توقف' : 'انتشار' }}</button>
                                        <button type="button" wire:click="duplicate({{ $announcement->id }})" class="ann-action">کپی</button>
                                        <button type="button" wire:click="delete({{ $announcement->id }})" wire:confirm="این اطلاعیه و آمار آن حذف شود؟" class="ann-action ann-action--danger">حذف</button>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="8">
                                <div class="ann-empty">
                                    <span class="ann-mark"><x-ui.icon name="search" /></span>
                                    <strong>اطلاعیه‌ای با این فیلتر پیدا نشد</strong>
                                    <p>فیلترها را تغییر دهید یا یک اطلاعیه جدید بسازید.</p>
                                </div>
                            </td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if($announcements->hasPages())
                <div class="ann-pagination">{{ $announcements->links() }}</div>
            @endif
        </section>
    @endif

    @if($tab === 'categories')
        <div class="ann-two-columns">
            <section class="commerce-panel">
                <div class="commerce-panel-head">
                    <div><h2>{{ $categoryId ? 'ویرایش دسته‌بندی' : 'دسته‌بندی جدید' }}</h2><p>رنگ و آیکن هر دسته در همه سطوح نمایش استفاده می‌شود.</p></div>
                    @if($categoryId)<button type="button" wire:click="resetCategoryForm" class="commerce-button commerce-button-quiet">انصراف</button>@endif
                </div>
                <form wire:submit="saveCategory" class="ann-form-body">
                    <div class="ann-fields">
                        <div class="commerce-field ann-wide">
                            <label for="category-name">نام دسته</label>
                            <input id="category-name" wire:model.live.debounce.300ms="categoryName" class="commerce-input" maxlength="120" placeholder="مثلاً جشنواره نوروزی">
                            @error('categoryName')<p class="commerce-field-error">{{ $message }}</p>@enderror
                        </div>
                        <div class="commerce-field">
                            <label for="category-slug">شناسه انگلیسی <span class="commerce-optional">اختیاری</span></label>
                            <input id="category-slug" wire:model="categorySlug" dir="ltr" class="commerce-input" maxlength="120" placeholder="spring-sale">
                            @error('categorySlug')<p class="commerce-field-error">{{ $message }}</p>@enderror
                        </div>
                        <div class="commerce-field">
                            <label for="category-icon">آیکن</label>
                            <select id="category-icon" wire:model="categoryIcon" class="commerce-input">
                                @foreach($iconOptions as $icon => $label)
                                    <option value="{{ $icon }}">{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="commerce-field">
                            <label for="category-color">رنگ دسته</label>
                            <div class="ann-color-input">
                                <input id="category-color" type="color" wire:model.live="categoryColor" aria-label="انتخاب رنگ دسته">
                                <input type="text" wire:model.live.debounce.300ms="categoryColor" dir="ltr" maxlength="7" class="commerce-input">
                            </div>
                            @error('categoryColor')<p class="commerce-field-error">{{ $message }}</p>@enderror
                        </div>
                        <div class="commerce-field">
                            <label for="category-sort">ترتیب نمایش</label>
                            <input id="category-sort" type="number" min="0" max="9999" wire:model="categorySort" class="commerce-input commerce-numeric" dir="ltr">
                        </div>
                        <div class="commerce-field ann-wide">
                            <label for="category-description">توضیح کوتاه <span class="commerce-optional">اختیاری</span></label>
                            <input id="category-description" wire:model="categoryDescription" class="commerce-input" maxlength="255">
                        </div>
                    </div>
                    <label class="commerce-check"><input type="checkbox" wire:model="categoryActive">دسته فعال باشد</label>
                    <button type="submit" wire:loading.attr="disabled" class="commerce-button">
                        <x-ui.icon name="check" />{{ $categoryId ? 'ذخیره دسته' : 'افزودن دسته' }}
                    </button>
                </form>
            </section>

            <section class="commerce-panel">
                <div class="commerce-panel-head"><div><h2>دسته‌بندی‌های موجود</h2><p>{{ $fa($categories->count()) }} دسته ثبت شده است.</p></div></div>
                <div class="ann-category-list">
                    @foreach($categories as $category)
                        <div class="ann-category-row" wire:key="category-{{ $category->id }}">
                            <span class="ann-category-dot" style="background: {{ $category->color }}"><x-ui.icon :name="$category->icon_name" /></span>
                            <div class="ann-category-copy">
                                <strong>{{ $category->name }}</strong>
                                <small>{{ $fa($category->announcements_count) }} اطلاعیه · {{ $category->is_active ? 'فعال' : 'غیرفعال' }}</small>
                            </div>
                            <div class="ann-row-actions">
                                <button type="button" wire:click="editCategory({{ $category->id }})" class="ann-action">ویرایش</button>
                                <button type="button" wire:click="toggleCategory({{ $category->id }})" class="ann-action">{{ $category->is_active ? 'غیرفعال' : 'فعال' }}</button>
                                <button type="button" wire:click="deleteCategory({{ $category->id }})" wire:confirm="این دسته حذف شود؟" class="ann-action ann-action--danger">حذف</button>
                            </div>
                        </div>
                    @endforeach
                </div>
            </section>
        </div>
    @endif

    @if($tab === 'media')
        <div class="ann-two-columns">
            <section class="commerce-panel">
                <div class="commerce-panel-head"><div><h2>افزودن تصویر</h2><p>JPG، PNG یا WebP تا ۶ مگابایت؛ فایل به WebP فشرده و بندانگشتی ساخته می‌شود.</p></div></div>
                <form wire:submit="uploadMedia" class="ann-form-body">
                    <div class="commerce-field">
                        <label for="media-files">انتخاب فایل‌ها</label>
                        <input id="media-files" type="file" wire:model="mediaUploads" multiple accept="image/jpeg,image/png,image/webp" class="ann-file-input">
                        @error('mediaUploads')<p class="commerce-field-error">{{ $message }}</p>@enderror
                        @error('mediaUploads.*')<p class="commerce-field-error">{{ $message }}</p>@enderror
                    </div>
                    <div class="commerce-field">
                        <label for="media-alt">متن جایگزین <span class="commerce-optional">برای دسترس‌پذیری</span></label>
                        <input id="media-alt" wire:model="mediaAlt" class="commerce-input" maxlength="250" placeholder="مثلاً بنر جشنواره تخفیف زمستانه">
                    </div>
                    <div wire:loading wire:target="mediaUploads" class="ann-upload-hint">در حال بارگذاری…</div>
                    <button type="submit" wire:loading.attr="disabled" class="commerce-button"><x-ui.icon name="plus" />افزودن به کتابخانه</button>
                </form>
            </section>

            <section class="commerce-panel">
                <div class="commerce-panel-head"><div><h2>کتابخانه رسانه</h2><p>تصاویر قابل استفاده مجدد در همه اطلاعیه‌ها.</p></div><span class="commerce-badge">{{ $fa($media->count()) }} تصویر</span></div>
                <div class="ann-media-grid">
                    @forelse($media as $item)
                        <article class="ann-media-card" wire:key="media-{{ $item->id }}">
                            <img src="{{ $item->thumb_url }}" alt="{{ $item->alt ?: 'تصویر کتابخانه' }}" loading="lazy">
                            <div class="ann-media-meta">
                                <span dir="ltr">{{ $item->width }}×{{ $item->height }}</span>
                                <span>{{ PersianNumber::format(round($item->size_bytes / 1024)) }} KB</span>
                            </div>
                            <div class="ann-media-actions">
                                <button type="button" onclick="window.copyToClipboard('{{ $item->url }}', 'آدرس تصویر')" class="ann-action">کپی آدرس</button>
                                <button type="button" wire:click="deleteMedia({{ $item->id }})" wire:confirm="این تصویر حذف شود؟" class="ann-action ann-action--danger">حذف</button>
                            </div>
                        </article>
                    @empty
                        <div class="ann-empty ann-empty--wide"><span class="ann-mark"><x-ui.icon name="download" /></span><strong>کتابخانه خالی است</strong><p>اولین تصویر را از فرم کنار اضافه کنید.</p></div>
                    @endforelse
                </div>
            </section>
        </div>
    @endif
</div>
