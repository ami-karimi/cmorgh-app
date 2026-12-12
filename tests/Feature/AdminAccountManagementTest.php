<?php

namespace Tests\Feature;

use App\Livewire\Admin\AccountManager;
use App\Models\AccountBulkItem;
use App\Models\AccountBulkOperation;
use App\Models\Accounts;
use App\Models\Group;
use App\Models\Nas;
use App\Models\User;
use App\Services\Accounts\AccountExporter;
use App\Services\Accounts\AccountBulkService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use Tests\TestCase;

class AdminAccountManagementTest extends TestCase
{
    private User $admin;

    private Group $wgGroup;

    private Group $l2tpGroup;

    private Nas $server;

    protected function setUp(): void
    {
        parent::setUp();

        config(['queue.default' => 'sync']);

        // Default test behaviour: keep batches queued so the flow can be
        // inspected and executed step by step. Individual tests opt into the
        // inline execution threshold.
        config(['accounts.bulk_sync_limit' => 0]);

        Schema::create('users', function (Blueprint $t) {
            $t->id();
            foreach (['name', 'email', 'phone', 'password', 'role'] as $field) {
                $t->string($field)->nullable();
            }
            $t->integer('creator')->nullable();
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });

        Schema::create('accounts', function (Blueprint $t) {
            $t->id();
            $t->string('username');
            $t->string('password')->nullable();
            $t->string('name')->nullable();
            $t->string('phonenumber')->nullable();
            $t->string('email')->nullable();
            $t->unsignedBigInteger('group_id')->nullable();
            $t->string('service_group')->nullable();
            $t->integer('creator')->nullable();
            $t->boolean('is_enabled')->default(true);
            $t->boolean('is_online')->default(false);
            $t->integer('multi_login')->default(1);
            $t->timestamp('expire_date')->nullable();
            $t->timestamp('first_login')->nullable();
            $t->boolean('expired')->default(false);
            $t->timestamp('archived_at')->nullable();
            $t->timestamp('disabled_at')->nullable();
            $t->timestamp('quota_exhausted_at')->nullable();
            $t->timestamp('deleted_at')->nullable();
            $t->bigInteger('usage')->default(0);
            $t->bigInteger('max_usage')->default(0);
            $t->unsignedBigInteger('v2ray_id')->nullable();
            $t->unsignedBigInteger('wg_server_id')->nullable();
            $t->text('admin_note')->nullable();
            $t->json('admin_tags')->nullable();
            $t->timestamps();
        });

        Schema::create('groups', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('service_group')->nullable();
            $t->integer('group_volume')->default(0);
            $t->string('expire_type')->default('days');
            $t->integer('expire_value')->default(30);
            $t->integer('first_login')->default(0);
            $t->integer('sort_order')->default(0);
            $t->boolean('is_enabled')->default(true);
            $t->timestamps();
        });

        Schema::create('nas', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('server_location')->nullable();
            $t->boolean('is_enabled')->default(true);
            $t->string('server_type')->nullable();
            $t->timestamps();
        });

        Schema::create('user_accounts', function (Blueprint $t) {
            $t->integer('user_id');
            $t->integer('account_id');
            $t->timestamps();
        });

        Schema::create('radacct', function (Blueprint $t) {
            $t->increments('radacctid');
            $t->string('username')->nullable();
            $t->timestamp('acctstarttime')->nullable();
            $t->timestamp('acctupdatetime')->nullable();
            $t->timestamp('acctstoptime')->nullable();
        });

        Schema::create('users_activity', function (Blueprint $t) {
            $t->increments('id');
            $t->string('by')->nullable();
            $t->integer('user_id')->nullable();
            $t->string('content')->nullable();
            $t->integer('agent_view')->default(0);
            $t->integer('admin_view')->default(0);
            $t->timestamps();
        });

        Schema::create('audit_logs', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('user_id')->nullable();
            $t->string('action');
            $t->string('entity');
            $t->unsignedBigInteger('entity_id')->nullable();
            $t->json('old_value')->nullable();
            $t->json('new_value')->nullable();
            $t->string('ip')->nullable();
            $t->timestamps();
        });

        Schema::create('renewal_operations', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('account_id');
            $t->unsignedBigInteger('actor_id')->nullable();
            $t->timestamp('completed_at')->nullable();
            $t->json('payload')->nullable();
            $t->decimal('price', 12, 2)->nullable();
            $t->timestamps();
        });

        Schema::create('reconciliation_issues', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('account_id');
            $t->string('status')->default('open');
            $t->string('issue_type')->nullable();
            $t->timestamps();
        });

        Schema::create('account_bulk_operations', function (Blueprint $t) {
            $t->bigIncrements('id');
            $t->string('type', 40);
            $t->json('payload')->nullable();
            $t->json('filters')->nullable();
            $t->string('selection_mode', 12)->default('ids');
            $t->json('selection_ids')->nullable();
            $t->unsignedInteger('previewed_count')->default(0);
            $t->unsignedInteger('processed')->default(0);
            $t->unsignedInteger('succeeded')->default(0);
            $t->unsignedInteger('failed')->default(0);
            $t->unsignedInteger('skipped')->default(0);
            $t->string('status', 20)->default('pending');
            $t->unsignedBigInteger('created_by')->nullable();
            $t->text('error')->nullable();
            $t->timestamp('confirmed_at')->nullable();
            $t->timestamp('started_at')->nullable();
            $t->timestamp('finished_at')->nullable();
            $t->timestamps();
        });

        Schema::create('account_bulk_items', function (Blueprint $t) {
            $t->bigIncrements('id');
            $t->unsignedBigInteger('bulk_id');
            $t->unsignedBigInteger('account_id');
            $t->json('before')->nullable();
            $t->json('after')->nullable();
            $t->string('status', 20)->default('pending');
            $t->text('error')->nullable();
            $t->unsignedInteger('attempts')->default(0);
            $t->timestamp('processed_at')->nullable();
            $t->timestamps();
        });

        Schema::create('account_saved_views', function (Blueprint $t) {
            $t->bigIncrements('id');
            $t->unsignedBigInteger('user_id');
            $t->string('name', 80);
            $t->json('filters')->nullable();
            $t->json('layout')->nullable();
            $t->boolean('is_default')->default(false);
            $t->timestamps();
        });

        Schema::create('account_table_settings', function (Blueprint $t) {
            $t->bigIncrements('id');
            $t->unsignedBigInteger('user_id')->unique();
            $t->json('columns')->nullable();
            $t->json('column_order')->nullable();
            $t->unsignedSmallInteger('per_page')->default(25);
            $t->json('cards')->nullable();
            $t->timestamps();
        });

        $this->admin = User::create(['name' => 'Admin One', 'role' => 'admin', 'is_active' => 1]);
        $this->wgGroup = Group::create(['name' => 'WG 50GB', 'service_group' => 'wireguard', 'group_volume' => 50, 'expire_type' => 'days', 'expire_value' => 30, 'is_enabled' => 1]);
        $this->l2tpGroup = Group::create(['name' => 'L2TP 20GB', 'service_group' => 'l2tp_cisco', 'group_volume' => 20, 'expire_type' => 'days', 'expire_value' => 30, 'is_enabled' => 1]);
        $this->server = Nas::create(['name' => 'Frankfurt-1', 'server_location' => 'Germany', 'is_enabled' => 1, 'server_type' => 'wireguard']);
    }

    private function makeAgent(string $name = 'Reseller One'): User
    {
        return User::create(['name' => $name, 'role' => 'agent', 'is_active' => 1]);
    }

    private function makeAccount(array $overrides = []): Accounts
    {
        static $i = 0;
        $i++;

        return Accounts::create(array_merge([
            'username' => 'acc' . $i . '_' . substr(md5((string) microtime(true) . $i), 0, 5),
            'password' => 'secret' . $i,
            'name' => 'Customer ' . $i,
            'phonenumber' => '+98912' . str_pad((string) $i, 7, '0', STR_PAD_LEFT),
            'group_id' => $this->wgGroup->id,
            'service_group' => 'wireguard',
            'creator' => $this->admin->id,
            'is_enabled' => 1,
            'multi_login' => 1,
            'expire_date' => now()->addDays(10),
            'usage' => 0,
            'max_usage' => 50 * 1073741824,
            'wg_server_id' => $this->server->id,
        ], $overrides));
    }

    private function actingAsAdmin(): void
    {
        $this->actingAs($this->admin);
    }

    private function idsFrom(\Livewire\Features\SupportTesting\Testable $component): array
    {
        return collect($component->viewData('accounts')->items())->pluck('id')->map(fn ($id) => (int) $id)->all();
    }

    /* ----------------------------------------------------------------- */

    public function test_header_counts_are_real_and_not_derived_from_the_page(): void
    {
        for ($i = 0; $i < 20; $i++) {
            $this->makeAccount();
        }
        for ($i = 0; $i < 5; $i++) {
            $this->makeAccount(['is_enabled' => 0]);
        }
        for ($i = 0; $i < 3; $i++) {
            $this->makeAccount(['expire_date' => now()->subDay(), 'expired' => 1]);
        }
        for ($i = 0; $i < 2; $i++) {
            $this->makeAccount(['usage' => 50 * 1073741824]);
        }

        $this->actingAsAdmin();

        $component = Livewire::test(AccountManager::class)
            ->set('perPage', 10);

        $counts = $component->viewData('counts');

        $this->assertSame(30, $counts['total']);
        $this->assertSame(5, $counts['disabled']);
        $this->assertSame(3, $counts['expired']);
        $this->assertSame(2, $counts['quota']);
        $this->assertCount(10, $component->viewData('accounts')->items());

        // clicking a card applies the matching status filter
        $component->call('applyCardFilter', 'disabled');
        $this->assertSame('disabled', $component->get('filters')['status']);
        $this->assertCount(5, $component->viewData('accounts')->items());
    }

    public function test_search_matches_username_customer_phone_agent_and_server(): void
    {
        $agent = $this->makeAgent('Reseller Alpha');
        $target = $this->makeAccount([
            'username' => 'ali_special',
            'name' => 'Ali Reza',
            'phonenumber' => '+989351234567',
            'creator' => $agent->id,
        ]);
        $otherServer = Nas::create(['name' => 'Amsterdam-2', 'server_location' => 'Netherlands', 'is_enabled' => 1, 'server_type' => 'wireguard']);
        $other = $this->makeAccount(['username' => 'zzz_other', 'name' => 'Someone Else', 'wg_server_id' => $otherServer->id]);

        $this->actingAsAdmin();

        foreach (['ali_special', 'Ali Reza', '9351234567', 'Reseller Alpha', 'Frankfurt-1'] as $term) {
            $ids = $this->idsFrom(Livewire::test(AccountManager::class)->set('search', $term));
            $this->assertContains((int) $target->id, $ids, 'search failed for: ' . $term);
            $this->assertNotContains((int) $other->id, $ids, 'search leaked a non matching row for: ' . $term);
        }
    }

    public function test_combined_filters_protocol_traffic_and_plan_type(): void
    {
        $heavy = $this->makeAccount(['usage' => 45 * 1073741824]); // 90% of 50GB
        $light = $this->makeAccount(['usage' => 5 * 1073741824]);
        $l2tp = $this->makeAccount(['group_id' => $this->l2tpGroup->id, 'service_group' => 'l2tp_cisco', 'usage' => 19 * 1073741824, 'max_usage' => 20 * 1073741824]);

        $this->actingAsAdmin();

        $ids = $this->idsFrom(Livewire::test(AccountManager::class)->set('filters', [
            'protocols' => ['wireguard'],
            'traffic' => 'over80',
        ]));

        $this->assertSame([(int) $heavy->id], array_values($ids));
        $this->assertNotContains((int) $light->id, $ids);
        $this->assertNotContains((int) $l2tp->id, $ids);

        $ids = $this->idsFrom(Livewire::test(AccountManager::class)->set('filters', ['plan_type' => 'volume', 'protocols' => ['l2tp_cisco']]));
        $this->assertSame([(int) $l2tp->id], array_values($ids));
    }

    public function test_sorting_and_pagination_are_server_side(): void
    {
        $this->makeAccount(['username' => 'ccc']);
        $this->makeAccount(['username' => 'aaa']);
        $this->makeAccount(['username' => 'bbb']);

        $this->actingAsAdmin();

        $component = Livewire::test(AccountManager::class)->set('sort', 'username')->set('direction', 'asc');

        $this->assertSame(['aaa', 'bbb', 'ccc'], collect($component->viewData('accounts')->items())->pluck('username')->all());
    }

    public function test_bulk_enable_runs_creates_items_and_audit(): void
    {
        Queue::fake();

        $a = $this->makeAccount(['is_enabled' => 0, 'group_id' => $this->l2tpGroup->id, 'service_group' => 'l2tp_cisco']);
        $b = $this->makeAccount(['is_enabled' => 0, 'group_id' => $this->l2tpGroup->id, 'service_group' => 'l2tp_cisco']);
        $untouched = $this->makeAccount(['is_enabled' => 0, 'group_id' => $this->l2tpGroup->id, 'service_group' => 'l2tp_cisco']);

        $this->actingAsAdmin();

        $component = Livewire::test(AccountManager::class)
            ->set('selectedIds', [(string) $a->id, (string) $b->id])
            ->set('bulk.type', 'enable')
            ->call('previewBulk')
            ->assertSet('showBulkConfirm', true);

        $this->assertSame(2, $component->viewData('preview')['eligible']);

        $component->call('confirmBulk');

        $operation = AccountBulkOperation::latest('id')->first();
        $this->assertNotNull($operation);
        $this->assertSame(2, $operation->previewed_count);
        $this->assertStringContainsString('admin-layer--top', $component->html());
        $this->assertSame(AccountBulkOperation::STATUS_PENDING, $operation->status);

        app(AccountBulkService::class)->run($operation->fresh());

        $operation->refresh();
        $this->assertSame(AccountBulkOperation::STATUS_COMPLETED, $operation->status);
        $this->assertSame(2, $operation->succeeded);
        $this->assertSame(0, $operation->failed);
        $this->assertSame(1, (int) $a->fresh()->is_enabled);
        $this->assertSame(1, (int) $b->fresh()->is_enabled);
        $this->assertSame(0, (int) $untouched->fresh()->is_enabled);
        $this->assertSame(2, AccountBulkItem::where('bulk_id', $operation->id)->where('status', 'done')->count());
        $this->assertDatabaseHas('audit_logs', ['action' => 'account_bulk_created', 'entity_id' => $operation->id]);
    }

    public function test_select_all_filtered_targets_every_page(): void
    {
        Queue::fake();

        for ($i = 0; $i < 5; $i++) {
            $this->makeAccount(['is_enabled' => 0, 'group_id' => $this->l2tpGroup->id, 'service_group' => 'l2tp_cisco']);
        }
        $active = $this->makeAccount();

        $this->actingAsAdmin();

        $component = Livewire::test(AccountManager::class)
            ->set('filters', ['status' => 'disabled'])
            ->call('selectAllFilteredRows')
            ->assertSet('selectAllFiltered', true);

        $this->assertSame(5, $component->instance()->selectionCount());

        $component->set('bulk.type', 'enable')->call('previewBulk')->call('confirmBulk');

        $operation = AccountBulkOperation::latest('id')->first();
        $this->assertSame('filtered', $operation->selection_mode);
        $this->assertSame(5, $operation->previewed_count);

        app(AccountBulkService::class)->run($operation->fresh());

        $this->assertSame(0, Accounts::where('is_enabled', 0)->count());
        $this->assertSame(1, (int) $active->fresh()->is_enabled);
    }

    public function test_one_row_can_be_removed_from_an_all_filtered_selection(): void
    {
        Queue::fake();

        $excluded = $this->makeAccount(['is_enabled' => 0, 'group_id' => $this->l2tpGroup->id, 'service_group' => 'l2tp_cisco']);
        $included = $this->makeAccount(['is_enabled' => 0, 'group_id' => $this->l2tpGroup->id, 'service_group' => 'l2tp_cisco']);

        $this->actingAsAdmin();

        $component = Livewire::test(AccountManager::class)
            ->set('filters', ['status' => 'disabled'])
            ->call('selectAllFilteredRows')
            ->call('toggleRowSelection', $excluded->id);

        $this->assertSame(1, $component->instance()->selectionCount());

        $component->set('bulk.type', 'enable')->call('previewBulk')->call('confirmBulk');

        $operation = AccountBulkOperation::latest('id')->first();
        app(AccountBulkService::class)->run($operation->fresh());

        $this->assertSame(1, (int) $included->fresh()->is_enabled);
        $this->assertSame(0, (int) $excluded->fresh()->is_enabled);
        $this->assertSame(1, $operation->fresh()->previewed_count);
    }

    public function test_failed_item_is_isolated_and_can_be_retried(): void
    {
        Queue::fake();

        $a = $this->makeAccount(['is_enabled' => 0, 'group_id' => $this->l2tpGroup->id, 'service_group' => 'l2tp_cisco']);
        $b = $this->makeAccount(['is_enabled' => 0, 'group_id' => $this->l2tpGroup->id, 'service_group' => 'l2tp_cisco']);

        $this->actingAsAdmin();

        Livewire::test(AccountManager::class)
            ->set('selectedIds', [(string) $a->id, (string) $b->id])
            ->set('bulk.type', 'enable')
            ->call('previewBulk')
            ->call('confirmBulk');

        $operation = AccountBulkOperation::latest('id')->first();

        // simulate a row that vanishes between preview and execution
        DB::table('accounts')->where('id', $b->id)->delete();

        app(AccountBulkService::class)->run($operation->fresh());

        $operation->refresh();
        $this->assertSame(1, $operation->succeeded);
        $this->assertSame(1, $operation->failed);
        $this->assertSame(1, (int) $a->fresh()->is_enabled);
        $this->assertSame('failed', AccountBulkItem::where('bulk_id', $operation->id)->where('account_id', $b->id)->value('status'));

        // restore the row and retry only the failed item
        DB::table('accounts')->insert([
            'id' => $b->id,
            'username' => $b->username,
            'password' => 'secret',
            'name' => 'Restored',
            'group_id' => $this->l2tpGroup->id,
            'service_group' => 'l2tp_cisco',
            'creator' => $this->admin->id,
            'is_enabled' => 0,
            'max_usage' => 0,
            'usage' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $retried = app(AccountBulkService::class)->retryFailed($operation->fresh());
        $this->assertSame(1, $retried);

        app(AccountBulkService::class)->run($operation->fresh());

        $operation->refresh();
        $this->assertSame(0, $operation->failed);
        $this->assertSame(1, (int) $b->fresh()->is_enabled);
        $this->assertSame(AccountBulkOperation::STATUS_COMPLETED, $operation->status);
    }

    public function test_saved_view_is_restored_for_the_manager(): void
    {
        $this->makeAccount(['is_enabled' => 0]);
        $this->makeAccount();

        $this->actingAsAdmin();

        Livewire::test(AccountManager::class)
            ->set('filters', ['status' => 'disabled', 'protocols' => ['wireguard']])
            ->set('viewName', 'Disabled WG')
            ->call('saveView');

        $this->assertDatabaseHas('account_saved_views', ['user_id' => $this->admin->id, 'name' => 'Disabled WG', 'is_default' => true]);

        $fresh = Livewire::test(AccountManager::class);
        $filters = $fresh->get('filters');

        $this->assertSame('disabled', $filters['status']);
        $this->assertSame(['wireguard'], $filters['protocols']);
        $this->assertCount(1, $fresh->viewData('accounts')->items());
    }

    public function test_column_settings_are_persisted_per_manager(): void
    {
        $this->actingAsAdmin();

        Livewire::test(AccountManager::class)->call('toggleColumn', 'max_usage');

        $this->assertDatabaseHas('account_table_settings', ['user_id' => $this->admin->id]);

        $settings = DB::table('account_table_settings')->where('user_id', $this->admin->id)->first();
        $this->assertContains('max_usage', json_decode($settings->columns, true));

        $fresh = Livewire::test(AccountManager::class);
        $this->assertContains('max_usage', $fresh->get('visibleColumns'));
    }

    public function test_csv_export_contains_only_filtered_rows_and_no_secrets(): void
    {
        $agent = $this->makeAgent('Exporter Agent');
        $inside = $this->makeAccount(['username' => 'export_inside', 'creator' => $agent->id]);
        $this->makeAccount(['username' => 'export_outside']);

        $this->actingAsAdmin();

        $exporter = app(AccountExporter::class);
        $rows = iterator_to_array($exporter->rows(['agent' => (string) $agent->id]));

        $this->assertCount(1, $rows);
        $this->assertSame('export_inside', $rows[0][1]);
        $this->assertCount(13, $rows[0]);
        $this->assertNotContains('secret', array_map('strval', $rows[0]));
        $this->assertSame(1, $exporter->count(['agent' => (string) $agent->id]));

        // A filtered empty result never produces a fake file.
        $component = Livewire::test(AccountManager::class)->set('search', 'nothing-matches-this');
        $this->assertNull($component->instance()->exportCsv());
    }

    public function test_permanent_delete_is_allowed_for_panel_staff_only(): void
    {
        $manager = User::create(['name' => 'Manager Two', 'role' => 'manager', 'is_active' => 1]);
        $agent = $this->makeAgent('Not Staff');

        $this->assertTrue(Gate::forUser($manager)->allows('accounts.bulk.delete'));
        $this->assertTrue(Gate::forUser($this->admin)->allows('accounts.bulk.delete'));
        $this->assertFalse(Gate::forUser($agent)->allows('accounts.bulk.delete'));
    }

    public function test_very_large_dataset_is_paginated_server_side(): void
    {
        $now = now();
        $rows = [];

        for ($i = 0; $i < 10000; $i++) {
            $rows[] = [
                'username' => 'bulk_' . $i,
                'password' => 'x',
                'name' => 'Customer ' . $i,
                'phonenumber' => '+98912' . str_pad((string) $i, 7, '0', STR_PAD_LEFT),
                'group_id' => $this->wgGroup->id,
                'service_group' => 'wireguard',
                'creator' => $this->admin->id,
                'is_enabled' => 1,
                'is_online' => 0,
                'multi_login' => 1,
                'expire_date' => $now->copy()->addDays(30),
                'usage' => 0,
                'max_usage' => 50 * 1073741824,
                'wg_server_id' => $this->server->id,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        DB::table('accounts')->insert($rows);

        $this->actingAsAdmin();

        $started = microtime(true);

        $component = Livewire::test(AccountManager::class);

        $elapsed = microtime(true) - $started;

        $this->assertSame(10000, $component->viewData('counts')['total']);
        $this->assertCount(25, $component->viewData('accounts')->items());
        $this->assertSame(10000, $component->viewData('accounts')->total());
        $this->assertLessThan(15, $elapsed, 'first render of 10k accounts took too long');
    }

    public function test_raw_queries_quote_reserved_columns_for_mysql(): void
    {
        $this->actingAsAdmin();
        $this->makeAccount(['usage' => 45 * 1073741824]);

        $captured = [];
        DB::listen(function ($query) use (&$captured) {
            $captured[] = $query->sql;
        });

        app(\App\Services\Accounts\AccountStats::class)->summary([], '');

        $trafficSql = app(\App\Services\Accounts\AccountFilters::class)
            ->apply(Accounts::query(), ['traffic' => 'over80'], '')
            ->toSql();

        $joined = implode("\n", $captured);

        // MariaDB/MySQL treat USAGE as a keyword: every raw reference must be quoted.
        $this->assertStringContainsString('`usage`', $joined);
        $this->assertStringContainsString('`quota`', $joined);
        $this->assertStringContainsString('`usage`', $trafficSql);
        $this->assertStringNotContainsString('usage >= max_usage', $joined);
        $this->assertStringNotContainsString('accounts.usage * 100', $trafficSql);
    }

    public function test_filter_dialog_opens_and_applies_nested_filter_properties(): void
    {
        $agent = $this->makeAgent('Filter Agent');
        $wireguard = $this->makeAccount(['creator' => $agent->id, 'username' => 'pi_wg']);
        $l2tp = $this->makeAccount(['creator' => $agent->id, 'username' => 'pi_l2tp', 'group_id' => $this->l2tpGroup->id, 'service_group' => 'l2tp_cisco']);

        $this->actingAsAdmin();

        $component = Livewire::test(AccountManager::class)
            ->call('openFilters')
            ->assertSet('showFilters', true)
            ->assertSee('فیلتر پیشرفته')
            ->set('filters.protocols', ['wireguard'])
            ->set('filters.servers', [(string) $this->server->id])
            ->set('filters.agent', (string) $agent->id);

        $ids = $this->idsFrom($component);
        $this->assertSame([(int) $wireguard->id], array_values($ids));
        $this->assertNotContains((int) $l2tp->id, $ids);

        $chips = collect($component->viewData('chips'))->pluck('label')->all();
        $this->assertContains('سرور: Frankfurt-1', $chips);
        $this->assertContains('نماینده: Filter Agent', $chips);

        // two protocol values really are two active filters
        $component->set('filters.protocols', ['wireguard', 'l2tp_cisco']);
        $this->assertSame(4, $component->viewData('activeFilterCount'));

        $component->call('applyFilters')->assertSet('showFilters', false);
    }

    public function test_status_tabs_and_chip_removal_drive_the_scope(): void
    {
        $expired = $this->makeAccount(['expire_date' => now()->subDay(), 'expired' => 1]);
        $this->makeAccount();

        $this->actingAsAdmin();

        $component = Livewire::test(AccountManager::class)
            ->call('applyCardFilter', 'expired')
            ->set('filters.protocols', ['wireguard']);

        $this->assertSame('expired', $component->get('filters')['status']);
        $this->assertSame([(int) $expired->id], array_values($this->idsFrom($component)));

        $component->call('removeChip', 'protocols', 0);
        $this->assertSame([], $component->get('filters')['protocols']);

        $component->call('clearFilters');
        $this->assertSame('', $component->get('filters')['status']);
        $this->assertSame('', $component->get('search'));
    }

    public function test_jalali_date_filter_from_the_picker_is_applied(): void
    {
        $old = $this->makeAccount(['created_at' => now()->subDays(20), 'updated_at' => now()->subDays(20)]);
        $new = $this->makeAccount();

        $this->actingAsAdmin();

        $jalaliFrom = \Morilog\Jalali\Jalalian::fromCarbon(now()->subDays(10))->format('Y/m/d');

        $component = Livewire::test(AccountManager::class)
            ->set('filters.created_from', $jalaliFrom);

        $ids = $this->idsFrom($component);
        $this->assertContains((int) $new->id, $ids);
        $this->assertNotContains((int) $old->id, $ids);
    }

    public function test_unlinked_accounts_are_reported_and_can_be_assigned_to_a_customer(): void
    {
        Queue::fake();

        $orphan = $this->makeAccount(['username' => 'orphan_account']);
        $customer = User::create(['name' => 'Real Customer', 'role' => 'customer', 'creator' => $this->admin->id, 'phone' => '+989120000001']);

        $this->actingAsAdmin();

        $this->assertSame(1, app(\App\Services\Accounts\AccountStats::class)->summary([], '')['unlinked']);

        $component = Livewire::test(AccountManager::class)->call('applyCardFilter', 'unlinked');
        $this->assertSame('unlinked', $component->get('filters')['customer_link']);
        $this->assertSame([(int) $orphan->id], array_values($this->idsFrom($component)));

        // customer picker search runs server-side and selects by id
        $component->set('customerSearch', 'Real');
        $this->assertArrayHasKey($customer->id, $component->viewData('customerResults'));

        $component->call('selectCustomer', $customer->id);
        $this->assertSame((string) $customer->id, $component->get('bulk')['customer_id']);

        $component->set('selectedIds', [(string) $orphan->id])
            ->set('bulk.type', 'assign_customer')
            ->call('previewBulk')
            ->call('confirmBulk');

        $operation = AccountBulkOperation::latest('id')->first();
        app(AccountBulkService::class)->run($operation->fresh());

        $this->assertDatabaseHas('user_accounts', ['account_id' => $orphan->id, 'user_id' => $customer->id]);
        $this->assertSame(0, app(\App\Services\Accounts\AccountStats::class)->summary([], '')['unlinked']);
        $this->assertSame(1, $operation->fresh()->succeeded);
    }

    public function test_select_boxes_are_searchable_and_render_their_options(): void
    {
        $this->actingAsAdmin();
        $this->makeAccount();

        $component = Livewire::test(AccountManager::class)->call('openFilters');

        $html = $component->html();

        // searchable select component is used for the long option lists
        $this->assertStringContainsString('جستجوی نماینده…', $html);
        $this->assertStringContainsString('جستجوی وضعیت…', $html);
        $this->assertStringContainsString('جستجوی نوع سرویس…', $html);
        $this->assertStringContainsString('جستجوی عملیات…', $component->set('showFilters', false)->set('showBulkPanel', true)->set('bulk.type', 'change_group')->html());
        $this->assertStringContainsString('جستجوی پلن…', $component->html());
    }

    public function test_admin_can_delete_a_single_account_without_deleting_the_customer(): void
    {
        $customer = User::create(['name' => 'Keep Me', 'role' => 'customer', 'creator' => $this->admin->id]);
        $account = $this->makeAccount(['username' => 'to_delete']);
        DB::table('user_accounts')->insert([
            'user_id' => $customer->id,
            'account_id' => $account->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAsAdmin();

        $component = Livewire::test(AccountManager::class);
        $this->assertStringContainsString('حذف دائمی', $component->html());

        $component->call('deleteAccount', $account->id);

        $this->assertDatabaseMissing('accounts', ['id' => $account->id]);
        $this->assertDatabaseMissing('user_accounts', ['account_id' => $account->id]);
        $this->assertDatabaseHas('users', ['id' => $customer->id]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'account_deleted', 'entity_id' => $account->id, 'entity' => 'account']);
        $this->assertDatabaseHas('users_activity', ['user_id' => $account->id]);
    }

    public function test_small_batch_runs_immediately_and_is_logged(): void
    {
        config(['accounts.bulk_sync_limit' => 25]);

        $account = $this->makeAccount(['username' => 'inline_delete']);
        $this->actingAsAdmin();

        Livewire::test(AccountManager::class)
            ->set('selectedIds', [(string) $account->id])
            ->set('bulk.type', 'delete')
            ->call('previewBulk')
            ->call('confirmBulk');

        $this->assertDatabaseMissing('accounts', ['id' => $account->id]);

        $operation = AccountBulkOperation::latest('id')->first();
        $this->assertSame(AccountBulkOperation::STATUS_COMPLETED, $operation->status);
        $this->assertSame(1, $operation->succeeded);
        $this->assertDatabaseHas('audit_logs', ['action' => 'account_bulk_finished', 'entity_id' => $operation->id]);
        $this->assertDatabaseHas('users_activity', ['user_id' => $account->id]);
    }

    public function test_pending_operation_can_be_executed_from_the_panel(): void
    {
        Queue::fake();

        $account = $this->makeAccount(['is_enabled' => 0, 'group_id' => $this->l2tpGroup->id, 'service_group' => 'l2tp_cisco']);
        $this->actingAsAdmin();

        Livewire::test(AccountManager::class)
            ->set('selectedIds', [(string) $account->id])
            ->set('bulk.type', 'enable')
            ->call('previewBulk')
            ->call('confirmBulk');

        $operation = AccountBulkOperation::latest('id')->first();
        $this->assertSame(AccountBulkOperation::STATUS_PENDING, $operation->status);

        Livewire::test(AccountManager::class)->call('runQueuedOperation', $operation->id);

        $this->assertSame(AccountBulkOperation::STATUS_COMPLETED, $operation->fresh()->status);
        $this->assertSame(1, (int) $account->fresh()->is_enabled);
        $this->assertDatabaseHas('audit_logs', ['action' => 'account_bulk_finished', 'entity_id' => $operation->id]);
    }

    public function test_manager_can_delete_a_single_account_from_the_panel(): void
    {
        $manager = User::create(['name' => 'Manager Three', 'role' => 'manager', 'is_active' => 1]);
        $account = $this->makeAccount(['username' => 'manager_deleted']);

        $this->actingAs($manager);

        $component = Livewire::test(AccountManager::class);
        $this->assertStringContainsString('حذف دائمی', $component->html());

        $component->call('deleteAccount', $account->id);

        $this->assertDatabaseMissing('accounts', ['id' => $account->id]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'account_deleted', 'entity_id' => $account->id]);
    }

    public function test_overlays_are_confined_to_the_content_container(): void
    {
        $this->actingAsAdmin();
        $this->makeAccount();

        $html = $this->get(route('admin.accounts.list'))->getContent();

        // Overlays must sit inside the content area and above the sidebar (z 80).
        $this->assertStringContainsString('admin-layer', $html);
        $this->assertStringContainsString('admin-layer--raised', $html);
        $this->assertStringNotContainsString('fixed inset-0 z-[70]', $html);
        $this->assertStringNotContainsString('fixed inset-0 z-[75]', $html);

        // The sticky bulk bar only exists while something is selected.
        $component = Livewire::test(AccountManager::class)
            ->set('selectedIds', [(string) Accounts::query()->value('id')]);

        $this->assertStringContainsString('admin-content-bottom', $component->html());
        $this->assertStringNotContainsString('fixed inset-x-0 bottom-0 z-[60]', $component->html());
    }

    public function test_page_renders_through_the_admin_route(): void
    {
        $this->actingAsAdmin();
        $this->makeAccount(['username' => 'rendered_account']);

        $this->get(route('admin.accounts.list'))
            ->assertOk()
            ->assertSee('مدیریت اکانت‌ها')
            ->assertSee('rendered_account');
    }

    public function test_account_management_migration_is_idempotent(): void
    {
        $migration = require database_path('migrations/2026_12_12_000001_create_account_management_tables.php');

        $migration->up();
        $migration->up();

        $this->assertTrue(Schema::hasTable('account_bulk_operations'));
        $this->assertTrue(Schema::hasTable('account_bulk_items'));
        $this->assertTrue(Schema::hasTable('account_saved_views'));
        $this->assertTrue(Schema::hasTable('account_table_settings'));
    }

    public function test_archived_accounts_are_hidden_from_the_default_scope(): void
    {
        $archived = $this->makeAccount(['archived_at' => now(), 'is_enabled' => 0]);
        $visible = $this->makeAccount();

        $this->actingAsAdmin();

        $ids = $this->idsFrom(Livewire::test(AccountManager::class));
        $this->assertNotContains((int) $archived->id, $ids);
        $this->assertContains((int) $visible->id, $ids);

        $ids = $this->idsFrom(Livewire::test(AccountManager::class)->set('filters', ['status' => 'archived']));
        $this->assertSame([(int) $archived->id], array_values($ids));
    }
}
