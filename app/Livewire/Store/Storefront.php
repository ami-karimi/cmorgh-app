<?php

namespace App\Livewire\Store;

use Livewire\Component;
use App\Models\AgentBankAccount;
use App\Models\AgentStore;
use App\Models\Group;
use App\Models\StoreOrder;
use App\Models\User;
use App\Services\Renewal\ExpirationPolicy;
use App\Services\StoreCheckoutService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;
use Livewire\WithFileUploads;

class Storefront extends Component
{
    use WithFileUploads;

    public $storeData = [];

    #[Locked] public $sellerId = null;

    public $bankDetails = null;

    public $step = 1;

    public $category = 'all';

    public $volumeFilter = 'all';

    public $durationFilter = 'all';

    public $priceFilter = 'all';

    public $sortBy = 'recommended';

    public bool $filtersOpen = false;

    public $detailPlanId = null;

    public $selectedPlan = null;

    #[Locked] public $selectedPlanPrice = 0;

    public $name;

    public $phone;

    public $email;

    public $receipt;

    public $paymentMethod = 'receipt';

    public $couponCode = '';

    public $discountAmount = 0;

    public $orderMode = 'new';

    public $renewalAccountId = null;

    public $confirmNewService = false;

    #[Locked] public $checkoutKey = '';

    #[Locked] public $pendingOrderId = null;

    public function mount(): void
    {
        $requestedCategory = (string) request()->query('category', 'all');
        if (array_key_exists($requestedCategory, self::categoryLabels())) {
            $this->category = $requestedCategory;
        }

        $requestedPlan = (int) request()->query('plan', 0);
        if ($requestedPlan > 0) {
            $this->detailPlanId = $requestedPlan;
        }

        $host = preg_replace('/^www\./', '', request()->getHost());
        $agent = User::where('custom_domain', $host)->where('domain_status', 'approved')->first();
        if (auth()->check()) {
            $agent = auth()->user()->parentAgent;
        }

        $store = null;
        if ($agent && in_array($agent->role, ['agent', 'sub_agent'], true)) {
            $store = AgentStore::where('user_id', $agent->id)->where('is_active', 1)->first();
        }

        if ($agent && in_array($agent->role, ['agent', 'sub_agent'], true)) {
            $this->sellerId = $agent->id;
        }

        if ($agent && $store) {
            $this->sellerId = $agent->id;
            $this->storeData = [
                'brand_name' => $agent->brand_name ?: 'فروشگاه VPN',
                'logo' => $agent->brand_logo ? asset('storage/' . $agent->brand_logo) : null,
                'support_link' => $store->support_id,
                'description' => $store->title ?: 'خرید و تحویل سرویس',
            ];
        } else {
            $this->storeData = [
                'brand_name' => setting('SITE_TITLE', 'همراه سیمرغ'),
                'logo' => setting('SITE_LOGO'),
                'support_link' => setting('TELEGRAM_SUPPORT'),
                'description' => 'پلتفرم مدیریت و فروش سرویس',
            ];
        }

        $this->bankDetails = $this->resolveBank();
        $this->checkoutKey = (string) Str::uuid();

        if (auth()->check()) {
            $this->name = auth()->user()->name;
            $this->phone = auth()->user()->phone;
            $this->email = auth()->user()->email;
            $this->paymentMethod = $this->sellerId ? 'receipt' : 'wallet';
        }
    }

    private function resolveBank()
    {
        $query = AgentBankAccount::where('is_show', 1)->where('type', 'card');
        if ($this->sellerId) {
            return $query->where('user_id', $this->sellerId)->whereNotNull('card_number')->where('card_number', '!=', '')->first();
        }

        return $query->whereHas('user', fn ($q) => $q->whereIn('role', ['manager', 'admin']))->orderBy('id')->first();
    }

    /* ------------------------------------------------------------------ */
    /* Catalogue state                                                     */
    /* ------------------------------------------------------------------ */

    public function setCategory(string $category): void
    {
        $this->category = $category;
    }

    public function clearFilters(): void
    {
        $this->category = 'all';
        $this->volumeFilter = 'all';
        $this->durationFilter = 'all';
        $this->priceFilter = 'all';
        $this->sortBy = 'recommended';
        $this->filtersOpen = false;
    }

    public function openDetails(int $planId): void
    {
        $this->detailPlanId = $planId;
    }

    public function closeDetails(): void
    {
        $this->detailPlanId = null;
    }

    public function buyFromDetails(): void
    {
        if (! $this->detailPlanId) {
            return;
        }

        $planId = (int) $this->detailPlanId;
        $this->detailPlanId = null;
        $this->selectPlan($planId);
    }

    public function selectPlan($planId): void
    {
        \App\Services\SiteFeatures::ensureEnabled(\App\Services\SiteFeatures::STORE, 'wallet');
        $this->selectedPlan = Group::where('is_enabled', 1)->findOrFail($planId);
        if ($this->sellerId && DB::table('agent_hidden_groups')->where('agent_id', $this->sellerId)->where('group_id', $planId)->exists()) {
            abort(403);
        }
        $this->couponCode = '';
        $this->discountAmount = 0;
        $this->checkoutKey = (string) Str::uuid();
        $this->orderMode = 'new';
        $this->renewalAccountId = null;
        $this->confirmNewService = false;
        $this->resetValidation();
        $this->refreshQuote();
        $this->step = 2;
    }

    /** Services owned by the customer that can be renewed with the selected plan. */
    public function eligibleRenewalAccounts()
    {
        if (! auth()->check() || ! $this->selectedPlan) {
            return collect();
        }
        $protocol = $this->selectedPlan->resolvedServiceGroup();

        return auth()->user()->vpnAccounts()->with('group')->get()
            ->filter(fn ($account) => Group::normalizeServiceGroup($account->service_group) === $protocol)
            ->values();
    }

    public function updatedOrderMode($value): void
    {
        if ($value !== 'renew') {
            $this->renewalAccountId = null;
        }
        $this->resetValidation();
    }

    public function updatedRenewalAccountId(): void
    {
        $this->resetValidation();
    }

    private function refreshQuote(): void
    {
        if (! $this->selectedPlan) {
            return;
        }

        if (auth()->check()) {
            $quote = app(StoreCheckoutService::class)->quote(auth()->user(), $this->selectedPlan->id, $this->sellerId, $this->couponCode);
            $this->selectedPlanPrice = $quote['total'];
            $this->discountAmount = $quote['discount'];
        } else {
            $this->selectedPlanPrice = $this->selectedPlan->getSellingPriceFor($this->sellerId ? User::find($this->sellerId) : null);
        }
    }

    public function applyCoupon()
    {
        if (! auth()->check()) {
            return redirect()->route('login');
        }
        $this->validate(['couponCode' => 'nullable|string|max:64']);
        $this->resetValidation();
        try {
            $this->refreshQuote();
        } catch (\Illuminate\Validation\ValidationException $e) {
            $this->addError('couponCode', collect($e->errors())->flatten()->first());
        }
    }

    public function removeCoupon(): void
    {
        $this->couponCode = '';
        $this->resetValidation();
        $this->refreshQuote();
    }

    public function goToPayment()
    {
        \App\Services\SiteFeatures::ensureEnabled(\App\Services\SiteFeatures::STORE, 'wallet');
        if (! auth()->check()) {
            return redirect()->route('login');
        }
        $this->resetValidation();
        $this->refreshQuote();
        if ($this->eligibleRenewalAccounts()->isNotEmpty()) {
            if ($this->orderMode === 'renew') {
                $target = (int) $this->renewalAccountId;
                if (! $target || ! $this->eligibleRenewalAccounts()->contains('id', $target)) {
                    $this->addError('renewal', 'لطفاً سرویس مورد نظر برای تمدید را انتخاب کنید.');
                    return;
                }
            } elseif (! $this->confirmNewService) {
                $this->addError('renewal', 'شما سرویس سازگار دارید؛ برای تمدید همان سرویس را انتخاب کنید یا صدور اکانت جدید را تأیید کنید.');
                return;
            }
        } else {
            $this->orderMode = 'new';
            $this->renewalAccountId = null;
            $this->confirmNewService = false;
        }
        $this->step = 3;
    }

    public function previousStep(): void
    {
        if ($this->step > 1 && $this->step < 4) {
            $this->step--;
        }
    }

    public function submitOrder()
    {
        \App\Services\SiteFeatures::ensureEnabled(\App\Services\SiteFeatures::STORE, 'wallet');
        if (! auth()->check()) {
            return redirect()->route('login');
        }
        $this->validate(['paymentMethod' => ($this->sellerId ? 'required|in:receipt' : 'required|in:wallet,bank,receipt'), 'couponCode' => 'nullable|string|max:64']);

        $path = null;
        if ($this->paymentMethod === 'receipt') {
            $this->validate(['receipt' => 'required|image|max:2048']);
            $path = $this->receipt->store('attachments/orders', 'public');
        }

        try {
            $bank = $this->resolveBank();
            $renewAccountId = ($this->orderMode === 'renew' && $this->renewalAccountId) ? (int) $this->renewalAccountId : null;
            $order = app(StoreCheckoutService::class)->create(
                auth()->user(),
                (int) $this->selectedPlan?->id,
                $this->sellerId,
                $this->paymentMethod,
                $this->checkoutKey,
                $this->couponCode,
                $path,
                $bank?->account_number,
                (int) $this->selectedPlanPrice,
                $renewAccountId
            );
            $this->pendingOrderId = $order->id;
            $this->step = 4;
        } catch (\Throwable $e) {
            if (! $e instanceof \Illuminate\Validation\ValidationException) {
                report($e);
            }
            $message = $e instanceof \Illuminate\Validation\ValidationException
                ? collect($e->errors())->flatten()->first()
                : 'ثبت سفارش انجام نشد؛ خطا در گزارش سیستم ثبت شد.';
            try {
                $this->refreshQuote();
            } catch (\Throwable) {
                // Keep the invalid-code message; no payment was captured.
            }
            $this->addError('wallet', $message);
        }
    }

    public function checkOrderStatus(): void
    {
        if ($this->pendingOrderId && auth()->check()) {
            $order = StoreOrder::where('user_id', auth()->id())->find($this->pendingOrderId);
            if (! $order) {
                $this->pendingOrderId = null;
            }
        }
    }

    public function cancelBankOrder(): void
    {
        $order = StoreOrder::where('user_id', auth()->id())->with('bankPayment')->findOrFail($this->pendingOrderId);
        if ($order->bankPayment) {
            app(\App\Services\BankPaymentService::class)->cancelRequest($order->bankPayment->id, auth()->id());
        }
    }

    public function resetWizard(): void
    {
        $this->reset('step', 'selectedPlan', 'selectedPlanPrice', 'receipt', 'pendingOrderId', 'couponCode', 'discountAmount', 'orderMode', 'renewalAccountId', 'confirmNewService');
        $this->checkoutKey = (string) Str::uuid();
    }

    /* ------------------------------------------------------------------ */
    /* Catalogue helpers                                                   */
    /* ------------------------------------------------------------------ */

    public static function categoryLabels(): array
    {
        return [
            'v2ray' => 'V2Ray',
            'wireguard' => 'WireGuard',
            'l2tp_cisco' => 'L2TP',
            'openvpn' => 'OpenVPN',
        ];
    }

    public static function categoryIcons(): array
    {
        return [
            'v2ray' => 'zap',
            'wireguard' => 'shield',
            'l2tp_cisco' => 'globe',
            'openvpn' => 'lock',
        ];
    }

    public static function planCategory(Group $plan): string
    {
        return $plan->resolvedServiceGroup() ?: 'l2tp_cisco';
    }

    /** Global switch that enables selling this service type at all. */
    public static function categorySettingKey(string $category): ?string
    {
        return match ($category) {
            'v2ray' => 'CREATE_V2_ACCOUNT',
            'wireguard' => 'CREATE_WG_ACCOUNT',
            'l2tp_cisco', 'openvpn' => 'CREATE_OP_ACCOUNT',
            default => null,
        };
    }

    public static function isCategoryEnabled(string $category): bool
    {
        $key = self::categorySettingKey($category);

        return $key === null || (bool) setting($key, 1);
    }

    public static function planDurationDays(Group $plan): int
    {
        $minutes = app(ExpirationPolicy::class)->durationMinutes($plan);

        return $minutes > 0 ? (int) ceil($minutes / 1440) : 0;
    }

    public static function durationLabel(Group $plan): string
    {
        if ((string) $plan->expire_type === 'no_expire') {
            return 'بدون انقضا';
        }

        $days = self::planDurationDays($plan);
        if ($days >= 365) {
            return 'یک‌ساله';
        }
        if ($days > 0) {
            return $days . ' روز';
        }

        return trim(((string) $plan->expire_value) . ' ' . ((string) $plan->expire_type));
    }

    public static function volumeLabel(Group $plan): string
    {
        return ((int) $plan->group_volume) > 0 ? $plan->group_volume . ' گیگابایت' : 'نامحدود';
    }

    public function render()
    {
        $query = Group::where('is_enabled', 1);
        if ($this->sellerId) {
            $query->whereNotIn('id', DB::table('agent_hidden_groups')->where('agent_id', $this->sellerId)->pluck('group_id'));
        }

        $seller = $this->sellerId ? User::find($this->sellerId) : null;

        $allPlans = $query->orderBy('sort_order')->orderBy('id')->get()
            ->filter(fn (Group $group) => self::isCategoryEnabled(self::planCategory($group)))
            ->map(function (Group $group) use ($seller) {
            $group->final_sell_price = $group->getSellingPriceFor($seller);
            $group->catalog_category = self::planCategory($group);
            $group->catalog_duration_days = self::planDurationDays($group);
            $group->catalog_price_per_gb = ((int) $group->group_volume) > 0
                ? $group->final_sell_price / (int) $group->group_volume
                : null;
            $group->catalog_category_label = self::categoryLabels()[$group->catalog_category] ?? 'سرویس';
            $group->catalog_category_icon = self::categoryIcons()[$group->catalog_category] ?? 'shield';

            return $group;
        });

        $categories = collect(self::categoryLabels())
            ->map(fn ($label, $key) => [
                'key' => $key,
                'label' => $label,
                'icon' => self::categoryIcons()[$key] ?? 'shield',
                'count' => $allPlans->where('catalog_category', $key)->count(),
            ])
            ->filter(fn ($category) => $category['count'] > 0)
            ->values();

        $plans = $allPlans;

        if ($this->category !== 'all') {
            $plans = $plans->where('catalog_category', $this->category);
        }

        $plans = match ($this->volumeFilter) {
            'unlimited' => $plans->filter(fn (Group $p) => (int) $p->group_volume === 0),
            'small' => $plans->filter(fn (Group $p) => (int) $p->group_volume > 0 && (int) $p->group_volume <= 30),
            'medium' => $plans->filter(fn (Group $p) => (int) $p->group_volume > 30 && (int) $p->group_volume <= 80),
            'large' => $plans->filter(fn (Group $p) => (int) $p->group_volume > 80),
            default => $plans,
        };

        $plans = match ($this->durationFilter) {
            'no_expire' => $plans->filter(fn (Group $p) => (string) $p->expire_type === 'no_expire'),
            'short' => $plans->filter(fn (Group $p) => (string) $p->expire_type !== 'no_expire' && $p->catalog_duration_days > 0 && $p->catalog_duration_days <= 31),
            'medium' => $plans->filter(fn (Group $p) => $p->catalog_duration_days > 31 && $p->catalog_duration_days <= 90),
            'long' => $plans->filter(fn (Group $p) => $p->catalog_duration_days > 90),
            default => $plans,
        };

        $plans = match ($this->priceFilter) {
            'low' => $plans->filter(fn (Group $p) => $p->final_sell_price < 100000),
            'mid' => $plans->filter(fn (Group $p) => $p->final_sell_price >= 100000 && $p->final_sell_price <= 300000),
            'high' => $plans->filter(fn (Group $p) => $p->final_sell_price > 300000),
            default => $plans,
        };

        $plans = match ($this->sortBy) {
            'price_asc' => $plans->sortBy('final_sell_price'),
            'price_desc' => $plans->sortByDesc('final_sell_price'),
            'volume_desc' => $plans->sortByDesc(fn (Group $p) => (int) $p->group_volume === 0 ? PHP_INT_MAX : (int) $p->group_volume),
            default => $plans,
        };

        $bestValueId = $allPlans
            ->filter(fn (Group $p) => $p->catalog_price_per_gb !== null)
            ->sortBy('catalog_price_per_gb')
            ->first()?->id;

        $filtersActive = ($this->category !== 'all' ? 1 : 0)
            + ($this->volumeFilter !== 'all' ? 1 : 0)
            + ($this->durationFilter !== 'all' ? 1 : 0)
            + ($this->priceFilter !== 'all' ? 1 : 0)
            + ($this->sortBy !== 'recommended' ? 1 : 0);

        $detailPlan = $this->detailPlanId ? $allPlans->firstWhere('id', (int) $this->detailPlanId) : null;

        $order = $this->pendingOrderId && auth()->check()
            ? StoreOrder::where('user_id', auth()->id())->with(['bankPayment', 'account'])->find($this->pendingOrderId)
            : null;

        return view('livewire.store.storefront', [
            'plans' => $plans->values(),
            'categories' => $categories,
            'allPlansCount' => $allPlans->count(),
            'filtersActive' => $filtersActive,
            'bestValueId' => $bestValueId,
            'detailPlan' => $detailPlan,
            'pendingOrder' => $order,
            'renewableAccounts' => $this->eligibleRenewalAccounts(),
        ])->layout('layouts.store')
            ->title(($this->storeData['brand_name'] ?? 'فروشگاه') . ' | خرید سرویس')
            ->layoutData([
                'metaDescription' => 'خرید سرویس VPN و V2Ray با تحویل خودکار، مدیریت مصرف و تمدید آنلاین از پنل کاربری. مقایسه پلن‌ها و خرید در چند مرحله ساده.',
                'brand_name' => $this->storeData['brand_name'] ?? null,
                'brand_logo' => $this->storeData['logo'] ?? null,
            ]);
    }
}
