<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class Group extends Model
{
    protected $table = 'groups';
    protected $guarded = ['id'];



    public function accounts()
    {
        return $this->hasMany(Accounts::class, 'group_id');
    }

    public function getFinalPriceFor(User $user): float
    {
        $basePrice = (float) ($this->price_reseler ?? 0);

        $chain = [];
        $currentUser = $user;
        $visited = [];

        while ($currentUser) {
            if (in_array($currentUser->id, $visited)) {
                break;
            }
            $visited[] = $currentUser->id;

            array_unshift($chain, $currentUser);

            $currentUser = ($currentUser->creator && $currentUser->creator != $currentUser->id)
                ? User::find($currentUser->creator)
                : null;
        }

        $currentPrice = $basePrice;

        foreach ($chain as $index => $node) {
            if ($index === 0 && !in_array($node->role, ['customer', 'user'])) {
                $discountPercent = $node->discount_percent ?? 0;
                if ($discountPercent > 0) {
                    $currentPrice = $currentPrice - ($currentPrice * $discountPercent / 100);
                }
            }

            if ($node->role === 'sub_agent' && $index > 0) {
                $parent = $chain[$index - 1];
                $markup = $parent->sub_agent_markup ?? 0;

                if ($markup > 0) {
                    $currentPrice = $currentPrice + ($currentPrice * $markup / 100);
                }
            }
        }

        $quote = app(\App\Services\PromotionService::class)->quote((int) round($currentPrice), $user, $this->id, 'plan_discount');
        return (float) $quote['total'];
    }


    public function getSellingPriceFor(?User $seller): float
    {
        $base = $this->getBaseSellingPriceFor($seller);
        $price = (float) app(\App\Services\PromotionService::class)->quote((int) round($base), auth()->user(), $this->id, 'plan_discount')['total'];
        return $seller && in_array($seller->role,['agent','sub_agent'],true) ? max($price,$this->getFinalPriceFor($seller)) : $price;
    }

    public function getBaseSellingPriceFor(?User $seller): float
    {
        $defaultPrice = (float) ($this->price ?? 0);

        if (!$seller || in_array($seller->role, ['admin', 'manager', 'superadmin'])) {
            return $defaultPrice;
        }

        $purchasePrice = $this->getFinalPriceFor($seller);

        $currentUser = $seller;
        $visited = [];
        $foundSellingPrice = null;

        while ($currentUser) {
            if (in_array($currentUser->id, $visited)) {
                break;
            }
            $visited[] = $currentUser->id;

            $customPrice = DB::table('agent_plan_prices')
                ->where('agent_id', $currentUser->id)
                ->where('group_id', $this->id)
                ->value('selling_price');

            if ($customPrice && $customPrice > 0) {
                $foundSellingPrice = (float) $customPrice;
                break;
            }

            $currentUser = ($currentUser->creator && $currentUser->creator != $currentUser->id)
                ? User::find($currentUser->creator)
                : null;
        }

        $finalSellingPrice = $foundSellingPrice ?? $defaultPrice;


        return max($finalSellingPrice, $purchasePrice);
    }

    /**
     * استخراج هوشمند سرعت میکروتیک از روی نام Charge
     */
    public function getMikrotikSpeedAttribute()
    {
        $defaultSpeed = '10M/10M';

        if (!$this->charge_id) {
            return $defaultSpeed;
        }

        $charge = \App\Models\Charge::find($this->charge_id);

        if ($charge && str_contains($charge->name, '-')) {
            $parts = explode('-', $charge->name);
            $speedValue = trim(end($parts));
            return "{$speedValue}/{$speedValue}";
        }

        return $defaultSpeed;
    }

    /* ------------------------------------------------------------------ */
    /* Protocol / plan-type helpers shared by every panel.                 */
    /* ------------------------------------------------------------------ */

    public static function normalizeServiceGroup(?string $protocol): string
    {
        $protocol = strtolower(trim((string) $protocol));

        return match ($protocol) {
            'wg', 'wireguard' => 'wireguard',
            'v2ray', 'xray' => 'v2ray',
            'openvpn', 'ovpn' => 'openvpn',
            'l2tp', 'l2tp_cisco', 'l2tp-cisco', 'cisco', 'radius' => 'l2tp_cisco',
            default => $protocol !== '' ? $protocol : 'l2tp_cisco',
        };
    }

    public static function inferServiceGroupFromName(?string $name): string
    {
        $name = (string) $name;

        foreach (['وایرگارد', 'wireguard', 'wg'] as $needle) {
            if (mb_stripos($name, $needle) !== false) {
                return 'wireguard';
            }
        }

        if (mb_stripos($name, 'v2ray') !== false || mb_stripos($name, 'xray') !== false) {
            return 'v2ray';
        }

        if (mb_stripos($name, 'openvpn') !== false) {
            return 'openvpn';
        }

        return 'l2tp_cisco';
    }

    /**
     * The protocol written by the administrator wins. Legacy rows without
     * service_group are resolved from the old naming convention only once.
     */
    public function resolvedServiceGroup(): string
    {
        $explicit = null;
        if (\Illuminate\Support\Facades\Schema::hasColumn($this->getTable(), 'service_group')) {
            $explicit = $this->getAttribute('service_group');
        }

        return filled($explicit)
            ? self::normalizeServiceGroup((string) $explicit)
            : self::inferServiceGroupFromName((string) $this->name);
    }

    public function serviceGroupLabel(): string
    {
        return (string) (config('renewal.protocols.' . $this->resolvedServiceGroup())
            ?? config('renewal.protocols.l2tp_cisco', 'L2TP'));
    }

    public function isVolumePlan(): bool
    {
        return (int) ($this->group_volume ?? 0) > 0;
    }

    public function isUnlimitedPlan(): bool
    {
        return ! $this->isVolumePlan();
    }

    public function planType(): string
    {
        return $this->isVolumePlan() ? 'volume' : 'unlimited';
    }

    public function planTypeLabel(): string
    {
        return $this->isVolumePlan() ? 'حجمی' : 'نامحدود';
    }

    public function durationLabel(): string
    {
        $type = (string) ($this->expire_type ?? 'days');
        $value = (int) ($this->expire_value ?? 0);

        if ($type === 'no_expire') {
            return 'بدون تاریخ انقضا';
        }

        if ($value <= 0) {
            return 'مدت طبق تعرفه';
        }

        $unit = match ($type) {
            'minutes' => 'دقیقه',
            'hours' => 'ساعت',
            'days' => 'روز',
            'month', 'months' => 'ماه',
            'year' => 'سال',
            default => 'روز',
        };

        return number_format($value) . ' ' . $unit;
    }

    public function startPolicyLabel(): string
    {
        if ((string) ($this->expire_type ?? '') === 'no_expire') {
            return 'بدون انقضا';
        }

        return ((int) ($this->first_login ?? 0)) === 1
            ? 'شروع اعتبار از اولین اتصال'
            : 'شروع اعتبار از زمان فعال‌سازی';
    }

    public function volumeLabel(): string
    {
        return $this->isVolumePlan()
            ? number_format((int) $this->group_volume) . ' گیگابایت'
            : 'حجم نامحدود';
    }

    public function usersLabel(): string
    {
        $users = (int) ($this->multi_login ?? 1);

        return $users === 1 ? '۱ کاربر' : number_format($users) . ' کاربر';
    }

    public function scopeForServiceGroup($query, ?string $protocol)
    {
        $protocol = self::normalizeServiceGroup($protocol);
        $table = $query->getModel()->getTable();
        $hasColumn = \Illuminate\Support\Facades\Schema::hasColumn($table, 'service_group');

        if (! $hasColumn) {
            return self::applyLegacyNameFilter($query, $protocol);
        }

        return $query->where(function ($builder) use ($protocol) {
            $builder->where('service_group', $protocol)
                ->orWhere(function ($legacy) use ($protocol) {
                    $legacy->where(function ($empty) {
                        $empty->whereNull('service_group')->orWhere('service_group', '');
                    });
                    self::applyLegacyNameFilter($legacy, $protocol);
                });
        });
    }

    public function scopeForPlanType($query, string $planType)
    {
        return $planType === 'unlimited'
            ? $query->where(function ($q) { $q->where('group_volume', '<=', 0)->orWhereNull('group_volume'); })
            : $query->where('group_volume', '>', 0);
    }

    protected static function applyLegacyNameFilter($query, string $protocol)
    {
        if ($protocol === 'wireguard') {
            return $query->where(function ($builder) {
                foreach (['%وایرگارد%', '%wireguard%', '%WG%', '%wg%'] as $like) {
                    $builder->orWhere('name', 'like', $like);
                }
            });
        }

        if ($protocol === 'v2ray') {
            return $query->where(function ($builder) {
                foreach (['%v2ray%', '%V2ray%', '%V2Ray%', '%xray%'] as $like) {
                    $builder->orWhere('name', 'like', $like);
                }
            });
        }

        if ($protocol === 'openvpn') {
            return $query->where('name', 'like', '%openvpn%');
        }

        return $query->where(function ($builder) {
            foreach (['%وایرگارد%', '%wireguard%', '%WG%', '%wg%', '%v2ray%', '%V2ray%', '%V2Ray%', '%openvpn%'] as $like) {
                $builder->where('name', 'not like', $like);
            }
        });
    }
}
