<?php

namespace App\Services\Accounts;

use App\Models\Accounts;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Real counters for the header cards.
 *
 * All numbers come from one aggregate query over the same filtered scope the
 * table uses (minus the status dimension itself, so clicking a card does not
 * zero the others). Nothing is derived from the paginated page.
 */
class AccountStats
{
    /** @return array<string, int> */
    public function summary(array $filters, string $search = ''): array
    {
        $filters = AccountFilters::normalize($filters);
        $withoutStatus = $filters;
        $withoutStatus['status'] = '';

        $now = now();
        $base = app(AccountFilters::class)->apply(Accounts::query(), $withoutStatus, $search);

        // Every identifier that is also a SQL keyword is back-ticked: `usage`
        // is reserved on MariaDB/MySQL and an unquoted reference is a 1064.
        $aggregate = (clone $base)->selectRaw(
            'COUNT(*) AS `total`,
             SUM(CASE WHEN `is_enabled` = 1 AND `archived_at` IS NULL AND (`expire_date` IS NULL OR `expire_date` > ?) THEN 1 ELSE 0 END) AS `active`,
             SUM(CASE WHEN `is_enabled` = 0 AND `archived_at` IS NULL THEN 1 ELSE 0 END) AS `disabled`,
             SUM(CASE WHEN `archived_at` IS NULL AND (`expired` = 1 OR (`expire_date` IS NOT NULL AND `expire_date` <= ?)) THEN 1 ELSE 0 END) AS `expired`,
             SUM(CASE WHEN `archived_at` IS NULL AND (`quota_exhausted_at` IS NOT NULL OR (`max_usage` > 0 AND `usage` >= `max_usage`)) THEN 1 ELSE 0 END) AS `quota`,
             SUM(CASE WHEN `archived_at` IS NOT NULL THEN 1 ELSE 0 END) AS `archived`',
            [$now, $now]
        );

        if (Schema::hasTable('reconciliation_issues')) {
            $issues = DB::table('reconciliation_issues')->selectRaw('1')
                ->whereColumn('reconciliation_issues.account_id', 'accounts.id')
                ->whereIn('status', ['open', 'acknowledged']);
            $aggregate->selectRaw('SUM(CASE WHEN EXISTS (' . $issues->toSql() . ') THEN 1 ELSE 0 END) AS `review`', $issues->getBindings());
        } else {
            $aggregate->selectRaw('0 AS `review`');
        }

        // Match whereDoesntHave('users'), including dangling pivot rows, without
        // repeating the full account/filter scan for the default list.
        $customers = DB::table('users')->join('user_accounts', 'users.id', '=', 'user_accounts.user_id')
            ->selectRaw('1')->whereColumn('user_accounts.account_id', 'accounts.id');
        $aggregate->selectRaw('SUM(CASE WHEN NOT EXISTS (' . $customers->toSql() . ') THEN 1 ELSE 0 END) AS `unlinked`');
        $row = $aggregate->first();
        $unlinked = (int) ($row->unlinked ?? 0);

        // This card deliberately replaces the customer-link filter, so a
        // linked-only view still offers a way to switch to unlinked services.
        if ($withoutStatus['customer_link'] === 'linked') {
            $unlinkedFilters = $withoutStatus;
            $unlinkedFilters['customer_link'] = 'unlinked';
            $unlinked = app(AccountFilters::class)->apply(Accounts::query(), $unlinkedFilters, $search)->count();
        }

        return [
            'total' => (int) ($row->total ?? 0),
            'active' => (int) ($row->active ?? 0),
            'disabled' => (int) ($row->disabled ?? 0),
            'expired' => (int) ($row->expired ?? 0),
            'quota' => (int) ($row->quota ?? 0),
            'review' => (int) ($row->review ?? 0),
            'unlinked' => (int) $unlinked,
            'archived' => (int) ($row->archived ?? 0),
        ];
    }

    /** Cards shown above the table, in display order. */
    public function cards(array $counts): array
    {
        return [
            ['key' => 'total', 'label' => 'کل اکانت‌ها', 'value' => $counts['total'], 'tone' => 'brand'],
            ['key' => 'active', 'label' => 'فعال', 'value' => $counts['active'], 'tone' => 'emerald'],
            ['key' => 'disabled', 'label' => 'غیرفعال', 'value' => $counts['disabled'], 'tone' => 'zinc'],
            ['key' => 'expired', 'label' => 'منقضی‌شده', 'value' => $counts['expired'], 'tone' => 'rose'],
            ['key' => 'quota', 'label' => 'حجم تمام‌شده', 'value' => $counts['quota'], 'tone' => 'amber'],
            ['key' => 'unlinked', 'label' => 'بدون مشتری', 'value' => $counts['unlinked'], 'tone' => 'cyan'],
            ['key' => 'review', 'label' => 'نیازمند بررسی', 'value' => $counts['review'], 'tone' => 'fuchsia'],
            ['key' => 'archived', 'label' => 'آرشیو', 'value' => $counts['archived'], 'tone' => 'sky'],
        ];
    }
}
