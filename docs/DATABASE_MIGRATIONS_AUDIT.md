# Database & migration audit (production dump)

Date: 2026-12-06
Database audited: `arta_new` (local import of the live production database)
Reference schema: a full `php artisan migrate` run on an empty MySQL database

## Starting point

* The dump contains **84 tables** and `migrations` exists but has **0 rows**: no Laravel
  migration was ever recorded as applied.
* 24 tables exist only in the dump (legacy tables such as `wireguard_users`, `shop_orders`,
  `jobs_data`, ...). Of those, only `wireguard_users` is referenced by the application code,
  so it is now created by a migration for fresh installs.
* Running `migrate` on the dump used to fail on the first `Schema::create` of an existing
  table (announcements, tutorials, cache, jobs, personal access tokens, system health,
  topups, bank messages, audit logs, promotions, notifications, DNS, downloads, support,
  backups, storage columns).

## What the audit found

Missing when compared with the schema the code expects:

| Object | Problem |
| --- | --- |
| `accounts.public_token` | missing (used by /sub links) |
| `tutorials.attachment` | missing |
| `telegram_panel_login_tokens` | missing table |
| `users_last`, `accounts_back` | missing tables (used by ManagerList / WelcomeController) |
| `wireguard_users` | exists in production but no migration creates it |
| `topup_requests.user_id` | foreign key missing |
| `support_tickets.order_id` | foreign key missing, type did not match `store_orders.id` |

Broken objects in the dump:

* `personal_access_tokens.id` was `BIGINT NOT NULL` with **no AUTO_INCREMENT and no primary
  key** — Sanctum could not insert a token.
* `password_reset_tokens` had **no primary key**.
* `mobile_tokens` had **4 duplicated tokens** (identical rows for the same user).
* `users.discount_percent` was `DECIMAL(5,0)` while the UI accepts fractional percentages.
* `agent_bank_accounts.card_number` was `VARCHAR(20)`; crypto wallet addresses are stored there.

Missing indexes (impacts query performance and duplicate protection):

`users(phone)`, `users(creator)`, `users(telegram_id unique)`, `accounts(creator)`,
`accounts(group_id)`, `accounts(expire_date)`, `accounts(username)`,
`accounts(telegram_id unique)`, `financial(for, approved)`, `store_orders(agent_id, user_id,
status)`, `users_activity(user_id)`, `radcheck(username)`, `radpostauth(username)`,
`mobile_tokens(token unique, user_id)`, `agent_hidden_groups(agent_id, group_id unique)`,
`agent_plan_prices(agent_id, group_id unique)`, `user_accounts(user_id, account_id, unique)`.

## Changes made

1. **All existing migrations are idempotent.** Every `Schema::create` is wrapped in
   `Schema::hasTable(...)`; every column add checks `Schema::hasColumn(...)`; every index
   checks the existing indexes through `Schema::getIndexes()`. Running them against a
   database that already has the objects is a no-op.
2. **New reconciliation migration**
   `2026_12_06_000016_reconcile_production_schema.php` fixes what the older migrations never
   handled: the broken `personal_access_tokens` / `password_reset_tokens` keys, the missing
   unique indexes, the `discount_percent` / `card_number` types, the missing foreign keys,
   the `wireguard_users` legacy table, and the duplicate mobile-token cleanup.
3. **No destructive schema change.** Nothing is dropped. The only row-level changes are:
   * backfill of `accounts.public_token` where it is empty,
   * removal of 4 exact duplicate `mobile_tokens` rows (kept the oldest of each pair),
   * `nas.server_type` normalisation for WireGuard servers (already part of the existing
     migration 000012).
4. Migrations that query `information_schema` now only do so on MySQL, so a SQLite
   installation/CI is not broken.

## Verification performed

| Scenario | Result |
| --- | --- |
| Empty MySQL database, full install | 35/35 migrations OK |
| Copy of `arta_new` schema, upgrade | 35/35 OK |
| Copy of `arta_new` **with all data**, upgrade | 35/35 OK |
| `migrations` truncated, everything re-run | 35/35 OK (proves idempotency) |

After the upgrade the live copy differs from a fresh install only by legacy columns/tables
unused by the application, signed vs unsigned integer widths of legacy tables, and
`users.role` containing the extra legacy value `user`. None of these affect the code.

Feature test baseline is unaffected (7 environment-related failures caused by the sandbox
being unable to write to `public/configs` and upload temp folders; 158 tests pass).

## Edge case: index name already taken

Some installations already contain an index with the same name as one added by the
migrations, but on different columns (e.g. `radpostauth_username_id_index` on `(id)`).
MySQL/MariaDB then fails with `1061 Duplicate key name`, which used to abort the deploy.

The index helpers in `000010`, `000013` and `000016` now inspect both the indexed columns
and the existing index names. If a name is taken by a different column set, the new index is
created with an `_alt` suffix; index-only failures are logged instead of aborting the
migration. Re-running the failed migration is safe and skips indexes it already created.

## Production rollout

```bash
# 1. backup (always)
mysqldump -u USER -p DBNAME > backup_$(date +%F_%H%M).sql

# 2. apply
php artisan migrate --force

# 3. verify
php artisan migrate:status
```

Notes:

* The migration set is additive; it is safe to re-run after a partial failure.
* Run it in a maintenance window anyway: the backfill on `accounts` touches one row per
  account without `public_token` (2.8k rows in the current dump, chunked by 500).
* If the production `migrations` table already has rows, Laravel skips those migrations;
  the guarded code makes that harmless.
* If `topup_requests` or `support_tickets` contain orphan rows, the corresponding foreign
  key is skipped with a warning in `laravel.log` instead of failing the deployment.
