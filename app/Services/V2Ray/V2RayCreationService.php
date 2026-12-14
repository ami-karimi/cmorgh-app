<?php

namespace App\Services\V2Ray;

use App\Models\Accounts;
use App\Models\Group;
use App\Models\User;
use App\Modules\V2ray\Services\PlanCatalog;
use App\Services\AccountProvisioningService;
use App\Services\Renewal\AccountAccessService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Backend entry point for creating a V2Ray service from the Telegram bot.
 * Ownership, plan visibility, 3x-ui inbound availability, pricing and wallet
 * payment are all re-validated here; the conversation only carries ids.
 * Actual remote provisioning stays inside App\Modules\V2ray\Provisioner
 * (called by AccountProvisioningService::createFullAccount).
 */
class V2RayCreationService
{
    public function __construct(
        private readonly V2RayService $v2ray = new V2RayService(),
        private readonly AccountAccessService $access = new AccountAccessService(),
        private readonly V2RayIdempotency $idempotency = new V2RayIdempotency(),
        private readonly V2RayNotifier $notifier = new V2RayNotifier(),
    ) {
    }

    public function isStaff(User $actor): bool
    {
        return in_array($actor->role, ['admin', 'manager', 'superadmin'], true);
    }

    public function isReseller(User $actor): bool
    {
        return in_array($actor->role, ['agent', 'sub_agent'], true);
    }

    public function canCreate(User $actor): bool
    {
        if (! ($this->isStaff($actor) || $this->isReseller($actor) || $actor->role === 'customer')) {
            return false;
        }

        return $this->v2ray->v2rayAccessEnabled($actor);
    }

    /**
     * V2Ray plans (groups) this actor may sell/buy. A plan is offered only
     * when it has at least one allowed, saleable 3x-ui inbound; hidden groups
     * of the seller are excluded.
     *
     * @return \Illuminate\Support\Collection<int,Group>
     */
    public function availablePlans(User $actor, ?User $targetCustomer = null)
    {
        $query = Group::query()
            ->where('is_enabled', 1)
            ->forServiceGroup('v2ray')
            ->orderBy('sort_order')
            ->orderBy('price');

        $seller = null;
        if ($this->isReseller($actor)) {
            $seller = $actor;
        } elseif ($actor->role === 'customer') {
            $seller = $targetCustomer?->parentAgent ?: $actor->parentAgent;
        }

        if ($seller) {
            $hidden = DB::table('agent_hidden_groups')->where('agent_id', $seller->id)->pluck('group_id')->all();
            if ($hidden) {
                $query->whereNotIn('id', $hidden);
            }
        }

        return $query->get()
            ->filter(fn (Group $group) => PlanCatalog::allowedInbounds($group)->isNotEmpty())
            ->values();
    }

    /**
     * Price preview for the confirmation screen. Actual payment is still
     * computed by AccountProvisioningService -> processCascadePayment.
     */
    public function quotePrice(User $actor, Group $group, ?User $customer = null): array
    {
        if ($this->isStaff($actor)) {
            return ['price' => 0, 'payable' => 0, 'free' => true, 'wallet_balance' => (int) ($actor->balance ?? 0), 'sufficient' => true];
        }

        if ($this->isReseller($actor)) {
            $price = (int) round($group->getFinalPriceFor($actor));
        } else {
            $seller = $customer && $customer->creator ? User::find((int) $customer->creator) : null;
            if ($seller && ! in_array($seller->role, ['admin', 'manager', 'superadmin'], true)) {
                $price = (int) round($group->getSellingPriceFor($seller));
            } else {
                $price = (int) round((float) ($group->price ?? 0));
            }
        }

        $balance = (int) ($actor->balance ?? 0);

        return ['price' => $price, 'payable' => $price, 'free' => false, 'wallet_balance' => $balance, 'sufficient' => $balance >= $price];
    }

    /**
     * @param array{group_id:int,server_id?:int,customer_id?:int|string,new_customer?:array,owner_id?:int,title?:string} $input
     * @return array{status:bool,message?:string,account?:Accounts,customer?:User,group?:Group,idempotent?:bool}
     */
    public function create(User $actor, array $input, string $token): array
    {
        $token = preg_replace('/[^A-Za-z0-9_-]/', '', $token) ?: bin2hex(random_bytes(8));

        return $this->idempotency->run('create:' . $actor->id . ':' . $token, function () use ($actor, $input, $token) {
            try {
                return DB::transaction(function () use ($actor, $input, $token) {
                    return $this->doCreate($actor, $input, $token);
                });
            } catch (\Throwable $e) {
                $this->safeNotifyFailure($actor, $e->getMessage());

                return ['status' => false, 'message' => $e->getMessage() ?: 'خطا در ایجاد سرویس V2Ray.'];
            }
        });
    }

    private function doCreate(User $actor, array $input, string $token): array
    {
        if (! $this->canCreate($actor)) {
            return ['status' => false, 'message' => 'ساخت سرویس V2Ray در حال حاضر برای شما فعال نیست.'];
        }

        $actor = User::query()->whereKey($actor->id)->firstOrFail();

        $group = Group::query()->whereKey((int) ($input['group_id'] ?? 0))->where('is_enabled', 1)->first();
        if (! $group || $group->resolvedServiceGroup() !== V2RayService::SERVICE_GROUP) {
            return ['status' => false, 'message' => 'پلن V2Ray انتخاب‌شده معتبر یا فعال نیست.'];
        }

        if (! $this->availablePlans($actor)->contains('id', $group->id)) {
            return ['status' => false, 'message' => 'این پلن برای سطح دسترسی شما مجاز نیست.'];
        }

        $serverId = (int) ($input['server_id'] ?? 0);
        $allowedServers = $this->v2ray->serversForPlan($group);
        if ($allowedServers->isEmpty()) {
            return ['status' => false, 'message' => 'برای این پلن V2Ray هیچ سرور/Inbound قابل فروشی تنظیم نشده است.'];
        }

        if ($serverId > 0 && ! $allowedServers->contains('id', $serverId)) {
            return ['status' => false, 'message' => 'سرور انتخاب‌شده برای این پلن مجاز نیست.'];
        }

        $inbound = $this->v2ray->inboundForServer($group, $serverId > 0 ? $serverId : null);
        if (! $inbound) {
            return ['status' => false, 'message' => 'هیچ Inbound قابل فروشی برای این پلن و سرور انتخاب‌شده در دسترس نیست.'];
        }

        // Resolve the target customer and ownership.
        $existingUserId = null;
        $newCustomer = null;
        $ownerId = null;
        $customerId = $input['customer_id'] ?? null;

        if ($actor->role === 'customer') {
            if ((int) $actor->creator <= 0) {
                return ['status' => false, 'message' => 'حساب شما برای خرید مستقیم به نماینده متصل نیست؛ لطفاً با پشتیبانی تماس بگیرید.'];
            }
            $targetUser = $actor;
            $existingUserId = $actor->id;
        } elseif ($this->isReseller($actor)) {
            if ($customerId === 'new') {
                $data = $this->validateNewCustomer($input['new_customer'] ?? []);
                if (isset($data['error'])) {
                    return ['status' => false, 'message' => $data['error']];
                }
                $newCustomer = $data;
                $targetUser = new User([
                    'name' => $data['name'],
                    'phone' => $data['phone'] ?? null,
                    'email' => $data['email'] ?? null,
                    'role' => 'customer',
                    'creator' => $actor->id,
                ]);
                $ownerId = $actor->id;
            } elseif ($customerId === 'archive') {
                $targetUser = $this->archiveUser($actor);
                $existingUserId = $targetUser->id;
                $ownerId = $actor->id;
            } elseif (is_numeric($customerId)) {
                $targetUser = User::query()->where('role', 'customer')->find((int) $customerId);
                if (! $targetUser || ! in_array((int) $targetUser->id, $this->access->resellerNetworkIds($actor), true)) {
                    return ['status' => false, 'message' => 'مشتری انتخاب‌شده در محدوده دسترسی شما نیست.'];
                }
                $existingUserId = $targetUser->id;
                $ownerId = (int) $targetUser->creator;
            } else {
                return ['status' => false, 'message' => 'مشتری انتخاب‌شده معتبر نیست.'];
            }
        } elseif ($this->isStaff($actor)) {
            if ($customerId === 'new') {
                $data = $this->validateNewCustomer($input['new_customer'] ?? []);
                if (isset($data['error'])) {
                    return ['status' => false, 'message' => $data['error']];
                }
                $ownerId = (int) ($input['owner_id'] ?? $actor->id);
                $owner = User::query()->whereKey($ownerId)->where('is_active', 1)->first();
                if (! $owner || ! in_array($owner->role, ['admin', 'manager', 'superadmin', 'agent', 'sub_agent'], true)) {
                    return ['status' => false, 'message' => 'مالک انتخاب‌شده برای مشتری جدید معتبر نیست.'];
                }
                $newCustomer = $data;
                $targetUser = new User([
                    'name' => $data['name'],
                    'phone' => $data['phone'] ?? null,
                    'email' => $data['email'] ?? null,
                    'role' => 'customer',
                    'creator' => $ownerId,
                ]);
            } elseif (is_numeric($customerId)) {
                $targetUser = User::query()->where('role', 'customer')->find((int) $customerId);
                if (! $targetUser) {
                    return ['status' => false, 'message' => 'مشتری انتخاب‌شده معتبر نیست.'];
                }
                $existingUserId = $targetUser->id;
                $ownerId = (int) $targetUser->creator;
            } else {
                return ['status' => false, 'message' => 'مشتری انتخاب‌شده معتبر نیست.'];
            }
        } else {
            return ['status' => false, 'message' => 'شما اجازه ایجاد سرویس V2Ray را ندارید.'];
        }

        // Reseller cannot create for hidden plans of the target customer's seller.
        if ($this->isReseller($actor) && ! $this->availablePlans($actor, $targetUser instanceof User ? $targetUser : null)->contains('id', $group->id)) {
            return ['status' => false, 'message' => 'این پلن برای شما یا مشتری انتخاب‌شده قابل فروش نیست.'];
        }

        $username = $this->generateUsername();
        $password = Str::random(10);
        $phone = $newCustomer['phone'] ?? ($targetUser->phone ?? null);
        $email = $newCustomer['email'] ?? ($targetUser->email ?? null);

        $userData = [
            'name' => $newCustomer['name'] ?? ($targetUser->name ?: $username),
            'email' => $email ?? ($phone ?: $username) . '@cmorgh.local',
            'phone' => $phone,
            'password' => $password,
            'custom_creator' => $ownerId ?: (int) $targetUser->creator,
        ];

        $overrides = [
            'username' => $username,
            'password' => $password,
            'service_group' => 'v2ray',
        ];

        $provisioning = app(AccountProvisioningService::class);
        $prepared = $provisioning->prepareAccountData($group, $targetUser, $phone, $overrides);
        // createFullAccount only trusts custom_creator from the prepared userData.
        $prepared['userData']['custom_creator'] = $userData['custom_creator'];

        [$payAgent, $payUser] = $this->paymentFlags($actor);

        $result = $provisioning->createFullAccount(
            $prepared['userData'],
            $prepared['configData'],
            $existingUserId,
            $payAgent,
            $payUser,
            null,
            (int) $inbound->id
        );

        if (is_array($result)) {
            return ['status' => false, 'message' => $result['message'] ?? 'ساخت سرویس V2Ray ناموفق بود.'];
        }

        if (! $result instanceof Accounts) {
            return ['status' => false, 'message' => 'ساخت سرویس V2Ray ناموفق بود.'];
        }

        /** @var Accounts $account */
        $account = $result->fresh(['v2rayClient.server', 'v2raySubscription']);

        // Optional admin title for the service (stored in the existing remark column).
        $title = trim((string) ($input['title'] ?? ''));
        if ($this->isStaff($actor) && $title !== '') {
            $account->forceFill(['remark_v2ray' => mb_substr($title, 0, 190)])->save();
            $account->refresh();
        }

        $customer = $existingUserId
            ? User::find($existingUserId)
            : User::query()->where('role', 'customer')->where('creator', $ownerId ?: $actor->id)->latest('id')->first();

        V2RayAudit::record(
            $actor,
            'v2ray.created',
            $account,
            [],
            [
                'group_id' => $group->id,
                'server_id' => (int) $inbound->xui_server_id,
                'inbound_id' => (int) $inbound->id,
                'protocol' => (string) $inbound->protocol,
                'customer_id' => $customer?->id,
                'request_token' => $token,
            ],
            "سرویس V2Ray {$account->username} برای " . ($customer?->name ?: 'مشتری') . " با پلن {$group->name} ایجاد شد"
        );

        $this->notifier->serviceCreated($account, $actor, $group);

        return [
            'status' => true,
            'message' => 'سرویس V2Ray با موفقیت ایجاد شد.',
            'account' => $account,
            'customer' => $customer,
            'group' => $group,
            'connection' => $this->v2ray->connection($account),
        ];
    }

    /** @return array{0:bool,1:bool} [payFromAgentWallet, payFromUserWallet] */
    private function paymentFlags(User $actor): array
    {
        if ($this->isStaff($actor)) {
            return [false, false];
        }

        if ($this->isReseller($actor)) {
            return [true, false];
        }

        return [true, true];
    }

    private function validateNewCustomer(array $data): array
    {
        $name = trim((string) ($data['name'] ?? ''));
        $phone = trim((string) ($data['phone'] ?? ''));
        $email = trim((string) ($data['email'] ?? ''));

        if ($name === '' || mb_strlen($name) > 100) {
            return ['error' => 'نام مشتری جدید الزامی است (حداکثر ۱۰۰ کاراکتر).'];
        }

        if ($phone !== '' && ! preg_match('/^[0-9+\- ]{6,20}$/', $phone)) {
            return ['error' => 'شماره موبایل مشتری جدید معتبر نیست.'];
        }

        if ($email !== '' && ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return ['error' => 'ایمیل مشتری جدید معتبر نیست.'];
        }

        if ($email !== '' && User::where('email', $email)->exists()) {
            return ['error' => 'این ایمیل قبلاً در سیستم ثبت شده است.'];
        }

        return ['name' => $name, 'phone' => $phone ?: null, 'email' => $email ?: null];
    }

    public function archiveCustomer(User $actor): User
    {
        return $this->archiveUser($actor);
    }

    /** Whether the actor is allowed to select this customer as the service owner. */
    public function canSelectCustomer(User $actor, User $customer): bool
    {
        if ($customer->role !== 'customer') {
            return false;
        }

        if ($this->isStaff($actor)) {
            return true;
        }

        if ($this->isReseller($actor)) {
            return in_array((int) $customer->id, $this->access->resellerNetworkIds($actor), true);
        }

        return (int) $actor->id === (int) $customer->id;
    }

    private function archiveUser(User $actor): User
    {
        return User::firstOrCreate(
            ['creator' => $actor->id, 'role' => 'customer', 'email' => 'archive_' . $actor->id . '@local.system'],
            ['name' => '🗂️ آرشیو اکانت‌های من', 'password' => Hash::make(Str::random(16)), 'is_active' => 1]
        );
    }

    private function generateUsername(): string
    {
        do {
            $username = 'v2_' . strtolower(Str::random(7));
        } while (Accounts::where('username', $username)->exists());

        return $username;
    }

    private function safeNotifyFailure(User $actor, string $message): void
    {
        try {
            $this->notifier->provisionFailed($actor, $message, null, null, null);
        } catch (\Throwable) {
        }
    }
}
