<?php

namespace App\Livewire\Admin;

use Livewire\Component;
use Livewire\WithFileUploads;
use App\Models\Setting;
use Livewire\Attributes\Title;
use Livewire\Attributes\Layout;
use Illuminate\Support\Facades\Storage;

#[Title('تنظیمات کلان سیستم | همراه سیمرغ')]
#[Layout('layouts.admin')]
class SiteSettings extends Component
{
    use WithFileUploads;

    public $activeTab = 'general';

    public $accountStock = '';

    #[\Livewire\Attributes\Locked]
    public ?int $loadedAccountStock = null;

    public function reloadAccountStock(): void
    {
        abort_unless(in_array(auth()->user()?->role, ['admin', 'manager'], true), 403);
        $this->loadedAccountStock = app(\App\Services\AccountInventory::class)->remaining();
        $this->accountStock = $this->loadedAccountStock ?? '';
        $this->resetValidation('accountStock');
    }

    public function saveAccountStock(): void
    {
        abort_unless(in_array(auth()->user()?->role, ['admin', 'manager'], true), 403);
        $this->validate(['accountStock' => 'nullable|integer|min:0|max:2147483647']);
        $quantity = $this->accountStock === '' || $this->accountStock === null ? null : (int) $this->accountStock;
        app(\App\Services\AccountInventory::class)->setRemaining($quantity, $this->loadedAccountStock);
        $this->reloadAccountStock();
        session()->flash('stock_message', 'موجودی مشترک اکانت ثبت شد.');
    }

    // متغیرهای فرم (منطبق با کلیدهای دیتابیس)
    public $site_title;
    public $qr_watermark;
    public $telegram_support;
    public $rules_text;

    // دسترسی‌ها
    public $create_wg_account;
    public $create_op_account;
    public $create_v2_account;
    public $v2ray_extra_traffic_price_per_gb;
    public $maintenance_mode;
    public bool $account_renewal_enabled = true;
    public bool $store_orders_enabled = true;
    public bool $web_registration_enabled = true;

    // متغیرهای مربوط به فایل
    public $logo;
    public $current_logo;

    public function mount()
    {
        $this->reloadAccountStock();
        $this->account_renewal_enabled = \App\Services\SiteFeatures::enabled(\App\Services\SiteFeatures::RENEWAL);
        $this->store_orders_enabled = \App\Services\SiteFeatures::enabled(\App\Services\SiteFeatures::STORE);
        $this->web_registration_enabled = \App\Services\SiteFeatures::enabled(\App\Services\SiteFeatures::REGISTRATION);
        $this->site_title = Setting::get('SITE_TITLE', 'همراه سیمرغ ایران');
        $this->qr_watermark = Setting::get('QR_WATRMARK', 'cmorgh VPN');
        $this->current_logo = Setting::get('SITE_LOGO');

        $this->create_wg_account = (bool) Setting::get('CREATE_WG_ACCOUNT', 1);
        $this->create_op_account = (bool) Setting::get('CREATE_OP_ACCOUNT', 1);
        $this->create_v2_account = (bool) Setting::get('CREATE_V2_ACCOUNT', 0);
        $this->v2ray_extra_traffic_price_per_gb = (int) Setting::get('V2RAY_EXTRA_TRAFFIC_PRICE_PER_GB', config('v2ray.extra_traffic_price_per_gb', 0));

        $this->maintenance_mode = (bool) Setting::get('MAINTENANCE_MODE', 0);
        $this->telegram_support = Setting::get('TELEGRAM_SUPPORT', 'https://t.me/');
        $this->rules_text = Setting::get('RULES_TEXT', 'قوانین استفاده...');
    }

    public function save()
    {
        abort_unless(in_array(auth()->user()?->role, ['admin', 'manager'], true), 403);
        $this->validate([
            'account_renewal_enabled' => 'required|boolean',
            'store_orders_enabled' => 'required|boolean',
            'web_registration_enabled' => 'required|boolean',
            'site_title' => 'required|string|max:255',
            'logo' => 'nullable|image|max:2048',
            'v2ray_extra_traffic_price_per_gb' => 'nullable|numeric|min:0',
        ]);

        if ($this->logo) {
            $logoPath = $this->logo->store('general', 'public');
            $logoUrl = asset('storage/' . $logoPath);
            Setting::set('SITE_LOGO', $logoUrl, 'general', 'public');
            $this->current_logo = $logoUrl;
        }

        Setting::set(\App\Services\SiteFeatures::RENEWAL, $this->account_renewal_enabled ? '1' : '0');
        Setting::set(\App\Services\SiteFeatures::STORE, $this->store_orders_enabled ? '1' : '0');
        Setting::set(\App\Services\SiteFeatures::REGISTRATION, $this->web_registration_enabled ? '1' : '0');

        Setting::set('SITE_TITLE', $this->site_title, 'general', 'public');
        Setting::set('QR_WATRMARK', $this->qr_watermark, 'general', 'public');

        Setting::set('CREATE_WG_ACCOUNT', $this->create_wg_account ? '1' : '0', 'general', 'public');
        Setting::set('CREATE_OP_ACCOUNT', $this->create_op_account ? '1' : '0', 'general', 'public');
        Setting::set('CREATE_V2_ACCOUNT', $this->create_v2_account ? '1' : '0', 'general', 'public');
        Setting::set('V2RAY_EXTRA_TRAFFIC_PRICE_PER_GB', (string) max(0, (int) $this->v2ray_extra_traffic_price_per_gb), 'general', 'public');

        Setting::set('MAINTENANCE_MODE', $this->maintenance_mode ? '1' : '0', 'general', 'public');
        Setting::set('TELEGRAM_SUPPORT', $this->telegram_support, 'general', 'public');
        Setting::set('RULES_TEXT', $this->rules_text, 'general', 'public');

        session()->flash('message', 'تنظیمات سایت با موفقیت بروزرسانی شد.');
    }

    public function render()
    {
        return view('livewire.admin.site-settings');
    }
}
