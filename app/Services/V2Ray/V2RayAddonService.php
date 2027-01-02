<?php

namespace App\Services\V2Ray;

use App\Models\Accounts;
use App\Models\Financial;
use App\Models\User;
use App\Services\Renewal\AccountAccessService;
use Illuminate\Support\Facades\DB;

/**
 * Paid extra-traffic purchases for V2Ray services.
 *
 * Pricing is calculated in the backend: the customer pays the configured
 * per-GB retail price and the reseller chain above the account pays its
 * wholesale share using the same discount / sub-agent markup rules as plans.
 * All wallet mutations are atomic, idempotent and recorded in financial.
 */
class V2RayAddonService
{
    public function __construct(
        private readonly V2RayService $v2ray = new V2RayService(),
        private readonly AccountAccessService $access = new AccountAccessService(),
        private readonly V2RayIdempotency $idempotency = new V2RayIdempotency(),
    ) {
    }

    public function pricePerGb(): int
    {
        return $this->v2ray->extraTrafficPricePerGb();
    }

    public function validateGb($gb): ?array
    {
        if (! is_numeric($gb)) {
            return null;
        }

        $gb = (float) $gb;
        if ($gb < 1 || $gb > 1000 || floor($gb) !== $gb) {
            return null;
        }

        return ['gb' => (int) $gb, 'bytes' => V2RayService::gbToBytes($gb)];
    }

    /**
     * @return array{status:bool,message?:string,gb?:int,price_per_gb?:int,base?:int,payable?:int,price?:int,debts?:array}
     */
    public function quote(Accounts $account, int $gb, User $actor): array
    {
        if (! \App\Services\SiteFeatures::enabled(\App\Services\SiteFeatures::RENEWAL)) {
            return ['status' => false, 'message' => \App\Services\SiteFeatures::message(\App\Services\SiteFeatures::RENEWAL)];
        }

        if (! $this->v2ray->isV2Ray($account)) {
            return ['status' => false, 'message' => 'این سرویس از نوع V2Ray نیست.'];
        }

        if (! $this->access->canManage($actor, $account)) {
            return ['status' => false, 'message' => 'شما به این سرویس دسترسی ندارید.'];
        }

        if ($this->access->isAdmin($actor)) {
            return ['status' => false, 'message' => 'مدیریت حجم سرویس توسط مدیر از بخش «افزایش/کاهش حجم» انجام می‌شود.'];
        }

        if (! $this->v2ray->v2rayResellerChainEnabled($actor)) {
            return ['status' => false, 'message' => 'فروش و تمدید سرویس V2Ray برای حساب شما توسط مدیر غیرفعال شده است.'];
        }

        if ((int) $account->max_usage <= 0) {
            return ['status' => false, 'message' => 'این سرویس نامحدود است و افزودن حجم برای آن معنا ندارد.'];
        }

        $validated = $this->validateGb($gb);
        if (! $validated) {
            return ['status' => false, 'message' => 'حجم باید یک عدد صحیح بین ۱ تا ۱۰۰۰ گیگابایت باشد.'];
        }

        $pricePerGb = $this->pricePerGb();
        if ($pricePerGb <= 0) {
            return ['status' => false, 'message' => 'تعرفه فروش ترافیک اضافه در سیستم تنظیم نشده است.'];
        }

        $base = $pricePerGb * $validated['gb'];
        $debts = $this->debtsFor($account, $actor, $base);

        $payable = 0;
        foreach ($debts as $debt) {
            if ((int) $debt['user_id'] === (int) $actor->id) {
                $payable = (int) $debt['price'];
            }
        }
        if ($this->access->isReseller($actor) && $payable === 0) {
            $payable = $this->actorPayableFromChain($account, $actor, $base);
        }

        return [
            'status' => true,
            'gb' => $validated['gb'],
            'bytes' => $validated['bytes'],
            'price_per_gb' => $pricePerGb,
            'base' => $base,
            'payable' => $payable,
            'price' => $payable,
            'debts' => $debts,
        ];
    }

    /**
     * Build wallet debits: customer retail price (for customer self-purchase)
     * plus each reseller in the chain above the account owner at their own
     * wholesale price.
     *
     * @return array<int,array{user_id:int,price:int,user:?User}>
     */
    public function debtsFor(Accounts $account, User $actor, int $base): array
    {
        $debts = [];
        $role = $this->access->roleKey($actor);

        $owner = User::find((int) $account->creator);
        if (! $owner) {
            $owner = $this->accountCustomer($account);
        }

        if ($role === 'customer') {
            if (! $owner || (int) $owner->id !== (int) $actor->id) {
                $owner = $actor;
            }
            $debts[(int) $owner->id] = ['user_id' => (int) $owner->id, 'price' => $base, 'user' => $owner];
        }

        $cursor = $owner && ! in_array($owner->role, ['customer', 'user'], true)
            ? $owner
            : ($owner?->creator ? User::find((int) $owner->creator) : null);

        $guard = 0;
        while ($cursor && $guard++ < 10) {
            if (! in_array($cursor->role, ['customer', 'user'], true)) {
                $cost = (int) round($this->costForAgent($cursor, $base));
                if (isset($debts[(int) $cursor->id])) {
                    $debts[(int) $cursor->id]['price'] += $cost;
                } else {
                    $debts[(int) $cursor->id] = ['user_id' => (int) $cursor->id, 'price' => $cost, 'user' => $cursor];
                }
            }

            if ((int) $cursor->creator === (int) $cursor->id || (int) $cursor->creator <= 0) {
                break;
            }
            $cursor = User::find((int) $cursor->creator);
        }

        return array_values(array_filter($debts, fn ($debt) => $debt['price'] > 0));
    }

    private function actorPayableFromChain(Accounts $account, User $actor, int $base): int
    {
        foreach ($this->debtsFor($account, $actor, $base) as $debt) {
            if ((int) $debt['user_id'] === (int) $actor->id) {
                return (int) $debt['price'];
            }
        }

        return (int) round($this->costForAgent($actor, $base));
    }

    /**
     * Same discount / sub-agent markup order as Group::getFinalPriceFor,
     * evaluated on a per-GB add-on base price.
     */
    public function costForAgent(User $agent, int $base): float
    {
        if (in_array($agent->role, ['customer', 'user'], true)) {
            return (float) $base;
        }

        $chain = [];
        $cursor = $agent;
        $visited = [];
        while ($cursor && ! in_array($cursor->id, $visited, true)) {
            $visited[] = (int) $cursor->id;
            array_unshift($chain, $cursor);

            if ((int) $cursor->creator <= 0 || (int) $cursor->creator === (int) $cursor->id) {
                break;
            }
            $cursor = User::find((int) $cursor->creator);
        }

        $price = (float) $base;
        foreach ($chain as $index => $node) {
            if ($index === 0 && ! in_array($node->role, ['customer', 'user'], true)) {
                $discount = (float) ($node->discount_percent ?? 0);
                if ($discount > 0) {
                    $price -= $price * $discount / 100;
                }
            }

            if ($node->role === 'sub_agent' && $index > 0) {
                $parent = $chain[$index - 1];
                $markup = (float) ($parent->sub_agent_markup ?? 0);
                if ($markup > 0) {
                    $price += $price * $markup / 100;
                }
            }
        }

        return (float) max(0, round($price));
    }

    private function accountCustomer(Accounts $account): ?User
    {
        return $account->users()->first();
    }

    /**
     * Execute a paid extra-traffic purchase. Price is recomputed inside the
     * transaction; the client only supplies the GB amount and idempotency token.
     */
    public function purchase(Accounts $account, int $gb, User $actor, string $token): array
    {
        $token = preg_replace('/[^A-Za-z0-9_-]/', '', $token);
        if ($token === '') {
            $token = bin2hex(random_bytes(8));
        }

        return $this->idempotency->run('addon:' . $actor->id . ':' . $account->id . ':' . $token, function () use ($account, $gb, $actor) {
            try {
                return DB::transaction(function () use ($account, $gb, $actor) {
                    /** @var Accounts $locked */
                    $locked = Accounts::query()->whereKey($account->id)->lockForUpdate()->firstOrFail();
                    $quote = $this->quote($locked, $gb, $actor);
                    if (! ($quote['status'] ?? false)) {
                        return $quote;
                    }

                    $debts = $quote['debts'];
                    $ids = array_values(array_unique(array_map(fn ($d) => (int) $d['user_id'], $debts)));
                    sort($ids);
                    if ($ids) {
                        User::query()->whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get();
                    }

                    foreach ($debts as $debt) {
                        $balance = Financial::lockedBalance((int) $debt['user_id']);
                        if ($balance < (int) $debt['price']) {
                            $name = $debt['user']?->name ?: ('کاربر #' . $debt['user_id']);

                            return [
                                'status' => false,
                                'message' => "موجودی کیف پول {$name} کافی نیست. موجودی: " . number_format($balance) . ' تومان | نیاز: ' . number_format($debt['price']) . ' تومان',
                            ];
                        }
                    }

                    $totalCharged = 0;
                    foreach ($debts as $debt) {
                        $price = (int) $debt['price'];
                        if ($price <= 0) {
                            continue;
                        }
                        Financial::create([
                            'creator' => $actor->id,
                            'for' => (int) $debt['user_id'],
                            'type' => 'minus',
                            'price' => $price,
                            'approved' => 1,
                            'description' => "خرید {$quote['gb']} گیگابایت ترافیک اضافه سرویس V2Ray {$locked->username}",
                        ]);
                        $totalCharged += $price;
                    }

                    $oldMax = (int) $locked->max_usage;
                    $locked->max_usage = $oldMax + (int) $quote['bytes'];
                    $locked->save();

                    // Push the new total to the 3x-ui client; on failure the
                    // surrounding transaction rolls the wallet rows back.
                    $group = $locked->group ?: \App\Models\Group::find($locked->group_id);
                    if (! $group) {
                        throw new \RuntimeException('پلن سرویس یافت نشد.');
                    }
                    $sync = app(\App\Modules\V2ray\Services\Provisioner::class)->applyPlan($locked, $group);
                    if (! $sync->ok) {
                        throw new \RuntimeException('همگام‌سازی حجم با پنل V2Ray ناموفق بود: ' . $sync->message);
                    }

                    V2RayAudit::record(
                        $actor,
                        'v2ray.traffic_added',
                        $locked,
                        ['max_usage' => $oldMax],
                        ['max_usage' => (int) $locked->max_usage, 'gb' => $quote['gb'], 'charged' => $totalCharged],
                        "افزایش {$quote['gb']} گیگابایت ترافیک سرویس V2Ray {$locked->username} (پرداخت: " . number_format($totalCharged) . ' تومان)'
                    );

                    return [
                        'status' => true,
                        'message' => "{$quote['gb']} گیگابایت ترافیک با موفقیت اضافه شد.",
                        'account' => $locked->fresh(),
                        'gb' => $quote['gb'],
                        'charged' => $totalCharged,
                        'payable' => $quote['payable'],
                    ];
                });
            } catch (\Throwable $e) {
                return ['status' => false, 'message' => 'خطا در خرید ترافیک اضافه: ' . $e->getMessage()];
            }
        });
    }
}
