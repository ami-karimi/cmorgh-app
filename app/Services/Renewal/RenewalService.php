<?php

namespace App\Services\Renewal;

use App\Exceptions\MigrationRollbackException;
use App\Models\Accounts;
use App\Models\Financial;
use App\Models\Group;
use App\Models\Nas;
use App\Models\RenewalOperation;
use App\Models\User;
use App\Models\WireGuardUsers;
use App\Services\AccountProvisioningService;
use App\Services\AccountAuditLogger;
use App\Services\ActivityLogger;
use App\Services\VpnManagerService;
use App\Services\WireguardService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Throwable;

class RenewalService
{
    public function __construct(
        private readonly AccountAccessService $access = new AccountAccessService(),
        private readonly ExpirationPolicy $expiration = new ExpirationPolicy(),
    ) {
    }

    /* ------------------------------------------------------------------ */
    /* Catalogue                                                          */
    /* ------------------------------------------------------------------ */

    public function protocolLabel(?string $protocol): string
    {
        $protocol = Group::normalizeServiceGroup($protocol);

        return (string) (config('renewal.protocols.' . $protocol) ?? $protocol);
    }

    public function accountProtocol(Accounts $account): string
    {
        return Group::normalizeServiceGroup($account->service_group);
    }

    public function groupProtocol(Group $group): string
    {
        return $group->resolvedServiceGroup();
    }

    public function isMigration(Accounts $account, Group $group): bool
    {
        return $this->accountProtocol($account) !== $this->groupProtocol($group);
    }

    /**
     * Protocols that have at least one accessible, enabled plan. The current
     * protocol is always included so the page can show the real current state.
     *
     * @return array<int,array<string,mixed>>
     */
    public function availableProtocols(Accounts $account, User $actor): array
    {
        $hidden = $this->access->hiddenGroupIds($actor, $account);
        $query = Group::query()->where('is_enabled', 1);
        if ($hidden !== []) {
            $query->whereNotIn('id', $hidden);
        }

        $groups = $query->get();
        $current = $this->accountProtocol($account);

        $keys = $groups->map(fn (Group $group) => $this->groupProtocol($group))->all();
        $keys[] = $current;
        $keys = array_values(array_unique($keys));

        // Keep the two product lines first even when the actor has no plan for
        // the other one; the UI explains the disabled state instead of hiding
        // the concept of a protocol.
        foreach (['wireguard', 'l2tp_cisco'] as $base) {
            if (! in_array($base, $keys, true)) {
                $keys[] = $base;
            }
        }

        $result = [];
        foreach ($keys as $key) {
            if (! in_array($key, ['wireguard', 'l2tp_cisco', 'openvpn', 'v2ray'], true)) {
                continue;
            }

            $enabled = $key === $current
                || ($key === 'wireguard' ? (bool) setting('CREATE_WG_ACCOUNT', 1) : (bool) setting('CREATE_OP_ACCOUNT', 1));
            $migrationAllowed = $this->migrationPermission($actor) && $key !== $current;

            $result[] = [
                'key' => $key,
                'label' => $this->protocolLabel($key),
                'is_current' => $key === $current,
                'enabled' => $enabled,
                'migration_allowed' => $migrationAllowed,
                'plan_count' => $groups->filter(fn (Group $group) => $this->groupProtocol($group) === $key)->count(),
            ];
        }

        return $result;
    }

    /** @return Collection<int,Group> */
    public function availableGroups(Accounts $account, User $actor, string $protocol, string $planType = 'volume'): Collection
    {
        $protocol = Group::normalizeServiceGroup($protocol);
        $query = Group::query()
            ->where('is_enabled', 1)
            ->forServiceGroup($protocol)
            ->forPlanType($planType === 'unlimited' ? 'unlimited' : 'volume')
            ->orderBy('sort_order')
            ->orderBy('price');

        $hidden = $this->access->hiddenGroupIds($actor, $account);
        if ($hidden !== []) {
            $query->whereNotIn('id', $hidden);
        }

        return $query->get();
    }

    public function migrationPermission(User $actor): bool
    {
        if ($this->access->isAdmin($actor)) {
            return true;
        }

        if ($this->access->isReseller($actor)) {
            return (bool) config('renewal.allow_reseller_migration', true);
        }

        return (bool) config('renewal.allow_customer_migration', true);
    }

    /* ------------------------------------------------------------------ */
    /* Quote                                                              */
    /* ------------------------------------------------------------------ */

    /**
     * Build everything the page needs. This method is read-only and is also
     * called again inside the transaction before any money or server state is
     * touched.
     */
    public function quote(Accounts $account, Group $group, User $actor, array $options = []): array
    {
        $errors = [];
        if (! \App\Services\SiteFeatures::enabled(\App\Services\SiteFeatures::RENEWAL)) {
            $errors[] = \App\Services\SiteFeatures::message(\App\Services\SiteFeatures::RENEWAL);
        }
        $warnings = [];
        $role = $this->access->roleKey($actor);
        [$options['pay_from_user_wallet'], $options['pay_from_agent_wallet']] = $this->paymentPolicy($actor, $options);
        $currentProtocol = $this->accountProtocol($account);
        $targetProtocol = $this->groupProtocol($group);
        $migration = $currentProtocol !== $targetProtocol;
        $currentGroup = Group::find($account->group_id);

        if (! $this->access->canManage($actor, $account)) {
            $errors[] = 'شما به این سرویس دسترسی ندارید.';
        }

        if ((int) $group->is_enabled !== 1 || ! Group::whereKey($group->id)->where('is_enabled', 1)->exists()) {
            $errors[] = 'گروه انتخاب‌شده فعال یا قابل فروش نیست.';
        }

        $requestedProtocol = isset($options['protocol']) ? Group::normalizeServiceGroup((string) $options['protocol']) : $targetProtocol;
        if ($requestedProtocol !== $targetProtocol) {
            $errors[] = 'گروه انتخاب‌شده با نوع سرویس انتخاب‌شده سازگار نیست.';
        }

        $requestedPlanType = (string) ($options['plan_type'] ?? $group->planType());
        if ($requestedPlanType !== $group->planType()) {
            $errors[] = 'گروه انتخاب‌شده با نوع پلن (حجمی/نامحدود) سازگار نیست.';
        }

        $hidden = $this->access->hiddenGroupIds($actor, $account);
        if (in_array((int) $group->id, $hidden, true)) {
            $errors[] = 'این گروه برای سطح دسترسی شما مجاز نیست.';
        }

        if ($migration && ! $this->migrationPermission($actor)) {
            $errors[] = 'تغییر نوع سرویس برای نقش شما مجاز نیست.';
        }

        if ($migration) {
            $targetEnabled = $targetProtocol === 'wireguard'
                ? (bool) setting('CREATE_WG_ACCOUNT', 1)
                : (bool) setting('CREATE_OP_ACCOUNT', 1);

            if (! $targetEnabled) {
                $errors[] = 'ایجاد سرویس از این نوع توسط مدیریت غیرفعال شده است.';
            }

            $feasibility = $this->migrationFeasibility($group, $options);
            if (! $feasibility['ok']) {
                $errors[] = $feasibility['message'];
            }
        }

        $wgConfigs = Schema::hasTable('wireguard_users')
            ? WireGuardUsers::where('user_id', $account->id)->count()
            : 0;
        $targetUsers = (int) ($group->multi_login ?? 1);
        if ((! $migration || $targetProtocol === 'wireguard') && $targetUsers > 0 && $wgConfigs > $targetUsers) {
            $errors[] = "این گروه فقط {$targetUsers} کاربر مجاز دارد اما سرویس فعلی {$wgConfigs} کانفیگ فعال دارد.";
        }

        $pricing = $this->pricing($account, $group, $actor, $options);
        foreach ($pricing['balance_errors'] as $balanceError) {
            $errors[] = $balanceError;
        }

        $expiry = $this->expiration->preview($account, $group, $migration);
        $expiryText = $this->expiryText($expiry);

        if (! $currentGroup) {
            $warnings[] = 'گروه فعلی این سرویس در سیستم یافت نشد؛ لطفاً یک پلن سازگار انتخاب کنید.';
        } elseif (! (int) $currentGroup->is_enabled) {
            $warnings[] = 'گروه فعلی دیگر فعال نیست؛ برای تمدید یک پلن سازگار انتخاب کنید.';
        }

        if ($currentGroup && $this->groupProtocol($currentGroup) !== $currentProtocol) {
            $warnings[] = 'گروه فعلی با نوع سرویس ثبت‌شده سازگار نیست؛ تمدید عادی مجاز نیست و باید سرویس را از نوع فعلی تمدید کنید.';
        }

        if ($migration) {
            $warnings[] = 'با تأیید این عملیات، کانفیگ و تنظیمات اتصال فعلی حذف یا غیرفعال می‌شود و سرویس جدید مطابق پروتکل انتخاب‌شده ایجاد می‌شود.';
        }

        $current = $this->currentServiceData($account, $currentGroup);
        $target = $this->targetServiceData($account, $group, $actor);
        $comparison = $this->comparison($account, $currentGroup, $group, $current, $target, $expiryText, $migration);

        return [
            'allowed' => $errors === [],
            'errors' => array_values(array_unique($errors)),
            'warnings' => array_values(array_unique($warnings)),
            'operation' => $migration ? 'migration' : 'renewal',
            'requires_confirmation' => $migration,
            'actor_role' => $role,
            'migration' => $migration,
            'current' => $current,
            'target' => $target,
            'comparison' => $comparison,
            'pricing' => $pricing,
            'expiry' => $expiry + ['text' => $expiryText],
            'migration_notice' => $migration ? $this->migrationNotice($current, $target) : null,
            'payment' => [
                'pay_from_user_wallet' => (bool) ($options['pay_from_user_wallet'] ?? $pricing['defaults']['pay_from_user_wallet']),
                'pay_from_agent_wallet' => (bool) ($options['pay_from_agent_wallet'] ?? $pricing['defaults']['pay_from_agent_wallet']),
            ],
            'can_submit' => $errors === [],
        ];
    }

    /* ------------------------------------------------------------------ */
    /* Execute                                                            */
    /* ------------------------------------------------------------------ */

    /**
     * Execute a renewal or migration. All validation, pricing and expiration
     * calculation is repeated under a row lock; the request payload is never
     * trusted.
     *
     * @return array{status:bool,message:string,operation?:?RenewalOperation,account?:Accounts,connection?:array,expiry?:array}
     */
    public function execute(Accounts $account, Group $group, User $actor, array $options = []): array
    {
        if (! \App\Services\SiteFeatures::enabled(\App\Services\SiteFeatures::RENEWAL)) {
            return ['status' => false, 'message' => \App\Services\SiteFeatures::message(\App\Services\SiteFeatures::RENEWAL)];
        }

        $token = isset($options['request_token']) ? substr((string) $options['request_token'], 0, 80) : null;

        if (! $this->access->canManage($actor, $account)) {
            return ['status' => false, 'message' => 'شما به این سرویس دسترسی ندارید.'];
        }

        if ($token && $this->hasOperationsTable()) {
            $completed = RenewalOperation::where('request_token', $token)->where('status', 'completed')->first();
            if ($completed) {
                return [
                    'status' => true,
                    'message' => 'این عملیات قبلاً با موفقیت انجام شده است.',
                    'operation' => $completed,
                    'account' => Accounts::find($account->id),
                    'idempotent' => true,
                ];
            }

            $processing = RenewalOperation::where('request_token', $token)->where('status', 'processing')->first();
            if ($processing) {
                return ['status' => false, 'message' => 'یک عملیات تمدید برای این سرویس در حال پردازش است.'];
            }
        }

        try {
            $initialQuote = $this->quote($account, $group, $actor, $options);
        } catch (Throwable $e) {
            Log::error('Renewal quote failed for account ' . $account->id . ': ' . $e->getMessage());

            return ['status' => false, 'message' => $e->getMessage() ?: 'اطلاعات تمدید قابل بررسی نیست.'];
        }

        if (! $initialQuote['allowed']) {
            return ['status' => false, 'message' => $initialQuote['errors'][0] ?? 'اطلاعات تمدید معتبر نیست.'];
        }

        if ($this->isPrepaidOrder($options) && $initialQuote['migration']) {
            return ['status' => false, 'message' => 'تمدید از طریق سفارش فقط برای پلن هم‌نوع سرویس فعلی مجاز است.'];
        }

        if ($initialQuote['migration'] && empty($options['confirm_migration'])) {
            return [
                'status' => false,
                'message' => 'این عملیات تغییر نوع سرویس است و نیاز به تأیید نهایی دارد.',
                'requires_confirmation' => true,
            ];
        }

        $operation = null;

        try {
            return DB::transaction(function () use ($account, $group, $actor, $options, $token, &$operation) {
                /** @var Accounts $locked */
                $locked = Accounts::whereKey($account->id)->lockForUpdate()->firstOrFail();
                $quote = $this->quote($locked, $group, $actor, $options);

                if (! $quote['allowed']) {
                    return ['status' => false, 'message' => $quote['errors'][0] ?? 'اطلاعات تمدید معتبر نیست.'];
                }

                if ($quote['migration'] && empty($options['confirm_migration'])) {
                    return ['status' => false, 'message' => 'عملیات تغییر نوع سرویس نیاز به تأیید نهایی دارد.', 'requires_confirmation' => true];
                }

                $operation = $this->beginOperation($locked, $group, $actor, $quote, $token);

                if ($quote['migration']) {
                    $result = $this->executeMigration($locked, $group, $actor, $quote, $options);
                } else {
                    $result = $this->executeRenewal($locked, $group, $actor, $quote, $options);
                }

                $locked->refresh();

                $operation?->update([
                    'status' => 'completed',
                    'to_expire_date' => $locked->expire_date,
                    'completed_at' => now(),
                ]);

                ActivityLogger::log(
                    $locked->id,
                    $quote['migration']
                        ? "نوع سرویس اکانت {$locked->username} از {$quote['current']['service_group_label']} به {$quote['target']['service_group_label']} تغییر کرد."
                        : "اکانت {$locked->username} با بسته {$group->name} تمدید شد. انقضای جدید: " . ($locked->expire_date ?: 'پس از اولین اتصال'),
                    1,
                    1
                );

                app(AccountAuditLogger::class)->renewal(
                    $locked,
                    $actor,
                    $quote['migration'] ? 'migration' : 'renewal',
                    $quote['current'],
                    $quote['target'],
                    (float) ($quote['pricing']['actor_payable'] ?? 0),
                    (string) ($options['source'] ?? 'panel')
                );

                return [
                    'status' => true,
                    'message' => $result['message'],
                    'operation' => $operation,
                    'account' => $locked,
                    'connection' => $result['connection'] ?? [],
                    'expiry' => $quote['expiry'],
                ];
            });
        } catch (Throwable $e) {
            Log::error('Renewal failed for account ' . $account->id . ': ' . $e->getMessage());

            if ($this->hasOperationsTable()) {
                try {
                    $rolledBack = $e instanceof MigrationRollbackException && $e->compensated;
                    RenewalOperation::create([
                        'account_id' => $account->id,
                        'actor_id' => $actor->id,
                        'actor_role' => $this->access->roleKey($actor),
                        'type' => $initialQuote['migration'] ? 'migration' : 'renewal',
                        'status' => $rolledBack ? 'rolled_back' : 'failed',
                        'request_token' => null,
                        'from_group_id' => $account->group_id,
                        'to_group_id' => $group->id,
                        'from_service_group' => $this->accountProtocol($account),
                        'to_service_group' => $this->groupProtocol($group),
                        'price' => (float) ($initialQuote['pricing']['actor_payable'] ?? 0),
                        'payload' => [
                            'request_token' => $token,
                            'error' => $e->getMessage(),
                            'compensation_errors' => $e instanceof MigrationRollbackException ? $e->compensationErrors : [],
                        ],
                        'failure_reason' => $e->getMessage(),
                    ]);
                } catch (Throwable) {
                    // History must never hide the original failure.
                }
            }

            try {
                app(AccountAuditLogger::class)->write(
                    $actor,
                    $initialQuote['migration'] ? 'account.migration_failed' : 'account.renewal_failed',
                    $account->id,
                    [],
                    ['error' => $e->getMessage()]
                );
            } catch (Throwable) {
                // Audit failures must not replace the original error.
            }

            return ['status' => false, 'message' => $e->getMessage() ?: 'خطای سیستمی در تمدید سرویس.'];
        }
    }

    /**
     * Renew an existing service as part of an already-paid store order. The
     * order payment already debited the customer (and the order fulfillment
     * handles the reseller chain), so no wallet charge happens here.
     */
    public function executePrepaid(Accounts $account, Group $group, User $actor, array $options = []): array
    {
        $options['source'] = 'store_order';
        $options['prepaid_order'] = true;

        return $this->execute($account, $group, $actor, $options);
    }

    protected function isPrepaidOrder(array $options): bool
    {
        return ($options['source'] ?? '') === 'store_order' && ! empty($options['prepaid_order']);
    }

    protected function executeRenewal(Accounts $account, Group $group, User $actor, array $quote, array $options): array
    {
        $this->charge($account, $group, $actor, $quote, $options);

        $this->expiration->apply($account, $group, false);
        $account->service_group = $this->groupProtocol($group);
        $account->save();

        VpnManagerService::applyRechargeToServer($account, $group);
        VpnManagerService::toggleAccount($account, true);

        return ['message' => 'سرویس با موفقیت تمدید شد.', 'connection' => []];
    }

    /**
     * Safe two-phase migration:
     *   1. validate target feasibility (already done in quote),
     *   2. create the new protocol config or remove the old one,
     *   3. charge and update the database,
     *   4. on any failure restore the old config and let the DB transaction roll back.
     */
    protected function executeMigration(Accounts $account, Group $group, User $actor, array $quote, array $options): array
    {
        $oldProtocol = $this->accountProtocol($account);
        $newProtocol = $this->groupProtocol($group);
        $oldConfigs = WireGuardUsers::where('user_id', $account->id)->get();
        $newConfig = null;
        $removedConfigs = [];

        try {
            if ($newProtocol === 'wireguard') {
                $serverId = $this->targetWireguardServerId($oldConfigs, $options);
                $newConfig = app(AccountProvisioningService::class)
                    ->provisionWireguardForAccount($account, $serverId, $group->mikrotik_speed ?: null);
            } else {
                // RADIUS (L2TP/OpenVPN): remove every old peer first and verify
                // the removal. If it fails we abort before touching the DB.
                foreach ($oldConfigs as $config) {
                    $server = Nas::find($config->server_id);
                    if (! $server) {
                        throw new \RuntimeException('سرور کانفیگ فعلی یافت نشد؛ حذف ایمن کانفیگ قبلی ممکن نیست.');
                    }

                    $result = (new WireguardService($server))->removeClientVerified((string) $config->public_key);
                    if (! ($result['status'] ?? false)) {
                        throw new \RuntimeException('حذف کانفیگ فعلی از سرور ناموفق بود: ' . ($result['message'] ?? 'خطای نامشخص'));
                    }
                    if ($result['deleted'] ?? false) {
                        $removedConfigs[] = $config;
                    }
                }
            }

            $this->charge($account, $group, $actor, $quote, $options);

            $newPassword = null;
            if ($newProtocol !== 'wireguard' && $oldProtocol === 'wireguard') {
                $newPassword = Str::random(10);
                $account->password = $newPassword;
                $account->default_password = $newPassword;
            }

            $preview = $this->expiration->apply($account, $group, true);
            $account->service_group = $newProtocol;
            $account->save();

            if ($newProtocol === 'wireguard') {
                $this->retireRadiusIdentity($account);
            } else {
                WireGuardUsers::where('user_id', $account->id)->delete();
                $this->closeRadiusSessions($account->username);
            }

            $connection = $this->connectionDetails($account, $newProtocol, $newPassword);

            return [
                'message' => "نوع سرویس با موفقیت از {$this->protocolLabel($oldProtocol)} به {$this->protocolLabel($newProtocol)} تغییر کرد.",
                'connection' => $connection,
                'preview' => $preview,
            ];
        } catch (Throwable $e) {
            // Compensate external state before the DB transaction rolls back.
            $compensationErrors = [];

            if ($newConfig instanceof WireGuardUsers) {
                try {
                    $server = Nas::find($newConfig->server_id);
                    if ($server) {
                        $cleanup = (new WireguardService($server))->removeClient((string) $newConfig->public_key);
                        if (! ($cleanup['status'] ?? false)) {
                            $compensationErrors[] = 'حذف کانفیگ جدید ناموفق بود: ' . ($cleanup['message'] ?? 'خطای نامشخص');
                        }
                    }
                } catch (Throwable $cleanupError) {
                    $compensationErrors[] = 'حذف کانفیگ جدید ناموفق بود: ' . $cleanupError->getMessage();
                    Log::error('Migration rollback could not remove new WireGuard peer: ' . $cleanupError->getMessage());
                }
            }

            if ($removedConfigs !== []) {
                foreach ($removedConfigs as $oldConfig) {
                    try {
                        $server = Nas::find($oldConfig->server_id);
                        if ($server) {
                            $restore = (new WireguardService($server))->rebuildClient($oldConfig);
                            if (! ($restore['status'] ?? false)) {
                                $compensationErrors[] = 'بازگردانی کانفیگ قبلی ناموفق بود: ' . ($restore['message'] ?? 'خطای نامشخص');
                            }
                        }
                    } catch (Throwable $restoreError) {
                        $compensationErrors[] = 'بازگردانی کانفیگ قبلی ناموفق بود: ' . $restoreError->getMessage();
                        Log::error('Migration rollback could not restore old WireGuard peer: ' . $restoreError->getMessage());
                    }
                }
            }

            $externalChangeHappened = $newConfig instanceof WireGuardUsers || $removedConfigs !== [];

            throw new MigrationRollbackException(
                $e->getMessage(),
                $externalChangeHappened && $compensationErrors === [],
                $compensationErrors,
                $e
            );
        }
    }

    protected function charge(Accounts $account, Group $group, User $actor, array $quote, array $options): void
    {
        [$payFromUser, $payFromAgent] = $this->paymentPolicy($actor, $options);

        if (! $payFromUser && ! $payFromAgent) {
            return;
        }

        $override = $this->allowsPriceOverride($actor, $options) && isset($options['customer_price_override'])
            ? (int) $options['customer_price_override']
            : null;

        $result = VpnManagerService::processCascadePayment(
            $account,
            $group,
            (int) $actor->id,
            $payFromUser,
            $override
        );

        if (! ($result['status'] ?? false)) {
            throw new \RuntimeException((string) ($result['message'] ?? 'پرداخت از کیف پول ناموفق بود.'));
        }
    }

    /* ------------------------------------------------------------------ */
    /* Migration helpers                                                  */
    /* ------------------------------------------------------------------ */

    protected function migrationFeasibility(Group $group, array $options): array
    {
        $protocol = $this->groupProtocol($group);

        if (! in_array($protocol, ['wireguard', 'l2tp_cisco', 'openvpn'], true)) {
            return ['ok' => false, 'message' => 'تغییر نوع سرویس به این پروتکل در حال حاضر پشتیبانی نمی‌شود.'];
        }

        if ($protocol === 'wireguard') {
            $exists = Nas::where('is_enabled', 1)->supportsProtocol('wireguard')->exists();
            if (! $exists) {
                return ['ok' => false, 'message' => 'هیچ سرور وایرگارد فعالی برای ایجاد سرویس جدید وجود ندارد.'];
            }
        } else {
            $exists = Nas::where('is_enabled', 1)
                ->where(function ($query) {
                    $query->where('server_type', 'like', '%l2tp%')
                        ->orWhere('server_type', 'like', '%openvpn%');
                })
                ->exists();
            if (! $exists) {
                return ['ok' => false, 'message' => 'هیچ سرور فعال L2TP/OpenVPN برای ایجاد سرویس جدید وجود ندارد.'];
            }
        }

        return ['ok' => true, 'message' => ''];
    }

    protected function targetWireguardServerId(Collection $oldConfigs, array $options): int
    {
        if (! empty($options['wg_server_id'])) {
            $server = Nas::whereKey((int) $options['wg_server_id'])
                ->where('is_enabled', 1)
                ->supportsProtocol('wireguard')
                ->first();
            if (! $server) {
                throw new \RuntimeException('سرور وایرگارد انتخاب‌شده معتبر یا فعال نیست.');
            }

            return (int) $server->id;
        }

        $serverId = Nas::where('is_enabled', 1)
            ->supportsProtocol('wireguard')
            ->addSelect(['users_count' => WireGuardUsers::selectRaw('count(*)')->whereColumn('server_id', 'nas.id')])
            ->orderBy('users_count')
            ->value('id');

        if (! $serverId) {
            throw new \RuntimeException('هیچ سرور وایرگارد فعالی برای ایجاد سرویس جدید یافت نشد.');
        }

        return (int) $serverId;
    }

    protected function retireRadiusIdentity(Accounts $account): void
    {
        $username = (string) $account->username;

        if (Schema::hasTable('radcheck') && Schema::hasColumn('radcheck', 'username')) {
            DB::table('radcheck')->where('username', $username)->delete();
        }

        // Legacy radreply rows are keyed by user_id, not username, so only
        // delete the username-keyed variant when it actually exists.
        if (Schema::hasTable('radreply') && Schema::hasColumn('radreply', 'username')) {
            DB::table('radreply')->where('username', $username)->delete();
        }

        $this->closeRadiusSessions($username);
    }

    protected function closeRadiusSessions(string $username): void
    {
        if (Schema::hasTable('radacct')) {
            DB::table('radacct')
                ->where('username', $username)
                ->whereNull('acctstoptime')
                ->update([
                    'acctstoptime' => now(),
                    'acctupdatetime' => now(),
                    'acctterminatecause' => 'Service-Migration',
                ]);
        }
    }

    protected function connectionDetails(Accounts $account, string $protocol, ?string $password): array
    {
        if ($protocol === 'wireguard') {
            $config = WireGuardUsers::where('user_id', $account->id)->latest('id')->first();
            $server = $config ? Nas::find($config->server_id) : null;

            return [
                'protocol' => 'wireguard',
                'protocol_label' => 'WireGuard',
                'username' => $account->username,
                'server' => $server?->name,
                'config_profile' => $config?->profile_name,
                'config_url' => $config?->profile_name ? route('download.wg.config', ['profile' => $config->profile_name]) : null,
                'public_key' => $config?->public_key,
                'ip' => $config?->user_ip,
            ];
        }

        if ($protocol === 'v2ray') {
            $mapping = \App\Modules\V2ray\Models\XuiClient::where('account_id', $account->id)->first();
            $subscription = \App\Modules\V2ray\Models\XuiSubscription::where('account_id', $account->id)->first();

            return [
                'protocol' => 'v2ray',
                'protocol_label' => 'V2Ray',
                'username' => $account->username,
                'server' => $mapping?->server?->name,
                'subscription_url' => ($subscription && $subscription->enabled) ? $subscription->url() : null,
                'client_email' => $mapping?->email,
            ];
        }

        $hosts = Nas::where('is_enabled', 1)
            ->where(function ($query) {
                $query->where('server_type', 'like', '%l2tp%')
                    ->orWhere('server_type', 'like', '%openvpn%');
            })
            ->get()
            ->map(fn (Nas $nas) => [
                'name' => $nas->name,
                'host' => $nas->l2tp_address ?: $nas->ipaddress,
            ])
            ->filter(fn (array $host) => filled($host['host']))
            ->values()
            ->all();

        return [
            'protocol' => $protocol,
            'protocol_label' => $this->protocolLabel($protocol),
            'username' => $account->username,
            'password' => $password ?? $account->password,
            'hosts' => $hosts,
        ];
    }

    /* ------------------------------------------------------------------ */
    /* Presentation helpers                                               */
    /* ------------------------------------------------------------------ */

    public function currentSummary(Accounts $account): array
    {
        return $this->currentServiceData($account, Group::find($account->group_id));
    }

    protected function currentServiceData(Accounts $account, ?Group $group): array
    {
        $status = $this->serviceStatus($account);
        $server = $this->serverName($account);

        return [
            'id' => (int) $account->id,
            'username' => (string) $account->username,
            'customer_name' => (string) ($account->customer?->name ?: ($account->name ?: $account->username)),
            'service_group' => $this->accountProtocol($account),
            'service_group_label' => $this->protocolLabel($this->accountProtocol($account)),
            'group_id' => $group?->id,
            'group_name' => $group?->name ?: 'گروه حذف‌شده',
            'group_enabled' => $group ? (bool) $group->is_enabled : false,
            'plan_type' => $group?->planType() ?? 'unknown',
            'plan_type_label' => $group?->planTypeLabel() ?? '—',
            'duration' => $group?->durationLabel() ?? '—',
            'volume' => $group?->volumeLabel() ?? '—',
            'remaining_volume' => $this->remainingVolume($account),
            'max_usage' => $this->formatBytes((int) ($account->max_usage ?? 0)),
            'used' => $this->formatBytes((int) ($account->usage ?? 0)),
            'expire_date' => $account->expire_date,
            'expire_text' => $this->dateText($account->expire_date),
            'status' => $status['key'],
            'status_label' => $status['label'],
            'status_class' => $status['class'],
            'multi_login' => (int) ($account->multi_login ?? $group?->multi_login ?? 1),
            'first_login' => $group ? ((int) ($group->first_login ?? 0) === 1) : null,
            'policy_label' => $group?->startPolicyLabel() ?? '—',
            'server' => $server,
        ];
    }

    protected function targetServiceData(Accounts $account, Group $group, User $actor): array
    {
        $price = $this->actorPrice($account, $group, $actor);

        return [
            'group_id' => (int) $group->id,
            'name' => (string) $group->name,
            'service_group' => $this->groupProtocol($group),
            'service_group_label' => $this->protocolLabel($this->groupProtocol($group)),
            'plan_type' => $group->planType(),
            'plan_type_label' => $group->planTypeLabel(),
            'duration' => $group->durationLabel(),
            'volume' => $group->volumeLabel(),
            'multi_login' => (int) ($group->multi_login ?? 1),
            'users_label' => $group->usersLabel(),
            'first_login' => (int) ($group->first_login ?? 0) === 1,
            'policy_label' => $group->startPolicyLabel(),
            'price' => $price,
            'price_label' => number_format($price) . ' تومان',
            'server' => $this->groupProtocol($group) === 'wireguard' ? 'انتخاب خودکار سرور' : 'شبکه رادیوس',
            'features' => array_values(array_filter([
                $group->volumeLabel(),
                $group->durationLabel(),
                $group->usersLabel(),
                $group->startPolicyLabel(),
                $group->mikrotik_speed ? 'سرعت ' . $group->mikrotik_speed : null,
            ])),
        ];
    }

    protected function comparison(Accounts $account, ?Group $currentGroup, Group $targetGroup, array $current, array $target, string $expiryText, bool $migration): array
    {
        $rows = [
            ['key' => 'protocol', 'label' => 'نوع سرویس', 'current' => $current['service_group_label'], 'new' => $target['service_group_label'], 'changed' => $current['service_group'] !== $target['service_group'], 'critical' => true],
            ['key' => 'plan_type', 'label' => 'نوع پلن', 'current' => $current['plan_type_label'], 'new' => $target['plan_type_label'], 'changed' => $current['plan_type'] !== $target['plan_type'], 'critical' => false],
            ['key' => 'group', 'label' => 'گروه', 'current' => $current['group_name'], 'new' => $target['name'], 'changed' => (int) ($currentGroup?->id ?? 0) !== (int) $targetGroup->id, 'critical' => false],
            ['key' => 'duration', 'label' => 'مدت اعتبار', 'current' => $current['duration'], 'new' => $target['duration'], 'changed' => $current['duration'] !== $target['duration'], 'critical' => false],
            ['key' => 'volume', 'label' => 'حجم', 'current' => $current['volume'], 'new' => $target['volume'], 'changed' => $current['volume'] !== $target['volume'], 'critical' => false],
            ['key' => 'users', 'label' => 'تعداد کاربران مجاز', 'current' => (string) $current['multi_login'], 'new' => (string) $target['multi_login'], 'changed' => (int) $current['multi_login'] !== (int) $target['multi_login'], 'critical' => false],
            ['key' => 'policy', 'label' => 'سیاست شروع اعتبار', 'current' => $current['policy_label'], 'new' => $target['policy_label'], 'changed' => $current['policy_label'] !== $target['policy_label'], 'critical' => true],
            ['key' => 'expiry', 'label' => 'انقضای جدید', 'current' => $current['expire_text'], 'new' => $expiryText, 'changed' => true, 'critical' => false],
            ['key' => 'config', 'label' => 'کانفیگ و اطلاعات اتصال', 'current' => 'حفظ می‌شود', 'new' => $migration ? 'بازسازی می‌شود' : 'حفظ می‌شود', 'changed' => $migration, 'critical' => true],
        ];

        return $rows;
    }

    /**
     * Payment flags are a backend policy, never a client preference. A
     * customer always pays their own wallet and the upstream agent chain; a
     * reseller always pays their wholesale share. Only an admin may run a
     * renewal without a wallet debit.
     *
     * @return array{0:bool,1:bool}
     */
    protected function paymentPolicy(User $actor, array $options): array
    {
        if ($this->isPrepaidOrder($options)) {
            return [false, false];
        }

        $role = $this->access->roleKey($actor);

        if ($role === 'customer') {
            return [true, true];
        }

        if ($role === 'reseller') {
            return [(bool) ($options['pay_from_user_wallet'] ?? true), true];
        }

        return [
            (bool) ($options['pay_from_user_wallet'] ?? false),
            (bool) ($options['pay_from_agent_wallet'] ?? false),
        ];
    }

    /**
     * A server-side legacy flow (e.g. Telegram promotion checkout) may provide
     * the already-quoted final amount. Browser payloads may not.
     */
    protected function allowsPriceOverride(User $actor, array $options): bool
    {
        return $this->access->isAdmin($actor)
            || (($options['source'] ?? '') === 'legacy');
    }

    protected function pricing(Accounts $account, Group $group, User $actor, array $options): array
    {
        $customer = $account->customer;
        $seller = $customer ? $this->access->sellerForCustomer($customer) : null;

        $planPrice = (float) ($group->price ?? 0);
        $customerPrice = $planPrice;
        if ($seller && ! in_array($seller->role, ['admin', 'manager', 'superadmin'], true)) {
            $selling = $group->getSellingPriceFor($seller);
            if ($selling !== null) {
                $customerPrice = (float) $selling;
            }
        }

        if (isset($options['customer_price_override']) && $this->allowsPriceOverride($actor, $options)) {
            $customerPrice = max(0, (float) $options['customer_price_override']);
        }

        $agentChain = [];
        $cursor = $account->creator ? User::find((int) $account->creator) : null;
        $guard = 0;
        while ($cursor && $guard++ < 10) {
            if (! in_array($cursor->role, ['customer', 'user'], true)) {
                $agentChain[] = [
                    'id' => (int) $cursor->id,
                    'name' => (string) ($cursor->name ?: $cursor->phone ?: ('نماینده #' . $cursor->id)),
                    'role' => (string) $cursor->role,
                    'price' => (float) $group->getFinalPriceFor($cursor),
                ];
            }

            if ((int) $cursor->creator === (int) $cursor->id) {
                break;
            }
            $cursor = $cursor->parentAgent;
        }

        $role = $this->access->roleKey($actor);
        $prepaid = $this->isPrepaidOrder($options);
        $defaults = [
            'pay_from_user_wallet' => ! $prepaid && ($role === 'customer' || $role === 'reseller'),
            'pay_from_agent_wallet' => ! $prepaid && ($role === 'customer' || $role === 'reseller'),
        ];

        $payUser = (bool) ($options['pay_from_user_wallet'] ?? $defaults['pay_from_user_wallet']);
        $payAgent = (bool) ($options['pay_from_agent_wallet'] ?? $defaults['pay_from_agent_wallet']);
        $agentTotal = array_sum(array_column($agentChain, 'price'));
        $actorAgentPrice = 0.0;
        foreach ($agentChain as $item) {
            if ((int) $item['id'] === (int) $actor->id) {
                $actorAgentPrice = (float) $item['price'];
                break;
            }
        }

        $migrationFee = 0.0;
        $isMigration = $this->isMigration($account, $group);
        if ($isMigration) {
            $migrationFee = (float) config('renewal.migration_fee', 0);
        }

        $actorPayable = match ($role) {
            'customer' => $payUser ? $customerPrice : 0,
            'reseller' => ($payAgent ? $actorAgentPrice : 0) + $migrationFee,
            default => $migrationFee,
        };

        $actorBalance = (int) ($actor->balance ?? 0);
        $customerBalance = $customer ? (int) ($customer->balance ?? 0) : 0;
        $agentBalance = $role === 'reseller' ? $actorBalance : ($agentChain[0]['id'] ?? null ? (int) (User::find($agentChain[0]['id'])?->balance ?? 0) : 0);

        $errors = [];
        if ($payUser && ! $customer) {
            $errors[] = 'این سرویس به هیچ مشتری متصل نیست؛ کسر هزینه از کیف پول مشتری ممکن نیست. لطفاً گزینه کسر از مشتری را غیرفعال کنید.';
        }
        if ($payUser && $customer && $customerBalance < $customerPrice) {
            $errors[] = "موجودی کیف پول مشتری ({$customer->name}) کافی نیست. (موجودی: " . number_format($customerBalance) . ' تومان | نیاز: ' . number_format($customerPrice) . ' تومان)';
        }
        if ($payAgent) {
            $cursor = $account->creator ? User::find((int) $account->creator) : null;
            $guard = 0;
            while ($cursor && $guard++ < 10) {
                if (! in_array($cursor->role, ['customer', 'user'], true)) {
                    $price = (float) $group->getFinalPriceFor($cursor);
                    $balance = (int) ($cursor->balance ?? 0);
                    if ($balance < $price) {
                        $errors[] = "موجودی کیف پول نماینده ({$cursor->name}) کافی نیست. (موجودی: " . number_format($balance) . ' تومان | نیاز: ' . number_format($price) . ' تومان)';
                        break;
                    }
                }
                if ((int) $cursor->creator === (int) $cursor->id) {
                    break;
                }
                $cursor = $cursor->parentAgent;
            }
        }
        if ($actorPayable > 0 && $role === 'reseller' && $actorBalance < $actorPayable) {
            $errors[] = 'موجودی کیف پول شما برای پرداخت هزینه این عملیات کافی نیست.';
        }

        return [
            'plan_price' => $planPrice,
            'reseller_price' => $actorAgentPrice > 0 ? $actorAgentPrice : ($agentChain[0]['price'] ?? 0.0),
            'customer_price' => $customerPrice,
            'agent_chain' => $agentChain,
            'agent_chain_total' => $agentTotal,
            'migration_fee' => $migrationFee,
            'actor_payable' => $actorPayable,
            'final_payable' => $actorPayable,
            'currency' => 'تومان',
            'wallet_balance' => $actorBalance,
            'balance_after' => $actorBalance - $actorPayable,
            'customer_balance' => $customerBalance,
            'customer_balance_after' => $customerBalance - ($payUser ? $customerPrice : 0),
            'agent_balance' => $agentBalance,
            'agent_balance_after' => $agentBalance - ($payAgent ? $agentTotal : 0),
            'defaults' => $defaults,
            'charge_customer' => $payUser ? $customerPrice : 0,
            'charge_agent' => $payAgent ? $agentTotal : 0,
            'balance_errors' => $errors,
        ];
    }

    public function priceFor(Accounts $account, Group $group, User $actor): float
    {
        return $this->actorPrice($account, $group, $actor);
    }

    protected function actorPrice(Accounts $account, Group $group, User $actor): float
    {
        if ($this->access->isCustomer($actor)) {
            $customerPrice = (float) $group->price;
            $seller = $this->access->sellerForCustomer($actor);
            if ($seller && ! in_array($seller->role, ['admin', 'manager', 'superadmin'], true)) {
                $selling = $group->getSellingPriceFor($seller);
                if ($selling !== null) {
                    $customerPrice = (float) $selling;
                }
            }

            return $customerPrice;
        }

        if ($this->access->isReseller($actor)) {
            return (float) $group->getFinalPriceFor($actor);
        }

        return (float) $group->price;
    }

    protected function serviceStatus(Accounts $account): array
    {
        if (! (int) $account->is_enabled) {
            return ['key' => 'disabled', 'label' => 'غیرفعال', 'class' => 'is-disabled'];
        }

        if ((int) ($account->max_usage ?? 0) > 0 && (int) ($account->usage ?? 0) >= (int) $account->max_usage) {
            return ['key' => 'quota', 'label' => 'پایان حجم', 'class' => 'is-danger'];
        }

        if ((int) ($account->expire_set ?? 0) === 0 && ! $account->expire_date) {
            return ['key' => 'pending', 'label' => 'در انتظار اولین اتصال', 'class' => 'is-pending'];
        }

        if ($account->expire_date && CarbonImmutable::parse($account->expire_date)->isPast()) {
            return ['key' => 'expired', 'label' => 'منقضی‌شده', 'class' => 'is-danger'];
        }

        if ((int) ($account->expired ?? 0) === 1) {
            return ['key' => 'expired', 'label' => 'منقضی‌شده', 'class' => 'is-danger'];
        }

        return ['key' => 'active', 'label' => 'فعال', 'class' => 'is-active'];
    }

    protected function serverName(Accounts $account): string
    {
        if (! Schema::hasTable('nas')) {
            return 'نامشخص';
        }

        $protocol = $this->accountProtocol($account);

        if ($protocol === 'wireguard') {
            if (! Schema::hasTable('wireguard_users')) {
                return 'نامشخص';
            }

            $serverId = (int) ($account->wg_server_id ?? 0);
            if (! $serverId) {
                $serverId = (int) (WireGuardUsers::where('user_id', $account->id)->value('server_id') ?? 0);
            }

            return (string) (Nas::find($serverId)?->name ?: 'سرور وایرگارد');
        }

        return (string) (Nas::where('is_enabled', 1)->where('server_type', 'like', '%l2tp%')->value('name') ?: 'شبکه رادیوس');
    }

    protected function remainingVolume(Accounts $account): string
    {
        $max = (int) ($account->max_usage ?? 0);
        if ($max <= 0) {
            return 'نامحدود';
        }

        return $this->formatBytes(max(0, $max - (int) ($account->usage ?? 0)));
    }

    protected function formatBytes(int $bytes): string
    {
        if ($bytes <= 0) {
            return '0 B';
        }

        $units = ['B', 'KB', 'MB', 'GB', 'TB'];
        $power = (int) min(count($units) - 1, floor(log($bytes, 1024)));
        $value = $bytes / (1024 ** $power);

        return round($value, 2) . ' ' . $units[$power];
    }

    protected function dateText($date): string
    {
        if (! $date) {
            return 'نامشخص';
        }

        try {
            return \Morilog\Jalali\Jalalian::fromCarbon(CarbonImmutable::parse($date))->format('Y/m/d H:i');
        } catch (Throwable) {
            return (string) $date;
        }
    }

    protected function expiryText(array $expiry): string
    {
        if ($expiry['no_expire']) {
            return 'بدون تاریخ انقضا';
        }

        if ($expiry['pending_first_login']) {
            return 'پس از اولین اتصال';
        }

        return $this->dateText($expiry['expires_at']);
    }

    protected function migrationNotice(array $current, array $target): string
    {
        return "شما در حال تغییر نوع سرویس کاربر از {$current['service_group_label']} به {$target['service_group_label']} هستید.\n\n"
            . 'با انجام این عملیات، کانفیگ و تنظیمات اتصال فعلی کاربر روی سرور حذف یا غیرفعال خواهد شد و سرویس جدید مطابق پروتکل انتخاب‌شده ایجاد می‌شود.\n\n'
            . 'در صورت ادامه، اطلاعات اتصال قبلی دیگر قابل استفاده نخواهد بود.\n\n'
            . 'آیا از انجام این تغییر اطمینان دارید؟';
    }

    /* ------------------------------------------------------------------ */
    /* History / operations                                               */
    /* ------------------------------------------------------------------ */

    protected function hasOperationsTable(): bool
    {
        return Schema::hasTable('renewal_operations');
    }

    protected function beginOperation(Accounts $account, Group $group, User $actor, array $quote, ?string $token): ?RenewalOperation
    {
        if (! $this->hasOperationsTable()) {
            return null;
        }

        return RenewalOperation::create([
            'account_id' => $account->id,
            'actor_id' => $actor->id,
            'actor_role' => $this->access->roleKey($actor),
            'type' => $quote['migration'] ? 'migration' : 'renewal',
            'status' => 'processing',
            'request_token' => $token,
            'from_group_id' => $account->group_id,
            'to_group_id' => $group->id,
            'from_service_group' => $this->accountProtocol($account),
            'to_service_group' => $this->groupProtocol($group),
            'from_expire_date' => $account->expire_date,
            'price' => (float) ($quote['pricing']['actor_payable'] ?? 0),
            'payload' => [
                'current' => $quote['current'],
                'target' => $quote['target'],
                'comparison' => $quote['comparison'],
                'pricing' => $quote['pricing'],
                'expiry' => $quote['expiry'],
                'previous_configs' => Schema::hasTable('wireguard_users')
                    ? WireGuardUsers::where('user_id', $account->id)->get()->toArray()
                    : [],
            ],
        ]);
    }

    /** @return Collection<int,RenewalOperation> */
    public function operationsFor(Accounts $account, int $limit = 8): Collection
    {
        if (! $this->hasOperationsTable()) {
            return collect();
        }

        return RenewalOperation::where('account_id', $account->id)
            ->latest('id')
            ->limit($limit)
            ->get();
    }
}
