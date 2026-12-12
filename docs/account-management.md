# Enterprise account management (admin)

The admin **Accounts** page (`/admin/accounts/list`, Livewire `App\Livewire\Admin\AccountManager`) is the
operational cockpit for every VPN service on the platform. This document records what existed, what was
added, and the limits that are deliberately not faked.

## 1. What already existed

- One Livewire table with six client-ish filters (status/group/creator/date) computed in the component.
- Inline create/edit modal with protocol-locked editing, per-row toggle and a 9-action bulk dropdown that
  ran synchronously with `Accounts::whereIn(...)->update()` (no per-account result, no audit, no progress).
- One row per account, no mobile layout, no saved views, no column customisation, no export.
- Protocol/plan helpers (`Group::normalizeServiceGroup()`, `planType()`), server catalogue (`nas`),
  RADIUS accounting (`radacct`), reconciliation module and the V2Ray bulk-operation pattern
  (`XuiBulkOperation` + `RunXuiBulkOperation`) already existed and are reused here.

## 2. Data model touched

New tables (migration `2026_12_12_000001_create_account_management_tables`):

| table | purpose |
| --- | --- |
| `account_bulk_operations` | one row per confirmed batch: type, payload, filter snapshot, selection mode, target count, counters, status, actor, timings, error |
| `account_bulk_items` | one row per target: before/after JSON, status (`pending`/`done`/`failed`/`skipped`), error, attempts, processed_at |
| `account_saved_views` | named filter/layout snapshots per manager, one default per user |
| `account_table_settings` | per-manager column visibility, column order, page size, hidden cards |

Additive columns on `accounts` (guarded, only when the columns are missing): `admin_note` (text) and
`admin_tags` (JSON). Both are optional and power the note/tag filters and the two metadata bulk actions.

Ownership notes: `accounts.creator` holds the seller (agent/sub-agent/admin) in legacy rows and the
customer in newly provisioned rows, while `user_accounts` holds the authoritative customer link. Bulk
actions never rewrite that inconsistency; the filter `agent` uses `AccountAccessService::applyVisibleToReseller()`
so "accounts of agent X" always means the same set as the reseller panel.

## 3. Server-side filter engine

`App\Services\Accounts\AccountFilters` is the single source of truth. The table, stat cards, saved views,
CSV export and "select all filtered" all call `apply()`.

Supported keys (chips are generated from the same list):

- `status`: active, disabled, expired, blocked, pending (never activated), quota (limit exhausted), review
  (open reconciliation issue), archived, deleted
- `protocols[]`: WireGuard, L2TP, OpenVPN, V2Ray — legacy aliases (`wg`, `l2tp`, `radius`, `xray`, `ovpn`) are matched too
- `plan_type`: volume / unlimited / timed (through the linked `groups` row)
- `servers[]`: WireGuard `wg_server_id` plus V2Ray `xui_clients.server_id`
- `server_location`: `nas.server_location`
- `agent`: numeric id (reseller network), `none` (no reseller), `direct` (admin/manager owned)
- `created_from/to`, `expire_from/to`, `renew_from/to`: Jalali input (`1404/01/01`), parsed to Gregorian
- `traffic`: remaining, exhausted, over50/80/90/full, unlimited, plus `usage_min`/`usage_max` in GB
- `connection`: online, offline, connected in the last 24h, inactive for 7/30 days, multi-session, over the
  per-account concurrent limit (correlated `radacct` subqueries; `acctupdatetime` is optional)
- `has_note`, `tags[]`, `archived`

Search covers username, customer name, phone, e-mail, numeric id/`v2ray_id`, agent name, WireGuard server
name and V2Ray server name. Archived rows are hidden from the working list unless asked for; deleted rows
are only visible through `status=deleted`.

## 4. Statistics

`App\Services\Accounts\AccountStats` returns one aggregate query (conditional sums) for total / active /
disabled / expired / quota / archived plus a count for open reconciliation issues. Counters honour every
active filter **except the status dimension**, so clicking one card does not zero the others. Cards are
clickable filters and can be hidden per manager.

## 5. Bulk operations

`App\Services\Accounts\AccountBulkService` + `App\Jobs\RunAccountBulkOperation`.

1. The UI opens the batch panel only for a non-empty selection.
2. `preview()` validates the payload, resolves the target scope (`ids` or the stored filter snapshot minus
   explicit exclusions), caps at 20,000 rows and produces an eligibility report with reasons.
3. `create()` persists the operation, the filter snapshot, one item per target, an `audit_logs` row and
   dispatches the job. `previewed_count` is refreshed from the created items.
4. `run()` processes items in chunks of 200 inside the queue worker: each item is applied in isolation,
   before/after is stored, a `users_activity` row is appended for the account history, and counters are
   updated after every chunk (the progress modal polls `/livewire/update`).
5. `retryFailed()` re-queues only failed items (attempts incremented) and keeps the same operation id.
6. Destructive types require an additional confirmation (`wire:confirm`) and `delete` is admin-only.

Available types: enable, disable, archive, permanent delete (admin only, optional WireGuard/V2Ray server
cleanup), add/reduce days, set expiry (Jalali), policy renewal (uses `ExpirationPolicy`, no wallet charge),
add/reduce/set volume, change plan (only when the protocol of the destination plan matches), change owner,
append admin note, add tags, remove tags. Every type reports skipped rows with a reason instead of failing.

Hard limits: 20,000 targets per batch, 200 items per chunk, queue timeout 3,600s. A batch is **not** a DB
transaction: one failing account never rolls back the successful ones.

## 6. Permissions

| gate | who |
| --- | --- |
| `accounts.manage` | active admin or manager |
| `accounts.export` | active admin or manager |
| `accounts.bulk.delete` | active admin only |

The component authorises in `mount()`, in `render()`, in `exportCsv()` and again before a destructive batch.

## 7. UI

- Header: title, real counts, create/export/columns/saved views/history actions.
- Seven clickable stat cards (horizontally scrollable on mobile) with a per-manager visibility menu.
- Debounced search (Enter refreshes immediately), advanced filter drawer (full-screen on mobile, side panel
  on desktop) with Jalali date pickers, server checkbox list and tag input.
- Active filters as removable chips + "clear all".
- Desktop table: server-side sort, pagination, page-size (10/25/50/100/200), selectable + reorderable columns
  persisted per manager, expandable row (email, first login, live sessions, admin note), copy username,
  usage progress bar (unlimited is never rendered as 0%/100%), empty and loading states.
- Mobile: card list with large checkboxes, status/protocol badges, server, traffic bar, expiry, online dot,
  expandable details and quick actions; no horizontal scrolling.
- Sticky bulk bar with selection count, "select all N filtered results", invert page, clear, quick
  enable/disable and the full batch panel. In *all filtered* mode individual rows can still be excluded.
- Drawers: filters, columns, saved views, operation history, account details (service/customer/agent/
  server/traffic/sessions/renewals/activity/open reconciliation issue). Sticky progress modal with
  success/failure/skipped counters and a retry button.
- RTL, Persian digits via `App\Support\PersianNumber`, Jalali dates, Tailwind/#{zinc/brand palette of the panel,
  `wire:loading` skeletons and accessible labels.

## 8. CSV export

`App\Services\Accounts\AccountExporter` streams rows (500 at a time) for the current filters and sort.
Columns: ID, username, customer, phone, protocol, plan, status, server, agent, total GB, used GB, expiry,
created. Passwords, private keys and tokens are never exported. Empty results and exports above 50,000 rows
are refused with a clear message.

## 9. Tests

`tests/Feature/AdminAccountManagementTest.php`: real counters vs pagination, search over every field,
combined filters, server-side sorting, batch execution with items + audit, "select all filtered", single
row exclusion from that selection, isolated failure + retry, saved view restore, column persistence, CSV
without secrets, admin-only delete, archived scope, full route render, migration idempotency and a
10,000-account render (server-side pagination only).

## 10. Deliberate limits

- No dedicated-IP column/filter: the schema has no per-account IP (only `radacct.framedipaddress` sessions).
  SSTP is not offered because no protocol handler exists.
- Protocol migration is not a bulk action: it needs a new service provision and is only available from the
  renewal page. Server migration likewise.
- Scheduled bulk actions, arbitrary AND/OR filter groups and before/after snapshot comparisons are not part
  of this iteration; saved views cover the AND composition.
- Server-side reconciliation (mismatch detection/fixing) stays in the dedicated Reconciliation Center; the
  account list only surfaces "needs review" and links out.
- Deletion never removes the customer login; it removes the service, its pivot row and (optionally) the
  server-side peer/config.

## 11. Files

- `database/migrations/2026_12_12_000001_create_account_management_tables.php`
- `app/Models/AccountBulkOperation.php`, `AccountBulkItem.php`, `AccountSavedView.php`, `AccountTableSetting.php`
- `app/Services/Accounts/AccountFilters.php`, `AccountStats.php`, `AccountBulkService.php`, `AccountExporter.php`
- `app/Jobs/RunAccountBulkOperation.php`
- `app/Livewire/Admin/AccountManager.php`
- `resources/views/livewire/admin/account-manager.blade.php`
- `resources/views/livewire/admin/partials/account-filters.blade.php`, `account-bulk.blade.php`
- `app/Providers/AppServiceProvider.php` (gates), `app/Models/Accounts.php` (tags cast + relations)
- `tests/Feature/AdminAccountManagementTest.php`\n
## 12. Searchable select boxes

Long option lists (status, plan type, agent, connection, traffic, server location inside the filter panel;
bulk type, destination plan and destination agent inside the bulk panel) use the shared
`resources/views/components/ui/searchable-select.blade.php` component instead of a native select:

- a button that shows the current label, a popover with a search field, a clear row and the filtered options;
- options are filtered client-side (the lists are small enough), the popup is fixed-positioned so it is never
  clipped by the scrollable dialog, and it opens upwards when there is no space below;
- the value is bound with `@entangle(...).live`, so server-side resets (clear filters, saved view) also reset
  the visible label. Two-option toggles (note / archive) stay native on purpose.

The bulk customer picker is different by design: customers are thousands, so the search runs server-side
(top 10 matches on name, phone or e-mail) and a single click selects the customer.

## 13. Accounts without a customer

Some services exist in `accounts` but have no row in `user_accounts` (legacy imports, deleted customers,
manual inserts). They are first-class in the module now:

- a cyan **بدون مشتری** stat card and a `customer_link` filter (`linked` / `unlinked`) with its chip;
- the customer column and the mobile card show a **بدون مشتری** badge (from one `withCount('users')` query,
  never N+1);
- the details drawer lists the linked customers or explains how to fix the account;
- the new bulk action `assign_customer` (**اتصال به مشتری**) synchronises the `user_accounts` row with a
  server-searched customer; already-linked rows are reported as skipped instead of rewritten silently.

The `assign_customer` type is included in the preflight/audit/retry pipeline like every other action.

## 14. Permanent single-account deletion

Besides the bulk `delete` type, the table row and the details drawer expose a **حذف دائمی** action:

- administrators **and managers** (`accounts.bulk.delete`, the panel owner usually signs in with the manager role) see the trash button / danger zone;
- a browser confirmation is required (`wire:confirm`), and the drawer offers an explicit
  "delete server config too" checkbox (WireGuard peer / V2Ray client cleanup, best effort);
- both paths share `AccountBulkService::deletePermanently()`, so the pivot row, WireGuard rows and the
  account are removed consistently;
- the customer login, wallet and financial history are **never** deleted;
- the action writes a `users_activity` entry and an `audit_logs` row (`action=account_deleted`).

## 15. Overlay geometry (RTL)

All page-level dialogs use `.admin-layer` (see `resources/css/admin-sidebar.css`). The layer spans the
viewport and, from 1024px up, offsets its **inline-start** edge by `--admin-nav-width` (268px, 76px when
collapsed). In RTL inline-start is the physical **right** edge where the sidebar lives, so overlays stay
inside the content container instead of covering or hiding behind the navigation (sidebar z-index is 80).
`.admin-content-bottom` uses the same offset for the sticky bulk bar.

## 16. Execution mode: inline for small batches, run-now for stuck operations

`config/accounts.php` (`ACCOUNT_BULK_SYNC_LIMIT`, default 25) decides how a confirmed batch is executed:

- **≤ 25 targets** run inside the same request. A "delete one account" or a small enable/disable therefore
  finishes immediately, writes the per-account `users_activity` rows and the `account_bulk_finished` audit
  row, and the success flash reports the counters. This is the recommended behaviour when no queue worker
  runs on the machine.
- **larger batches** are pushed to the queue (database driver in this deployment) and need
  `php artisan queue:work`. The progress modal says so explicitly and exposes an **اجرای فوری** button that
  executes the pending batch in the current request.
- the history drawer lists pending/running batches with the same **اجرای فوری** button, so an operation that
  was queued before the worker was started can still be completed.

Every executed batch records: `account_bulk_created` + `account_bulk_finished` in `audit_logs`, one
`users_activity` row per processed account (visible in the admin activity log), and the before/after snapshot
per item in `account_bulk_items`.
