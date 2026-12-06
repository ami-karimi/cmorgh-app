<?php

namespace App\Mobile;

use App\Models\User;

/**
 * Single source of truth for the mobile navigation of every role.
 *
 * Nothing here grants access: every URL points at an existing route that is
 * already protected by the auth/is_admin/is_reseller/is_customer middleware.
 * The menu only decides what is worth showing on a phone.
 */
final class MobileNavigation
{
    public const ROLE_ADMIN = 'admin';
    public const ROLE_RESELLER = 'reseller';
    public const ROLE_CUSTOMER = 'customer';

    public static function roleFor(?User $user): ?string
    {
        return match ($user?->role) {
            'admin', 'manager' => self::ROLE_ADMIN,
            'agent', 'sub_agent' => self::ROLE_RESELLER,
            'customer' => self::ROLE_CUSTOMER,
            default => null,
        };
    }

    /** @return array<string, mixed>|null */
    public static function for(?User $user): ?array
    {
        return self::forRole(self::roleFor($user) ?? '', $user);
    }

    /** @return array<string, mixed>|null */
    public static function forRole(string $role, ?User $user = null): ?array
    {
        return match ($role) {
            self::ROLE_ADMIN => self::admin(),
            self::ROLE_RESELLER => self::reseller(),
            self::ROLE_CUSTOMER => self::customer(),
            default => null,
        };
    }

    /** @return array<int, array<string, mixed>> */
    public static function quickActions(string $role): array
    {
        return match ($role) {
            self::ROLE_ADMIN => [
                ['label' => 'شارژ نماینده', 'icon' => 'wallet', 'tone' => 'emerald', 'sheet' => 'agent-topup'],
                ['label' => 'ایجاد اکانت', 'icon' => 'plus', 'tone' => 'brand', 'url' => route('admin.accounts.create'), 'match' => ['admin.accounts.create']],
                ['label' => 'تیکت‌ها', 'icon' => 'ticket', 'tone' => 'rose', 'url' => route('admin.support'), 'badge' => 'tickets', 'match' => ['admin.support']],
                ['label' => 'سفارش‌ها', 'icon' => 'bag', 'tone' => 'amber', 'url' => route('admin.store.orders'), 'badge' => 'orders', 'match' => ['admin.store.*']],
                ['label' => 'نماینده جدید', 'icon' => 'users', 'tone' => 'violet', 'url' => route('admin.managers.create'), 'match' => ['admin.managers.create']],
                ['label' => 'سرورها', 'icon' => 'server', 'tone' => 'slate', 'url' => route('admin.nas.list'), 'match' => ['admin.nas.*']],
            ],
            self::ROLE_RESELLER => [
                ['label' => 'ایجاد اکانت', 'icon' => 'plus', 'tone' => 'brand', 'url' => route('reseller.accounts.create'), 'match' => ['reseller.accounts.create']],
                ['label' => 'افزایش موجودی', 'icon' => 'wallet', 'tone' => 'emerald', 'url' => route('reseller.financial'), 'match' => ['reseller.financial']],
                ['label' => 'تمدید اکانت', 'icon' => 'refresh', 'tone' => 'amber', 'url' => route('reseller.accounts.index'), 'badge' => 'services', 'match' => ['reseller.accounts.index']],
                ['label' => 'ثبت سفارش', 'icon' => 'bag', 'tone' => 'violet', 'url' => route('store.index'), 'match' => ['store.*']],
                ['label' => 'تیکت پشتیبانی', 'icon' => 'headset', 'tone' => 'rose', 'url' => route('support.index'), 'badge' => 'tickets', 'match' => ['support.*']],
            ],
            self::ROLE_CUSTOMER => [
                ['label' => 'خرید سرویس', 'icon' => 'bag', 'tone' => 'brand', 'url' => route('store.index'), 'match' => ['store.*']],
                ['label' => 'تمدید سرویس', 'icon' => 'refresh', 'tone' => 'emerald', 'url' => route('customer.services'), 'badge' => 'services', 'match' => ['customer.services']],
                ['label' => 'ثبت تیکت', 'icon' => 'headset', 'tone' => 'rose', 'url' => route('support.index'), 'badge' => 'tickets', 'match' => ['support.*']],
            ],
            default => [],
        };
    }

    /** @return array<string, mixed> */
    private static function admin(): array
    {
        $items = [
            self::item('dashboard', 'داشبورد', 'home', route('admin.dashboard'), ['admin.dashboard']),
            self::item('tickets', 'تیکت‌ها', 'ticket', route('admin.support'), ['admin.support'], 'tickets'),
            self::item('create', 'ایجاد اکانت', 'plus', route('admin.accounts.create'), ['admin.accounts.create'], null, true),
            self::item('accounts', 'اکانت‌ها', 'wifi', route('admin.accounts.list'), ['admin.accounts.list', 'admin.accounts.show', 'admin.accounts.logs']),
            self::sheetItem('more', 'بیشتر', 'grid', 'admin-more', [
                'admin.store.*', 'admin.financial', 'admin.payment.*', 'admin.manage_charges',
                'admin.managers.*', 'admin.users.*', 'admin.nas.*', 'admin.groups.*',
                'admin.charge.*', 'admin.system.*', 'admin.reconciliation.*', 'admin.cleanup.*', 'admin.dns.*', 'admin.downloads',
                'admin.tutorial', 'admin.backups', 'admin.backups.*', 'admin.announcements',
                'admin.promotions', 'admin.settings', 'admin.notifications.*',
            ], 'attention'),
        ];

        return [
            'role' => self::ROLE_ADMIN,
            'label' => 'ناوبری مدیریت',
            'items' => $items,
            'more' => [
                'sheet' => 'admin-more',
                'title' => 'همه بخش‌های مدیریت',
                'subtitle' => 'مدیریت کاربران، مالی، زیرساخت و محتوا',
                'profile' => self::profile(),
                'actions' => [
                    ['label' => 'افزایش موجودی نماینده', 'icon' => 'wallet', 'tone' => 'emerald', 'sheet' => 'agent-topup', 'primary' => true],
                    ['label' => 'ایجاد اکانت جدید', 'icon' => 'plus', 'tone' => 'brand', 'url' => route('admin.accounts.create')],
                ],
                'groups' => [
                    ['label' => 'فروش و مالی', 'items' => [
                        ['label' => 'سفارش‌های فروشگاه', 'icon' => 'bag', 'url' => route('admin.store.orders'), 'badge' => 'orders', 'match' => ['admin.store.*']],
                        ['label' => 'تراکنش‌های مالی', 'icon' => 'wallet', 'url' => route('admin.financial'), 'match' => ['admin.financial']],
                        ['label' => 'تأیید پرداخت', 'icon' => 'check', 'url' => route('admin.manage_charges'), 'badge' => 'topups', 'match' => ['admin.manage_charges']],
                        ['label' => 'روش‌های پرداخت', 'icon' => 'card', 'url' => route('admin.payment.methods'), 'match' => ['admin.payment.*']],
                        ['label' => 'تخفیف و بونوس', 'icon' => 'gift', 'url' => route('admin.promotions'), 'match' => ['admin.promotions']],
                    ]],
                    ['label' => 'کاربران و اکانت‌ها', 'items' => [
                        ['label' => 'مشتریان', 'icon' => 'users', 'url' => route('admin.users.index'), 'match' => ['admin.users.*']],
                        ['label' => 'نمایندگان', 'icon' => 'users', 'url' => route('admin.managers.list'), 'match' => ['admin.managers.*']],
                        ['label' => 'اکانت‌های سرویس', 'icon' => 'wifi', 'url' => route('admin.accounts.list'), 'match' => ['admin.accounts.list', 'admin.accounts.show']],
                        ['label' => 'رخدادهای اکانت', 'icon' => 'activity', 'url' => route('admin.accounts.logs'), 'match' => ['admin.accounts.logs']],
                    ]],
                    ['label' => 'زیرساخت و سیستم', 'items' => [
                        ['label' => 'مدیریت سرورها', 'icon' => 'server', 'url' => route('admin.nas.list'), 'match' => ['admin.nas.*']],
                        ['label' => 'پلن‌ها و گروه‌ها', 'icon' => 'layers', 'url' => route('admin.groups.list'), 'match' => ['admin.groups.*']],
                        ['label' => 'تعرفه‌های شارژ', 'icon' => 'card', 'url' => route('admin.charge.list'), 'match' => ['admin.charge.*']],
                        ['label' => 'وضعیت سرورها', 'icon' => 'activity', 'url' => route('admin.system.monitor'), 'match' => ['admin.system.monitor']],
                        ['label' => 'مرکز مغایرت‌ها', 'icon' => 'shield', 'url' => route('admin.reconciliation.index'), 'match' => ['admin.reconciliation.*']],
                        ['label' => 'پاکسازی سرویس‌ها', 'icon' => 'refresh', 'url' => route('admin.cleanup.index'), 'match' => ['admin.cleanup.*']],
                        ['label' => 'تنظیمات مغایرت‌ها', 'icon' => 'sliders', 'url' => route('admin.reconciliation.settings'), 'match' => ['admin.reconciliation.settings']],
                        ['label' => 'زیرساخت DNS', 'icon' => 'globe', 'url' => route('admin.dns.infrastructure'), 'match' => ['admin.dns.*']],
                        ['label' => 'پشتیبان‌گیری', 'icon' => 'download', 'url' => route('admin.backups'), 'match' => ['admin.backups', 'admin.backups.*']],
                        ['label' => 'تنظیمات سایت', 'icon' => 'settings', 'url' => route('admin.settings'), 'match' => ['admin.settings']],
                    ]],
                    ['label' => 'محتوا و پشتیبانی', 'items' => [
                        ['label' => 'مدیریت پشتیبانی', 'icon' => 'headset', 'url' => route('admin.support'), 'badge' => 'tickets', 'match' => ['admin.support']],
                        ['label' => 'مرکز دانلود', 'icon' => 'download', 'url' => route('admin.downloads'), 'match' => ['admin.downloads']],
                        ['label' => 'راهنماهای اتصال', 'icon' => 'book', 'url' => route('admin.tutorial'), 'match' => ['admin.tutorial']],
                        ['label' => 'اطلاعیه‌ها', 'icon' => 'bell', 'url' => route('admin.announcements'), 'match' => ['admin.announcements']],
                    ]],
                ],
                'logout' => ['label' => 'خروج از پنل مدیریت', 'route' => 'logout'],
            ],
        ];
    }

    /** @return array<string, mixed> */
    private static function reseller(): array
    {
        $items = [
            self::item('home', 'خانه', 'home', route('reseller.dashboard'), ['reseller.dashboard']),
            self::item('accounts', 'اکانت‌ها', 'wifi', route('reseller.accounts.index'), ['reseller.accounts.index', 'reseller.accounts.show'], 'services'),
            self::item('create', 'ایجاد اکانت', 'plus', route('reseller.accounts.create'), ['reseller.accounts.create'], null, true),
            self::item('customers', 'مشتریان', 'users', route('reseller.customers'), ['reseller.customers', 'reseller.users.*']),
            self::sheetItem('more', 'بیشتر', 'grid', 'reseller-more', [
                'reseller.financial', 'reseller.store.*', 'reseller.sub-agents', 'reseller.settings',
                'reseller.profile.*', 'support.*', 'downloads.*', 'tutorials.*',
            ], 'attention'),
        ];

        return [
            'role' => self::ROLE_RESELLER,
            'label' => 'ناوبری نمایندگی',
            'items' => $items,
            'more' => [
                'sheet' => 'reseller-more',
                'title' => 'همه امکانات نمایندگی',
                'subtitle' => 'مالی، سفارش‌ها، پشتیبانی و تنظیمات',
                'profile' => self::profile(),
                'actions' => [
                    ['label' => 'افزایش موجودی', 'icon' => 'wallet', 'tone' => 'emerald', 'url' => route('reseller.financial'), 'primary' => true],
                    ['label' => 'ایجاد اکانت', 'icon' => 'plus', 'tone' => 'brand', 'url' => route('reseller.accounts.create')],
                ],
                'groups' => [
                    ['label' => 'فروش و مشتریان', 'items' => [
                        ['label' => 'کیف پول و تراکنش‌ها', 'icon' => 'wallet', 'url' => route('reseller.financial'), 'match' => ['reseller.financial']],
                        ['label' => 'سفارش‌ها', 'icon' => 'bag', 'url' => route('reseller.store.orders'), 'badge' => 'orders', 'match' => ['reseller.store.*']],
                        ['label' => 'گزارش فروش', 'icon' => 'chart', 'url' => route('reseller.dashboard'), 'match' => ['reseller.dashboard']],
                    ]],
                    ['label' => 'پشتیبانی و ابزار', 'items' => [
                        ['label' => 'تیکت‌های پشتیبانی', 'icon' => 'headset', 'url' => route('support.index'), 'badge' => 'tickets', 'match' => ['support.*']],
                        ['label' => 'مرکز دانلود', 'icon' => 'download', 'url' => route('downloads.index'), 'match' => ['downloads.*']],
                        ['label' => 'راهنمای اتصال', 'icon' => 'book', 'url' => route('tutorials.index'), 'match' => ['tutorials.*']],
                    ]],
                    ['label' => 'حساب و شبکه فروش', 'items' => [
                        ['label' => 'زیرنمایندگان', 'icon' => 'users', 'url' => route('reseller.sub-agents'), 'match' => ['reseller.sub-agents']],
                        ['label' => 'پروفایل و نشست‌ها', 'icon' => 'user', 'url' => route('reseller.profile.show'), 'match' => ['reseller.profile.*']],
                        ['label' => 'تنظیمات فروشگاه', 'icon' => 'settings', 'url' => route('reseller.settings'), 'match' => ['reseller.settings']],
                    ]],
                ],
                'logout' => ['label' => 'خروج از پنل نمایندگی', 'route' => 'reseller.logout'],
            ],
        ];
    }

    /** @return array<string, mixed> */
    private static function customer(): array
    {
        $items = [
            self::item('home', 'خانه', 'home', route('customer.dashboard'), ['customer.dashboard']),
            self::item('services', 'سرویس‌ها', 'wifi', route('customer.services'), ['customer.services'], 'services'),
            self::item('buy', 'خرید سرویس', 'bag', route('store.index'), ['store.*'], null, true),
            self::item('support', 'پشتیبانی', 'headset', route('support.index'), ['support.*'], 'tickets'),
            self::sheetItem('account', 'حساب من', 'user', 'customer-account', [
                'customer.account', 'customer.wallet', 'customer.orders', 'downloads.*', 'tutorials.*',
            ], 'orders'),
        ];

        return [
            'role' => self::ROLE_CUSTOMER,
            'label' => 'ناوبری حساب کاربری',
            'items' => $items,
            'more' => [
                'sheet' => 'customer-account',
                'title' => 'حساب کاربری من',
                'subtitle' => 'کیف پول، سفارش‌ها و تنظیمات حساب',
                'profile' => self::profile(),
                'actions' => [
                    ['label' => 'کیف پول', 'icon' => 'wallet', 'tone' => 'emerald', 'url' => route('customer.wallet'), 'primary' => true],
                    ['label' => 'سفارش‌های من', 'icon' => 'bag', 'tone' => 'brand', 'url' => route('customer.orders'), 'badge' => 'orders'],
                ],
                'groups' => [
                    ['label' => 'حساب و سرویس', 'items' => [
                        ['label' => 'اطلاعات حساب', 'icon' => 'user', 'url' => route('customer.account'), 'match' => ['customer.account']],
                        ['label' => 'سرویس‌های من', 'icon' => 'wifi', 'url' => route('customer.services'), 'badge' => 'services', 'match' => ['customer.services']],
                    ]],
                    ['label' => 'راهنما و پشتیبانی', 'items' => [
                        ['label' => 'پشتیبانی و تیکت‌ها', 'icon' => 'headset', 'url' => route('support.index'), 'badge' => 'tickets', 'match' => ['support.*']],
                        ['label' => 'مرکز دانلود', 'icon' => 'download', 'url' => route('downloads.index'), 'match' => ['downloads.*']],
                        ['label' => 'راهنمای اتصال', 'icon' => 'book', 'url' => route('tutorials.index'), 'match' => ['tutorials.*']],
                    ]],
                ],
                'logout' => ['label' => 'خروج از حساب کاربری', 'route' => 'customer.logout'],
            ],
        ];
    }

    /** @param array<int, string> $match */
    private static function item(string $id, string $label, string $icon, string $url, array $match, ?string $badge = null, bool $center = false): array
    {
        return [
            'id' => $id,
            'type' => 'link',
            'label' => $label,
            'icon' => $icon,
            'url' => $url,
            'match' => $match,
            'badge' => $badge,
            'center' => $center,
            'active' => self::isActive($match),
        ];
    }

    /** @param array<int, string> $match */
    private static function sheetItem(string $id, string $label, string $icon, string $sheet, array $match, ?string $badge = null): array
    {
        return [
            'id' => $id,
            'type' => 'sheet',
            'label' => $label,
            'icon' => $icon,
            'sheet' => $sheet,
            'match' => $match,
            'badge' => $badge,
            'center' => false,
            'active' => self::isActive($match),
        ];
    }

    /** @param array<int, string> $match */
    private static function isActive(array $match): bool
    {
        try {
            return request()->routeIs(...$match);
        } catch (\Throwable) {
            return false;
        }
    }

    /** @return array{name: string, phone: string, role: string, initial: string} */
    private static function profile(): array
    {
        $user = auth()->user();
        $name = trim((string) ($user?->name ?? ''));

        return [
            'name' => $name !== '' ? $name : 'کاربر',
            'phone' => (string) ($user?->phone ?? $user?->email ?? ''),
            'role' => (string) ($user?->role_label ?? ''),
            'initial' => $name !== '' ? mb_substr($name, 0, 1) : 'ک',
        ];
    }
}