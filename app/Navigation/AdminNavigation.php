<?php

namespace App\Navigation;

use App\Models\User;
use Illuminate\Support\Facades\Gate;

/**
 * Single source of truth for the admin panel navigation.
 *
 * The desktop sidebar and the mobile navigation both read this registry, so a
 * page can never be added to one shell and forgotten in the other. Visibility
 * follows the panel's real authorization layer:
 *
 *  - admin.access is the panel-wide gate (active manager/admin).
 *  - V2Ray items use the gates the V2Ray module already enforces.
 *  - RADIUS items use radius.view, the gate RadiusCenter::mount() enforces.
 *
 * Detail, edit, renew, export and download screens are intentionally contextual:
 * they are opened from a parent screen and listed in contextualRouteNames() so
 * the navigation audit can tell them apart from a forgotten page.
 */
final class AdminNavigation
{
    public const ABILITY = 'admin.access';

    /** @return array<int, array<string, mixed>> */
    public static function groups(?User $user = null): array
    {
        $groups = [];

        foreach (self::definition() as $group) {
            $items = [];

            foreach ($group['items'] as $item) {
                if (! self::canSee($user, $item)) {
                    continue;
                }

                $items[] = self::hydrate($item, $group);
            }

            if ($items === []) {
                continue;
            }

            unset($group['items']);
            $group['items'] = $items;
            $groups[] = $group;
        }

        return $groups;
    }

    /** @return array<string, mixed>|null */
    public static function dashboard(?User $user = null): ?array
    {
        $item = self::dashboardDefinition();

        return self::canSee($user, $item) ? self::hydrate($item, ['id' => null, 'label' => 'مرور']) : null;
    }

    /** @return array<string, mixed>|null */
    public static function settings(?User $user = null): ?array
    {
        $item = self::settingsDefinition();

        return self::canSee($user, $item) ? self::hydrate($item, ['id' => null, 'label' => 'سیستم']) : null;
    }

    /** @return array<string, mixed>|null */
    public static function activeItem(?User $user = null): ?array
    {
        $user ??= auth()->user();

        if (! $user) {
            return null;
        }

        $candidates = [self::dashboardDefinition(), self::settingsDefinition()];

        foreach (self::definition() as $group) {
            foreach ($group['items'] as $item) {
                $candidates[] = $item;
            }
        }

        foreach ($candidates as $item) {
            if (! self::canSee($user, $item) || ! self::matches($item)) {
                continue;
            }

            $group = ['id' => null, 'label' => ''];

            foreach (self::definition() as $candidateGroup) {
                foreach ($candidateGroup['items'] as $candidateItem) {
                    if ($candidateItem['id'] === $item['id']) {
                        $group = $candidateGroup;
                        break 2;
                    }
                }
            }

            return self::hydrate($item, $group);
        }

        return null;
    }

    public static function activeGroupId(?User $user = null): ?string
    {
        return self::activeItem($user)['group'] ?? null;
    }

    /**
     * Flattened payload used by the client-side menu search. No backend request
     * is made while typing.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function searchIndex(?User $user = null): array
    {
        $index = [];

        if ($item = self::dashboard($user)) {
            $index[] = self::searchEntry($item, 'مرور');
        }

        foreach (self::groups($user) as $group) {
            foreach ($group['items'] as $item) {
                $index[] = self::searchEntry($item, $group['label']);
            }
        }

        if ($item = self::settings($user)) {
            $index[] = self::searchEntry($item, 'سیستم');
        }

        return $index;
    }

    /**
     * Every route that is rendered as a navigation entry.
     *
     * @return array<int, string>
     */
    public static function allRouteNames(): array
    {
        $names = [self::dashboardDefinition()['route'], self::settingsDefinition()['route']];

        foreach (self::definition() as $group) {
            foreach ($group['items'] as $item) {
                $names[] = $item['route'];
            }
        }

        return array_values(array_unique($names));
    }

    /**
     * Routes that are opened from a parent screen rather than listed in the menu.
     *
     * @return array<string, string> child route => parent route
     */
    public static function contextualRouteNames(): array
    {
        return [
            'admin.announcements.create' => 'admin.announcements',
            'admin.announcements.edit' => 'admin.announcements',
            'admin.announcements.stats' => 'admin.announcements',
            'admin.users.show' => 'admin.users.index',
            'admin.managers.edit' => 'admin.managers.list',
            'admin.accounts.show' => 'admin.accounts.list',
            'admin.accounts.renew' => 'admin.accounts.list',
            'admin.v2ray.inbounds' => 'admin.v2ray.servers',
            'admin.backups.download' => 'admin.backups',
            'admin.reconciliation.export' => 'admin.reconciliation.index',
            'admin.cleanup.export' => 'admin.cleanup.index',
        ];
    }

    /** @return array<int, array<string, mixed>> */
    private static function definition(): array
    {
        return [
            [
                'id' => 'users',
                'label' => 'کاربران',
                'icon' => 'users',
                'description' => 'مشتریان، همکاران و دسترسی حساب‌ها',
                'items' => [
                    self::item('customers', 'مشتریان', 'admin.users.index', ['admin.users.*'], 'user', ['کاربر', 'مشتری', 'حساب کاربری']),
                    self::item('agents', 'نمایندگان', 'admin.managers.list', ['admin.managers.list', 'admin.managers.edit'], 'users', ['نماینده', 'مدیر', 'همکار', 'فروشنده']),
                    self::item('agent-create', 'نماینده جدید', 'admin.managers.create', ['admin.managers.create'], 'plus', ['ایجاد نماینده', 'نماینده جدید']),
                ],
            ],
            [
                'id' => 'services',
                'label' => 'سرویس‌ها و پلن‌ها',
                'icon' => 'layers',
                'description' => 'اکانت‌ها، گروه‌ها و تعرفه‌ها',
                'items' => [
                    self::item('accounts', 'اکانت‌های سرویس', 'admin.accounts.list', ['admin.accounts.list', 'admin.accounts.show', 'admin.accounts.renew'], 'wifi', ['اکانت', 'سرویس', 'vpn', 'تمدید']),
                    self::item('account-create', 'صدور اکانت', 'admin.accounts.create', ['admin.accounts.create'], 'plus', ['ایجاد اکانت', 'اکانت جدید']),
                    self::item('account-logs', 'رخدادهای اکانت', 'admin.accounts.logs', ['admin.accounts.logs'], 'activity', ['لاگ', 'رخداد', 'تاریخچه']),
                    self::item('groups', 'گروه‌های سرویس', 'admin.groups.list', ['admin.groups.*'], 'layers', ['گروه', 'پلن', 'تعرفه']),
                    self::item('charges', 'تعرفه‌های شارژ', 'admin.charge.list', ['admin.charge.*'], 'card', ['شارژ', 'تعرفه', 'قیمت']),
                ],
            ],
            [
                'id' => 'v2ray',
                'label' => 'V2Ray',
                'icon' => 'zap',
                'description' => 'مدیریت پنل‌های 3x-ui و اشتراک‌ها',
                'items' => [
                    self::item('v2ray-dashboard', 'داشبورد V2Ray', 'admin.v2ray.dashboard', ['admin.v2ray.dashboard'], 'zap', ['v2ray', '3x-ui', 'داشبورد', 'ترافیک'], 'v2ray', 'v2ray.reports.view', 'مدیریت'),
                    self::item('v2ray-servers', 'سرورهای 3x-ui', 'admin.v2ray.servers', ['admin.v2ray.servers', 'admin.v2ray.inbounds'], 'server', ['سرور', '3x-ui', 'inbound'], null, 'v2ray.servers.manage', 'مدیریت'),
                    self::item('v2ray-accounts', 'سرویس‌های V2Ray', 'admin.v2ray.accounts', ['admin.v2ray.accounts'], 'wifi', ['اکانت', 'کاربر', 'سرویس'], null, 'v2ray.accounts.view', 'مدیریت'),
                    self::item('v2ray-plans', 'پلن‌های V2Ray', 'admin.v2ray.plans', ['admin.v2ray.plans'], 'layers', ['پلن', 'بسته'], null, 'v2ray.plans.manage', 'پلن و اشتراک'),
                    self::item('v2ray-subscriptions', 'اشتراک‌ها', 'admin.v2ray.subscriptions', ['admin.v2ray.subscriptions'], 'refresh', ['subscription', 'لینک اشتراک'], null, 'v2ray.accounts.view', 'پلن و اشتراک'),
                    self::item('v2ray-bulk', 'عملیات گروهی', 'admin.v2ray.bulk', ['admin.v2ray.bulk'], 'grid', ['گروهی', 'bulk', 'عملیات'], null, 'v2ray.bulk.run', 'عملیات و گزارش'),
                    self::item('v2ray-reports', 'گزارش‌های V2Ray', 'admin.v2ray.reports', ['admin.v2ray.reports'], 'chart', ['گزارش', 'آمار'], null, 'v2ray.reports.view', 'عملیات و گزارش'),
                ],
            ],
            [
                'id' => 'radius',
                'label' => 'RADIUS',
                'icon' => 'shield',
                'description' => 'نشست‌ها، احراز هویت و پیکربندی',
                'items' => [
                    self::item('radius-overview', 'داشبورد RADIUS', 'admin.radius.overview', ['admin.radius.overview'], 'shield', ['radius', 'داشبورد'], null, 'radius.view', 'نظارت'),
                    self::item('radius-sessions', 'نشست‌های آنلاین', 'admin.radius.sessions', ['admin.radius.sessions'], 'activity', ['session', 'آنلاین', 'نشست'], null, 'radius.view', 'نظارت'),
                    self::item('radius-authentication', 'احراز هویت', 'admin.radius.authentication', ['admin.radius.authentication'], 'key', ['auth', 'لاگ', 'ورود'], null, 'radius.view', 'نظارت'),
                    self::item('radius-accounting', 'حسابداری', 'admin.radius.accounting', ['admin.radius.accounting'], 'receipt', ['accounting', 'مصرف', 'ترافیک'], null, 'radius.view', 'نظارت'),
                    self::item('radius-nas', 'دستگاه‌های NAS', 'admin.radius.nas', ['admin.radius.nas'], 'server', ['nas', 'دستگاه', 'شبکه'], null, 'radius.view', 'نظارت'),
                    self::item('radius-multilogin', 'ورود چندگانه', 'admin.radius.multilogin', ['admin.radius.multilogin'], 'users', ['multilogin', 'همزمان'], null, 'radius.view', 'نظارت'),
                    self::item('radius-performance', 'عملکرد', 'admin.radius.performance', ['admin.radius.performance'], 'chart', ['performance', 'کارایی'], null, 'radius.view', 'عملکرد'),
                    self::item('radius-cache', 'کش و Redis', 'admin.radius.cache', ['admin.radius.cache'], 'database', ['cache', 'redis', 'کش'], null, 'radius.view', 'عملکرد'),
                    self::item('radius-workers', 'Workerها', 'admin.radius.workers', ['admin.radius.workers'], 'refresh', ['worker', 'صف', 'پردازش'], null, 'radius.view', 'عملکرد'),
                    self::item('radius-health', 'سلامت سرویس', 'admin.radius.health', ['admin.radius.health'], 'activity', ['health', 'سلامت', 'وضعیت'], null, 'radius.view', 'عملکرد'),
                    self::item('radius-policies', 'سیاست‌ها', 'admin.radius.policies', ['admin.radius.policies'], 'sliders', ['policy', 'سیاست', 'محدودیت'], null, 'radius.view', 'پیکربندی'),
                    self::item('radius-infrastructure', 'زیرساخت', 'admin.radius.infrastructure', ['admin.radius.infrastructure'], 'server', ['infra', 'زیرساخت'], null, 'radius.view', 'پیکربندی'),
                    self::item('radius-configuration', 'پیکربندی', 'admin.radius.configuration', ['admin.radius.configuration'], 'settings', ['config', 'تنظیمات'], null, 'radius.view', 'پیکربندی'),
                    self::item('radius-audit', 'گزارش Audit', 'admin.radius.audit', ['admin.radius.audit'], 'shield', ['audit', 'گزارش', 'رخداد'], null, 'radius.view', 'پیکربندی'),
                ],
            ],
            [
                'id' => 'infrastructure',
                'label' => 'زیرساخت',
                'icon' => 'server',
                'description' => 'سرورها، مانیتورینگ و شبکه',
                'items' => [
                    self::item('servers', 'سرورها و NAS', 'admin.nas.list', ['admin.nas.*'], 'server', ['سرور', 'nas', 'wireguard', 'l2tp', 'sstp']),
                    self::item('monitor', 'وضعیت سرویس‌ها', 'admin.system.monitor', ['admin.system.monitor'], 'activity', ['مانیتورینگ', 'وضعیت', 'سلامت']),
                    self::item('system-check', 'بررسی سیستم', 'admin.system.check', ['admin.system.check'], 'monitor', ['سیستم', 'بررسی', 'سلامت']),
                    self::item('dns', 'زیرساخت DNS', 'admin.dns.infrastructure', ['admin.dns.*'], 'globe', ['dns', 'دامنه', 'game']),
                ],
            ],
            [
                'id' => 'finance',
                'label' => 'فروش و مالی',
                'icon' => 'wallet',
                'description' => 'سفارش‌ها، پرداخت‌ها و تخفیف‌ها',
                'items' => [
                    self::item('orders', 'سفارش‌های فروشگاه', 'admin.store.orders', ['admin.store.*'], 'bag', ['سفارش', 'خرید', 'فروشگاه'], 'orders'),
                    self::item('financial', 'تراکنش‌های مالی', 'admin.financial', ['admin.financial'], 'wallet', ['مالی', 'تراکنش', 'کیف پول']),
                    self::item('payments', 'تأیید پرداخت‌ها', 'admin.manage_charges', ['admin.manage_charges'], 'check', ['پرداخت', 'کارت به کارت', 'تأیید'], 'topups'),
                    self::item('payment-methods', 'روش‌های پرداخت', 'admin.payment.methods', ['admin.payment.*'], 'card', ['پرداخت', 'درگاه', 'کارت']),
                    self::item('promotions', 'تخفیف و بونوس', 'admin.promotions', ['admin.promotions'], 'gift', ['تخفیف', 'بونوس', 'کد']),
                ],
            ],
            [
                'id' => 'content',
                'label' => 'پشتیبانی و محتوا',
                'icon' => 'headset',
                'description' => 'تیکت‌ها، اطلاعیه‌ها و راهنماها',
                'items' => [
                    self::item('support', 'پشتیبانی', 'admin.support', ['admin.support'], 'headset', ['تیکت', 'پشتیبانی', 'گفتگو'], 'tickets'),
                    self::item('announcements', 'اطلاعیه‌ها و تبلیغات', 'admin.announcements', ['admin.announcements', 'admin.announcements.*'], 'bell', ['اطلاعیه', 'اعلان', 'خبر', 'بنر', 'تبلیغ', 'کمپین', 'پاپ‌آپ']),
                    self::item('announcement-center', 'مرکز اطلاعیه‌ها', 'announcements.center', ['announcements.center'], 'activity', ['اطلاعیه', 'مرکز', 'آرشیو', 'خواندن']),
                    self::item('downloads', 'مرکز دانلود', 'admin.downloads', ['admin.downloads'], 'download', ['دانلود', 'فایل', 'اپلیکیشن']),
                    self::item('tutorials', 'راهنماهای اتصال', 'admin.tutorial', ['admin.tutorial'], 'book', ['راهنما', 'آموزش', 'اتصال']),
                ],
            ],
            [
                'id' => 'system',
                'label' => 'سیستم و ابزار',
                'icon' => 'sliders',
                'description' => 'مغایرت‌ها، پشتیبان‌گیری و تنظیمات',
                'items' => [
                    self::item('reconciliation', 'مرکز مغایرت‌ها', 'admin.reconciliation.index', ['admin.reconciliation.index'], 'shield', ['مغایرت', 'reconcile', 'بررسی']),
                    self::item('cleanup', 'پاکسازی سرویس‌ها', 'admin.cleanup.index', ['admin.cleanup.*'], 'refresh', ['پاکسازی', 'حذف', 'قدیمی']),
                    self::item('reconciliation-settings', 'تنظیمات مغایرت‌ها', 'admin.reconciliation.settings', ['admin.reconciliation.settings'], 'sliders', ['تنظیمات مغایرت']),
                    self::item('backups', 'پشتیبان‌گیری', 'admin.backups', ['admin.backups'], 'database', ['بکاپ', 'پشتیبان', 'backup'], 'backups'),
                    self::item('notifications', 'تنظیمات اعلان‌ها', 'admin.notifications.settings', ['admin.notifications.*'], 'bell', ['اعلان', 'تلگرام', 'اطلاع‌رسانی']),
                ],
            ],
        ];
    }

    /** @return array<string, mixed> */
    private static function dashboardDefinition(): array
    {
        return self::item('dashboard', 'داشبورد', 'admin.dashboard', ['admin.dashboard'], 'home', ['داشبورد', 'خانه', 'نمای کلی']);
    }

    /** @return array<string, mixed> */
    private static function settingsDefinition(): array
    {
        return self::item('settings', 'تنظیمات', 'admin.settings', ['admin.settings'], 'settings', ['تنظیمات', 'پیکربندی', 'سایت']);
    }

    /**
     * @param  array<int, string>  $match
     * @param  array<int, string>  $keywords
     * @return array<string, mixed>
     */
    private static function item(
        string $id,
        string $label,
        string $route,
        array $match,
        string $icon,
        array $keywords = [],
        ?string $badge = null,
        ?string $ability = null,
        ?string $section = null
    ): array {
        return [
            'id' => $id,
            'label' => $label,
            'route' => $route,
            'match' => $match,
            'icon' => $icon,
            'keywords' => $keywords,
            'badge' => $badge,
            'ability' => $ability,
            'section' => $section,
        ];
    }

    /**
     * @param  array<string, mixed>  $group
     * @return array<string, mixed>
     */
    private static function hydrate(array $item, array $group): array
    {
        $item['url'] = route($item['route']);
        $item['path'] = parse_url($item['url'], PHP_URL_PATH) ?: $item['url'];
        $item['group'] = $group['id'] ?? null;
        $item['groupLabel'] = $group['label'] ?? '';
        $item['active'] = self::matches($item);

        return $item;
    }

    /** @param array<string, mixed> $item */
    private static function searchEntry(array $item, string $groupLabel): array
    {
        return [
            'id' => $item['id'],
            'label' => $item['label'],
            'url' => $item['url'],
            'path' => $item['path'],
            'icon' => $item['icon'],
            'group' => $groupLabel,
            'keywords' => implode(' ', $item['keywords']),
        ];
    }

    /** @param array<string, mixed> $item */
    private static function matches(array $item): bool
    {
        try {
            return request()->routeIs(...$item['match']);
        } catch (\Throwable) {
            return false;
        }
    }

    /** @param array<string, mixed> $item */
    public static function canSee(?User $user, array $item): bool
    {
        if (! $user) {
            return false;
        }

        if (isset($item['roles']) && ! in_array($user->role, $item['roles'], true)) {
            return false;
        }

        try {
            // The panel gate is always required, even for module-specific
            // abilities: a deactivated account must never keep a menu entry.
            if (! Gate::forUser($user)->allows(self::ABILITY)) {
                return false;
            }

            $ability = $item['ability'] ?? self::ABILITY;

            return $ability === self::ABILITY || Gate::forUser($user)->allows($ability);
        } catch (\Throwable) {
            return false;
        }
    }
}
