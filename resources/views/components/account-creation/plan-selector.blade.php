@props([
    'plans' => [],
    'selected' => null,
    'priceLabel' => 'هزینه برای شما',
    'emptyHint' => '',
    'tab' => 'volume',
    'tabCounts' => ['volume' => 0, 'unlimited' => 0],
])
@php
    $tabLabel = $tab === 'unlimited' ? 'نامحدود' : 'حجمی';
    $emptyText = $tab === 'unlimited'
        ? 'در دسته «نامحدود» تعرفه‌ای برای این سرویس پیدا نشد.'
        : 'در دسته «حجمی» تعرفه‌ای برای این سرویس پیدا نشد.';
@endphp
<div class="grid gap-2">
    <div class="acct-plan-tabs" role="tablist" aria-label="دسته‌بندی تعرفه">
        <button type="button" role="tab" aria-selected="{{ $tab === 'volume' ? 'true' : 'false' }}" wire:click="setPlanTab('volume')">
            حجمی
            <span class="acct-plan-tab-count">{{ number_format($tabCounts['volume']) }}</span>
        </button>
        <button type="button" role="tab" aria-selected="{{ $tab === 'unlimited' ? 'true' : 'false' }}" wire:click="setPlanTab('unlimited')">
            نامحدود
            <span class="acct-plan-tab-count">{{ number_format($tabCounts['unlimited']) }}</span>
        </button>
    </div>

    <div class="acct-toolbar">
        <div class="relative flex-1 min-w-[150px]">
            <x-ui.icon name="search" class="w-3.5 h-3.5 absolute top-1/2 -translate-y-1/2 start-3 text-zinc-500" />
            <input type="search" wire:model.live.debounce.300ms="searchPlan"
                   @keydown.enter.prevent
                   class="commerce-input ps-9" style="min-height: 40px;"
                   placeholder="جستجو در تعرفه‌های {{ $tabLabel }}…" aria-label="جستجوی تعرفه">
        </div>
        <span class="commerce-badge commerce-badge-muted">{{ number_format(count($plans)) }} تعرفه</span>
    </div>

    <div class="acct-plans" role="listbox" aria-label="تعرفه‌های {{ $tabLabel }}" wire:loading.class="opacity-60" wire:target="searchPlan,setPlanTab">
        @forelse ($plans as $plan)
            <button type="button" class="acct-plan"
                    wire:click="$set('group_id', {{ $plan['id'] }})"
                    role="option" aria-selected="{{ (string) $selected === (string) $plan['id'] ? 'true' : 'false' }}"
                    wire:key="plan-{{ $plan['id'] }}">
                <span class="acct-plan-name">{{ $plan['name'] }}</span>
                <span class="acct-plan-facts">
                    <span>{{ $plan['facts']['volume'] }}</span>
                    <span>{{ $plan['facts']['duration'] }}</span>
                    @if ($plan['facts']['speed'])
                        <span>{{ $plan['facts']['speed'] }}</span>
                    @endif
                    <span>{{ $plan['facts']['connections'] }}</span>
                </span>
                <span class="acct-plan-price">
                    <span>
                        <b>{{ number_format($plan['price']) }}</b>
                        <small class="text-[8px] text-zinc-500 font-normal">تومان</small>
                    </span>
                    @if ($plan['has_discount'])
                        <s>{{ number_format($plan['base_price']) }}</s>
                    @endif
                </span>
                <span class="acct-plan-check" aria-hidden="true"><x-ui.icon name="check" class="w-4 h-4" /></span>
            </button>
        @empty
            <div class="acct-plan-empty">
                <x-ui.icon name="server" class="w-6 h-6" />
                <strong>{{ $emptyText }}</strong>
                <span>{{ $emptyHint ?: 'تعرفه‌های این دسته توسط مدیریت تعریف می‌شوند.' }}</span>
                @if (($tabCounts['volume'] + $tabCounts['unlimited']) > 0)
                    <span>دسته دیگر {{ number_format($tab === 'volume' ? $tabCounts['unlimited'] : $tabCounts['volume']) }} تعرفه دارد؛ روی تب آن بزنید.</span>
                @endif
            </div>
        @endforelse
    </div>
    <p class="acct-hint">{{ $priceLabel }} از سیستم محاسبه می‌شود و ممکن است شامل تخفیف یا قواعد فروش باشد.</p>
    @error('group_id')
        <p class="commerce-field-error">{{ $message }}</p>
    @enderror
</div>
