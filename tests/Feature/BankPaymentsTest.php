<?php

namespace Tests\Feature;

use App\Livewire\Admin\ManageCharges;
use App\Models\AuditLog;
use App\Models\BankMessage;
use App\Models\Financial;
use App\Models\TopupRequest;
use App\Models\User;
use App\Services\BankMessageService;
use App\Services\BankPaymentService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Morilog\Jalali\Jalalian;
use Tests\TestCase;

class BankPaymentsTest extends TestCase
{
    private User $admin;
    private User $agent;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        $this->freezeTime();
        Schema::create('users', function (Blueprint $t) {
            $t->id(); $t->string('name'); $t->string('role');
            $t->string('phone')->nullable(); $t->timestamps();
        });
        Schema::create('financial', function (Blueprint $t) {
            $t->id(); $t->integer('creator'); $t->integer('for'); $t->integer('price');
            $t->string('type'); $t->boolean('approved'); $t->string('description')->nullable(); $t->timestamps();
        });
        foreach (['091034_create_topup_requests_table', '092154_create_bank_messages_table', '111346_create_audit_logs_table'] as $file) {
            (require database_path('migrations/2026_09_04_'.$file.'.php'))->up();
        }
        (require database_path('migrations/2026_11_12_000001_complete_bank_payment_workflow.php'))->up();
        $this->admin = User::create(['name' => 'مدیر تست', 'role' => 'manager']);
        $this->agent = User::create(['name' => 'نماینده تست', 'role' => 'agent', 'phone' => '09120000000']);
        $this->actingAs($this->admin);
    }

    private function request(array $data = []): TopupRequest
    {
        return TopupRequest::create(array_merge([
            'user_id' => $this->agent->id, 'requested_amount' => 10000,
            'unique_amount' => 120, 'payable_amount' => 100120,
            'status' => 'pending', 'expires_at' => now()->addMinutes(20),
        ], $data));
    }

    private function message(array $data = []): BankMessage
    {
        return BankMessage::create(array_merge([
            'account_number' => '12345678', 'deposit_amount' => 100120,
            'balance' => 0, 'transaction_datetime' => now(), 'processed' => false,
        ], $data));
    }

    private function payments(): BankPaymentService { return app(BankPaymentService::class); }

    public function test_manual_match_credits_ledger_and_records_audit_without_balance_column(): void
    {
        $r = $this->request(); $m = $this->message(['processed' => true]);
        $this->payments()->match($r->id, $m->id);
        $this->assertSame('completed', $r->fresh()->status);
        $this->assertSame('manual', $r->fresh()->match_type);
        $this->assertNotNull($r->fresh()->matched_at);
        $this->assertSame(10000, $this->agent->fresh()->balance);
        $this->assertSame($r->id, (int) Financial::first()->top_up_request_id);
        $this->assertSame('manual_match', AuditLog::first()->action);
    }

    public function test_repeated_automatic_job_or_manual_approval_cannot_double_credit(): void
    {
        $r = $this->request(); $m = $this->message();
        $this->assertTrue($this->payments()->processMessage($m->id));
        $this->assertFalse($this->payments()->processMessage($m->id));
        try { $this->payments()->approve($r->id); $this->fail('Duplicate approval accepted'); }
        catch (ValidationException) {}
        $this->assertSame(1, Financial::count());
        $this->assertSame('automatic', $r->fresh()->match_type);
    }

    public function test_completed_legacy_request_is_never_credited_again(): void
    {
        $r = $this->request(['status' => 'completed']);
        Livewire::test(ManageCharges::class)->call('approve', $r->id)->assertHasErrors('operation');
        $this->assertSame(0, Financial::count());
    }

    public function test_amount_mismatch_rolls_back_everything(): void
    {
        $r = $this->request(); $m = $this->message(['deposit_amount' => 42]);
        try { $this->payments()->match($r->id, $m->id); $this->fail('Mismatch accepted'); }
        catch (ValidationException) {}
        $this->assertNull($r->fresh()->matched_bank_message_id);
        $this->assertFalse($m->fresh()->processed);
        $this->assertSame(0, Financial::count());
    }

    public function test_old_message_cannot_match_reused_amount(): void
    {
        $r = $this->request(); $m = $this->message(['transaction_datetime' => now()->subDay()]);
        $this->assertFalse($this->payments()->processMessage($m->id));
        $this->assertSame(0, Financial::count());
        $this->assertNotNull($m->fresh()->processing_error);
    }

    public function test_on_time_deposit_can_be_processed_after_deadline_if_request_is_still_pending(): void
    {
        $r = $this->request(); $m = $this->message();
        $this->travel(30)->minutes();
        $this->assertTrue($this->payments()->processMessage($m->id));
        $this->assertSame('completed', $r->fresh()->status);
    }

    public function test_rejected_request_cannot_be_matched(): void
    {
        $r = $this->request(); $m = $this->message();
        $this->payments()->reject($r->id, 'فیش نامعتبر');
        try { $this->payments()->match($r->id, $m->id); $this->fail('Rejected request accepted'); }
        catch (ValidationException) {}
        $this->assertSame('فیش نامعتبر', $r->fresh()->rejection_reason);
        $this->assertSame(0, Financial::count());
    }

    public function test_manual_modal_includes_checked_but_unused_messages_and_settles_payment(): void
    {
        $r = $this->request(); $m = $this->message(['processed' => true]);
        Livewire::test(ManageCharges::class)->call('openMatchModal', $r->id)
            ->assertSet('showMatchModal', true)->assertSee('#'.$m->id.' - 10,012 تومان')
            ->set('matchMessageId', $m->id)->call('confirmMatch')
            ->assertHasNoErrors()->assertSet('showMatchModal', false);
        $this->assertSame(10000, $this->agent->fresh()->balance);
    }

    public function test_retry_button_processes_message_immediately_and_blocks_consumed_message(): void
    {
        $r = $this->request(); $m = $this->message(['processed' => true]);
        Livewire::test(ManageCharges::class)->call('reprocessMessage', $m->id)->assertHasNoErrors();
        $this->assertSame('completed', $r->fresh()->status);
        Livewire::test(ManageCharges::class)->call('reprocessMessage', $m->id)->assertHasErrors('operation');
        $this->assertSame(1, Financial::count());
    }

    public function test_filters_search_phone_completed_status_manual_match_and_message_amount(): void
    {
        $r = $this->request(); $m = $this->message();
        $this->payments()->match($r->id, $m->id);
        $other = $this->request(['payable_amount' => 999000, 'requested_amount' => 99900]);
        $component = Livewire::test(ManageCharges::class)->set('filters.search', '09120000000')
            ->set('filters.status', 'approved')->set('filters.match_status', 'manual')
            ->assertSee('10,012')->assertDontSee('99,900');
        $component->call('resetFilters')->set('activeTab', 'messages')->set('filters.amount_max', 20000)->assertSee('10,012');
    }

    public function test_drawer_has_real_audit_and_rejection_reason(): void
    {
        $r = $this->request();
        $this->payments()->reject($r->id, 'علت رد آزمایشی');
        Livewire::test(ManageCharges::class)->call('showRequestDetail', $r->id)
            ->assertSee('علت رد آزمایشی')->assertSee('رد درخواست');
    }

    public function test_non_admin_cannot_access_livewire_payment_actions(): void
    {
        $this->actingAs($this->agent);
        Livewire::test(ManageCharges::class)->assertForbidden();
    }

    public function test_allocator_uses_rial_comparison_and_unique_pending_amount(): void
    {
        $r = $this->payments()->createRequest($this->agent->id, 10000);
        $this->assertSame($r->requested_amount * 10 + $r->unique_amount, $r->payable_amount);
        try { $this->payments()->createRequest($this->agent->id, 10000); $this->fail('Second active request accepted'); }
        catch (ValidationException) {}
        $this->assertTrue($this->payments()->cancelRequest($r->id, $this->agent->id));
        $new = $this->payments()->createRequest($this->agent->id, 10000);
        $this->assertSame('pending', $new->status);
    }

    public function test_terminal_rows_can_reuse_same_payable_amount(): void
    {
        $this->request(['status' => 'completed']);
        $this->request(['status' => 'completed']);
        $this->assertSame(2, TopupRequest::count());
    }

    public function test_database_blocks_active_amount_and_ledger_duplicates(): void
    {
        $r = $this->request();
        try { $this->request(); $this->fail('Duplicate active amount accepted'); }
        catch (\Illuminate\Database\QueryException) {}
        $this->payments()->approve($r->id);
        $copy = Financial::first()->replicate();
        try { $copy->save(); $this->fail('Duplicate ledger entry accepted'); }
        catch (\Illuminate\Database\QueryException) {}
        $this->assertSame(1, Financial::count());
    }

    public function test_parser_handles_persian_digits_spaces_and_keeps_raw_text(): void
    {
        $text = 'حساب ۱۲۳۴۵۶۷۸ واریز ۱۰۰٬۱۲۰ مانده ۲٬۰۰۰٬۰۰۰ ۱۴۰۵/۰۶/۱۲-۰۹:۵۷';
        $service = app(BankMessageService::class);
        $data = $service->parseRawMessage($text);
        $this->assertSame(100120, $data['deposit_amount']);
        $this->assertSame('1405/06/12 09:57', Jalalian::fromCarbon(\Carbon\Carbon::parse($data['transaction_datetime']))->format('Y/m/d H:i'));
        $message = $service->storeFromRawMessage($text);
        $this->assertSame($text, $message->raw_message);
        try { $service->storeFromRawMessage($text); $this->fail('Duplicate SMS accepted'); }
        catch (\RuntimeException $e) { $this->assertSame(409, $e->getCode()); }
    }

    public function test_parser_rejects_withdrawals_missing_date_and_invalid_date(): void
    {
        $service = app(BankMessageService::class);
        $this->assertNull($service->parseRawMessage('حساب123 برداشت100 05/06/12-09:57'));
        $this->assertNull($service->parseRawMessage('حساب123 واریز100'));
        $this->assertNull($service->parseRawMessage('حساب123 واریز100 05/13/42-28:75'));
    }

    public function test_webhook_requires_token_and_valid_message_and_does_not_leak_financial_data(): void
    {
        Bus::fake();
        config(['bank-payments.webhook_token' => 'test-secret']);
        $text = 'حساب12345678 واریز100120 05/06/12-09:57';
        $this->postJson('/api/message', ['message' => $text])->assertUnauthorized();
        $this->withToken('test-secret')->postJson('/api/message', [])->assertUnprocessable();
        $this->withToken('test-secret')->postJson('/api/message', ['message' => 'invalid'])->assertUnprocessable();
        $this->withToken('test-secret')->postJson('/api/message', ['message' => $text])->assertCreated()->assertJsonStructure(['data' => ['id']]);
        $this->withToken('test-secret')->postJson('/api/message', ['message' => $text])->assertConflict();
        $this->assertSame(1, BankMessage::count());
    }

    public function test_poll_refreshes_completed_request_before_checking_expiry(): void
    {
        $r = $this->request();
        $component = new \App\Livewire\Agent\FinancialManager;
        $component->activeRequest = $r;
        $component->isWaiting = true;
        $this->payments()->approve($r->id);
        $this->travel(30)->minutes();
        $this->actingAs($this->agent);
        $component->checkStatus();
        $this->assertFalse($component->isWaiting);
        $this->assertNull($component->activeRequest);
        $this->assertSame('completed', $r->fresh()->status);
        $this->assertSame(1, Financial::count());
    }

    public function test_financial_write_is_rolled_back_if_audit_fails(): void
    {
        $r = $this->request(); $m = $this->message();
        Schema::drop('audit_logs');
        try { $this->payments()->match($r->id, $m->id); $this->fail('Missing audit accepted'); }
        catch (\Illuminate\Database\QueryException) {}
        $this->assertSame('pending', $r->fresh()->status);
        $this->assertNull($r->fresh()->matched_bank_message_id);
        $this->assertFalse($m->fresh()->processed);
        $this->assertSame(0, Financial::count());
    }

    public function test_message_status_filters_and_independent_pagination(): void
    {
        $this->message(['account_number' => 'checked-message', 'processed' => true]);
        $this->message(['account_number' => 'pending-message']);
        Livewire::test(ManageCharges::class)->set('activeTab', 'messages')
            ->set('filters.message_status', 'checked')->assertSee('checked-message')->assertDontSee('pending-message')
            ->set('paginators.messagesPage', 2)->set('filters.search', 'checked')
            ->assertSet('paginators.messagesPage', 1)->assertSet('paginators.requestsPage', 1);
    }

    public function test_sms_toman_unit_is_converted_once_and_missing_webhook_configuration_is_closed(): void
    {
        $data = app(BankMessageService::class)->parseRawMessage('حساب123 واریز100 تومان مانده200 تومان 05/06/12-09:57');
        $this->assertSame(1000, $data['deposit_amount']);
        config(['bank-payments.webhook_token' => null]);
        $this->postJson('/api/message', ['message' => 'ignored'])->assertStatus(503);
        $this->assertSame(0, BankMessage::count());
    }

    public function test_migration_rollback_keeps_historical_requests_and_payments(): void
    {
        $r = $this->request();
        $this->payments()->approve($r->id);
        (require database_path('migrations/2026_11_12_000001_complete_bank_payment_workflow.php'))->down();
        $this->assertSame(1, DB::table('topup_requests')->count());
        $this->assertSame(1, DB::table('financial')->count());
        $this->assertFalse(Schema::hasColumn('financial', 'top_up_request_id'));
    }

    public function test_jalali_filters_accept_persian_digits_and_report_invalid_dates_and_ranges(): void
    {
        $this->request();
        $date = Jalalian::now()->format('Y/m/d');
        $persian = strtr($date, array_combine(str_split('0123456789'), preg_split('//u', '۰۱۲۳۴۵۶۷۸۹', -1, PREG_SPLIT_NO_EMPTY)));
        Livewire::test(ManageCharges::class)->set('filters.date_from', $persian)->assertHasNoErrors()
            ->assertSee('10,012')->set('filters.date_from', '1405/13/42')->assertHasErrors('filters.date_from')
            ->call('resetFilters')->set('filters.amount_min', 20000)->set('filters.amount_max', 1000)->assertHasErrors('filters.amount_max');
    }

    public function test_mixed_explicit_units_do_not_corrupt_deposit_amount(): void
    {
        $data = app(BankMessageService::class)->parseRawMessage('حساب123 واریز100 تومان مانده200 ریال 05/06/12-09:57');
        $this->assertSame(1000, $data['deposit_amount']);
        $this->assertSame(200, $data['balance']);
    }

    public function test_job_and_command_share_the_same_idempotent_processor(): void
    {
        $this->request(); $this->message();
        (new \App\Jobs\ProcessBankMessages)->handle($this->payments());
        $this->artisan('bank:sync-payment')->assertSuccessful();
        $this->assertSame(1, Financial::count());
    }
}
