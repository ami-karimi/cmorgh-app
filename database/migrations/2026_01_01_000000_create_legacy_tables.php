<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Legacy tables that predate the Laravel migrations. Every block is guarded so
 * this migration is a safe no-op on the existing production database and a
 * complete baseline on a fresh installation.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('accounts')) {
            Schema::create('accounts', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->integer('wg_server_id')->default(0);
                $table->string('uuid_v2ray', 180)->nullable();
                $table->text('v2ray_config_uri')->nullable();
                $table->integer('tg_group_id')->default(0);
                $table->integer('limited')->default(0);
                $table->string('flag', 890)->nullable();
                $table->text('config')->nullable();
                $table->integer('in_app')->default(1);
                $table->string('phonenumber', 16)->nullable();
                $table->unsignedInteger('group_id')->default(0)->index();
                $table->bigInteger('v2ray_location')->default(0);
                $table->bigInteger('upload_usage')->default(0);
                $table->bigInteger('download_usage')->default(0);
                $table->bigInteger('usage')->default(0);
                $table->bigInteger('max_usage')->default(80000000000);
                $table->string('v2ray_transmission')->nullable();
                $table->string('port_v2ray')->nullable();
                $table->string('remark_v2ray')->nullable();
                $table->string('protocol_v2ray')->nullable();
                $table->bigInteger('v2ray_id')->default(0);
                $table->string('service_group')->default('l2tp_cisco');
                $table->unsignedInteger('creator')->nullable()->index();
                $table->boolean('is_enabled')->default(true);
                $table->string('name')->nullable();
                $table->string('email')->nullable()->unique();
                $table->string('username', 20)->nullable();
                $table->string('telegram_id')->nullable()->unique();
                $table->timestamp('email_verified_at')->nullable();
                $table->timestamp('expire_date')->nullable();
                $table->dateTime('first_login')->nullable();
                $table->enum('expire_type', ['no_expire', 'minutes', 'month', 'hours', 'days', 'year'])->default('no_expire');
                $table->integer('expired')->default(0);
                $table->bigInteger('v2ray_u_id')->default(0);
                $table->enum('role', ['admin', 'user', 'agent'])->default('user');
                $table->integer('can_create_wg')->default(1);
                $table->integer('can_create_op')->default(1);
                $table->integer('can_create_v2')->default(1);
                $table->string('expire_value')->nullable();
                $table->bigInteger('exp_val_minute')->default(0);
                $table->integer('is_online')->default(0);
                $table->integer('expire_set')->default(0);
                $table->integer('multi_login')->default(200);
                $table->string('password');
                $table->bigInteger('incom')->default(0);
                $table->string('default_password')->nullable();
                $table->rememberToken();
                $table->bigInteger('creadit')->default(0);
                $table->timestamps();
                $table->softDeletes();
                $table->index(['username', 'is_enabled', 'limited'], 'idx_users_lookup');
            });
        }

        if (! Schema::hasTable('nas')) {
            Schema::create('nas', function (Blueprint $table) {
                $table->increments('id');
                $table->integer('mikrotik_server')->default(0);
                $table->string('mikrotik_domain', 100)->nullable();
                $table->string('mikrotik_port', 100)->nullable();
                $table->string('mikrotik_username', 100)->nullable();
                $table->string('mikrotik_password', 100)->nullable();
                $table->string('ssh_username', 32)->nullable();
                $table->string('ssh_password', 32)->nullable();
                $table->string('ssh_port', 32)->nullable();
                $table->integer('ssh_server')->default(0);
                $table->text('config')->nullable();
                $table->text('flag')->nullable();
                $table->integer('in_app')->default(1);
                $table->integer('unlimited')->default(0);
                $table->string('password_v2ray')->nullable();
                $table->string('port_v2ray')->nullable();
                $table->string('username_v2ray')->nullable();
                $table->string('cdn_address_v2ray')->nullable();
                $table->string('openvpn_profile')->nullable();
                $table->string('server_type')->default('l2tp');
                $table->string('name');
                $table->string('server_location')->nullable();
                $table->string('server_location_id')->nullable();
                $table->string('l2tp_address')->nullable();
                $table->string('secret')->default('123456');
                $table->string('ipaddress');
                $table->text('description')->nullable();
                $table->boolean('is_enabled')->default(true);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('groups')) {
            Schema::create('groups', function (Blueprint $table) {
                $table->increments('id');
                $table->integer('first_login')->default(1);
                $table->integer('sort_order')->default(0);
                $table->bigInteger('group_volume')->default(0);
                $table->integer('charge_id')->default(1);
                $table->string('group_type')->default('expire');
                $table->bigInteger('price')->default(0);
                $table->bigInteger('price_reseler')->default(0);
                $table->string('name');
                $table->enum('expire_type', ['no_expire', 'minutes', 'hours', 'days', 'month', 'year'])->default('no_expire');
                $table->string('expire_value')->nullable();
                $table->integer('multi_login')->default(200);
                $table->integer('is_enabled')->default(1);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('charge_lists')) {
            Schema::create('charge_lists', function (Blueprint $table) {
                $table->increments('id');
                $table->string('name', 600)->nullable();
                $table->integer('status')->default(1);
            });
        }

        if (! Schema::hasTable('charge_role')) {
            Schema::create('charge_role', function (Blueprint $table) {
                $table->increments('id');
                $table->integer('charge_id')->default(0);
                $table->string('ras_access', 200)->default('all');
                $table->bigInteger('max_bandwidth')->default(0);
                $table->bigInteger('rate_limit')->default(0);
                $table->string('access_days', 100)->default('Sunday,Saturday,Friday,Thursday,Wednesday,Tuesday,Monday');
                $table->string('start_at', 60)->default('00:00:00');
                $table->string('end_at', 60)->default('00:00:00');
            });
        }

        if (! Schema::hasTable('financial')) {
            Schema::create('financial', function (Blueprint $table) {
                $table->increments('id');
                $table->unsignedInteger('creator');
                $table->unsignedInteger('for')->index();
                $table->string('description')->nullable();
                $table->enum('type', ['plus', 'minus', 'plus_amn', 'minus_amn'])->nullable();
                $table->string('attachment')->nullable();
                $table->integer('approved')->default(1);
                $table->integer('price')->default(0);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('store_orders')) {
            Schema::create('store_orders', function (Blueprint $table) {
                $table->increments('id');
                $table->bigInteger('agent_id')->default(0)->index();
                $table->bigInteger('group_id')->nullable();
                $table->bigInteger('account_id')->nullable();
                $table->integer('user_id')->nullable()->index();
                $table->string('phone', 20)->nullable();
                $table->string('email')->nullable();
                $table->decimal('price', 12, 2)->default(0);
                $table->string('receipt_image', 500)->nullable();
                $table->string('status', 30)->default('pending')->index();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('user_accounts')) {
            Schema::create('user_accounts', function (Blueprint $table) {
                $table->increments('id');
                $table->bigInteger('user_id')->index();
                $table->bigInteger('account_id')->index();
                $table->timestamps();
                $table->unique(['user_id', 'account_id']);
            });
        }

        if (! Schema::hasTable('users_activity')) {
            Schema::create('users_activity', function (Blueprint $table) {
                $table->increments('id');
                $table->string('by')->nullable();
                $table->integer('user_id')->nullable()->index();
                $table->string('content')->nullable();
                $table->integer('agent_view')->default(0);
                $table->integer('admin_view')->default(0);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('users_last')) {
            Schema::create('users_last', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->string('username', 20)->nullable();
                $table->string('password');
                $table->unsignedInteger('creator')->nullable();
                $table->unsignedInteger('group_id')->default(0);
                $table->boolean('is_enabled')->default(true);
                $table->timestamp('expire_date')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('accounts_back')) {
            Schema::create('accounts_back', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->string('username', 20)->nullable();
                $table->string('password');
                $table->unsignedInteger('creator')->nullable();
                $table->unsignedInteger('group_id')->default(0);
                $table->enum('role', ['admin', 'user', 'agent'])->default('user');
                $table->boolean('is_enabled')->default(true);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('settings')) {
            Schema::create('settings', function (Blueprint $table) {
                $table->increments('id');
                $table->string('key', 400)->nullable();
                $table->string('group', 80)->nullable();
                $table->text('value')->nullable();
                $table->string('type', 20)->default('private');
            });
        }

        if (! Schema::hasTable('radcheck')) {
            Schema::create('radcheck', function (Blueprint $table) {
                $table->increments('id');
                $table->string('username', 200);
                $table->string('attribute', 200);
                $table->string('op', 40);
                $table->string('value', 180);
                $table->index('username');
            });
        }

        if (! Schema::hasTable('radreply')) {
            Schema::create('radreply', function (Blueprint $table) {
                $table->increments('id');
                $table->unsignedInteger('user_id');
                $table->string('attribute');
                $table->string('op')->default('=');
                $table->string('value');
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('radpostauth')) {
            Schema::create('radpostauth', function (Blueprint $table) {
                $table->increments('id');
                $table->string('username')->nullable()->index();
                $table->string('pass')->nullable();
                $table->string('reply')->nullable();
                $table->string('message')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('radacct')) {
            Schema::create('radacct', function (Blueprint $table) {
                $table->bigIncrements('radacctid');
                $table->integer('saved')->default(0);
                $table->string('acctsessionid', 64);
                $table->string('acctuniqueid', 64)->unique();
                $table->string('username', 64)->default('')->index();
                $table->string('groupname', 64)->default('');
                $table->string('realm', 64)->nullable();
                $table->string('nasipaddress', 15)->default('');
                $table->string('nasportid', 50)->nullable();
                $table->string('nasporttype', 32)->nullable();
                $table->dateTime('acctstarttime')->nullable();
                $table->dateTime('acctupdatetime')->nullable();
                $table->dateTime('acctstoptime')->nullable()->index();
                $table->integer('acctinterval')->nullable();
                $table->unsignedInteger('acctsessiontime')->nullable();
                $table->string('acctauthentic', 32)->nullable();
                $table->string('connectinfo_start', 50)->nullable();
                $table->string('connectinfo_stop', 50)->nullable();
                $table->bigInteger('acctinputoctets')->nullable();
                $table->bigInteger('acctoutputoctets')->nullable();
                $table->string('calledstationid', 50)->default('');
                $table->string('callingstationid', 50)->default('');
                $table->string('acctterminatecause', 32)->default('');
                $table->string('servicetype', 32)->nullable();
                $table->string('framedprotocol', 32)->nullable();
                $table->string('framedipaddress', 15)->default('');
                $table->string('framedipv6address', 44)->default('');
                $table->string('framedipv6prefix', 44)->default('');
                $table->string('framedinterfaceid', 44)->default('');
                $table->string('delegatedipv6prefix', 44)->default('');
                $table->index('acctstarttime');
                $table->index('acctsessionid');
            });
        }

        if (! Schema::hasTable('mobile_tokens')) {
            Schema::create('mobile_tokens', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('user_id')->index();
                $table->string('token', 64)->unique();
                $table->unsignedBigInteger('expire_time')->default(0);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('blog')) {
            Schema::create('blog', function (Blueprint $table) {
                $table->id();
                $table->string('title');
                $table->longText('content');
                $table->string('show_for', 20)->default('mobile');
                $table->boolean('published')->default(true);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('agent_hidden_groups')) {
            Schema::create('agent_hidden_groups', function (Blueprint $table) {
                $table->increments('id');
                $table->integer('agent_id');
                $table->integer('group_id');
                $table->timestamps();
                $table->unique(['agent_id', 'group_id']);
            });
        }

        if (! Schema::hasTable('agent_plan_prices')) {
            Schema::create('agent_plan_prices', function (Blueprint $table) {
                $table->increments('id');
                $table->bigInteger('agent_id');
                $table->bigInteger('group_id');
                $table->decimal('selling_price', 15, 2);
                $table->timestamps();
                $table->unique(['agent_id', 'group_id']);
            });
        }

        if (! Schema::hasTable('agent_stores')) {
            Schema::create('agent_stores', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->boolean('is_active')->default(false);
                $table->string('title')->nullable();
                $table->string('support_id')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('agent_bank_accounts')) {
            Schema::create('agent_bank_accounts', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->enum('type', ['crypto', 'card'])->default('card');
                $table->string('bank_name');
                $table->string('account_name');
                $table->string('card_number', 2000);
                $table->string('sheba_number', 50)->nullable();
                $table->integer('is_show')->default(1);
                $table->string('account_number', 50)->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        // Legacy tables are shared with the existing installation; do not drop them.
    }
};
