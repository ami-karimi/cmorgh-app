<?php

namespace App\Services\Accounts;

use App\Jobs\RunAccountBulkOperation;
use App\Models\AccountBulkItem;
use App\Models\AccountBulkOperation;
use App\Models\Accounts;
use App\Models\AuditLog;
use App\Models\Group;
use App\Models\User;
use App\Services\Renewal\ExpirationPolicy;
use App\Services\VpnManagerService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Throwable;

/**
 * Preflight + chunked execution of bulk account actions.
 *
 * A batch never crashes because one account fails: every target gets its own
 * item row (before/after/error) that can be retried. "select all filtered"
 * stores the filter snapshot instead of thousands of ids, and the exact target
 * count that was previewed is kept with the operation.
 */
class AccountBulkService
{
    public const MAX_TARGETS = 20000;

    public const CHUNK = 200;

    /** Default for batches executed inside the request (see config/accounts.php). */
    public const SYNC_LIMIT = 25;

    public const DAYS_MAX = 3650;

    public const GB_MAX = 10240;

    public function __construct(private AccountFilters $filters)
    {
    }

    public static function normalizePayload(string $type, array $payload): array
    {
        $date = null;

        return match (true) {
            in_array($type, AccountBulkOperation::AMOUNT_TYPES, true) => [
                'amount' => $type === AccountBulkOperation::TYPE_SET_MAX_GB
                    ? max(0, (float) ($payload['amount'] ?? 0))
                    : max(0, (float) ($payload['amount'] ?? 0)),
            ],
            $type === AccountBulkOperation::TYPE_SET_EXPIRE => [
                'date' => (string) ($payload['date'] ?? ''),
            ],
            $type === AccountBulkOperation::TYPE_CHANGE_GROUP => [
                'group_id' => (int) ($payload['group_id'] ?? 0),
            ],
            $type === AccountBulkOperation::TYPE_CHANGE_CREATOR => [
                'creator_id' => (int) ($payload['creator_id'] ?? 0),
            ],
            $type === AccountBulkOperation::TYPE_ADD_NOTE => [
                'note' => mb_substr(trim((string) ($payload['note'] ?? '')), 0, 1000),
            ],
            in_array($type, [AccountBulkOperation::TYPE_SET_TAGS, AccountBulkOperation::TYPE_REMOVE_TAGS], true) => [
                'tags' => array_values(array_unique(array_filter(array_map(
                    fn ($tag) => mb_substr(trim((string) $tag), 0, 30),
                    is_array($payload['tags'] ?? null) ? $payload['tags'] : explode(',', (string) ($payload['tags'] ?? ''))
                )))),
            ],
            $type === AccountBulkOperation::TYPE_DELETE => [
                'delete_server_config' => (bool) ($payload['delete_server_config'] ?? false),
            ],
            $type === AccountBulkOperation::TYPE_ASSIGN_CUSTOMER => [
                'customer_id' => (int) ($payload['customer_id'] ?? 0),
            ],
            default => [],
        };
    }

    /** Validate payload for the chosen type; returns the normalized payload. */
    public function validatePayload(string $type, array $payload): array
    {
        if (! array_key_exists($type, AccountBulkOperation::TYPES)) {
            throw new InvalidArgumentException('نوع عملیات نامعتبر است.');
        }

        $normalized = self::normalizePayload($type, $payload);

        if (in_array($type, AccountBulkOperation::AMOUNT_TYPES, true)) {
            $amount = (float) $normalized['amount'];
            $isDays = in_array($type, [AccountBulkOperation::TYPE_ADD_DAYS, AccountBulkOperation::TYPE_REDUCE_DAYS], true);

            if ($amount <= 0) {
                throw new InvalidArgumentException('مقدار باید بزرگ‌تر از صفر باشد.');
            }

            if ($isDays && ($amount < 1 || $amount > self::DAYS_MAX)) {
                throw new InvalidArgumentException('تعداد روز باید بین ۱ تا ' . self::DAYS_MAX . ' باشد.');
            }

            if (! $isDays && $amount > self::GB_MAX) {
                throw new InvalidArgumentException('حجم باید کمتر از ' . self::GB_MAX . ' گیگابایت باشد.');
            }
        }

        if ($type === AccountBulkOperation::TYPE_SET_EXPIRE) {
            $date = AccountFilters::parseDate($normalized['date']);
            if (! $date) {
                throw new InvalidArgumentException('تاریخ انقضا معتبر نیست.');
            }
            $normalized['date'] = $date->toDateString();
        }

        if ($type === AccountBulkOperation::TYPE_CHANGE_GROUP) {
            $group = Group::find($normalized['group_id']);
            if (! $group || (int) $group->is_enabled !== 1) {
                throw new InvalidArgumentException('پلن انتخاب‌شده وجود ندارد یا غیرفعال است.');
            }
        }

        if ($type === AccountBulkOperation::TYPE_CHANGE_CREATOR) {
            $creator = User::find($normalized['creator_id']);
            if (! $creator || ! in_array($creator->role, ['agent', 'sub_agent', 'admin', 'manager'], true)) {
                throw new InvalidArgumentException('نماینده انتخاب‌شده معتبر نیست.');
            }
        }

        if ($type === AccountBulkOperation::TYPE_ASSIGN_CUSTOMER) {
            $customer = User::find($normalized['customer_id']);
            if (! $customer || $customer->role !== 'customer') {
                throw new InvalidArgumentException('مشتری انتخاب‌شده معتبر نیست.');
            }
        }

        if ($type === AccountBulkOperation::TYPE_ADD_NOTE && $normalized['note'] === '') {
            throw new InvalidArgumentException('متن یادداشت خالی است.');
        }

        if (in_array($type, [AccountBulkOperation::TYPE_SET_TAGS, AccountBulkOperation::TYPE_REMOVE_TAGS], true) && $normalized['tags'] === []) {
            throw new InvalidArgumentException('حداقل یک برچسب لازم است.');
        }

        return $normalized;
    }

    /** Target scope for a selection mode. */
    public function targetQuery(array $filters, string $search, string $mode, array $ids, array $excluded = []): Builder
    {
        if ($mode === 'ids') {
            $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));

            return Accounts::query()->whereIn('accounts.id', $ids);
        }

        $query = $this->filters->apply(Accounts::query(), $filters, $search);
        $excluded = array_values(array_unique(array_filter(array_map('intval', $excluded))));

        return $excluded === [] ? $query : $query->whereNotIn('accounts.id', $excluded);
    }

    /**
     * Preflight: how many targets, which ones can not be processed and the
     * first sample rows for the confirmation dialog.
     *
     * @return array{count:int, eligible:int, ineligible:int, ineligible_sample:array<int, array{id:int, username:string, reason:string}>, payload:array, total_raw:int}
     */
    public function preview(string $type, array $payload, array $filters, string $search, string $mode, array $ids, array $excluded = []): array
    {
        $payload = $this->validatePayload($type, $payload);
        $query = $this->targetQuery($filters, $search, $mode, $ids, $excluded);
        $total = (clone $query)->count();

        if ($total === 0) {
            throw new InvalidArgumentException('هیچ اکانتی با این محدوده پیدا نشد.');
        }

        if ($total > self::MAX_TARGETS) {
            throw new InvalidArgumentException('تعداد اکانت‌های انتخاب‌شده بیش از سقف ' . number_format(self::MAX_TARGETS) . ' مورد است؛ فیلتر را محدودتر کنید.');
        }

        $group = $type === AccountBulkOperation::TYPE_CHANGE_GROUP ? Group::find($payload['group_id']) : null;
        $ineligible = [];
        $eligible = 0;

        (clone $query)->select(['accounts.id', 'accounts.username', 'accounts.service_group', 'accounts.expire_date', 'accounts.max_usage', 'accounts.archived_at', 'accounts.group_id'])
            ->orderBy('accounts.id')
            ->chunkById(self::CHUNK, function ($accounts) use (&$ineligible, &$eligible, $type, $group) {
                foreach ($accounts as $account) {
                    $reason = $this->preflightReason($type, $account, $group);
                    if ($reason === null) {
                        $eligible++;
                    } elseif (count($ineligible) < 50) {
                        $ineligible[] = ['id' => (int) $account->id, 'username' => (string) $account->username, 'reason' => $reason];
                    }
                }
            }, 'accounts.id', 'id');

        return [
            'total_raw' => $total,
            'count' => $eligible,
            'eligible' => $eligible,
            'ineligible' => $total - $eligible,
            'ineligible_sample' => $ineligible,
            'payload' => $payload,
        ];
    }

    private function preflightReason(string $type, Accounts $account, ?Group $group): ?string
    {
        return match ($type) {
            AccountBulkOperation::TYPE_CHANGE_GROUP => $group && Group::normalizeServiceGroup((string) $account->service_group) === $group->resolvedServiceGroup()
                ? null
                : 'پروتکل اکانت با پلن مقصد یکسان نیست',
            AccountBulkOperation::TYPE_RENEW => $account->group_id ? null : 'اکانت به پلن وصل نیست',
            AccountBulkOperation::TYPE_REDUCE_DAYS => $account->expire_date ? null : 'تاریخ انقضا ندارد',
            AccountBulkOperation::TYPE_REDUCE_GB => (int) $account->max_usage > 0 ? null : 'حجم اکانت نامحدود است',
            AccountBulkOperation::TYPE_ARCHIVE => $account->archived_at ? 'قبلاً آرشیو شده است' : null,
            default => null,
        };
    }

    /** Persist the confirmed batch and queue it. Items are created up-front so failures are traceable. */
    public function create(string $type, array $payload, array $filters, string $search, string $mode, array $ids, int $previewedCount, User $actor, array $excluded = []): AccountBulkOperation
    {
        $operation = AccountBulkOperation::create([
            'type' => $type,
            'payload' => $payload,
            'filters' => ['filters' => AccountFilters::normalize($filters), 'search' => trim($search)],
            'selection_mode' => $mode === 'filtered' ? 'filtered' : 'ids',
            'selection_ids' => $mode === 'ids' ? array_values(array_map('intval', $ids)) : null,
            'previewed_count' => $previewedCount,
            'status' => AccountBulkOperation::STATUS_PENDING,
            'created_by' => $actor->id,
            'confirmed_at' => now(),
        ]);

        $query = $this->targetQuery($filters, $search, $mode, $ids, $excluded);
        $now = now();
        $rows = [];

        (clone $query)->select('accounts.id')->orderBy('accounts.id')->chunkById(500, function ($accounts) use (&$rows, $operation, $now) {
            foreach ($accounts as $account) {
                $rows[] = [
                    'bulk_id' => $operation->id,
                    'account_id' => $account->id,
                    'status' => AccountBulkItem::STATUS_PENDING,
                    'attempts' => 0,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }

            if (count($rows) >= 500) {
                DB::table('account_bulk_items')->insert($rows);
                $rows = [];
            }
        }, 'accounts.id', 'id');

        if ($rows !== []) {
            DB::table('account_bulk_items')->insert($rows);
        }

        $operation->update(['previewed_count' => $operation->items()->count()]);

        AuditLog::create([
            'user_id' => $actor->id,
            'action' => 'account_bulk_created',
            'entity' => 'account_bulk',
            'entity_id' => $operation->id,
            'ip' => request()->ip(),
        ]);

        $targets = (int) $operation->previewed_count;
        $syncLimit = (int) config('accounts.bulk_sync_limit', self::SYNC_LIMIT);

        // Small batches run immediately: an admin deleting one service should
        // not depend on a queue worker being up. Big batches stay async.
        if ($targets > 0 && $targets <= $syncLimit) {
            $this->run($operation);

            return $operation->fresh();
        }

        RunAccountBulkOperation::dispatch($operation->id);

        return $operation->fresh();
    }

    /** Process every pending item. Safe to call twice: finished items are ignored. */
    public function run(AccountBulkOperation $operation): void
    {
        $operation->update([
            'status' => AccountBulkOperation::STATUS_RUNNING,
            'started_at' => $operation->started_at ?? now(),
        ]);

        $actor = $operation->created_by ? User::find($operation->created_by) : null;
        $actorName = $actor?->name ?? 'مدیر سیستم';

        try {
            $operation->items()
                ->where('status', AccountBulkItem::STATUS_PENDING)
                ->orderBy('id')
                ->chunkById(self::CHUNK, function ($items) use ($operation, $actorName) {
                    $activities = [];
                    $succeeded = 0;
                    $failed = 0;
                    $skipped = 0;

                    foreach ($items as $item) {
                        $account = Accounts::with('group')->find($item->account_id);

                        if (! $account) {
                            $item->update(['status' => AccountBulkItem::STATUS_FAILED, 'error' => 'اکانت حذف شده است.', 'processed_at' => now()]);
                            $failed++;
                            continue;
                        }

                        try {
                            $result = $this->applyOne($operation, $account);

                            if (($result['skipped'] ?? false) === true) {
                                $item->update([
                                    'status' => AccountBulkItem::STATUS_SKIPPED,
                                    'before' => $result['before'],
                                    'after' => $result['after'] ?? null,
                                    'error' => $result['reason'] ?? null,
                                    'processed_at' => now(),
                                ]);
                                $skipped++;
                                continue;
                            }

                            $item->update([
                                'status' => AccountBulkItem::STATUS_DONE,
                                'before' => $result['before'],
                                'after' => $result['after'],
                                'error' => null,
                                'processed_at' => now(),
                            ]);
                            $succeeded++;

                            $activities[] = [
                                'by' => $operation->created_by ?? 0,
                                'user_id' => $account->id,
                                'content' => 'عملیات گروهی «' . $operation->typeLabel() . '» توسط ' . $actorName . ' اجرا شد.',
                                'admin_view' => 1,
                                'agent_view' => 0,
                                'created_at' => now(),
                                'updated_at' => now(),
                            ];
                        } catch (Throwable $e) {
                            $item->update([
                                'status' => AccountBulkItem::STATUS_FAILED,
                                'error' => mb_substr($e->getMessage(), 0, 500),
                                'after' => null,
                                'processed_at' => now(),
                            ]);
                            $failed++;
                        }
                    }

                    if ($activities !== []) {
                        DB::table('users_activity')->insert($activities);
                    }

                    $operation->update([
                        'processed' => $operation->processed + $items->count(),
                        'succeeded' => $operation->succeeded + $succeeded,
                        'failed' => $operation->failed + $failed,
                        'skipped' => $operation->skipped + $skipped,
                    ]);
                });

            $operation->update([
                'status' => AccountBulkOperation::STATUS_COMPLETED,
                'finished_at' => now(),
            ]);

            AuditLog::create([
                'user_id' => $operation->created_by,
                'action' => 'account_bulk_finished',
                'entity' => 'account_bulk',
                'entity_id' => $operation->id,
                'ip' => request()->ip(),
            ]);
        } catch (Throwable $e) {
            $operation->update([
                'status' => AccountBulkOperation::STATUS_FAILED,
                'error' => mb_substr($e->getMessage(), 0, 500),
                'finished_at' => now(),
            ]);

            throw $e;
        }
    }

    /** Put failed items back in the queue and dispatch again. */
    public function retryFailed(AccountBulkOperation $operation): int
    {
        $failed = $operation->items()->where('status', AccountBulkItem::STATUS_FAILED)->count();

        if ($failed === 0) {
            return 0;
        }

        $operation->items()->where('status', AccountBulkItem::STATUS_FAILED)->update([
            'status' => AccountBulkItem::STATUS_PENDING,
            'error' => null,
            'attempts' => DB::raw('attempts + 1'),
            'processed_at' => null,
        ]);

        $operation->update([
            'status' => AccountBulkOperation::STATUS_PENDING,
            'processed' => max(0, $operation->processed - $failed),
            'failed' => 0,
            'finished_at' => null,
            'error' => null,
        ]);

        RunAccountBulkOperation::dispatch($operation->id);

        return $failed;
    }

    /**
     * Apply the operation to one account.
     *
     * @return array{before:array, after:array, skipped?:bool, reason?:string}
     */
    public function applyOne(AccountBulkOperation $operation, Accounts $account): array
    {
        $payload = $operation->payload ?? [];
        $type = $operation->type;
        $gb = AccountFilters::GB;

        $before = [
            'is_enabled' => (int) $account->is_enabled,
            'expire_date' => $account->expire_date?->toDateTimeString(),
            'max_usage' => (int) $account->max_usage,
            'group_id' => (int) $account->group_id,
            'creator' => (int) $account->creator,
            'multi_login' => (int) $account->multi_login,
            'admin_note' => $account->admin_note,
            'admin_tags' => $account->admin_tags ?? [],
            'archived_at' => $account->archived_at?->toDateTimeString(),
        ];

        switch ($type) {
            case AccountBulkOperation::TYPE_ENABLE:
            case AccountBulkOperation::TYPE_DISABLE:
                $enable = $type === AccountBulkOperation::TYPE_ENABLE;
                if ((int) $account->is_enabled === ($enable ? 1 : 0)) {
                    return ['before' => $before, 'after' => $before, 'skipped' => true, 'reason' => 'وضعیت از قبل همین بود.'];
                }
                if (! VpnManagerService::toggleAccount($account, $enable)) {
                    throw new \RuntimeException('سرور وضعیت جدید را اعمال نکرد.');
                }
                break;

            case AccountBulkOperation::TYPE_ARCHIVE:
                if ($account->archived_at) {
                    return ['before' => $before, 'after' => $before, 'skipped' => true, 'reason' => 'قبلاً آرشیو شده بود.'];
                }
                if ((int) $account->is_enabled === 1 && ! VpnManagerService::toggleAccount($account, false)) {
                    throw new \RuntimeException('غیرفعال‌سازی روی سرور ناموفق بود؛ آرشیو انجام نشد.');
                }
                $account->forceFill(['archived_at' => now(), 'is_enabled' => 0])->save();
                break;

            case AccountBulkOperation::TYPE_DELETE:
                $this->deletePermanently($account, (bool) ($payload['delete_server_config'] ?? false));
                return ['before' => $before, 'after' => ['deleted' => true]];

            case AccountBulkOperation::TYPE_ADD_DAYS:
            case AccountBulkOperation::TYPE_REDUCE_DAYS:
                $days = (int) round((float) ($payload['amount'] ?? 0));
                $current = $account->expire_date ? CarbonImmutable::parse($account->expire_date) : CarbonImmutable::now();

                if ($type === AccountBulkOperation::TYPE_REDUCE_DAYS && ! $account->expire_date) {
                    return ['before' => $before, 'after' => $before, 'skipped' => true, 'reason' => 'تاریخ انقضا ندارد.'];
                }

                $newExpire = $type === AccountBulkOperation::TYPE_ADD_DAYS ? $current->addDays($days) : $current->subDays($days);
                $account->forceFill([
                    'expire_date' => $newExpire,
                    'expired' => $newExpire->isPast() ? 1 : 0,
                ])->save();
                break;

            case AccountBulkOperation::TYPE_SET_EXPIRE:
                $date = AccountFilters::parseDate((string) ($payload['date'] ?? ''), true);
                if (! $date) {
                    throw new \RuntimeException('تاریخ انقضای ذخیره‌شده معتبر نیست.');
                }
                $account->forceFill(['expire_date' => $date, 'expired' => $date->isPast() ? 1 : 0])->save();
                break;

            case AccountBulkOperation::TYPE_RENEW:
                if (! $account->group) {
                    return ['before' => $before, 'after' => $before, 'skipped' => true, 'reason' => 'پلن اکانت یافت نشد.'];
                }
                app(ExpirationPolicy::class)->apply($account, $account->group, false);
                $account->is_enabled = 1;
                $account->save();
                break;

            case AccountBulkOperation::TYPE_ADD_GB:
            case AccountBulkOperation::TYPE_REDUCE_GB:
            case AccountBulkOperation::TYPE_SET_MAX_GB:
                $bytes = (int) round(((float) ($payload['amount'] ?? 0)) * $gb);

                if ($type === AccountBulkOperation::TYPE_ADD_GB) {
                    $account->max_usage = (int) $account->max_usage + $bytes;
                } elseif ($type === AccountBulkOperation::TYPE_REDUCE_GB) {
                    if ((int) $account->max_usage <= 0) {
                        return ['before' => $before, 'after' => $before, 'skipped' => true, 'reason' => 'حجم اکانت نامحدود است.'];
                    }
                    $account->max_usage = max(0, (int) $account->max_usage - $bytes);
                } else {
                    $account->max_usage = max(0, $bytes);
                }
                $account->save();
                break;

            case AccountBulkOperation::TYPE_CHANGE_GROUP:
                $group = Group::find($payload['group_id'] ?? 0);
                if (! $group || (int) $group->is_enabled !== 1) {
                    throw new \RuntimeException('پلن مقصد معتبر نیست.');
                }
                $protocol = $group->resolvedServiceGroup();
                if (Group::normalizeServiceGroup((string) $account->service_group) !== $protocol) {
                    return ['before' => $before, 'after' => $before, 'skipped' => true, 'reason' => 'پروتکل اکانت با پلن مقصد یکسان نیست.'];
                }
                $account->forceFill(['group_id' => $group->id, 'service_group' => $protocol])->save();
                break;

            case AccountBulkOperation::TYPE_CHANGE_CREATOR:
                $account->forceFill(['creator' => (int) ($payload['creator_id'] ?? 0)])->save();
                break;

            case AccountBulkOperation::TYPE_ASSIGN_CUSTOMER:
                $customerId = (int) ($payload['customer_id'] ?? 0);
                $current = $account->users()->pluck('users.id')->map(fn ($id) => (int) $id)->all();
                $before['customer'] = $current[0] ?? null;

                if ($current === [$customerId]) {
                    return ['before' => $before, 'after' => $before, 'skipped' => true, 'reason' => 'از قبل به همین مشتری وصل است.'];
                }

                $account->users()->sync([$customerId]);
                break;

            case AccountBulkOperation::TYPE_ADD_NOTE:
                $note = (string) ($payload['note'] ?? '');
                $account->forceFill(['admin_note' => trim(((string) $account->admin_note) . "
" . $note)])->save();
                break;

            case AccountBulkOperation::TYPE_SET_TAGS:
            case AccountBulkOperation::TYPE_REMOVE_TAGS:
                $current = is_array($account->admin_tags) ? $account->admin_tags : [];
                $tags = array_values(array_filter(array_map('strval', $payload['tags'] ?? [])));
                $account->forceFill([
                    'admin_tags' => $type === AccountBulkOperation::TYPE_SET_TAGS
                        ? array_values(array_unique(array_merge($current, $tags)))
                        : array_values(array_diff($current, $tags)),
                ])->save();
                break;

            default:
                throw new \RuntimeException('نوع عملیات پشتیبانی نمی‌شود.');
        }

        $account->refresh();

        if ($type === AccountBulkOperation::TYPE_ASSIGN_CUSTOMER) {
            $before['customer'] = $before['customer'] ?? null;
        }

        return [
            'before' => $before,
            'after' => [
                'is_enabled' => (int) $account->is_enabled,
                'expire_date' => $account->expire_date?->toDateTimeString(),
                'max_usage' => (int) $account->max_usage,
                'group_id' => (int) $account->group_id,
                'creator' => (int) $account->creator,
                'multi_login' => (int) $account->multi_login,
                'admin_note' => $account->admin_note,
                'admin_tags' => $account->admin_tags ?? [],
                'archived_at' => $account->archived_at?->toDateTimeString(),
                'customer' => $type === AccountBulkOperation::TYPE_ASSIGN_CUSTOMER
                    ? (int) $account->users()->value('users.id')
                    : null,
            ],
        ];
    }

    /**
     * Delete one service for good. Shared by the bulk job and the single-row
     * action so both clean up the pivot, WireGuard rows and (optionally) the
     * server-side peer in exactly the same way. Customer logins are never
     * deleted here.
     */
    public function deletePermanently(Accounts $account, bool $deleteServerConfig = false): void
    {
        if ($deleteServerConfig) {
            if ($account->service_group === 'wireguard' && class_exists(\App\Models\WireGuardUsers::class)) {
                $configs = \App\Models\WireGuardUsers::where('user_id', $account->id)->get();
                foreach ($configs as $config) {
                    $server = \App\Models\Nas::find($config->server_id);
                    if (! $server) {
                        continue;
                    }
                    try {
                        (new \App\Services\WireguardService($server))->removeClient($config->public_key);
                    } catch (Throwable $e) {
                        throw new \RuntimeException('حذف کانفیگ از سرور ' . $server->name . ' ناموفق بود: ' . $e->getMessage());
                    }
                }
            }

            if ($account->service_group === 'v2ray' && class_exists(\App\Modules\V2ray\Services\Provisioner::class)) {
                $provisioner = app(\App\Modules\V2ray\Services\Provisioner::class);
                if (method_exists($provisioner, 'deprovision')) {
                    $provisioner->deprovision($account);
                }
            }
        }

        if (\Illuminate\Support\Facades\Schema::hasTable('user_accounts')) {
            DB::table('user_accounts')->where('account_id', $account->id)->delete();
        }

        if (class_exists(\App\Models\WireGuardUsers::class) && \Illuminate\Support\Facades\Schema::hasTable('wireguard_users')) {
            \App\Models\WireGuardUsers::where('user_id', $account->id)->delete();
        }

        $account->delete();
    }
}
