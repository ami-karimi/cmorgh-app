<?php

namespace App\Services\Dashboard;

use App\Dashboard\DashboardScope;
use App\Dashboard\Period;
use App\Dashboard\PresentDates;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Turns raw metrics into the "needs attention" list.
 *
 * Every rule states its condition, its severity, when it disappears and where
 * the operator should go next. Rules are grouped: one alert per problem class
 * (never one alert per row), so the list stays short and actionable.
 *
 * Severity contract:
 *   critical - money or service is broken right now (paid order without an
 *              account, node down, negative reseller balance).
 *   high     - a customer/operator is blocked and someone must act today.
 *   medium   - degrading condition, should be handled this week.
 *   low      - informational, no immediate action required.
 */
final class ActionCenterService
{
    private const SEVERITY_ORDER = ['critical' => 0, 'high' => 1, 'medium' => 2, 'low' => 3];

    private const SEVERITY_LABEL = [
        'critical' => 'بحرانی',
        'high' => 'مهم',
        'medium' => 'متوسط',
        'low' => 'اطلاعی',
    ];

    /**
     * @param  array<string, mixed>  $metrics
     * @return array{alerts: array<int, array<string, mixed>>, counts: array<string,int>, total_cases:int, healthy:bool}
     */
    public function build(DashboardScope $scope, Period $period, array $metrics): array
    {
        $alerts = $scope->isAdmin()
            ? $this->adminAlerts($scope, $period, $metrics)
            : $this->resellerAlerts($scope, $period, $metrics);

        $alerts = array_values(array_filter($alerts, fn ($alert) => ($alert['count'] ?? 0) > 0));

        usort($alerts, function ($a, $b) {
            $rank = self::SEVERITY_ORDER[$a['severity']] <=> self::SEVERITY_ORDER[$b['severity']];

            return $rank !== 0 ? $rank : (($b['count'] ?? 0) <=> ($a['count'] ?? 0));
        });

        $counts = ['critical' => 0, 'high' => 0, 'medium' => 0, 'low' => 0];
        $cases = 0;

        foreach ($alerts as $alert) {
            $counts[$alert['severity']]++;
            $cases += (int) $alert['count'];
        }

        return PresentDates::apply([
            'alerts' => $alerts,
            'counts' => $counts,
            'total_cases' => $cases,
            'healthy' => $alerts === [],
        ]);
    }

    // ---------------------------------------------------------------------
    // Admin
    // ---------------------------------------------------------------------

    /** @return array<int, array<string, mixed>> */
    private function adminAlerts(DashboardScope $scope, Period $period, array $metrics): array
    {
        $now = CarbonImmutable::now();
        $support = $metrics['support'];
        $orders = $metrics['orders']['attention'];
        $accounts = $metrics['accounts'];
        $servers = $metrics['servers'] ?? [];
        $resellers = $metrics['resellers'] ?? [];
        $finance = $metrics['summary']['finance'];

        $alerts = [];

        // --- Orders / fulfillment -----------------------------------------
        if ($orders['failed'] > 0) {
            $alerts[] = $this->alert(
                key: 'orders_failed',
                title: 'سفارش پرداخت‌شده بدون اکانت',
                description: $orders['failed'] . ' سفارش پرداخت تأیید شده اما صدور اکانت آن ناموفق یا نیازمند بررسی دستی است.',
                severity: 'critical',
                count: $orders['failed'],
                detectedAt: $this->oldest($orders['failed_rows'], 'at'),
                actionUrl: route('admin.store.orders'),
                actionLabel: 'بررسی سفارش‌ها',
                category: 'orders',
                items: collect($orders['failed_rows'])->map(fn ($row) => '#' . $row['id'] . ' — ' . mb_substr($row['error'] ?: 'بدون پیام خطا', 0, 80))->all(),
            );
        }

        if ($orders['stuck'] > 0) {
            $alerts[] = $this->alert(
                key: 'orders_stuck',
                title: 'سفارش گیرکرده در صف صدور',
                description: $orders['stuck'] . ' سفارش بیش از ' . config('dashboard.fulfillment_stuck_minutes', 30) . ' دقیقه در انتظار صدور اکانت مانده است.',
                severity: 'critical',
                count: $orders['stuck'],
                detectedAt: $orders['oldest_paid'],
                actionUrl: route('admin.store.orders'),
                actionLabel: 'مشاهده صف',
                category: 'orders',
            );
        }

        if ($orders['approved_without_account'] > 0) {
            $alerts[] = $this->alert(
                key: 'orders_approved_without_account',
                title: 'سفارش تأییدشده بدون اکانت',
                description: $orders['approved_without_account'] . ' سفارش وضعیت «تأیید شده» دارد ولی اکانتی به آن متصل نیست.',
                severity: 'high',
                count: $orders['approved_without_account'],
                actionUrl: route('admin.store.orders'),
                actionLabel: 'بررسی',
                category: 'orders',
            );
        }

        if ($orders['receipt_overdue'] > 0) {
            $alerts[] = $this->alert(
                key: 'orders_receipt_overdue',
                title: 'فیش در انتظار تأیید',
                description: $orders['receipt_overdue'] . ' سفارش فیش‌دار بیش از ' . config('dashboard.pending_order_hours', 12) . ' ساعت در انتظار تأیید دستی است.',
                severity: $orders['receipt_overdue'] > 3 ? 'high' : 'medium',
                count: $orders['receipt_overdue'],
                actionUrl: route('admin.store.orders'),
                actionLabel: 'تأیید فیش‌ها',
                category: 'orders',
            );
        }

        // --- Support -------------------------------------------------------
        if ($support['waiting_support'] > 0) {
            $sla = $support['sla_breached'];
            $alerts[] = $this->alert(
                key: 'support_waiting',
                title: 'تیکت در انتظار پاسخ پشتیبانی',
                description: $support['waiting_support'] . ' تیکت باز منتظر پاسخ تیم پشتیبانی است'
                    . ($sla > 0 ? '؛ ' . $sla . ' تیکت بیش از ' . $support['sla_hours'] . ' ساعت بدون پاسخ مانده است.' : '.'),
                severity: $sla > 0 ? 'high' : 'medium',
                count: $support['waiting_support'],
                detectedAt: $this->oldest($support['urgent'], 'waiting_since'),
                actionUrl: route('admin.support'),
                actionLabel: 'پاسخ به تیکت‌ها',
                category: 'support',
                items: collect($support['urgent'])->take(3)->map(fn ($ticket) => $ticket['number'] . ' — ' . mb_substr($ticket['subject'], 0, 50))->all(),
            );
        }

        if ($support['high_priority'] > 0) {
            $alerts[] = $this->alert(
                key: 'support_high_priority',
                title: 'تیکت با اولویت بالا',
                description: $support['high_priority'] . ' تیکت با اولویت بالا در سیستم ثبت شده است.',
                severity: 'high',
                count: $support['high_priority'],
                actionUrl: route('admin.support'),
                actionLabel: 'مشاهده تیکت‌ها',
                category: 'support',
            );
        }

        // --- VPN accounts --------------------------------------------------
        if ($accounts['expiring']['next3'] > 0) {
            $alerts[] = $this->alert(
                key: 'accounts_expiring_3',
                title: 'اکانت‌های نزدیک انقضا',
                description: $accounts['expiring']['next3'] . ' اکانت فعال تا ۳ روز آینده منقضی می‌شوند (امروز: ' . $accounts['expiring']['today'] . ').',
                severity: 'high',
                count: $accounts['expiring']['next3'],
                actionUrl: route('admin.accounts.list'),
                actionLabel: 'مدیریت اکانت‌ها',
                category: 'accounts',
                items: collect($accounts['expiring_list'])->filter(fn ($row) => $row['days_left'] <= 3)->take(3)->map(fn ($row) => $row['username'] . ' — ' . $row['owner'])->all(),
            );
        } elseif ($accounts['expiring']['next7'] > 0) {
            $alerts[] = $this->alert(
                key: 'accounts_expiring_7',
                title: 'اکانت‌های نزدیک انقضا',
                description: $accounts['expiring']['next7'] . ' اکانت فعال تا ۷ روز آینده منقضی می‌شوند.',
                severity: 'medium',
                count: $accounts['expiring']['next7'],
                actionUrl: route('admin.accounts.list'),
                actionLabel: 'مدیریت اکانت‌ها',
                category: 'accounts',
            );
        }

        if ($accounts['expiring']['expired_recent'] > 0) {
            $alerts[] = $this->alert(
                key: 'accounts_expired_enabled',
                title: 'اکانت منقضی اما فعال',
                description: $accounts['expiring']['expired_recent'] . ' اکانت تاریخ انقضای آن‌ها گذشته ولی هنوز فعال هستند؛ نیاز به تمدید یا غیرفعال‌سازی دارند.',
                severity: 'high',
                count: $accounts['expiring']['expired_recent'],
                actionUrl: route('admin.accounts.list'),
                actionLabel: 'بررسی اکانت‌ها',
                category: 'accounts',
                items: collect($accounts['expired_recent_list'])->take(3)->map(fn ($row) => $row['username'] . ' — ' . $row['owner'])->all(),
            );
        }

        // --- Infrastructure -------------------------------------------------
        if (($servers['offline'] ?? 0) > 0) {
            $offline = collect($servers['rows'])->where('status', 'offline')->take(3)->pluck('name')->all();
            $alerts[] = $this->alert(
                key: 'servers_offline',
                title: 'سرور بدون پاسخ',
                description: $servers['offline'] . ' نود به API مدیریتی پاسخ نمی‌دهد.',
                severity: 'critical',
                count: (int) $servers['offline'],
                detectedAt: $servers['monitor_collected_at'] ?? null,
                actionUrl: route('admin.nas.list'),
                actionLabel: 'مدیریت سرورها',
                category: 'servers',
                items: $offline,
            );
        }

        $apiErrors = collect($servers['rows'] ?? [])->filter(fn ($row) => $row['status'] === 'unknown' && in_array($row['error'] ?? '', []) === false && $row['error'])->count();

        if (($servers['unknown'] ?? 0) > 0) {
            $alerts[] = $this->alert(
                key: 'servers_unknown',
                title: 'وضعیت نامشخص سرور',
                description: $servers['unknown'] . ' نود وضعیت پایش نامشخص دارند (بدون API یا خطای احراز هویت)؛ وضعیت آن‌ها به‌عنوان «سالم» نمایش داده نمی‌شود.',
                severity: 'medium',
                count: (int) $servers['unknown'],
                actionUrl: route('admin.nas.list'),
                actionLabel: 'بررسی تنظیمات',
                category: 'servers',
            );
        }

        $highLoad = collect($servers['rows'] ?? [])->filter(fn ($row) => ($row['cpu'] ?? 0) >= 85 || ($row['memory'] ?? 0) >= 90)->take(3);

        if ($highLoad->isNotEmpty()) {
            $alerts[] = $this->alert(
                key: 'servers_load',
                title: 'مصرف منابع بالا',
                description: $highLoad->count() . ' نود مصرف CPU یا RAM بالای آستانه دارند.',
                severity: 'high',
                count: $highLoad->count(),
                actionUrl: route('admin.system.monitor'),
                actionLabel: 'پایش سرورها',
                category: 'servers',
                items: $highLoad->map(fn ($row) => $row['name'] . ' — CPU ' . ($row['cpu'] ?? '?') . '٪ / RAM ' . ($row['memory'] ?? '?') . '٪')->values()->all(),
            );
        }

        $failedChecks = collect($servers['checks'] ?? [])->where('status', 'failed');

        if ($failedChecks->isNotEmpty()) {
            $alerts[] = $this->alert(
                key: 'health_checks_failed',
                title: 'بررسی سلامت ناموفق',
                description: $failedChecks->count() . ' بررسی سلامت سرویس با خطا متوقف شده است.',
                severity: 'high',
                count: $failedChecks->count(),
                detectedAt: $failedChecks->pluck('completed_at')->filter()->sortDesc()->first(),
                actionUrl: route('admin.system.check'),
                actionLabel: 'اجرای بررسی',
                category: 'system',
                items: $failedChecks->pluck('service')->map(fn ($s) => 'سرویس ' . $s)->values()->all(),
            );
        }

        if (($servers['issues_total'] ?? 0) > 0) {
            $lastCheck = $servers['last_check_at'] ?? null;
            $staleDays = $lastCheck ? (int) CarbonImmutable::parse($lastCheck)->diffInDays(CarbonImmutable::now()) : null;

            $alerts[] = $this->alert(
                key: 'infra_issues',
                title: 'مغایرت‌های زیرساخت',
                description: $servers['issues_total'] . ' مورد ناسازگاری بین اکانت‌ها و سرویس‌های شبکه ثبت شده است'
                    . ($staleDays !== null ? '؛ آخرین بررسی ' . $staleDays . ' روز پیش انجام شده و نتایج ممکن است قدیمی باشند.' : '.'),
                severity: 'medium',
                count: (int) $servers['issues_total'],
                detectedAt: $servers['last_check_at'] ?? null,
                actionUrl: route('admin.system.check'),
                actionLabel: 'مشاهده بررسی',
                category: 'system',
            );
        }

        // --- Money ----------------------------------------------------------
        $pendingPayments = $this->financialPending();

        if ($pendingPayments['count'] > 0) {
            $alerts[] = $this->alert(
                key: 'payments_pending',
                title: 'تراکنش در انتظار تأیید',
                description: $pendingPayments['count'] . ' تراکنش مالی تأییدنشده وجود دارد'
                    . ($pendingPayments['total'] > 0 ? ' (مجموع ' . number_format((int) $pendingPayments['total']) . ' تومان).' : '.'),
                severity: 'high',
                count: (int) $pendingPayments['count'],
                detectedAt: $pendingPayments['oldest'],
                actionUrl: route('admin.financial'),
                actionLabel: 'بررسی مالی',
                category: 'finance',
            );
        }

        $bankQueue = $this->bankQueue();

        if ($bankQueue > 0) {
            $alerts[] = $this->alert(
                key: 'bank_messages',
                title: 'پیام بانکی پردازش‌نشده',
                description: $bankQueue . ' پیام واریز بانکی هنوز به تراکنش متصل نشده است.',
                severity: 'high',
                count: $bankQueue,
                actionUrl: route('admin.manage_charges'),
                actionLabel: 'تطبیق پرداخت‌ها',
                category: 'finance',
            );
        }

        // --- Resellers ------------------------------------------------------
        if (($resellers['negative_count'] ?? 0) > 0) {
            $alerts[] = $this->alert(
                key: 'resellers_negative',
                title: 'موجودی منفی نماینده',
                description: $resellers['negative_count'] . ' نماینده موجودی کیف پول منفی دارند.',
                severity: 'high',
                count: (int) $resellers['negative_count'],
                actionUrl: route('admin.managers.list'),
                actionLabel: 'مدیریت نمایندگان',
                category: 'resellers',
            );
        }

        if (($resellers['low_balance_count'] ?? 0) > 0) {
            $alerts[] = $this->alert(
                key: 'resellers_low_balance',
                title: 'اعتبار کم نمایندگان',
                description: $resellers['low_balance_count'] . ' نماینده موجودی کمتر از ' . number_format($resellers['threshold']) . ' تومان دارند.',
                severity: 'medium',
                count: (int) $resellers['low_balance_count'],
                actionUrl: route('admin.managers.list'),
                actionLabel: 'مشاهده نمایندگان',
                category: 'resellers',
                items: collect($resellers['low_balance_rows'])->take(3)->map(fn ($row) => $row['name'] . ' — ' . number_format($row['balance']) . ' تومان')->all(),
            );
        }

        // --- Background jobs / backups ---------------------------------------
        $failedJobs = $this->failedJobs();

        if ($failedJobs > 0) {
            $alerts[] = $this->alert(
                key: 'failed_jobs',
                title: 'خطای عملیات پس‌زمینه',
                description: $failedJobs . ' عملیات پس‌زمینه (Job) ناموفق در صف ثبت شده است.',
                severity: 'high',
                count: $failedJobs,
                actionUrl: route('admin.system.monitor'),
                actionLabel: 'بررسی سیستم',
                category: 'system',
            );
        }

        $failedBackups = $this->failedBackups();

        if ($failedBackups > 0) {
            $alerts[] = $this->alert(
                key: 'failed_backups',
                title: 'پشتیبان‌گیری ناموفق',
                description: $failedBackups . ' پشتیبان‌گیری در هفت روز اخیر ناموفق بوده است.',
                severity: 'medium',
                count: $failedBackups,
                actionUrl: route('admin.backups'),
                actionLabel: 'مدیریت پشتیبان',
                category: 'system',
            );
        }

        unset($finance, $apiErrors);

        return $alerts;
    }

    // ---------------------------------------------------------------------
    // Reseller
    // ---------------------------------------------------------------------

    /** @return array<int, array<string, mixed>> */
    private function resellerAlerts(DashboardScope $scope, Period $period, array $metrics): array
    {
        $orders = $metrics['orders']['attention'];
        $accounts = $metrics['accounts'];
        $support = $metrics['support'];
        $balance = (int) collect($metrics['kpis'])->firstWhere('key', 'balance')['value'];
        $threshold = (int) config('dashboard.low_balance_threshold', 50000);
        $alerts = [];

        if ($orders['failed'] > 0) {
            $alerts[] = $this->alert(
                key: 'reseller_orders_failed',
                title: 'سفارش بدون اکانت',
                description: $orders['failed'] . ' سفارش پرداخت‌شده شما بدون اکانت مانده است.',
                severity: 'critical',
                count: $orders['failed'],
                actionUrl: route('reseller.store.orders'),
                actionLabel: 'پیگیری سفارش',
                category: 'orders',
            );
        }

        if ($orders['stuck'] > 0) {
            $alerts[] = $this->alert(
                key: 'reseller_orders_stuck',
                title: 'سفارش در صف صدور',
                description: $orders['stuck'] . ' سفارش شما بیش از حد معمول در حال صدور مانده است.',
                severity: 'high',
                count: $orders['stuck'],
                actionUrl: route('reseller.store.orders'),
                actionLabel: 'مشاهده سفارش',
                category: 'orders',
            );
        }

        if ($balance < 0) {
            $alerts[] = $this->alert(
                key: 'reseller_balance_negative',
                title: 'موجودی منفی',
                description: 'موجودی کیف پول شما منفی است (' . number_format($balance) . ' تومان).',
                severity: 'critical',
                count: 1,
                actionUrl: route('reseller.financial'),
                actionLabel: 'شارژ کیف پول',
                category: 'finance',
            );
        } elseif ($balance < $threshold) {
            $alerts[] = $this->alert(
                key: 'reseller_balance_low',
                title: 'موجودی کم',
                description: 'موجودی شما کمتر از ' . number_format($threshold) . ' تومان است و ممکن است برای صدور سرویس کافی نباشد.',
                severity: 'high',
                count: 1,
                actionUrl: route('reseller.financial'),
                actionLabel: 'شارژ کیف پول',
                category: 'finance',
            );
        }

        if ($support['waiting_customer'] > 0) {
            $alerts[] = $this->alert(
                key: 'reseller_tickets_answered',
                title: 'پاسخ تیکت‌های شما آماده است',
                description: $support['waiting_customer'] . ' تیکت شما پاسخ داده شده و منتظر واکنش شماست.',
                severity: 'medium',
                count: $support['waiting_customer'],
                actionUrl: route('support.index'),
                actionLabel: 'مشاهده تیکت‌ها',
                category: 'support',
            );
        }

        if ($accounts['expiring']['next3'] > 0) {
            $alerts[] = $this->alert(
                key: 'reseller_accounts_expiring',
                title: 'سرویس نزدیک انقضا',
                description: $accounts['expiring']['next3'] . ' سرویس شما تا ۳ روز آینده منقضی می‌شود.',
                severity: 'high',
                count: $accounts['expiring']['next3'],
                actionUrl: route('reseller.accounts.index'),
                actionLabel: 'تمدید سرویس',
                category: 'accounts',
                items: collect($accounts['expiring_list'])->take(3)->map(fn ($row) => $row['username'] . ' — ' . ($row['days_left'] <= 0 ? 'امروز' : $row['days_left'] . ' روز'))->all(),
            );
        }

        if ($accounts['expiring']['expired_recent'] > 0) {
            $alerts[] = $this->alert(
                key: 'reseller_accounts_expired',
                title: 'سرویس منقضی اما فعال',
                description: $accounts['expiring']['expired_recent'] . ' سرویس شما منقضی شده ولی هنوز فعال است؛ تمدید یا غیرفعال کنید.',
                severity: 'high',
                count: $accounts['expiring']['expired_recent'],
                actionUrl: route('reseller.accounts.index'),
                actionLabel: 'بررسی سرویس‌ها',
                category: 'accounts',
            );
        }

        $pendingPayments = DB::table('financial')
            ->where('for', $scope->actorId())
            ->where('approved', 0)
            ->whereIn('type', ['plus', 'plus_amn'])
            ->count();

        if ($pendingPayments > 0) {
            $alerts[] = $this->alert(
                key: 'reseller_payments_pending',
                title: 'واریز در انتظار تأیید',
                description: $pendingPayments . ' واریز شما هنوز توسط مدیریت تأیید نشده است.',
                severity: 'low',
                count: $pendingPayments,
                actionUrl: route('reseller.financial'),
                actionLabel: 'مشاهده تراکنش‌ها',
                category: 'finance',
            );
        }

        return $alerts;
    }

    // ---------------------------------------------------------------------
    // Helpers
    // ---------------------------------------------------------------------

    /** @return array{count:int,total:float,oldest:?CarbonImmutable} */
    private function financialPending(): array
    {
        try {
            $row = DB::table('financial')
                ->where('approved', 0)
                ->whereIn('type', ['plus', 'plus_amn'])
                ->selectRaw('COUNT(*) as aggregate_count, COALESCE(SUM(price), 0) as aggregate_total, MIN(created_at) as oldest')
                ->first();
        } catch (Throwable) {
            return ['count' => 0, 'total' => 0, 'oldest' => null];
        }

        return [
            'count' => (int) ($row->aggregate_count ?? 0),
            'total' => (float) ($row->aggregate_total ?? 0),
            'oldest' => isset($row->oldest) && $row->oldest ? CarbonImmutable::parse($row->oldest) : null,
        ];
    }

    private function bankQueue(): int
    {
        try {
            return (int) DB::table('bank_messages')
                ->where('processed', 0)
                ->where('created_at', '<', CarbonImmutable::now()->subMinutes(30))
                ->count();
        } catch (Throwable) {
            return 0;
        }
    }

    private function failedJobs(): int
    {
        try {
            return (int) DB::table('failed_jobs')->count();
        } catch (Throwable) {
            return 0;
        }
    }

    private function failedBackups(): int
    {
        try {
            return (int) DB::table('backups')
                ->where('status', 'failed')
                ->where('created_at', '>=', CarbonImmutable::now()->subDays(7))
                ->count();
        } catch (Throwable) {
            return 0;
        }
    }

    /** @param  array<int, array<string, mixed>>  $rows */
    private function oldest(array $rows, string $field): ?CarbonImmutable
    {
        $dates = collect($rows)->pluck($field)->filter()->sort();

        return $dates->isEmpty() ? null : CarbonImmutable::parse($dates->first());
    }

    /** @return array<string, mixed> */
    private function alert(string $key, string $title, string $description, string $severity, int $count, ?string $actionUrl = null, ?string $actionLabel = null, ?string $category = null, ?\DateTimeInterface $detectedAt = null, array $items = []): array
    {
        return [
            'key' => $key,
            'title' => $title,
            'description' => $description,
            'severity' => $severity,
            'severity_label' => self::SEVERITY_LABEL[$severity] ?? $severity,
            'count' => $count,
            'detected_at' => $detectedAt ? CarbonImmutable::parse($detectedAt) : null,
            'action_url' => $actionUrl,
            'action_label' => $actionLabel,
            'category' => $category,
            'items' => $items,
        ];
    }
}
