<div class="store-page" dir="rtl" x-data="{ openFaq: null }">
    <x-feature-unavailable :feature="\App\Services\SiteFeatures::STORE" />
    <x-account-stock />
    <div class="store-container">

        {{-- ================= SUCCESS ================= --}}
        @if (session()->has('success_order'))
            <div class="max-w-lg mx-auto my-10">
                <div class="store-panel text-center relative overflow-hidden">
                    <div class="mx-auto w-16 h-16 rounded-2xl bg-emerald-500/10 border border-emerald-500/25 text-emerald-400 flex items-center justify-center">
                        <svg class="w-8 h-8" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.2" d="M5 13l4 4L19 7"/></svg>
                    </div>
                    <h1 class="mt-5 text-xl font-black text-white">خرید با موفقیت ثبت شد</h1>
                    <p class="mt-2 text-xs text-zinc-400 leading-7">{{ session('success_order') }}</p>

                    @if(session()->has('new_account'))
                        <div class="mt-6 rounded-2xl border border-amber-500/20 bg-amber-500/[0.04] p-4 text-right space-y-3">
                            <p class="text-[10px] font-bold text-amber-400">اطلاعات ورود به پنل (فقط یک‌بار نمایش داده می‌شود)</p>
                            <div class="flex items-center justify-between gap-3 text-xs">
                                <span class="text-zinc-400">نام کاربری</span>
                                <span class="font-mono text-zinc-100" dir="ltr">{{ session('username') }}</span>
                            </div>
                            <div class="flex items-center justify-between gap-3 text-xs">
                                <span class="text-zinc-400">رمز عبور</span>
                                <span class="font-mono text-emerald-400 font-bold" dir="ltr">{{ session('password') }}</span>
                            </div>
                        </div>
                    @endif

                    <div class="mt-6 grid gap-2">
                        <a href="{{ route('login') }}" wire:navigate class="store-btn store-btn--primary store-btn--block">ورود به پنل و دریافت اطلاعات</a>
                        <button wire:click="$set('step', 1); session()->forget('success_order');" class="store-btn store-btn--secondary store-btn--block">خرید سرویس جدید</button>
                    </div>
                </div>
            </div>
        @else

        {{-- ================= HERO (only on catalogue step) ================= --}}
        @if($step === 1)
            <section class="store-hero">
                <div>
                    <span class="store-eyebrow">
                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-width="2" stroke-linecap="round" stroke-linejoin="round" d="M13 10V3L4 14h7v7l9-11h-7z"/></svg>
                        سرویس VPN و V2Ray
                    </span>
                    <h1 class="store-title">اتصال سریع، پایدار و امن؛<br class="hidden sm:block"> با سرویس مناسب خودت</h1>
                    <p class="store-sub">پلن موردنظرت را انتخاب کن، در چند مرحله خرید کن و بلافاصله اطلاعات اتصال را از پنل کاربری دریافت کن.</p>
                    <div class="store-actions">
                        <a href="#plans" class="store-btn store-btn--primary">
                            مشاهده پلن‌ها
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-width="2" stroke-linecap="round" stroke-linejoin="round" d="M19 14l-7 7m0 0l-7-7m7 7V3"/></svg>
                        </a>
                        <a href="{{ route('tutorials.index') }}" wire:navigate class="store-btn store-btn--secondary">راهنمای اتصال</a>
                    </div>
                    <div class="mt-6 flex flex-wrap gap-2">
                        @foreach(['تحویل خودکار پس از پرداخت', 'مدیریت سرویس از پنل کاربری', 'امکان تمدید آنلاین'] as $chip)
                            <span class="store-filter-chip">
                                <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                                {{ $chip }}
                            </span>
                        @endforeach
                    </div>
                </div>

                <div class="store-hero-card hidden lg:block">
                    <div class="flex items-center justify-between px-2 pt-1 pb-3">
                        <span class="text-[10px] font-bold text-zinc-400">وضعیت سرویس</span>
                        <span class="inline-flex items-center gap-1.5 text-[10px] font-bold text-emerald-400"><span class="store-dot"></span> آماده فروش</span>
                    </div>
                    <svg viewBox="0 0 420 190" class="w-full h-auto" role="img" aria-label="نمای شبکه اتصال امن">
                        <defs>
                            <linearGradient id="storeLine" x1="0" y1="0" x2="1" y2="1">
                                <stop offset="0%" stop-color="#3b82f6" stop-opacity=".55"/>
                                <stop offset="100%" stop-color="#0ea5e9" stop-opacity=".15"/>
                            </linearGradient>
                        </defs>
                        <g fill="none" stroke="url(#storeLine)" stroke-width="1.2">
                            <path d="M70 140 L150 96 L235 132 L318 78 L360 120"/>
                            <path d="M70 140 L150 96 L208 60 L318 78"/>
                            <path d="M150 96 L235 132 L318 78"/>
                        </g>
                        <g fill="#0d1727" stroke="#3f6ea8" stroke-width="1.4">
                            <circle cx="70" cy="140" r="6"/><circle cx="150" cy="96" r="6"/>
                            <circle cx="208" cy="60" r="6"/><circle cx="235" cy="132" r="6"/>
                            <circle cx="318" cy="78" r="6"/><circle cx="360" cy="120" r="6"/>
                        </g>
                        <g fill="#93c5fd" font-size="8" font-family="inherit">
                            <text x="42" y="160">دستگاه شما</text>
                            <text x="126" y="82">سرور ۱</text>
                            <text x="292" y="64">سرور ۲</text>
                        </g>
                    </svg>
                    <div class="store-hero-card__row">
                        <span class="store-hero-card__label">پروتکل‌های قابل ارائه</span>
                        <span class="store-hero-card__value">V2Ray · WireGuard · L2TP</span>
                    </div>
                    <div class="store-hero-card__row">
                        <span class="store-hero-card__label">مدیریت مصرف</span>
                        <span class="store-hero-card__value">از پنل کاربری</span>
                    </div>
                </div>
            </section>
        @endif

        {{-- ================= STEP 1: CATALOGUE ================= --}}
        @if($step === 1)
            <section id="plans" class="store-section" x-data="{ showMobileFilters: false }">
                <div class="store-section__head">
                    <div>
                        <h2 class="store-section__title">انتخاب پلن</h2>
                        <p class="store-section__sub">پلن‌ها مستقیماً از سیستم فروش آرتا خوانده می‌شوند؛ قیمت نهایی بر اساس حساب شما محاسبه شده است.</p>
                    </div>
                    <p class="text-[11px] text-zinc-500">{{ number_format($plans->count()) }} پلن قابل خرید</p>
                </div>

                <div class="store-tabs" role="group" aria-label="دسته‌بندی سرویس">
                    <button type="button" wire:click="setCategory('all')" class="store-tab" aria-pressed="{{ $category === 'all' ? 'true' : 'false' }}">
                        همه سرویس‌ها <span class="store-tab__count">{{ $allPlansCount }}</span>
                    </button>
                    @foreach($categories as $cat)
                        <button type="button" wire:click="setCategory('{{ $cat['key'] }}')" class="store-tab" aria-pressed="{{ $category === $cat['key'] ? 'true' : 'false' }}">
                            <x-ui.icon :name="$cat['icon']" class="w-3.5 h-3.5" />
                            {{ $cat['label'] }} <span class="store-tab__count">{{ $cat['count'] }}</span>
                        </button>
                    @endforeach
                </div>

                <div class="store-toolbar">
                    <select wire:model.live="sortBy" class="store-select" aria-label="مرتب‌سازی">
                        <option value="recommended">مرتب‌سازی: پیشنهادی</option>
                        <option value="price_asc">ارزان‌ترین</option>
                        <option value="price_desc">گران‌ترین</option>
                        <option value="volume_desc">بیشترین حجم</option>
                    </select>
                    <select wire:model.live="volumeFilter" class="store-select hidden md:block" aria-label="فیلتر حجم">
                        <option value="all">همه حجم‌ها</option>
                        <option value="small">تا ۳۰ گیگ</option>
                        <option value="medium">۳۱ تا ۸۰ گیگ</option>
                        <option value="large">بیش از ۸۰ گیگ</option>
                        <option value="unlimited">نامحدود</option>
                    </select>
                    <select wire:model.live="durationFilter" class="store-select hidden md:block" aria-label="فیلتر مدت">
                        <option value="all">همه مدت‌ها</option>
                        <option value="short">تا یک ماه</option>
                        <option value="medium">یک تا سه ماه</option>
                        <option value="long">بیش از سه ماه</option>
                        <option value="no_expire">بدون انقضا</option>
                    </select>
                    <select wire:model.live="priceFilter" class="store-select hidden md:block" aria-label="فیلتر قیمت">
                        <option value="all">همه قیمت‌ها</option>
                        <option value="low">تا ۱۰۰ هزار تومان</option>
                        <option value="mid">۱۰۰ تا ۳۰۰ هزار تومان</option>
                        <option value="high">بیش از ۳۰۰ هزار تومان</option>
                    </select>
                    <button type="button" class="store-btn store-btn--secondary store-filters-toggle" @click="showMobileFilters = true">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-width="1.8" stroke-linecap="round" d="M4 6h16M7 12h10M10 18h4"/></svg>
                        فیلترها
                        @if($filtersActive > 0)<span class="store-tab__count">({{ $filtersActive }})</span>@endif
                    </button>
                    <div class="flex-1"></div>
                    @if($filtersActive > 0)
                        <button type="button" wire:click="clearFilters" class="store-btn store-btn--ghost">پاک‌کردن فیلترها</button>
                    @endif
                </div>

                <div class="store-loading mt-4">
                    <div wire:loading.delay wire:target="sortBy,volumeFilter,durationFilter,priceFilter,setCategory,clearFilters" class="store-loading__overlay">
                        <span class="store-spinner"></span> در حال به‌روزرسانی…
                    </div>

                    <div class="store-grid" wire:loading.class.delay="opacity-60">
                        @forelse($plans as $plan)
                            <article class="store-plan" wire:key="plan-{{ $plan->id }}">
                                <div class="store-plan__top">
                                    <span class="store-badge">
                                        <x-ui.icon :name="$plan->catalog_category_icon" class="w-3 h-3" />
                                        {{ $plan->catalog_category_label }}
                                    </span>
                                    @if($bestValueId === $plan->id)
                                        <span class="store-badge store-badge--muted">به‌صرفه‌ترین</span>
                                    @endif
                                </div>

                                <h3 class="store-plan__name">{{ $plan->name }}</h3>

                                <div class="store-plan__price">
                                    <strong>{{ number_format((int) $plan->final_sell_price) }}</strong>
                                    <span>تومان</span>
                                </div>

                                <div class="store-plan__meta">
                                    <div class="store-meta-row"><span>حجم</span><b>{{ \App\Livewire\Store\Storefront::volumeLabel($plan) }}</b></div>
                                    <div class="store-meta-row"><span>مدت اعتبار</span><b>{{ \App\Livewire\Store\Storefront::durationLabel($plan) }}</b></div>
                                    <div class="store-meta-row"><span>دستگاه هم‌زمان</span><b>{{ $plan->multi_login ?: 1 }} دستگاه</b></div>
                                </div>

                                <div class="store-plan__features">
                                    <span class="store-filter-chip">تحویل خودکار</span>
                                    <span class="store-filter-chip">تمدیدپذیر</span>
                                    <span class="store-filter-chip">پنل مدیریت</span>
                                </div>

                                <div class="store-plan__cta">
                                    <button type="button" wire:click="selectPlan({{ $plan->id }})" @disabled(! \App\Services\SiteFeatures::enabled(\App\Services\SiteFeatures::STORE)) class="store-btn store-btn--primary flex-1">خرید سرویس</button>
                                    <button type="button" wire:click="openDetails({{ $plan->id }})" class="store-btn store-btn--secondary">جزئیات</button>
                                </div>
                            </article>
                        @empty
                            <div class="store-empty">
                                <div class="w-12 h-12 rounded-2xl bg-white/[0.04] border border-white/10 text-zinc-400 flex items-center justify-center">
                                    <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" d="M21 21l-4.35-4.35M17 11a6 6 0 11-12 0 6 6 0 0112 0z"/></svg>
                                </div>
                                <h3 class="mt-4 text-sm font-black text-white">پلنی با این فیلترها پیدا نشد</h3>
                                <p class="mt-2 text-xs text-zinc-500 leading-7">فیلترها را تغییر دهید یا همه پلن‌ها را ببینید.</p>
                                <button type="button" wire:click="clearFilters" class="store-btn store-btn--secondary mt-4">نمایش همه پلن‌ها</button>
                            </div>
                        @endforelse
                    </div>
                </div>

                {{-- Mobile filters bottom sheet --}}
                <div x-show="showMobileFilters" x-cloak class="md:hidden">
                    <div class="store-drawer" @click.self="showMobileFilters = false">
                        <div class="store-drawer__panel">
                            <div class="flex items-center justify-between mb-4">
                                <h3 class="text-sm font-black text-white">فیلتر پلن‌ها</h3>
                                <button type="button" class="store-close" @click="showMobileFilters = false" aria-label="بستن فیلترها">
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-width="2" stroke-linecap="round" d="M6 18L18 6M6 6l12 12"/></svg>
                                </button>
                            </div>
                            <div class="space-y-3">
                                <div class="store-field">
                                    <label>مرتب‌سازی</label>
                                    <select wire:model.live="sortBy" class="store-select w-full">
                                        <option value="recommended">پیشنهادی</option>
                                        <option value="price_asc">ارزان‌ترین</option>
                                        <option value="price_desc">گران‌ترین</option>
                                        <option value="volume_desc">بیشترین حجم</option>
                                    </select>
                                </div>
                                <div class="store-field">
                                    <label>حجم</label>
                                    <select wire:model.live="volumeFilter" class="store-select w-full">
                                        <option value="all">همه حجم‌ها</option>
                                        <option value="small">تا ۳۰ گیگ</option>
                                        <option value="medium">۳۱ تا ۸۰ گیگ</option>
                                        <option value="large">بیش از ۸۰ گیگ</option>
                                        <option value="unlimited">نامحدود</option>
                                    </select>
                                </div>
                                <div class="store-field">
                                    <label>قیمت</label>
                                    <select wire:model.live="priceFilter" class="store-select w-full">
                                        <option value="all">همه قیمت‌ها</option>
                                        <option value="low">تا ۱۰۰ هزار تومان</option>
                                        <option value="mid">۱۰۰ تا ۳۰۰ هزار تومان</option>
                                        <option value="high">بیش از ۳۰۰ هزار تومان</option>
                                    </select>
                                </div>
                                <div class="store-field">
                                    <label>مدت اعتبار</label>
                                    <select wire:model.live="durationFilter" class="store-select w-full">
                                        <option value="all">همه مدت‌ها</option>
                                        <option value="short">تا یک ماه</option>
                                        <option value="medium">یک تا سه ماه</option>
                                        <option value="long">بیش از سه ماه</option>
                                        <option value="no_expire">بدون انقضا</option>
                                    </select>
                                </div>
                            </div>
                            <div class="mt-5 grid grid-cols-2 gap-2">
                                <button type="button" wire:click="clearFilters" class="store-btn store-btn--secondary">پاک‌کردن</button>
                                <button type="button" class="store-btn store-btn--primary" @click="showMobileFilters = false">اعمال</button>
                            </div>
                        </div>
                    </div>
                </div>
            </section>

            {{-- Benefits --}}
            <section class="store-section">
                <div class="store-section__head">
                    <div>
                        <h2 class="store-section__title">چرا این سرویس‌ها؟</h2>
                        <p class="store-section__sub">فقط قابلیت‌هایی که واقعاً در زیرساخت و پنل وجود دارند.</p>
                    </div>
                </div>
                <div class="store-benefits">
                    @foreach([
                        ['zap', 'تحویل سریع', 'پس از تأیید پرداخت، اطلاعات اتصال در پنل کاربری ساخته می‌شود.'],
                        ['wallet', 'پرداخت‌های متنوع', 'کیف پول، واریز بانکی با تأیید پیامکی یا فیش بانکی.'],
                        ['chart', 'نمایش مصرف', 'حجم مصرف‌شده و باقی‌مانده را در پنل و صفحه وضعیت ببینید.'],
                        ['refresh', 'تمدید آنلاین', 'تمدید و تغییر حجم بدون نیاز به خرید مجدد یا ساخت اکانت جدید.'],
                        ['headset', 'پشتیبانی فنی', 'از طریق تیکت و کانال پشتیبانی، در جریان وضعیت سرویس هستید.'],
                        ['users', 'اتصال چند دستگاه', 'تعداد دستگاه هم‌زمان در هر پلن مشخص است و توسط سرور کنترل می‌شود.'],
                    ] as [$icon, $title, $desc])
                        <div class="store-benefit">
                            <span class="store-benefit__icon"><x-ui.icon :name="$icon" class="w-4 h-4" /></span>
                            <h3>{{ $title }}</h3>
                            <p>{{ $desc }}</p>
                        </div>
                    @endforeach
                </div>
            </section>

            {{-- Connection guide --}}
            <section class="store-section">
                <div class="store-section__head">
                    <div>
                        <h2 class="store-section__title">راهنمای اتصال</h2>
                        <p class="store-section__sub">سیستم‌عامل خود را انتخاب کنید و راهنمای اختصاصی را ببینید.</p>
                    </div>
                    <a href="{{ route('tutorials.index') }}" wire:navigate class="store-btn store-btn--ghost">همه راهنماها</a>
                </div>
                <div class="store-os-grid">
                    @foreach([
                        ['اندروید', 'کلاینت‌های سازگار: v2rayNG، Hiddify', 'phone'],
                        ['iOS', 'کلاینت‌های سازگار: Streisand، Hiddify', 'phone'],
                        ['ویندوز', 'کلاینت‌های سازگار: v2rayN، Hiddify', 'monitor'],
                        ['مک‌اوب‌اس', 'کلاینت‌های سازگار: V2Box، Hiddify', 'laptop'],
                    ] as [$os, $hint, $icon])
                        <a href="{{ route('tutorials.index') }}" wire:navigate class="store-os">
                            <x-ui.icon :name="$icon" class="w-5 h-5 text-brand-300" />
                            <strong>{{ $os }}</strong>
                            <span>{{ $hint }}</span>
                            <span class="text-[11px] font-bold text-brand-300 mt-1">مشاهده راهنما ←</span>
                        </a>
                    @endforeach
                </div>
                <p class="mt-3 text-[11px] text-zinc-500 leading-6">فایل‌ها و راهنمای نصب از <a href="{{ route('downloads.index') }}" wire:navigate class="text-brand-300 hover:text-brand-200">مرکز دانلود</a> قابل دریافت است.</p>
            </section>

            {{-- FAQ --}}
            <section class="store-section" id="faq">
                <div class="store-section__head">
                    <div>
                        <h2 class="store-section__title">سوالات متداول</h2>
                        <p class="store-section__sub">پاسخ کوتاه به پرتکرارترین سوال‌ها.</p>
                    </div>
                </div>
                <div class="store-faq">
                    @foreach([
                        ['چطور سرویس خریداری کنم؟', 'پلن مناسب را انتخاب کنید، وارد حساب کاربری شوید، روش پرداخت را انتخاب و سفارش را نهایی کنید. پس از تأیید پرداخت، سرویس روی پنل ساخته می‌شود.'],
                        ['بعد از خرید چطور اطلاعات اتصال را دریافت کنم؟', 'در پنل کاربری، بخش سرویس‌ها، لینک اشتراک و QR مخصوص سرویس شما نمایش داده می‌شود. همان لینک را در کلاینت وارد کنید.'],
                        ['چطور حجم باقی‌مانده را ببینم؟', 'در پنل کاربری و همچنین صفحه وضعیت اشتراک، حجم کل، مصرف‌شده و باقی‌مانده به‌روز نمایش داده می‌شود.'],
                        ['چطور اشتراک را تمدید کنم؟', 'از صفحه سرویس، دکمه تمدید را بزنید و پلن تمدید را انتخاب کنید. لینک اشتراک شما تغییر نمی‌کند.'],
                        ['اگر حجم تمام شود چه اتفاقی می‌افتد؟', 'مطابق تنظیمات پنل، اتصال غیرفعال می‌شود تا زمانی که حجم اضافه یا سرویس تمدید شود.'],
                        ['آیا امکان استفاده روی چند دستگاه وجود دارد؟', 'بله، تعداد دستگاه هم‌زمان در مشخصات هر پلن ذکر شده و توسط سرور کنترل می‌شود.'],
                        ['چطور با پشتیبانی ارتباط بگیرم؟', 'از بخش پشتیبانی در پنل کاربری می‌توانید تیکت ثبت کنید یا از کانال پشتیبانی استفاده کنید.'],
                    ] as [$q, $a])
                        <details>
                            <summary>{{ $q }}</summary>
                            <p>{{ $a }}</p>
                        </details>
                    @endforeach
                </div>
            </section>
        @endif

        {{-- ================= CHECKOUT STEPS ================= --}}
        @if(in_array($step, [2, 3]) && $selectedPlan)
            <div class="store-section">
                <div class="store-steps">
                    @foreach([1 => 'انتخاب پلن', 2 => 'بررسی سفارش', 3 => 'پرداخت'] as $num => $label)
                        <span class="store-step {{ $step === $num ? 'store-step--active' : ($step > $num ? 'store-step--done' : '') }}">
                            <span class="store-step__num">{{ $step > $num ? '✓' : $num }}</span>{{ $label }}
                        </span>
                    @endforeach
                </div>

                <div class="grid grid-cols-1 lg:grid-cols-12 gap-4">
                    {{-- Summary --}}
                    <aside class="lg:col-span-4 order-2 lg:order-1">
                        <div class="store-panel lg:sticky lg:top-24">
                            <div class="flex items-center justify-between mb-3">
                                <h2 class="store-panel__title">خلاصه سفارش</h2>
                                <button wire:click="previousStep" class="text-[11px] font-bold text-brand-300 hover:text-brand-200">ویرایش</button>
                            </div>
                            <div class="store-summary__row"><span>پلن</span><b>{{ $selectedPlan->name }}</b></div>
                            <div class="store-summary__row"><span>حجم</span><b>{{ \App\Livewire\Store\Storefront::volumeLabel($selectedPlan) }}</b></div>
                            <div class="store-summary__row"><span>مدت اعتبار</span><b>{{ \App\Livewire\Store\Storefront::durationLabel($selectedPlan) }}</b></div>
                            <div class="store-summary__row"><span>تعداد</span><b>۱ سرویس</b></div>
                            <div class="store-summary__row"><span>نوع سفارش</span><b class="{{ $orderMode === 'renew' ? 'text-brand-300' : '' }}">{{ $orderMode === 'renew' ? 'تمدید سرویس موجود' : 'سرویس جدید' }}</b></div>
                            @if($orderMode === 'renew' && $renewalAccountId)
                                @php $selectedRenewAccount = $renewableAccounts->firstWhere('id', (int) $renewalAccountId); @endphp
                                <div class="store-summary__row"><span>سرویس در حال تمدید</span><b dir="ltr">{{ $selectedRenewAccount?->username ?? '—' }}</b></div>
                            @endif
                            @if($discountAmount > 0)
                                <div class="store-summary__row text-emerald-400"><span>تخفیف</span><b class="text-emerald-400">- {{ number_format((int) $discountAmount) }} تومان</b></div>
                            @endif
                            <div class="store-summary__row store-summary__total">
                                <span class="text-zinc-300 font-bold">مبلغ نهایی</span>
                                <b class="text-lg text-white">{{ number_format((int) $selectedPlanPrice) }} <span class="text-[10px] text-zinc-500 font-normal">تومان</span></b>
                            </div>
                            @if($step === 2)
                                <div class="mt-4">
                                    <label class="block text-[10px] font-bold text-zinc-400 mb-1.5">کد تخفیف</label>
                                    <div class="flex gap-2">
                                        <input wire:model="couponCode" dir="ltr" maxlength="64" autocomplete="off" class="store-select flex-1" placeholder="کد تخفیف">
                                        <button type="button" wire:click="applyCoupon" wire:loading.attr="disabled" class="store-btn store-btn--secondary">اعمال</button>
                                    </div>
                                    @if($couponCode)<button type="button" wire:click="removeCoupon" class="mt-2 text-[10px] font-bold text-zinc-400 hover:text-white">حذف کد</button>@endif
                                    @error('couponCode')<p class="mt-2 text-[10px] text-rose-400">{{ $message }}</p>@enderror
                                </div>
                            @endif
                        </div>
                    </aside>

                    {{-- Main --}}
                    <div class="lg:col-span-8 order-1 lg:order-2">
                        @if($step === 2)
                            <div class="store-panel">
                                <h2 class="store-panel__title">ادامه خرید</h2>
                                <p class="mt-1 text-xs text-zinc-500 leading-7">برای ثبت سفارش باید وارد حساب کاربری شوید؛ اطلاعات مشتری از حساب شما خوانده می‌شود.</p>

                                @auth
                                    <div class="mt-4 rounded-xl border border-emerald-500/20 bg-emerald-500/[0.05] p-4">
                                        <div class="flex items-center justify-between gap-3">
                                            <div>
                                                <p class="text-[10px] text-emerald-400 font-bold">وارد شده به عنوان</p>
                                                <p class="text-sm font-bold text-white mt-1">{{ auth()->user()->name }}</p>
                                                <p class="text-[10px] text-zinc-500 font-mono mt-0.5" dir="ltr">{{ auth()->user()->phone ?? auth()->user()->email }}</p>
                                            </div>
                                            <span class="text-[10px] font-bold text-zinc-400">موجودی: {{ number_format((int) auth()->user()->balance) }} تومان</span>
                                        </div>
                                    </div>
                                    @if($renewableAccounts->isNotEmpty())
                                        <div class="mt-5 rounded-2xl border border-zinc-700/60 bg-zinc-950/40 p-4">
                                            <h3 class="text-sm font-black text-white">این سفارش برای چه منظوری است؟</h3>
                                            <p class="mt-1 text-[11px] text-zinc-400 leading-6">شما سرویس هم‌نوع دارید؛ اگر می‌خواهید سرویس فعلی‌تان تمدید شود «تمدید سرویس موجود» را انتخاب کنید. خرید سرویس جدید یک اکانت جداگانه می‌سازد.</p>
                                            <div class="mt-3 grid sm:grid-cols-2 gap-2">
                                                <label class="flex items-start gap-2.5 rounded-xl border p-3 cursor-pointer {{ $orderMode === 'renew' ? 'border-brand-500 bg-brand-500/10' : 'border-zinc-700/60 bg-zinc-950/40' }}">
                                                    <input type="radio" wire:model.live="orderMode" value="renew" @disabled(! \App\Services\SiteFeatures::enabled(\App\Services\SiteFeatures::RENEWAL)) class="mt-1">
                                                    <span>
                                                        <strong class="block text-xs font-black text-white">تمدید سرویس موجود</strong>
                                                        <small class="mt-1 block text-[10px] text-zinc-400 leading-5">همان اکانت و کانفیگ فعلی تمدید می‌شود.</small>
                                                    </span>
                                                </label>
                                                <label class="flex items-start gap-2.5 rounded-xl border p-3 cursor-pointer {{ $orderMode === 'new' ? 'border-brand-500 bg-brand-500/10' : 'border-zinc-700/60 bg-zinc-950/40' }}">
                                                    <input type="radio" wire:model.live="orderMode" value="new" class="mt-1">
                                                    <span>
                                                        <strong class="block text-xs font-black text-white">خرید سرویس جدید</strong>
                                                        <small class="mt-1 block text-[10px] text-zinc-400 leading-5">یک اکانت جداگانه جدید صادر می‌شود.</small>
                                                    </span>
                                                </label>
                                            </div>
                                            @if($orderMode === 'renew')
                                                <label class="mt-3 block text-[10px] font-bold text-zinc-400 mb-1.5">سرویس مورد نظر برای تمدید</label>
                                                <select wire:model.live="renewalAccountId" class="store-select w-full">
                                                    <option value="">یک سرویس انتخاب کنید…</option>
                                                    @foreach($renewableAccounts as $renewAcc)
                                                        <option value="{{ $renewAcc->id }}">{{ $renewAcc->username }} — {{ $renewAcc->group?->name ?? 'سرویس' }} — انقضا: {{ $renewAcc->expire_date ? jdate($renewAcc->expire_date)->format('Y/m/d') : 'نامحدود' }} — {{ $renewAcc->is_enabled ? 'فعال' : 'غیرفعال' }}</option>
                                                    @endforeach
                                                </select>
                                            @else
                                                <label class="mt-3 flex items-start gap-2.5 rounded-xl border border-amber-500/20 bg-amber-500/5 p-3 cursor-pointer">
                                                    <input type="checkbox" wire:model="confirmNewService" class="mt-1">
                                                    <span class="text-[11px] text-amber-300 font-bold leading-6">می‌دانم این خرید سرویس جدید است و برای سرویس‌های فعلی من تمدید انجام نمی‌شود.</span>
                                                </label>
                                            @endif
                                            @error('renewal')<p role="alert" class="mt-2 text-[11px] text-rose-400">{{ $message }}</p>@enderror
                                        </div>
                                    @endif

                                    <div class="mt-4 flex flex-col sm:flex-row gap-2">
                                        <button wire:click="goToPayment" @disabled(! \App\Services\SiteFeatures::enabled(\App\Services\SiteFeatures::STORE) || $orderMode !== 'renew' && app(\App\Services\AccountInventory::class)->remaining() === 0) class="store-btn store-btn--primary flex-1">ادامه به پرداخت</button>
                                        <button wire:click="previousStep" class="store-btn store-btn--secondary">بازگشت</button>
                                    </div>
                                @else
                                    <div class="mt-4 flex flex-col sm:flex-row gap-2">
                                        <a href="{{ route('login') }}" class="store-btn store-btn--primary flex-1">ورود / ثبت‌نام و ادامه</a>
                                        <button wire:click="previousStep" class="store-btn store-btn--secondary">بازگشت</button>
                                    </div>
                                @endauth
                            </div>
                        @endif

                        @if($step === 3)
                            <div class="store-panel">
                                <h2 class="store-panel__title">روش پرداخت</h2>
                                <div class="mt-4">
                                    @include('livewire.store.payment-methods')
                                </div>

                                @error('wallet')<p role="alert" class="mt-3 text-xs text-rose-400">{{ $message }}</p>@enderror
                                @error('renewal')<p role="alert" class="mt-3 text-xs text-rose-400">{{ $message }}</p>@enderror

                                @if($paymentMethod === 'wallet')
                                    <div class="mt-4 rounded-2xl border border-zinc-700/60 bg-zinc-950/50 p-5 text-center">
                                        <p class="text-[11px] text-zinc-400 font-bold">موجودی کیف پول</p>
                                        <p class="mt-2 text-2xl font-black text-white" dir="ltr">{{ number_format((int) auth()->user()->balance) }} <span class="text-xs text-zinc-500">تومان</span></p>
                                        @if(auth()->user()->balance < $selectedPlanPrice)
                                            <p class="mt-3 text-[11px] text-rose-400 font-bold">موجودی کافی نیست؛ از واریز بانکی یا فیش استفاده کنید.</p>
                                        @endif
                                    </div>
                                @endif

                                @if($paymentMethod === 'receipt')
                                    <div class="mt-4 rounded-2xl border border-zinc-700/60 bg-zinc-950/50 p-4" x-data="{ copied:false }">
                                        @if($bankDetails)
                                            <p class="text-[10px] text-zinc-500 mb-2">شماره کارت برای واریز</p>
                                            <div class="flex items-center justify-between gap-3 bg-zinc-900 rounded-xl border border-zinc-800 p-3">
                                                <div>
                                                    <p class="text-base font-black text-white font-mono tracking-widest" dir="ltr">{{ $bankDetails->card_number }}</p>
                                                    <p class="text-[10px] text-zinc-400 mt-1">{{ $bankDetails->account_name }}</p>
                                                </div>
                                                <button type="button" @click="navigator.clipboard.writeText('{{ $bankDetails->card_number }}'); copied=true; setTimeout(() => copied=false, 1500)" class="store-btn store-btn--secondary">
                                                    <span x-show="!copied">کپی</span><span x-show="copied" x-cloak class="text-emerald-400">کپی شد</span>
                                                </button>
                                            </div>
                                        @else
                                            <p class="text-xs text-rose-400 font-bold">اطلاعات حساب بانکی ثبت نشده است؛ با پشتیبانی تماس بگیرید.</p>
                                        @endif

                                        <div class="mt-4">
                                            <label class="block text-[10px] font-bold text-zinc-400 mb-2">آپلود فیش واریزی</label>
                                            <input wire:model="receipt" type="file" accept="image/*" class="store-select w-full">
                                            <div wire:loading wire:target="receipt" class="mt-2 text-[10px] text-amber-400">در حال آپلود…</div>
                                            @if($receipt)<p class="mt-2 text-[10px] text-emerald-400 font-bold">فایل انتخاب شد.</p>@endif
                                            @error('receipt')<p class="mt-2 text-[10px] text-rose-400">{{ $message }}</p>@enderror
                                        </div>
                                    </div>
                                @endif

                                <div class="mt-5 flex flex-col sm:flex-row gap-2">
                                    <button wire:click="submitOrder" wire:loading.attr="disabled" wire:target="submitOrder,receipt" class="store-btn store-btn--primary flex-1" @disabled(! \App\Services\SiteFeatures::enabled(\App\Services\SiteFeatures::STORE) || ($orderMode !== 'renew' && app(\App\Services\AccountInventory::class)->remaining() === 0) || (auth()->user()->balance < $selectedPlanPrice && $paymentMethod === 'wallet'))>
                                        <span wire:loading.remove wire:target="submitOrder,receipt">ثبت سفارش و پرداخت</span>
                                        <span wire:loading wire:target="submitOrder,receipt">در حال پردازش…</span>
                                    </button>
                                    <button wire:click="previousStep" class="store-btn store-btn--secondary">بازگشت</button>
                                </div>
                            </div>
                        @endif
                    </div>
                </div>
            </div>
        @endif

        @if($step === 4 && $pendingOrder)
            @include('livewire.store.bank-order-status')
        @endif
        @endif
    </div>

    {{-- ================= PLAN DETAILS MODAL ================= --}}
    @if($detailPlan)
        <div class="store-modal" role="dialog" aria-modal="true" aria-labelledby="plan-detail-title" @keydown.escape.window="$wire.closeDetails()">
            <div class="store-modal__panel">
                <div class="store-modal__head">
                    <div>
                        <span class="store-badge">
                            <x-ui.icon :name="$detailPlan->catalog_category_icon" class="w-3 h-3" />
                            {{ $detailPlan->catalog_category_label }}
                        </span>
                        <h2 id="plan-detail-title" class="mt-2 text-base font-black text-white">{{ $detailPlan->name }}</h2>
                        <p class="mt-1 text-[11px] text-zinc-400 leading-6">خرید یک‌مرحله‌ای؛ پس از پرداخت اطلاعات اتصال در پنل کاربری ساخته می‌شود.</p>
                    </div>
                    <button type="button" wire:click="closeDetails" class="store-close" aria-label="بستن جزئیات">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-width="2" stroke-linecap="round" d="M6 18L18 6M6 6l12 12"/></svg>
                    </button>
                </div>
                <div class="store-modal__body">
                    <div class="grid grid-cols-2 gap-2">
                        <div class="rounded-xl border border-white/8 bg-white/[0.02] p-3">
                            <p class="text-[10px] text-zinc-500">حجم</p>
                            <p class="mt-1 text-sm font-bold text-white">{{ \App\Livewire\Store\Storefront::volumeLabel($detailPlan) }}</p>
                        </div>
                        <div class="rounded-xl border border-white/8 bg-white/[0.02] p-3">
                            <p class="text-[10px] text-zinc-500">مدت اعتبار</p>
                            <p class="mt-1 text-sm font-bold text-white">{{ \App\Livewire\Store\Storefront::durationLabel($detailPlan) }}</p>
                        </div>
                        <div class="rounded-xl border border-white/8 bg-white/[0.02] p-3">
                            <p class="text-[10px] text-zinc-500">دستگاه هم‌زمان</p>
                            <p class="mt-1 text-sm font-bold text-white">{{ $detailPlan->multi_login ?: 1 }} دستگاه</p>
                        </div>
                        <div class="rounded-xl border border-white/8 bg-white/[0.02] p-3">
                            <p class="text-[10px] text-zinc-500">تمدید</p>
                            <p class="mt-1 text-sm font-bold text-white">امکان تمدید از پنل</p>
                        </div>
                    </div>

                    <div>
                        <p class="text-[11px] font-bold text-zinc-300 mb-2">این پلن شامل:</p>
                        <ul class="space-y-1.5 text-[11px] text-zinc-400">
                            @foreach(['ایجاد خودکار سرویس پس از تأیید پرداخت', 'مدیریت و مشاهده مصرف از پنل کاربری', 'امکان تمدید و تغییر حجم', 'پشتیبانی فنی از طریق تیکت'] as $feature)
                                <li class="flex items-center gap-2"><span class="text-emerald-400">✓</span>{{ $feature }}</li>
                            @endforeach
                        </ul>
                    </div>

                    <div class="flex items-center justify-between gap-3 rounded-xl border border-white/8 bg-white/[0.02] p-3">
                        <span class="text-[11px] text-zinc-400">مبلغ قابل پرداخت</span>
                        <span class="text-xl font-black text-white">{{ number_format((int) $detailPlan->final_sell_price) }} <span class="text-[10px] text-zinc-500 font-normal">تومان</span></span>
                    </div>

                    <button type="button" wire:click="buyFromDetails" @disabled(! \App\Services\SiteFeatures::enabled(\App\Services\SiteFeatures::STORE)) class="store-btn store-btn--primary store-btn--block">انتخاب و ادامه خرید</button>
                </div>
            </div>
        </div>
    @endif
</div>
