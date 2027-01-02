<?php

namespace App\Services;

use App\Exceptions\AccountStockUnavailable;
use App\Models\Setting;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class AccountInventory
{
    public const KEY = 'ACCOUNT_STOCK_REMAINING';

    // Read directly: inventory must never depend on a cached setting.
    public function remaining(): ?int
    {
        if (! Schema::hasTable('settings')) {
            return null;
        }

        $value = Setting::where('key', self::KEY)->value('value');

        return $value === null || $value === '' ? null : max(0, (int) $value);
    }

    public function assertAvailable(int $quantity = 1, bool $lock = false): ?int
    {
        if (! Schema::hasTable('settings')) {
            return null;
        }

        $query = Setting::where('key', self::KEY);
        $row = ($lock ? $query->lockForUpdate() : $query)->first();
        if ($row && $row->value !== null && $row->value !== '' && (int) $row->value < $quantity) {
            throw new AccountStockUnavailable('موجودی مشترک اکانت کافی نیست. موجودی باقی‌مانده: '.number_format(max(0, (int) $row->value)).' اکانت.');
        }

        return ! $row || $row->value === null || $row->value === '' ? null : (int) $row->value;
    }

    /** Called inside the provisioning transaction; failure restores the stock. */
    public function consume(): void
    {
        if (DB::transactionLevel() < 1) {
            throw new \LogicException('Inventory consumption requires a transaction.');
        }
        $remaining = $this->assertAvailable(1, true);
        if ($remaining !== null) {
            Setting::where('key', self::KEY)->decrement('value');
        }
    }

    public function setRemaining(?int $quantity, ?int $expected): void
    {
        DB::transaction(function () use ($quantity, $expected) {
            // The migration seeds this row before inventory is enabled.
            Setting::firstOrCreate(['key' => self::KEY], ['value' => '', 'group' => 'general', 'type' => 'public']);
            $row = Setting::where('key', self::KEY)->lockForUpdate()->firstOrFail();
            $current = $row->value === null || $row->value === '' ? null : (int) $row->value;
            if ($current !== $expected) {
                throw ValidationException::withMessages(['accountStock' => 'موجودی در این فاصله تغییر کرده است؛ موجودی تازه را بارگذاری و دوباره ثبت کنید.']);
            }
            $row->update(['value' => $quantity === null ? '' : (string) $quantity]);
        });
    }
}
