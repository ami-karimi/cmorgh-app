<?php

namespace App\Services\Renewal;

use App\Models\Accounts;
use App\Models\Group;
use App\Services\AccountAuditLogger;
use App\Services\ActivityLogger;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * First Login is a VPN/RADIUS event. The RADIUS server writes first_login (and
 * may also write expire_date). This service turns that marker into the real
 * service expiration without ever using a panel login as the trigger.
 */
class FirstLoginActivationService
{
    public function __construct(
        private readonly ExpirationPolicy $expiration = new ExpirationPolicy(),
    ) {
    }

    /**
     * @return bool true when the account was changed
     */
    public function activate(Accounts $account, ?CarbonInterface $connectedAt = null, bool $writeTimeline = true): bool
    {
        if ((int) ($account->expire_set ?? 0) === 1) {
            return false;
        }

        $old = [
            'first_login' => $account->getOriginal('first_login'),
            'expire_date' => $account->getOriginal('expire_date'),
            'expire_set' => $account->getOriginal('expire_set'),
        ];

        // If RADIUS already wrote expire_date, only normalize the flag. Never
        // recalculate a date that the RADIUS side has already decided.
        if ($account->expire_date) {
            $account->expire_set = 1;
            $account->save();

            if ($writeTimeline) {
                $this->record($account, $old);
            }

            return true;
        }

        $group = $account->group ?: Group::find($account->group_id);
        if (! $group || (int) ($group->first_login ?? 0) !== 1) {
            return false;
        }

        $connectedAt = $connectedAt
            ?: ($account->first_login ? CarbonImmutable::parse($account->first_login) : null);

        if (! $connectedAt) {
            return false;
        }

        $minutes = (int) ($account->exp_val_minute ?: $this->expiration->durationMinutes($group));
        if ($minutes <= 0) {
            return false;
        }

        $account->first_login = $connectedAt;
        $account->expire_date = CarbonImmutable::instance($connectedAt)->addMinutes($minutes);
        $account->expire_set = 1;
        $account->save();

        if ($writeTimeline) {
            $this->record($account, $old);
        }

        return true;
    }

    private function record(Accounts $account, array $old): void
    {
        $expireLabel = $account->expire_date
            ? \Morilog\Jalali\Jalalian::forge($account->expire_date)->format('Y/m/d H:i')
            : 'نامشخص';

        ActivityLogger::log(
            $account->id,
            "شروع اعتبار اکانت با اولین اتصال VPN (RADIUS)؛ تاریخ انقضا: {$expireLabel}",
            1,
            1
        );

        app(AccountAuditLogger::class)->write(
            null,
            'account.first_login_activation',
            $account->id,
            $old,
            [
                'first_login' => $account->first_login?->toDateTimeString(),
                'expire_date' => $account->expire_date?->toDateTimeString(),
                'expire_set' => 1,
                'source' => 'radius',
            ]
        );
    }
}
