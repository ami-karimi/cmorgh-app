# Bank payments: workflow and deployment

## Correctness rules

- Wallet ledger (`financial.price`) and requested amount are **toman**.
- Payable amount, unique offset, bank deposits and bank balance are **rial**. The UI divides these rial fields by ten once.
- Successful automatic/manual matches credit the wallet and mark the request `completed` **in the same DB transaction**. There is no second approval click after matching.
- Manual approval can credit a pending/legacy paid request without an SMS, after admin confirmation. It is a privileged action, not evidence of a bank transfer.
- `processed` means a message was examined, not necessarily consumed. A `matchedRequest` relation means it was consumed. Checked/unmatched messages remain available for manual match or retry.
- Matching checks the exact payable amount and bank timestamp against the request payment window. SMS minute precision allows the first minute of the request. Old transfers must not settle a reused amount. A deposit made in time can settle after the deadline if the request remains pending.
- Rejected/completed/expired requests cannot be credited by matching. Cancel/timeout must not overwrite an already committed successful payment.
- Request/message locks, active-amount uniqueness and unique ledger request IDs prevent repeated credit. Legacy completed requests are never recredited or automatically backfilled into the ledger.
- SMS format supported: `حساب123 واریز100,120 مانده200,000 05/06/12-09:57`, optional spaces/colon, Persian or Arabic digits, two/four-digit Jalali year and optional seconds. Amounts default to rial unless explicitly labelled toman. Missing/invalid dates and withdrawal-only messages are rejected, never substituted with today's date.
- Matching does not prove the payer's identity: the SMS format has no payer identifier. The secure forwarder must send only genuine bank deposits to the intended account(s). Other bank SMS formats require fixtures and explicit parser support.

## Orders, promotions and customer wallets

The extension in `docs/PROMOTIONS_AND_ORDER_PAYMENTS.md` adds customer topups, coupon/plan campaigns, recharge bonuses and direct SMS-confirmed order payment. Order payments also capture the exact order price and dispatch fulfillment after commit; they never receive topup bonuses. New requests use an explicitly configured destination account. Follow that document for the additional migration and worker requirements.

## Deploy safely

This change has NOT run migrations or payments against the application DB.

1. Back up `topup_requests`, `bank_messages`, `financial`, `audit_logs`. Deploy PHP/views/config and the new migration together in a controlled maintenance window; pause payment workers during schema changes.
2. Confirm that `audit_logs` exists before processing payments. If absent, the original `2026_09_04_111346_create_audit_logs_table.php` migration must also be deployed and run; do not disable auditing to work around a missing table. Check existing active amount collisions before the new uniqueness index:
   ```sql
   SELECT payable_amount, COUNT(*) AS count
   FROM topup_requests WHERE status IN ('pending', 'paid')
   GROUP BY payable_amount HAVING COUNT(*) > 1;
   ```
   Resolve collisions through an operator-reviewed process, not automatic deletion. The migration removes the old `(payable_amount,status)` uniqueness, which incorrectly blocks terminal amount reuse. It preserves existing rows and status strings.
3. Run only the new migration if other legacy migrations are not safe for this installation:
   ```sh
   php artisan migrate --path=database/migrations/2026_11_12_000001_complete_bank_payment_workflow.php --force
   ```
   It adds matching/rejection/settlement metadata, a nullable unique ledger request ID, an SMS fingerprint, and an active-only generated unique amount column. Existing historical financial rows remain unchanged. Validate this migration on a staging copy of your MySQL/MariaDB version before production; automated tests use SQLite.
4. Set a long random **BANK_MESSAGE_WEBHOOK_TOKEN** in the server environment AND the trusted SMS forwarder. Do not commit or put it in a URL. Send:
   ```http
   POST /api/message
   Authorization: Bearer <secret>
   Content-Type: application/json

   {"message":"<original bank SMS>"}
   ```
   `X-Bank-Token` is also supported. Missing configuration returns 503, wrong token 401, malformed SMS 422, duplicate 409. This is intentionally incompatible with the old unauthenticated endpoint. TLS is required.
5. Rebuild config/view caches through the site's normal deployment process. Restart queue workers after deployment. The existing scheduler runs `bank:sync-payment` every minute with overlap protection. Ensure the server cron actually runs `php artisan schedule:run` each minute. The webhook dispatches processing after response; the scheduled command provides periodic fallback.
6. IMPORTANT: `php artisan bank:sync-payment` and the admin **process new messages** button perform real wallet credits. Do not run them just as health checks. Review pending messages before first live processing.
7. Log in as manager/admin; test with a controlled real deposit: amount display, SMS receipt, exactly one ledger credit, completed status, audit history and rejection/retry errors. Test the SMS forwarder token before relying on automatic credit.

## Tests

```sh
php artisan test --compact --filter='BankPaymentsTest|AgentAccountCreateTest|UiPresentationTest'
```

All payment fixtures use in-memory SQLite; they do not touch production wallets or bank APIs. Tests cover schema up/down, manual/automatic settlement, duplicate prevention, amount/time checks, raw SMS parsing, token validation, manual candidates, rejection/audit, retry, filters/pagination and stale agent polling. SQLite tests verify uniqueness and repeat-call safety, not a simultaneous MySQL multi-worker stress test; staging concurrency testing remains required before rollout.
