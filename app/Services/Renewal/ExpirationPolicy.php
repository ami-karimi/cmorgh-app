<?php

namespace App\Services\Renewal;

use App\Models\Accounts;
use App\Models\Group;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * The single source of truth for plan duration, first-login policy and the
 * resulting expiration date. Admin, reseller, customer and Telegram all call
 * this service, so the same group always produces the same expiry.
 */
class ExpirationPolicy
{
    public function durationMinutes(Group $group): int
    {
        $type = (string) ($group->expire_type ?? 'days');
        $value = (int) ($group->expire_value ?? 0);

        return match ($type) {
            'no_expire' => 0,
            'minutes' => $value,
            'hours' => $value * 60,
            'days' => $value * 1440,
            'month', 'months' => $value * 43200,
            'year' => $value * 525600,
            default => 0,
        };
    }

    public function isFirstLoginGroup(Group $group): bool
    {
        return (int) ($group->first_login ?? 0) === 1
            && (string) ($group->expire_type ?? '') !== 'no_expire';
    }

    public function isNoExpireGroup(Group $group): bool
    {
        return (string) ($group->expire_type ?? '') === 'no_expire';
    }

    /** A service is activated once a first-login account has a start marker. */
    public function wasActivated(Accounts $account): bool
    {
        return (int) ($account->expire_set ?? 0) === 1
            || $account->expire_date !== null
            || $account->first_login !== null;
    }

    /**
     * @return array{
     *   policy:string,start_mode:string,policy_label:string,pending_first_login:bool,
     *   no_expire:bool,rollover_minutes:int,total_minutes:int,
     *   starts_at:?CarbonInterface,expires_at:?CarbonInterface,base_minutes:int
     * }
     */
    public function preview(Accounts $account, Group $group, bool $isMigration = false, ?CarbonInterface $now = null): array
    {
        $now = $now ? CarbonImmutable::instance($now) : CarbonImmutable::now();
        $baseMinutes = $this->durationMinutes($group);
        $firstLoginGroup = $this->isFirstLoginGroup($group);
        $noExpire = $this->isNoExpireGroup($group);
        $activated = $this->wasActivated($account);

        $rollover = 0;
        if (! $isMigration && ! $noExpire && $account->expire_date) {
            $expire = CarbonImmutable::parse($account->expire_date);
            if ($expire->isFuture()) {
                $rollover = min(
                    (int) config('renewal.rollover_minutes', 3 * 24 * 60),
                    max(0, $now->diffInMinutes($expire, false))
                );
            }
        }

        // A first-login plan that has not been activated yet must stay
        // pending. A migration creates a brand-new service, so it follows the
        // target group's first-login policy too.
        $pending = $firstLoginGroup && (! $activated || $isMigration);

        if ($noExpire) {
            return [
                'policy' => 'no_expire',
                'start_mode' => 'no_expire',
                'policy_label' => 'بدون تاریخ انقضا',
                'pending_first_login' => false,
                'no_expire' => true,
                'rollover_minutes' => 0,
                'base_minutes' => 0,
                'total_minutes' => 0,
                'starts_at' => null,
                'expires_at' => null,
            ];
        }

        if ($pending) {
            return [
                'policy' => 'first_login',
                'start_mode' => 'first_login',
                'policy_label' => 'شروع اعتبار از اولین اتصال',
                'pending_first_login' => true,
                'no_expire' => false,
                'rollover_minutes' => 0,
                'base_minutes' => $baseMinutes,
                'total_minutes' => $baseMinutes,
                'starts_at' => null,
                'expires_at' => null,
            ];
        }

        $expiresAt = $this->addDuration($now, $group, $baseMinutes)
            ->addMinutes($rollover);

        $totalMinutes = max(0, (int) $now->diffInMinutes($expiresAt, false));

        return [
            'policy' => $firstLoginGroup ? 'first_login_activated' : 'activation',
            'start_mode' => $firstLoginGroup ? 'first_login' : 'activation',
            'policy_label' => $firstLoginGroup
                ? 'شروع اعتبار از اولین اتصال (فعال‌شده)'
                : 'شروع اعتبار از زمان فعال‌سازی',
            'pending_first_login' => false,
            'no_expire' => false,
            'rollover_minutes' => $rollover,
            'base_minutes' => $baseMinutes,
            'total_minutes' => $totalMinutes,
            'starts_at' => $now,
            'expires_at' => $expiresAt,
        ];
    }

    /**
     * Values for a brand-new account, using the same duration/first-login
     * rules as renewal.
     *
     * @return array{expire_date:?CarbonInterface,expire_set:int,first_login:?CarbonInterface,exp_val_minute:int}
     */
    public function newAccountValues(Group $group, ?CarbonInterface $now = null): array
    {
        $now = $now ? CarbonImmutable::instance($now) : CarbonImmutable::now();
        $baseMinutes = $this->durationMinutes($group);

        if ($this->isNoExpireGroup($group)) {
            return [
                'expire_date' => null,
                'expire_set' => 1,
                'first_login' => $now,
                'exp_val_minute' => 0,
            ];
        }

        if ($this->isFirstLoginGroup($group)) {
            return [
                'expire_date' => null,
                'expire_set' => 0,
                'first_login' => null,
                'exp_val_minute' => $baseMinutes,
            ];
        }

        $expires = $this->addDuration($now, $group, $baseMinutes);

        return [
            'expire_date' => $expires,
            'expire_set' => 1,
            'first_login' => $now,
            'exp_val_minute' => max(0, (int) $now->diffInMinutes($expires, false)),
        ];
    }

    /**
     * Apply the computed policy to the account. Usage is reset and the target
     * group becomes the account's plan.
     *
     * @return array<string,mixed> the preview used for the database update
     */
    public function apply(Accounts $account, Group $group, bool $isMigration = false, ?CarbonInterface $now = null): array
    {
        $preview = $this->preview($account, $group, $isMigration, $now);
        $isFirstLogin = $this->isFirstLoginGroup($group);

        $account->group_id = $group->id;
        $account->upload_usage = 0;
        $account->download_usage = 0;
        $account->usage = 0;
        $account->max_usage = $group->isVolumePlan()
            ? ((int) $group->group_volume * 1024 * 1024 * 1024)
            : 0;
        $account->expire_type = $group->expire_type ?? 'days';
        $account->expire_value = $group->expire_value;
        $account->exp_val_minute = (int) $preview['total_minutes'];
        $account->multi_login = (int) ($group->multi_login ?? 1);
        $account->expired = 0;
        $account->limited = 0;
        $account->is_enabled = 1;

        if ($preview['pending_first_login']) {
            // Keep the service dormant until its first validated connection.
            $account->expire_date = null;
            $account->expire_set = 0;
            $account->first_login = null;
        } elseif ($preview['no_expire']) {
            $account->expire_date = null;
            $account->expire_set = 1;
            $account->first_login = $account->getAttribute('first_login') ?: now();
        } else {
            $account->expire_date = $preview['expires_at'];
            $account->expire_set = 1;
            // Never erase the historical activation time of an already
            // activated first-login service during a normal renewal.
            $account->first_login = $account->getAttribute('first_login') ?: now();
        }

        return $preview + ['is_first_login_group' => $isFirstLogin];
    }

    protected function addDuration(CarbonImmutable $from, Group $group, int $minutes): CarbonImmutable
    {
        $type = (string) ($group->expire_type ?? 'days');
        $value = (int) ($group->expire_value ?? 0);

        return match ($type) {
            'minutes' => $from->addMinutes($value),
            'hours' => $from->addHours($value),
            'days' => $from->addDays($value),
            'month', 'months' => $from->addMonths($value),
            'year' => $from->addYears($value),
            default => $from->addMinutes($minutes),
        };
    }
}
