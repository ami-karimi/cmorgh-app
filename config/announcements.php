<?php

/*
 | Announcement & campaign module configuration.
 |
 | Pages are identified by their real route names. "all_panel" and "all"
 | are virtual pages resolved by App\Services\Announcements\AnnouncementAudience.
 */
return [
    'roles' => [
        'all' => 'همه کاربران واردشده',
        'customer' => 'کاربران عادی',
        'agent' => 'نمایندگان',
        'sub_agent' => 'زیرنمایندگان',
        'manager' => 'مدیران ارشد',
        'admin' => 'مدیران سیستم',
        'guest' => 'کاربران مهمان',
    ],

    'role_icons' => [
        'all' => 'users',
        'customer' => 'user',
        'agent' => 'users',
        'sub_agent' => 'users',
        'manager' => 'shield',
        'admin' => 'shield',
        'guest' => 'external',
    ],

    'channels' => [
        'top_bar' => ['label' => 'بنر متنی بالای هدر', 'icon' => 'bell', 'description' => 'نوار کوتاه و قابل بستن در بالای همه صفحات انتخاب‌شده'],
        'popup' => ['label' => 'پاپ‌آپ تبلیغاتی', 'icon' => 'sparkles', 'description' => 'پنجره تبلیغاتی با تأخیر، تصویر و دکمه اقدام'],
        'center' => ['label' => 'مرکز اطلاعیه‌ها', 'icon' => 'activity', 'description' => 'آرشیو دائمی اطلاعیه‌ها برای کاربران مجاز'],
        'card' => ['label' => 'کارت در داشبورد', 'icon' => 'grid', 'description' => 'نمایش درون‌صفحه‌ای در داشبورد کاربر'],
    ],

    'pages' => [
        'all' => ['label' => 'همه صفحات (حتی صفحات عمومی)', 'group' => 'عمومی', 'guest' => true],
        'all_panel' => ['label' => 'تمام صفحات پنل', 'group' => 'عمومی', 'guest' => false],
        'login' => ['label' => 'صفحه ورود', 'group' => 'عمومی', 'guest' => true],
        'main' => ['label' => 'صفحه اصلی سایت', 'group' => 'عمومی', 'guest' => true],
        'store.index' => ['label' => 'صفحه خرید سرویس', 'group' => 'عمومی', 'guest' => true],
        'tutorials.index' => ['label' => 'صفحه راهنمای اتصال', 'group' => 'عمومی', 'guest' => true],
        'downloads.index' => ['label' => 'مرکز دانلود', 'group' => 'عمومی', 'guest' => true],
        'support.index' => ['label' => 'صفحه تیکت پشتیبانی', 'group' => 'عمومی', 'guest' => false],
        'announcements.center' => ['label' => 'مرکز اطلاعیه‌ها', 'group' => 'عمومی', 'guest' => false],
        'customer.dashboard' => ['label' => 'داشبورد کاربر', 'group' => 'کاربر', 'guest' => false],
        'customer.services' => ['label' => 'صفحه سرویس‌های کاربر', 'group' => 'کاربر', 'guest' => false],
        'customer.services.renew' => ['label' => 'صفحه تمدید سرویس', 'group' => 'کاربر', 'guest' => false],
        'customer.account' => ['label' => 'حساب کاربری', 'group' => 'کاربر', 'guest' => false],
        'customer.orders' => ['label' => 'سفارش‌های کاربر', 'group' => 'کاربر', 'guest' => false],
        'customer.wallet' => ['label' => 'کیف پول کاربر', 'group' => 'کاربر', 'guest' => false],
        'reseller.dashboard' => ['label' => 'داشبورد نماینده', 'group' => 'نماینده', 'guest' => false],
        'reseller.customers' => ['label' => 'مشتریان نماینده', 'group' => 'نماینده', 'guest' => false],
        'reseller.financial' => ['label' => 'مالی نماینده', 'group' => 'نماینده', 'guest' => false],
        'reseller.accounts.index' => ['label' => 'سرویس‌های نماینده', 'group' => 'نماینده', 'guest' => false],
        'reseller.v2ray.index' => ['label' => 'سرویس‌های V2Ray نماینده', 'group' => 'نماینده', 'guest' => false],
        'reseller.profile.show' => ['label' => 'پروفایل نماینده', 'group' => 'نماینده', 'guest' => false],
        'reseller.store.orders' => ['label' => 'سفارش‌های فروشگاه نماینده', 'group' => 'نماینده', 'guest' => false],
        'reseller.sub-agents' => ['label' => 'زیرنمایندگان', 'group' => 'نماینده', 'guest' => false],
        'admin.dashboard' => ['label' => 'داشبورد مدیر', 'group' => 'مدیر', 'guest' => false],
        'admin.users.index' => ['label' => 'مدیریت مشتریان', 'group' => 'مدیر', 'guest' => false],
        'admin.managers.list' => ['label' => 'مدیریت نمایندگان', 'group' => 'مدیر', 'guest' => false],
        'admin.accounts.list' => ['label' => 'اکانت‌های سرویس', 'group' => 'مدیر', 'guest' => false],
        'admin.support' => ['label' => 'پشتیبانی مدیر', 'group' => 'مدیر', 'guest' => false],
        'admin.financial' => ['label' => 'مالی مدیر', 'group' => 'مدیر', 'guest' => false],
        'admin.store.orders' => ['label' => 'سفارش‌های فروشگاه', 'group' => 'مدیر', 'guest' => false],
        'admin.announcements' => ['label' => 'مدیریت اطلاعیه‌ها', 'group' => 'مدیر', 'guest' => false],
        'admin.settings' => ['label' => 'تنظیمات پنل', 'group' => 'مدیر', 'guest' => false],
    ],

    'statuses' => [
        'draft' => ['label' => 'پیش‌نویس', 'tone' => 'muted'],
        'published' => ['label' => 'منتشرشده', 'tone' => 'success'],
        'archived' => ['label' => 'بایگانی', 'tone' => 'muted'],
    ],

    'state_labels' => [
        'draft' => 'پیش‌نویس',
        'scheduled' => 'زمان‌بندی‌شده',
        'active' => 'فعال',
        'expired' => 'منقضی‌شده',
        'archived' => 'بایگانی',
    ],

    'events' => [
        'impression' => 'نمایش',
        'banner_click' => 'کلیک روی بنر',
        'cta_click' => 'کلیک روی دکمه اقدام',
        'popup_view' => 'نمایش پاپ‌آپ',
        'popup_dismiss' => 'بستن پاپ‌آپ',
        'content_read' => 'خواندن محتوا',
        'center_view' => 'نمایش در مرکز',
        'bar_dismiss' => 'بستن نوار',
    ],

    'icons' => [
        'bell' => 'زنگ', 'sparkles' => 'درخشش', 'gift' => 'هدیه', 'zap' => 'برق',
        'alert' => 'هشدار', 'settings' => 'تنظیمات', 'card' => 'کارت', 'shield' => 'سپر',
        'clock' => 'ساعت', 'users' => 'کاربران', 'globe' => 'جهانی', 'wifi' => 'اینترنت',
        'layers' => 'لایه‌ها', 'book' => 'راهنما', 'chart' => 'نمودار', 'grid' => 'شبکه',
        'ticket' => 'تیکت', 'headset' => 'پشتیبانی', 'activity' => 'فعالیت', 'eye' => 'چشم',
        'lock' => 'قفل', 'key' => 'کلید', 'home' => 'خانه',
    ],

    'targeting_defaults' => [
        'parent_agent_ids' => [],
        'agent_ids' => [],
        'sub_agent_ids' => [],
        'user_ids' => [],
        'has_active_service' => false,
        'has_no_service' => false,
        'wallet_min' => null,
        'wallet_max' => null,
        'joined_from' => null,
        'joined_to' => null,
    ],

    'theme_defaults' => [
        'bar_bg' => '#1d4ed8',
        'bar_text' => '#eff6ff',
        'bar_button_bg' => '#ffffff',
        'bar_button_text' => '#1d4ed8',
        'bar_icon' => 'bell',
        'bar_size' => 'md',
        'bar_dismissible' => true,
        'bar_show_image' => false,
        'popup_bg' => '#111c2e',
        'popup_text' => '#e2e8f0',
        'popup_accent' => '#3b82f6',
        'popup_width' => 680,
        'popup_layout' => 'image_top',
        'popup_radius' => 22,
        'popup_overlay' => true,
        'popup_animation' => 'fade-up',
    ],

    'popup_defaults' => [
        'display_mode' => 'repeat',
        'cooldown_hours' => 24,
        'delay_seconds' => 3,
        'max_views' => 0,
        'close_on_cta' => true,
    ],

    'templates' => [
        'simple' => [
            'label' => 'اطلاعیه ساده', 'icon' => 'bell', 'category' => 'general',
            'description' => 'کارت آرام و خوانا برای خبرهای روزمره',
            'channels' => ['center', 'card'], 'layout' => 'image_top',
            'theme' => ['bar_bg' => '#1d4ed8', 'popup_bg' => '#111c2e', 'popup_accent' => '#3b82f6'],
        ],
        'promotion' => [
            'label' => 'تبلیغاتی', 'icon' => 'sparkles', 'category' => 'ads',
            'description' => 'گرادیان بنفش و تصویر بزرگ برای کمپین تبلیغاتی',
            'channels' => ['top_bar', 'popup', 'center'], 'layout' => 'image_side',
            'theme' => ['bar_bg' => '#7c3aed', 'popup_bg' => '#1e1b4b', 'popup_accent' => '#a78bfa'],
        ],
        'discount' => [
            'label' => 'تخفیف و جشنواره', 'icon' => 'gift', 'category' => 'discount',
            'description' => 'رنگ گرم و برجسته برای پیشنهاد محدود زمانی',
            'channels' => ['top_bar', 'popup', 'center'], 'layout' => 'image_side',
            'theme' => ['bar_bg' => '#b45309', 'popup_bg' => '#1c1917', 'popup_accent' => '#f59e0b'],
        ],
        'new_service' => [
            'label' => 'معرفی سرویس جدید', 'icon' => 'zap', 'category' => 'new_service',
            'description' => 'پس‌زمینه سبز و تمرکز روی مزیت سرویس',
            'channels' => ['center', 'card', 'popup'], 'layout' => 'image_top',
            'theme' => ['bar_bg' => '#047857', 'popup_bg' => '#052e2b', 'popup_accent' => '#10b981'],
        ],
        'alert' => [
            'label' => 'هشدار مهم', 'icon' => 'alert', 'category' => 'important',
            'description' => 'قرمز و جدی برای اطلاعیه حساس یا امنیتی',
            'channels' => ['top_bar', 'center'], 'layout' => 'image_top',
            'theme' => ['bar_bg' => '#b91c1c', 'popup_bg' => '#1f1315', 'popup_accent' => '#ef4444'],
        ],
        'maintenance' => [
            'label' => 'اطلاعیه تعمیرات', 'icon' => 'settings', 'category' => 'maintenance',
            'description' => 'خاکستری آرام برای بازه‌های قطعی برنامه‌ریزی‌شده',
            'channels' => ['top_bar', 'center'], 'layout' => 'image_top',
            'theme' => ['bar_bg' => '#334155', 'popup_bg' => '#111827', 'popup_accent' => '#64748b'],
        ],
    ],

    'media' => [
        'disk' => 'public',
        'directory' => 'announcements',
        'max_bytes' => 6 * 1024 * 1024,
        'max_width' => 1920,
        'thumb_width' => 520,
        'quality' => 82,
        'mimes' => ['image/jpeg', 'image/png', 'image/webp'],
    ],

    'cache_seconds' => 60,
];
