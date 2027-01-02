<div class="relative w-full">
    <x-feature-unavailable :feature="\App\Services\SiteFeatures::STORE" />
    <x-account-stock />
    <div class="flex flex-wrap justify-center gap-2 mb-8" role="group" aria-label="انتخاب دسته سرویس">
        @foreach($categories as $cat)
            <button type="button" wire:click="setCategory('{{ $cat['key'] }}')" wire:loading.attr="disabled" wire:target="setCategory"
                    aria-pressed="{{ $activeCategory === $cat['key'] ? 'true' : 'false' }}"
                    class="store-tab {{ $activeCategory === $cat['key'] ? '' : '' }}">
                <x-ui.icon :name="$cat['icon']" class="w-3.5 h-3.5" />
                {{ $cat['label'] }}
                <span class="store-tab__count">{{ $cat['count'] }}</span>
            </button>
        @endforeach
    </div>

    <div class="store-grid">
        @forelse($packages as $package)
            <article class="store-plan" wire:key="package-{{ $package->id }}">
                <div class="store-plan__top">
                    <span class="store-badge">
                        <x-ui.icon :name="$package->catalog_category_icon" class="w-3 h-3" />
                        {{ $package->catalog_category_label }}
                    </span>
                </div>
                <h3 class="store-plan__name">{{ $package->name }}</h3>
                <div class="store-plan__price">
                    <strong>{{ number_format((int) $package->final_sell_price) }}</strong>
                    <span>تومان</span>
                </div>
                <div class="store-plan__meta">
                    <div class="store-meta-row"><span>حجم</span><b>{{ \App\Livewire\Store\Storefront::volumeLabel($package) }}</b></div>
                    <div class="store-meta-row"><span>مدت اعتبار</span><b>{{ \App\Livewire\Store\Storefront::durationLabel($package) }}</b></div>
                    <div class="store-meta-row"><span>دستگاه هم‌زمان</span><b>{{ $package->multi_login ?: 1 }} دستگاه</b></div>
                </div>
                <div class="store-plan__cta">
                    @if(\App\Services\SiteFeatures::enabled(\App\Services\SiteFeatures::STORE))
                    <a href="{{ route('store.index', ['category' => $package->catalog_category, 'plan' => $package->id]) }}" wire:navigate class="store-btn store-btn--primary flex-1">انتخاب و خرید</a>
                    @else
                        <button type="button" disabled class="store-btn store-btn--secondary flex-1">سفارش غیرفعال است</button>
                    @endif
                </div>
            </article>
        @empty
            <div class="store-empty">
                <h3 class="text-sm font-black text-white">فعلاً پلنی برای فروش موجود نیست</h3>
                <p class="mt-2 text-xs text-zinc-500 leading-7">پلن‌های این بخش غیرفعال یا در حال به‌روزرسانی هستند؛ کمی بعد دوباره سر بزنید.</p>
                <a href="{{ route('store.index') }}" wire:navigate class="store-btn store-btn--secondary mt-4">مشاهده فروشگاه</a>
            </div>
        @endforelse
    </div>
</div>
