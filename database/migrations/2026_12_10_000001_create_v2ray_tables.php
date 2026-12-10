<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * V2Ray (3x-ui) module schema.
 *
 * The panel's commercial source of truth stays in the existing tables
 * (accounts, groups, financial, store_orders). These tables only add the
 * technical mapping to one or more 3x-ui panels plus their audit/monitoring
 * history. See docs/v2ray/04-architecture-and-integration-plan.md.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('xui_servers')) {
            Schema::create('xui_servers', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->string('name', 100);
                $table->unsignedInteger('nas_id')->nullable();
                $table->string('base_url', 255);
                $table->string('panel_path', 100)->default('');
                $table->string('auth_mode', 20)->default('session');
                $table->text('username')->nullable();
                $table->text('password')->nullable();
                $table->text('api_token')->nullable();
                $table->boolean('verify_tls')->default(true);
                $table->unsignedSmallInteger('timeout')->default(8);
                $table->string('version', 32)->nullable();
                $table->json('capabilities')->nullable();
                $table->boolean('is_enabled')->default(true);
                $table->boolean('is_saleable')->default(true);
                $table->unsignedInteger('capacity')->default(0);
                $table->unsignedInteger('priority')->default(100);
                $table->string('region', 64)->nullable();
                $table->text('note')->nullable();
                $table->timestamp('last_ok_at')->nullable();
                $table->timestamp('last_error_at')->nullable();
                $table->text('last_error')->nullable();
                $table->timestamp('last_synced_at')->nullable();
                $table->timestamps();
                $table->softDeletes();

                $table->index(['is_enabled', 'is_saleable', 'priority'], 'xui_servers_sale_idx');
                $table->index('nas_id');
            });
        }

        if (! Schema::hasTable('xui_inbounds')) {
            Schema::create('xui_inbounds', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->unsignedBigInteger('xui_server_id');
                $table->unsignedInteger('remote_id');
                $table->string('remark', 190)->nullable();
                $table->string('tag', 120)->nullable();
                $table->string('protocol', 24)->default('vless');
                $table->unsignedInteger('port')->default(0);
                $table->string('network', 24)->nullable();
                $table->string('security', 24)->nullable();
                $table->json('settings')->nullable();
                $table->json('stream_settings')->nullable();
                $table->bigInteger('total')->default(0);
                $table->bigInteger('up')->default(0);
                $table->bigInteger('down')->default(0);
                $table->boolean('enable')->default(true);
                $table->boolean('is_saleable')->default(false);
                $table->unsignedInteger('clients_count')->default(0);
                $table->timestamp('synced_at')->nullable();
                $table->timestamps();

                $table->unique(['xui_server_id', 'remote_id'], 'xui_inbounds_remote_unique');
                $table->index(['xui_server_id', 'is_saleable'], 'xui_inbounds_sale_idx');
            });
        }

        if (! Schema::hasTable('xui_clients')) {
            Schema::create('xui_clients', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->unsignedBigInteger('account_id')->unique();
                $table->unsignedBigInteger('xui_server_id');
                $table->unsignedBigInteger('xui_inbound_id')->nullable();
                $table->string('email', 120)->unique();
                $table->string('client_uuid', 80)->nullable();
                $table->string('password', 120)->nullable();
                $table->string('sub_id', 64)->unique();
                $table->string('protocol', 24)->default('vless');
                $table->string('flow', 48)->nullable();
                $table->unsignedInteger('limit_ip')->default(0);
                $table->string('sync_state', 20)->default('pending');
                $table->text('sync_error')->nullable();
                $table->boolean('remote_enable')->default(true);
                $table->bigInteger('last_up')->default(0);
                $table->bigInteger('last_down')->default(0);
                $table->timestamp('last_online_at')->nullable();
                $table->timestamp('provisioned_at')->nullable();
                $table->timestamp('last_synced_at')->nullable();
                $table->timestamps();

                $table->index(['xui_server_id', 'sync_state'], 'xui_clients_state_idx');
            });
        }

        if (! Schema::hasTable('xui_subscriptions')) {
            Schema::create('xui_subscriptions', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->unsignedBigInteger('account_id')->unique();
                $table->string('token', 64)->unique();
                $table->boolean('enabled')->default(true);
                $table->timestamp('revoked_at')->nullable();
                $table->timestamp('last_access_at')->nullable();
                $table->unsignedInteger('access_count')->default(0);
                $table->unsignedBigInteger('created_by')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('xui_operations')) {
            Schema::create('xui_operations', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->unsignedBigInteger('xui_server_id')->nullable();
                $table->unsignedBigInteger('account_id')->nullable();
                $table->string('type', 40);
                $table->string('status', 20)->default('ok');
                $table->string('request_token', 64)->nullable();
                $table->json('request')->nullable();
                $table->json('response')->nullable();
                $table->unsignedSmallInteger('http_status')->nullable();
                $table->unsignedInteger('duration_ms')->nullable();
                $table->text('error')->nullable();
                $table->unsignedBigInteger('actor_id')->nullable();
                $table->timestamp('created_at')->nullable();

                $table->index(['xui_server_id', 'created_at'], 'xui_ops_server_time_idx');
                $table->index(['type', 'status'], 'xui_ops_type_status_idx');
                $table->index('request_token');
            });
        }

        if (! Schema::hasTable('xui_group_settings')) {
            Schema::create('xui_group_settings', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->unsignedInteger('group_id')->unique();
                $table->string('protocol', 24)->default('vless');
                $table->string('flow', 48)->nullable();
                $table->unsignedInteger('limit_ip')->default(0);
                $table->boolean('allow_renew')->default(true);
                $table->boolean('allow_user_server_choice')->default(false);
                $table->string('strategy', 20)->default('priority');
                $table->text('note')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('xui_group_inbounds')) {
            Schema::create('xui_group_inbounds', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->unsignedInteger('group_id');
                $table->unsignedBigInteger('xui_inbound_id');
                $table->unsignedInteger('priority')->default(100);
                $table->timestamps();

                $table->unique(['group_id', 'xui_inbound_id'], 'xui_group_inbound_unique');
            });
        }

        if (! Schema::hasTable('xui_server_metrics')) {
            Schema::create('xui_server_metrics', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->unsignedBigInteger('xui_server_id');
                $table->timestamp('captured_at');
                $table->decimal('cpu', 6, 2)->nullable();
                $table->unsignedBigInteger('mem_used')->nullable();
                $table->unsignedBigInteger('mem_total')->nullable();
                $table->unsignedBigInteger('disk_used')->nullable();
                $table->unsignedBigInteger('disk_total')->nullable();
                $table->unsignedBigInteger('uptime')->nullable();
                $table->decimal('load1', 8, 2)->nullable();
                $table->decimal('load5', 8, 2)->nullable();
                $table->decimal('load15', 8, 2)->nullable();
                $table->string('xray_state', 20)->nullable();
                $table->string('xray_version', 32)->nullable();
                $table->unsignedInteger('clients_online')->nullable();
                $table->timestamps();

                $table->index(['xui_server_id', 'captured_at'], 'xui_metrics_server_time_idx');
            });
        }

        if (! Schema::hasTable('xui_usage_snapshots')) {
            Schema::create('xui_usage_snapshots', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->unsignedBigInteger('xui_server_id')->nullable();
                $table->unsignedBigInteger('account_id')->nullable();
                $table->date('date');
                $table->unsignedBigInteger('up')->default(0);
                $table->unsignedBigInteger('down')->default(0);
                $table->timestamps();

                $table->unique(['account_id', 'date'], 'xui_usage_account_date_unique');
                $table->index(['xui_server_id', 'date'], 'xui_usage_server_date_idx');
            });
        }

        if (! Schema::hasTable('xui_alerts')) {
            Schema::create('xui_alerts', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->unsignedBigInteger('xui_server_id')->nullable();
                $table->unsignedBigInteger('account_id')->nullable();
                $table->string('type', 40);
                $table->string('severity', 20)->default('warning');
                $table->string('title', 190);
                $table->text('message')->nullable();
                $table->json('data')->nullable();
                $table->timestamp('resolved_at')->nullable();
                $table->timestamp('notified_at')->nullable();
                $table->timestamps();

                $table->index(['resolved_at', 'type'], 'xui_alerts_open_idx');
                $table->index('xui_server_id');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('xui_alerts');
        Schema::dropIfExists('xui_usage_snapshots');
        Schema::dropIfExists('xui_server_metrics');
        Schema::dropIfExists('xui_group_inbounds');
        Schema::dropIfExists('xui_group_settings');
        Schema::dropIfExists('xui_operations');
        Schema::dropIfExists('xui_subscriptions');
        Schema::dropIfExists('xui_clients');
        Schema::dropIfExists('xui_inbounds');
        Schema::dropIfExists('xui_servers');
    }
};
