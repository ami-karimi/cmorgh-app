<?php

namespace App\Modules\V2ray\Services;

use App\Models\Accounts;
use App\Modules\V2ray\Integration\XuiPanelClient;
use App\Modules\V2ray\Integration\XuiResult;
use App\Modules\V2ray\Models\XuiBulkItem;
use App\Modules\V2ray\Models\XuiBulkOperation;
use App\Modules\V2ray\Models\XuiClient;
use App\Modules\V2ray\Support\Units;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
use Throwable;

/**
 * Preview, approval and execution of bulk V2Ray account changes.
 *
 * Execution order is always remote first, then the Arta account row: if the
 * panel rejects the change the item fails and the local row stays untouched,
 * which makes every failed item safe to retry. The filters are snapshotted on
 * the operation so a retry uses the exact same target set.
 */
class BulkService
{
    public const PREVIEW_ROWS = 20;

    public const CHUNK = 50;

    public const DAYS_MIN = 1;

    public const DAYS_MAX = 3650;

    public const GB_MIN = 1;

    public const GB_MAX = 1024;

    /** Statuses accepted by the preview filter. */
    public const STATUS_FILTERS = ['all', 'active', 'expired', 'suspended'];

    /**
     * Resolve the target set and compute the before/after of the first rows.
     *
     * Filter usage_min/usage_max are expressed in gigabytes (the panel and the
     * account rows store bytes, Ui units), expiry_from/expiry_to are dates.
     *
     * @return array{count:int, previewed_count:int, rows:array<int,array<string,mixed>>, type:string, amount:int, filters:array<string,mixed>, error_count:int}
     */
    public function preview(array $filters, string $type, int $amount): array
    {
        $filters = $this->normalizeFilters($filters);
        $type = $this->assertType($type);
        $amount = $this->normalizeAmount($type, $amount);

        $query = $this->resolveAccounts($filters);

        $count = (clone $query)->count();

        $accounts = (clone $query)
            ->with(['v2rayClient.server'])
            ->orderBy('accounts.id')
            ->limit(self::PREVIEW_ROWS)
            ->get();

        $rows = [];
        $errorCount = 0;

        foreach ($accounts as $account) {
            $plan = $this->planFor($account, $type, $amount);
            if ($plan['error'] !== null) {
                $errorCount++;
            }

            $rows[] = [
                'account_id' => (int) $account->id,
                'username' => (string) $account->username,
                'expire_date' => $plan['before']['expire_date'],
                'max_usage' => $plan['before']['max_usage'],
                'usage' => $plan['before']['usage'],
                'server' => $account->v2rayClient?->server?->name,
                'server_name' => $account->v2rayClient?->server?->name,
                'server_id' => (int) ($account->v2rayClient?->xui_server_id ?? 0),
                'inbound_id' => (int) ($account->v2rayClient?->xui_inbound_id ?? 0),
                'before' => $plan['before'],
                'after' => $plan['after'],
                'error' => $plan['error'],
            ];
        }

        return [
            'count' => $count,
            'previewed_count' => $count,
            'rows' => $rows,
            'type' => $type,
            'amount' => $amount,
            'filters' => $filters,
            'error_count' => $errorCount,
        ];
    }

    /**
     * Persist the approved operation. Items are created during run() so the
     * preview count is only a guard rail, never a promise.
     */
    public function create(array $filters, string $type, int $amount, ?int $createdBy = null): XuiBulkOperation
    {
        $filters = $this->normalizeFilters($filters);
        $type = $this->assertType($type);
        $amount = $this->normalizeAmount($type, $amount);

        $count = $this->resolveAccounts($filters)->count();

        return XuiBulkOperation::create([
            'type' => $type,
            'amount' => $amount,
            'filters' => $filters,
            'previewed_count' => $count,
            'processed' => 0,
            'succeeded' => 0,
            'failed' => 0,
            'status' => XuiBulkOperation::STATUS_PENDING,
            'created_by' => $createdBy ?? auth()->id(),
            'confirmed_at' => now(),
        ]);
    }

    /**
     * Execute (or resume) an operation in 50-row chunks.
     *
     * @return array{id:int,status:string,processed:int,succeeded:int,failed:int,previewed_count:int}
     */
    public function run(XuiBulkOperation $operation): array
    {
        $operation->refresh();

        if ($operation->status === XuiBulkOperation::STATUS_RUNNING) {
            return $this->summary($operation);
        }

        if ($operation->status === XuiBulkOperation::STATUS_COMPLETED && (int) $operation->failed === 0) {
            return $this->summary($operation);
        }

        if (! array_key_exists((string) $operation->type, XuiBulkOperation::TYPES)) {
            $operation->forceFill([
                'status' => XuiBulkOperation::STATUS_FAILED,
                'finished_at' => now(),
            ])->save();

            return $this->summary($operation);
        }

        $operation->forceFill([
            'status' => XuiBulkOperation::STATUS_RUNNING,
            'started_at' => $operation->started_at ?? now(),
            'finished_at' => null,
        ])->save();

        try {
            $this->resolveAccounts($operation->filters ?? [])
                ->with(['v2rayClient.server'])
                ->orderBy('accounts.id')
                ->chunk(self::CHUNK, function ($accounts) use ($operation): void {
                    foreach ($accounts as $account) {
                        $item = XuiBulkItem::firstOrCreate(
                            [
                                'bulk_id' => $operation->id,
                                'account_id' => $account->id,
                            ],
                            [
                                'status' => XuiBulkItem::STATUS_PENDING,
                                'attempts' => 0,
                            ]
                        );

                        // Resuming after a crash must not redo successful rows.
                        if ($item->status === XuiBulkItem::STATUS_SUCCESS) {
                            continue;
                        }

                        $this->processItem($operation, $item, $account);
                    }

                    $this->refreshCounters($operation);
                });
        } catch (Throwable $e) {
            Log::warning('XUI bulk operation crashed', [
                'bulk' => $operation->id,
                'message' => $e->getMessage(),
            ]);

            $this->refreshCounters($operation);
            $operation->forceFill([
                'status' => XuiBulkOperation::STATUS_FAILED,
                'finished_at' => now(),
            ])->save();

            return $this->summary($operation);
        }

        $this->refreshCounters($operation);

        $status = ((int) $operation->processed > 0 && (int) $operation->succeeded === 0)
            ? XuiBulkOperation::STATUS_FAILED
            : XuiBulkOperation::STATUS_COMPLETED;

        $operation->forceFill([
            'status' => $status,
            'finished_at' => now(),
        ])->save();

        return $this->summary($operation);
    }

    /**
     * Re-apply only the failed items of an operation.
     *
     * @return array{id:int,status:string,processed:int,succeeded:int,failed:int,previewed_count:int,retried:int}
     */
    public function retryFailed(XuiBulkOperation $operation): array
    {
        $operation->refresh();

        $operation->forceFill([
            'status' => XuiBulkOperation::STATUS_RUNNING,
            'started_at' => $operation->started_at ?? now(),
            'finished_at' => null,
        ])->save();

        $retried = 0;

        XuiBulkItem::query()
            ->where('bulk_id', $operation->id)
            ->where('status', XuiBulkItem::STATUS_FAILED)
            ->orderBy('id')
            ->chunkById(self::CHUNK, function ($items) use ($operation, &$retried): void {
                foreach ($items as $item) {
                    $account = Accounts::query()
                        ->with(['v2rayClient.server'])
                        ->find($item->account_id);

                    if (! $account) {
                        $this->failItem($item, 'اکانت هدف این آیتم پیدا نشد.');

                        continue;
                    }

                    $this->processItem($operation, $item, $account);
                    $retried++;
                }
            });

        $this->refreshCounters($operation);

        $status = ((int) $operation->processed > 0 && (int) $operation->succeeded === 0)
            ? XuiBulkOperation::STATUS_FAILED
            : XuiBulkOperation::STATUS_COMPLETED;

        $operation->forceFill([
            'status' => $status,
            'finished_at' => now(),
        ])->save();

        return $this->summary($operation) + ['retried' => $retried];
    }

    /**
     * Accounts of the V2Ray service group with an active panel mapping,
     * narrowed by the stored filter snapshot.
     */
    public function resolveAccounts(array $filters): Builder
    {
        $filters = $this->normalizeFilters($filters);

        $query = Accounts::query()
            ->select('accounts.*')
            ->where('accounts.service_group', 'v2ray')
            ->whereNull('accounts.deleted_at')
            ->join('xui_clients as mapping', function ($join): void {
                $join->on('mapping.account_id', '=', 'accounts.id')
                    ->where('mapping.sync_state', 'active');
            })
            ->join('xui_servers as server', 'server.id', '=', 'mapping.xui_server_id')
            ->whereNull('server.deleted_at');

        switch ($filters['status']) {
            case 'active':
                $query->where('accounts.is_enabled', true)
                    ->where(function (Builder $q): void {
                        $q->whereNull('accounts.expire_date')
                            ->orWhere('accounts.expire_date', '>', now());
                    })
                    ->where(function (Builder $q): void {
                        $q->where('accounts.max_usage', '<=', 0)
                            ->orWhereColumn('accounts.usage', '<', 'accounts.max_usage');
                    });
                break;
            case 'expired':
                $query->whereNotNull('accounts.expire_date')
                    ->where('accounts.expire_date', '<', now());
                break;
            case 'suspended':
                $query->where('accounts.is_enabled', false);
                break;
        }

        if ($filters['server_id'] !== null) {
            $query->where('mapping.xui_server_id', $filters['server_id']);
        }

        if ($filters['inbound_id'] !== null) {
            $query->where('mapping.xui_inbound_id', $filters['inbound_id']);
        }

        if ($filters['group_id'] !== null) {
            $query->where('accounts.group_id', $filters['group_id']);
        }

        if ($filters['creator_id'] !== null) {
            $query->where('accounts.creator', $filters['creator_id']);
        }

        if ($filters['expiry_from'] !== null) {
            try {
                $query->where('accounts.expire_date', '>=', Carbon::parse($filters['expiry_from'])->startOfDay());
            } catch (Throwable) {
                // An unparsable date is ignored, never a hard failure.
            }
        }

        if ($filters['expiry_to'] !== null) {
            try {
                $query->where('accounts.expire_date', '<=', Carbon::parse($filters['expiry_to'])->endOfDay());
            } catch (Throwable) {
                // Ignored.
            }
        }

        if ($filters['usage_min'] !== null && (float) $filters['usage_min'] > 0) {
            $query->where('accounts.usage', '>=', Units::gbToBytes((float) $filters['usage_min']));
        }

        if ($filters['usage_max'] !== null && (float) $filters['usage_max'] > 0) {
            $query->where('accounts.usage', '<=', Units::gbToBytes((float) $filters['usage_max']));
        }

        return $query;
    }

    // ------------------------------------------------------------------
    // Execution internals
    // ------------------------------------------------------------------

    private function processItem(XuiBulkOperation $operation, XuiBulkItem $item, Accounts $account): bool
    {
        $item->attempts = (int) $item->attempts + 1;

        $plan = $this->planFor($account, (string) $operation->type, (int) $operation->amount);
        $item->before = $plan['before'];

        if ($plan['error'] !== null) {
            return $this->failItem($item, $plan['error']);
        }

        $mapping = $account->v2rayClient;

        if (! $mapping || $mapping->sync_state !== 'active' || ! $mapping->server) {
            return $this->failItem($item, 'نگاشت فعال پنل برای این اکانت وجود ندارد.');
        }

        try {
            $result = $this->pushRemote($mapping, (string) $operation->type, $plan['after']);
        } catch (Throwable $e) {
            return $this->failItem($item, 'خطا در ارتباط با پنل: ' . $e->getMessage());
        }

        if (! $result->ok) {
            return $this->failItem($item, $result->message !== '' ? $result->message : 'پنل درخواست را رد کرد.');
        }

        try {
            $this->applyToAccount($account, (string) $operation->type, $plan['after']);

            $attributes = ['last_synced_at' => now(), 'sync_error' => null];
            if (in_array($operation->type, [XuiBulkOperation::TYPE_ENABLE, XuiBulkOperation::TYPE_DISABLE], true)) {
                $attributes['remote_enable'] = (bool) $plan['after']['is_enabled'];
            }
            $mapping->forceFill($attributes)->save();
        } catch (Throwable $e) {
            return $this->failItem($item, 'تغییر پنل انجام شد اما ذخیره دیتابیس ناموفق بود: ' . $e->getMessage());
        }

        $item->status = XuiBulkItem::STATUS_SUCCESS;
        $item->after = $plan['after'];
        $item->error = null;
        $item->processed_at = now();
        $item->save();

        return true;
    }

    private function failItem(XuiBulkItem $item, string $message): bool
    {
        $item->status = XuiBulkItem::STATUS_FAILED;
        $item->error = mb_substr($message, 0, 1000);
        $item->processed_at = now();
        $item->save();

        return false;
    }

    private function pushRemote(XuiClient $mapping, string $type, array $after): XuiResult
    {
        $client = new XuiPanelClient($mapping->server);
        $email = (string) $mapping->email;

        return match ($type) {
            XuiBulkOperation::TYPE_RESET_USAGE => $client->resetTraffic($email),
            XuiBulkOperation::TYPE_ENABLE => $client->updateClient($email, ['enable' => true]),
            XuiBulkOperation::TYPE_DISABLE => $client->updateClient($email, ['enable' => false]),
            default => $client->updateClient($email, [
                'totalGB' => (int) ($after['max_usage'] ?? 0),
                'expiryTime' => ! empty($after['expire_date'])
                    ? Units::expiryMs(Carbon::parse($after['expire_date']))
                    : 0,
            ]),
        };
    }

    private function applyToAccount(Accounts $account, string $type, array $after): void
    {
        switch ($type) {
            case XuiBulkOperation::TYPE_ADD_DAYS:
            case XuiBulkOperation::TYPE_SUB_DAYS:
            case XuiBulkOperation::TYPE_SET_EXPIRY:
                $account->forceFill([
                    'expire_date' => Carbon::parse($after['expire_date']),
                    'expire_set' => 1,
                ])->save();
                break;

            case XuiBulkOperation::TYPE_ADD_GB:
            case XuiBulkOperation::TYPE_SUB_GB:
                $account->forceFill([
                    'max_usage' => (int) $after['max_usage'],
                ])->save();
                break;

            case XuiBulkOperation::TYPE_RESET_USAGE:
                $account->forceFill([
                    'usage' => 0,
                    'upload_usage' => 0,
                    'download_usage' => 0,
                    'quota_exhausted_at' => null,
                ])->save();
                break;

            case XuiBulkOperation::TYPE_ENABLE:
                $account->forceFill(['is_enabled' => true])->save();
                break;

            case XuiBulkOperation::TYPE_DISABLE:
                $account->forceFill(['is_enabled' => false])->save();
                break;
        }
    }

    /**
     * Compute the intended change from the account's current row.
     *
     * @return array{before:array<string,mixed>, after:array<string,mixed>, error:?string, clamped:bool}
     */
    private function planFor(Accounts $account, string $type, int $amount): array
    {
        $now = now();
        $expire = $account->expire_date ? $account->expire_date->copy() : null;

        $before = [
            'expire_date' => $expire?->toIso8601String(),
            'max_usage' => (int) $account->max_usage,
            'usage' => (int) $account->usage,
            'is_enabled' => (bool) $account->is_enabled,
        ];

        $after = $before;
        $error = null;
        $clamped = false;

        switch ($type) {
            case XuiBulkOperation::TYPE_ADD_DAYS:
                $after['expire_date'] = ($expire ?: $now->copy())->addDays($amount)->toIso8601String();
                break;

            case XuiBulkOperation::TYPE_SUB_DAYS:
                $newExpire = ($expire ?: $now->copy())->subDays($amount);
                if ($newExpire->lt($now)) {
                    $newExpire = $now->copy();
                    $clamped = true;
                }
                $after['expire_date'] = $newExpire->toIso8601String();
                break;

            case XuiBulkOperation::TYPE_SET_EXPIRY:
                $after['expire_date'] = $now->copy()->addDays($amount)->toIso8601String();
                break;

            case XuiBulkOperation::TYPE_ADD_GB:
                if ($before['max_usage'] <= 0) {
                    $error = 'این سرویس حجم نامحدود دارد؛ افزودن حجم معنا ندارد.';
                    break;
                }
                $after['max_usage'] = $before['max_usage'] + Units::gbToBytes($amount);
                break;

            case XuiBulkOperation::TYPE_SUB_GB:
                if ($before['max_usage'] <= 0) {
                    $error = 'این سرویس حجم نامحدود دارد؛ کاهش حجم معنا ندارد.';
                    break;
                }
                $newMax = $before['max_usage'] - Units::gbToBytes($amount);
                if ($newMax < $before['usage']) {
                    $error = 'حجم جدید کمتر از مصرف فعلی می‌شود؛ این سرویس رد شد.';
                    break;
                }
                $after['max_usage'] = $newMax;
                break;

            case XuiBulkOperation::TYPE_RESET_USAGE:
                $after['usage'] = 0;
                break;

            case XuiBulkOperation::TYPE_ENABLE:
                $after['is_enabled'] = true;
                break;

            case XuiBulkOperation::TYPE_DISABLE:
                $after['is_enabled'] = false;
                break;
        }

        if ($clamped) {
            $after['clamped'] = true;
            $after['note'] = 'تاریخ انقضا به زمان اکنون محدود شد.';
        }

        if ($error !== null) {
            $after = $before;
        }

        return [
            'before' => $before,
            'after' => $after,
            'error' => $error,
            'clamped' => $clamped,
        ];
    }

    private function refreshCounters(XuiBulkOperation $operation): void
    {
        $base = XuiBulkItem::query()->where('bulk_id', $operation->id);

        $operation->forceFill([
            'processed' => (int) (clone $base)->whereIn('status', [
                XuiBulkItem::STATUS_SUCCESS,
                XuiBulkItem::STATUS_FAILED,
            ])->count(),
            'succeeded' => (int) (clone $base)->where('status', XuiBulkItem::STATUS_SUCCESS)->count(),
            'failed' => (int) (clone $base)->where('status', XuiBulkItem::STATUS_FAILED)->count(),
        ])->save();
    }

    /**
     * @return array{id:int,status:string,processed:int,succeeded:int,failed:int,previewed_count:int}
     */
    private function summary(XuiBulkOperation $operation): array
    {
        $operation->refresh();

        return [
            'id' => (int) $operation->id,
            'status' => (string) $operation->status,
            'processed' => (int) $operation->processed,
            'succeeded' => (int) $operation->succeeded,
            'failed' => (int) $operation->failed,
            'previewed_count' => (int) $operation->previewed_count,
        ];
    }

    // ------------------------------------------------------------------
    // Normalisation / validation
    // ------------------------------------------------------------------

    private function assertType(string $type): string
    {
        if (! array_key_exists($type, XuiBulkOperation::TYPES)) {
            throw new InvalidArgumentException('نوع عملیات گروهی نامعتبر است.');
        }

        return $type;
    }

    private function normalizeAmount(string $type, int $amount): int
    {
        if (! in_array($type, XuiBulkOperation::AMOUNT_TYPES, true)) {
            return 0;
        }

        if (in_array($type, [
            XuiBulkOperation::TYPE_ADD_DAYS,
            XuiBulkOperation::TYPE_SUB_DAYS,
            XuiBulkOperation::TYPE_SET_EXPIRY,
        ], true)) {
            if ($amount < self::DAYS_MIN || $amount > self::DAYS_MAX) {
                throw new InvalidArgumentException('تعداد روز باید بین ۱ تا ۳۶۵۰ باشد.');
            }

            return $amount;
        }

        if ($amount < self::GB_MIN || $amount > self::GB_MAX) {
            throw new InvalidArgumentException('حجم باید بین ۱ تا ۱۰۲۴ گیگابایت باشد.');
        }

        return $amount;
    }

    /**
     * @return array{status:string,server_id:?int,inbound_id:?int,group_id:?int,creator_id:?int,expiry_from:?string,expiry_to:?string,usage_min:?float,usage_max:?float}
     */
    private function normalizeFilters(array $filters): array
    {
        $status = (string) ($filters['status'] ?? 'all');
        if (! in_array($status, self::STATUS_FILTERS, true)) {
            $status = 'all';
        }

        return [
            'status' => $status,
            'server_id' => $this->intOrNull($filters['server_id'] ?? null),
            'inbound_id' => $this->intOrNull($filters['inbound_id'] ?? null),
            'group_id' => $this->intOrNull($filters['group_id'] ?? null),
            'creator_id' => $this->intOrNull($filters['creator_id'] ?? null),
            'expiry_from' => $this->stringOrNull($filters['expiry_from'] ?? null),
            'expiry_to' => $this->stringOrNull($filters['expiry_to'] ?? null),
            'usage_min' => $this->floatOrNull($filters['usage_min'] ?? null),
            'usage_max' => $this->floatOrNull($filters['usage_max'] ?? null),
        ];
    }

    private function intOrNull(mixed $value): ?int
    {
        return $value === null || $value === '' || ! is_numeric($value) ? null : (int) $value;
    }

    private function floatOrNull(mixed $value): ?float
    {
        return $value === null || $value === '' || ! is_numeric($value) ? null : (float) $value;
    }

    private function stringOrNull(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }
}
