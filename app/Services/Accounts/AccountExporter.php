<?php

namespace App\Services\Accounts;

use App\Models\Accounts;
use App\Models\Group;

/**
 * Streaming CSV export for the account table.
 *
 * Rows are generated in chunks so a filtered export of tens of thousands of
 * accounts never loads everything into memory, and no secret (password,
 * private key) is ever written to the file.
 */
class AccountExporter
{
    public const MAX_ROWS = 50000;

    public function headers(): array
    {
        return ['ID', 'Username', 'Customer', 'Phone', 'Protocol', 'Plan', 'Status', 'Server', 'Agent', 'Total GB', 'Used GB', 'Expire', 'Created'];
    }

    public function count(array $filters, string $search = ''): int
    {
        return app(AccountFilters::class)->apply(Accounts::query(), $filters, $search)->count();
    }

    /** @return \Generator<int, array<int, mixed>> */
    public function rows(array $filters, string $search = '', string $sort = 'id', string $direction = 'desc'): \Generator
    {
        $query = app(AccountFilters::class)->apply(Accounts::query(), $filters, $search);
        app(AccountFilters::class)->sort($query, $sort, $direction);

        $query->with(['group:id,name', 'creatorUser:id,name', 'wgServer:id,name'])
            ->select(['id', 'username', 'name', 'phonenumber', 'service_group', 'group_id', 'is_enabled', 'expired', 'expire_date', 'archived_at', 'deleted_at', 'wg_server_id', 'creator', 'max_usage', 'usage', 'created_at']);

        foreach ($query->lazy(500) as $row) {
            yield [
                $row->id,
                $row->username,
                $row->name,
                $row->phonenumber,
                Group::normalizeServiceGroup((string) $row->service_group),
                $row->group?->name,
                AccountFilters::statusLabel($row),
                $row->wgServer?->name,
                $row->creatorUser?->name,
                $row->max_usage > 0 ? round($row->max_usage / AccountFilters::GB, 2) : 'unlimited',
                round((int) $row->usage / AccountFilters::GB, 2),
                $row->expire_date,
                $row->created_at,
            ];
        }
    }
}
