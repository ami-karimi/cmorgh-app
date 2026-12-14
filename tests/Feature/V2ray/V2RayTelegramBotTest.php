<?php

namespace Tests\Feature\V2Ray;

use App\Models\Accounts;
use App\Models\AuditLog;
use App\Models\Financial;
use App\Models\Setting;
use App\Models\User;
use App\Modules\V2ray\Models\XuiClient;
use App\Services\V2Ray\V2RayCreationService;
use App\Telegram\Conversations\V2RayCreateConversation;
use App\Telegram\Conversations\V2RaySearchConversation;
use App\Telegram\Conversations\V2RayTextInputConversation;
use App\Telegram\Handlers\V2RayHandler;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\Support\V2RayBotFixtures;
use Tests\TestCase;

class V2RayTelegramBotTest extends TestCase
{
    use RefreshDatabase;
    use V2RayBotFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        $this->fakeXuiPanel();
        Setting::set('CREATE_V2_ACCOUNT', '1');
        Setting::set('V2RAY_EXTRA_TRAFFIC_PRICE_PER_GB', '10000');
    }

    private function actors(): array
    {
        $admin = $this->makeUser('admin', 0, ['telegram_id' => '3001']);
        $agent = $this->makeUser('agent', 0, ['telegram_id' => '3002']);
        $sub = $this->makeUser('sub_agent', $agent->id, ['telegram_id' => '3003']);
        $customer = $this->makeUser('customer', $agent->id, ['telegram_id' => '3004']);
        $otherAgent = $this->makeUser('agent', 0, ['telegram_id' => '3005']);
        $otherCustomer = $this->makeUser('customer', $otherAgent->id, ['telegram_id' => '3006']);

        return [$admin, $agent, $sub, $customer, $otherAgent, $otherCustomer];
    }

    public function test_guest_cannot_call_v2ray_callbacks(): void
    {
        $bot = $this->fakeBot(99999);
        $bot->hearCallbackQueryData('v2r:menu');
        $this->syncUpdate($bot);

        (new V2RayHandler())->handleCallback($bot, 'menu');

        $bot->assertReply('answerCallbackQuery', [
            'text' => '⛔ حساب شما فعال نیست یا به تلگرام متصل نشده است.',
            'show_alert' => true,
        ]);
    }

    public function test_role_specific_menus_render_with_role_buttons(): void
    {
        [$admin, $agent, $sub, $customer] = $this->actors();

        $adminBot = $this->fakeBot(3001);
        (new V2RayHandler())->open($adminBot);
        $adminBody = $this->lastRequest($adminBot)['body'];
        $this->assertStringContainsString('مدیریت سرویس‌های V2Ray', $adminBody);
        $this->assertStringContainsString('v2r:create', $adminBody);
        $this->assertStringContainsString('v2r:report:1', $adminBody);

        $agentBot = $this->fakeBot(3002);
        (new V2RayHandler())->open($agentBot);
        $agentBody = $this->lastRequest($agentBot)['body'];
        $this->assertStringContainsString('سرویس‌های V2Ray', $agentBody);
        $this->assertStringContainsString('v2r:sales:1', $agentBody);
        $this->assertStringNotContainsString('v2r:report:1', $agentBody);

        $subBot = $this->fakeBot(3003);
        (new V2RayHandler())->open($subBot);
        $this->assertStringContainsString('زیرنماینده', $this->lastRequest($subBot)['body']);

        $customerBot = $this->fakeBot(3004);
        (new V2RayHandler())->open($customerBot);
        $customerBody = $this->lastRequest($customerBot)['body'];
        $this->assertStringContainsString('سرویس‌های V2Ray من', $customerBody);
        $this->assertStringContainsString('v2r:create', $customerBody);
        $this->assertStringContainsString('v2r:myhistory', $customerBody);
        $this->assertStringNotContainsString('v2r:report', $customerBody);
        $this->assertStringNotContainsString('v2r:nodes', $customerBody);
    }

    public function test_customer_cannot_view_or_fetch_another_customers_config_or_service(): void
    {
        [, , , $customer, , $otherCustomer] = $this->actors();
        [$group, $server, $inbound] = $this->makeSaleablePlan([], ['api_token' => 'secret-token-xyz']);
        $own = $this->makeV2RayAccount($customer, $group, [], $inbound);
        $foreign = $this->makeV2RayAccount($otherCustomer, $group, ['username' => 'foreign_v2'], $inbound);

        $bot = $this->callbackBot($customer, 'v2r:show:' . $foreign->id . ':all:0:0:0:1:0');
        (new V2RayHandler())->handleCallback($bot, 'show:' . $foreign->id . ':all:0:0:0:1:0');
        $this->assertStringNotContainsString('foreign_v2', $this->lastRequest($bot)['body']);
        $this->assertStringContainsString('یافت نشد', $this->lastRequest($bot)['body']);

        $bot2 = $this->callbackBot($customer, 'v2r:cfg:' . $foreign->id);
        (new V2RayHandler())->handleCallback($bot2, 'cfg:' . $foreign->id);
        $this->assertStringNotContainsString('/v2ray/sub/', $this->lastRequest($bot2)['body']);
        $this->assertStringNotContainsString('foreign_v2', $this->lastRequest($bot2)['body']);

        $ownBot = $this->callbackBot($customer, 'v2r:show:' . $own->id . ':all:0:0:0:1:0');
        (new V2RayHandler())->handleCallback($ownBot, 'show:' . $own->id . ':all:0:0:0:1:0');
        $ownBody = $this->lastRequest($ownBot)['body'];
        $this->assertStringContainsString($own->username, $ownBody);
        $this->assertStringNotContainsString('secret-token-xyz', $ownBody);
        $this->assertStringNotContainsString(self::PANEL, $ownBody);

        $ownCfgBot = $this->callbackBot($customer, 'v2r:cfg:' . $own->id);
        (new V2RayHandler())->handleCallback($ownCfgBot, 'cfg:' . $own->id);
        $cfgBody = $this->lastRequest($ownCfgBot)['body'];
        $this->assertStringContainsString('/v2ray/sub/', $cfgBody);
        $this->assertStringNotContainsString('secret-token-xyz', $cfgBody);
        $this->assertStringNotContainsString(self::PANEL, $cfgBody);
    }

    public function test_customer_cannot_trigger_admin_or_reseller_actions(): void
    {
        [, , , $customer] = $this->actors();
        [$group, $server, $inbound] = $this->makeSaleablePlan();
        $account = $this->makeV2RayAccount($customer, $group, [], $inbound);

        foreach (['toggle:' . $account->id, 'delete:' . $account->id, 'vol:' . $account->id, 'exp:' . $account->id, 'node:' . $account->id, 'label:' . $account->id] as $payload) {
            $bot = $this->callbackBot($customer, 'v2r:' . $payload);
            (new V2RayHandler())->handleCallback($bot, $payload);
            $this->assertStringNotContainsString('secret-token-xyz', $this->lastRequest($bot)['body']);
            $this->assertNotNull(Accounts::find($account->id));
            $this->assertTrue((bool) $account->fresh()->is_enabled);
        }

        $nodesBot = $this->callbackBot($customer, 'v2r:nodes:1');
        (new V2RayHandler())->handleCallback($nodesBot, 'nodes:1');
        $this->assertStringContainsString('مجاز نیست', $this->lastRequest($nodesBot)['body']);
        $this->assertStringNotContainsString(self::PANEL, $this->lastRequest($nodesBot)['body']);

        $this->assertSame(0, AuditLog::whereIn('action', ['v2ray.volume_adjusted', 'v2ray.node_changed', 'v2ray.deleted'])->count());
    }

    public function test_agent_cannot_toggle_or_send_foreign_service(): void
    {
        [, $agent, , , , $otherCustomer] = $this->actors();
        $foreign = $this->makeV2RayAccount($otherCustomer, null, ['username' => 'foreign_v2']);

        $toggleBot = $this->callbackBot($agent, 'v2r:toggle:' . $foreign->id);
        (new V2RayHandler())->handleCallback($toggleBot, 'toggle:' . $foreign->id);
        $this->assertStringContainsString('یافت نشد', $this->lastRequest($toggleBot)['body']);

        $sendBot = $this->callbackBot($agent, 'v2r:send:' . $foreign->id);
        (new V2RayHandler())->handleCallback($sendBot, 'send:' . $foreign->id);
        $this->assertTrue($this->hasRequest($sendBot, 'answerCallbackQuery', 'یافت نشد'));
        $this->assertFalse($this->hasRequest($sendBot, 'sendMessage', '/v2ray/sub/'));
        $this->assertTrue((bool) $foreign->fresh()->is_enabled);
    }

    public function test_reseller_can_send_subscription_to_linked_customer(): void
    {
        [, $agent, , $customer] = $this->actors();
        $customer->update(['telegram_id' => '888001']);
        $account = $this->makeV2RayAccount($customer);
        $subscription = $account->v2raySubscription;

        $bot = $this->callbackBot($agent, 'v2r:send:' . $account->id);
        (new V2RayHandler())->handleCallback($bot, 'send:' . $account->id);

        $this->assertTrue($this->hasRequest($bot, 'sendMessage', '/v2ray/sub/', '888001'));
        $this->assertNotNull($subscription);
    }

    public function test_list_paginates_filters_and_nodes_are_role_limited(): void
    {
        [, $agent, , $customer] = $this->actors();
        [$group, $server, $inbound] = $this->makeSaleablePlan();
        for ($i = 0; $i < 8; $i++) {
            $this->makeV2RayAccount($customer, $group, ['username' => 'bot_list_' . $i], $inbound);
        }

        $bot = $this->callbackBot($customer, 'v2r:list:all:0:0:0:2');
        (new V2RayHandler())->handleCallback($bot, 'list:all:0:0:0:2');
        $body = $this->lastRequest($bot)['body'];
        $this->assertStringContainsString('صفحه 2 از 2', $body);
        $this->assertStringContainsString('v2r:show:', $body);

        $expired = $this->makeV2RayAccount($customer, $group, ['username' => 'bot_expired', 'expire_date' => now()->subDay(), 'expired' => 1], $inbound);
        $filterBot = $this->callbackBot($customer, 'v2r:list:expired:0:0:0:1');
        (new V2RayHandler())->handleCallback($filterBot, 'list:expired:0:0:0:1');
        $filterBody = $this->lastRequest($filterBot)['body'];
        $this->assertStringContainsString('bot_expired', $filterBody);
        $this->assertStringNotContainsString('bot_list_0', $filterBody);

        $nodeFilterBot = $this->callbackBot($customer, 'v2r:list:all:' . $server->id . ':0:0:1');
        (new V2RayHandler())->handleCallback($nodeFilterBot, 'list:all:' . $server->id . ':0:0:1');
        $this->assertStringContainsString('8', $this->lastRequest($nodeFilterBot)['body']);

        $nodeBot = $this->callbackBot($agent, 'v2r:nodes:1');
        (new V2RayHandler())->handleCallback($nodeBot, 'nodes:1');
        $nodeBody = $this->lastRequest($nodeBot)['body'];
        $this->assertStringContainsString('سرورهای V2Ray', $nodeBody);
        $this->assertStringNotContainsString('secret-token-xyz', $nodeBody);
    }

    public function test_search_conversation_finds_accounts_and_renders_result(): void
    {
        [, , , $customer] = $this->actors();
        [$group, $server, $inbound] = $this->makeSaleablePlan();
        $target = $this->makeV2RayAccount($customer, $group, ['username' => 'find_me_v2'], $inbound);
        for ($i = 0; $i < 7; $i++) {
            $this->makeV2RayAccount($customer, $group, ['username' => 'find_me_extra_' . $i], $inbound);
        }

        $tg = (int) $customer->telegram_id;
        $bot = $this->fakeBot($tg);
        $bot->hearText('search');
        $this->syncUpdate($bot);
        $conversation = V2RaySearchConversation::begin($bot, $tg, $tg);
        $this->assertStringContainsString('جستجوی سرویس V2Ray', $this->lastRequest($bot)['body']);

        $bot->hearText('find_me_v2');
        $this->syncUpdate($bot);
        $conversation($bot);

        $body = $this->lastRequest($bot)['body'];
        $this->assertStringContainsString('find_me_v2', $body);
        $this->assertStringContainsString('تعداد نتایج: 1', $body);
        $this->assertStringContainsString('v2r:show:' . $target->id, $body);
    }

    public function test_admin_toggle_requires_confirmation_and_executes_once(): void
    {
        [$admin, , , $customer] = $this->actors();
        $account = $this->makeV2RayAccount($customer);

        $bot = $this->callbackBot($admin, 'v2r:toggle:' . $account->id);
        (new V2RayHandler())->handleCallback($bot, 'toggle:' . $account->id);
        $body = $this->lastRequest($bot)['body'];
        $this->assertStringContainsString('تأیید غیرفعال‌سازی', $body);
        $this->assertStringContainsString('v2r:cf:', $body);
        $this->assertTrue((bool) $account->fresh()->is_enabled);

        preg_match('/v2r:cf:([a-z0-9]+)/', $body, $m);
        $token = $m[1] ?? '';
        $this->assertNotSame('', $token);

        $confirmBot = $this->callbackBot($admin, 'v2r:cf:' . $token);
        (new V2RayHandler())->handleCallback($confirmBot, 'cf:' . $token);
        $this->assertStringContainsString('غیرفعال شد', $this->lastRequest($confirmBot)['body']);
        $this->assertFalse((bool) $account->fresh()->is_enabled);
        $this->assertDatabaseHas('audit_logs', ['action' => 'v2ray.status_changed', 'entity_id' => $account->id]);
        Http::assertSent(fn ($request) => str_contains($request->url(), '/panel/api/clients/update/'));

        $replayBot = $this->callbackBot($admin, 'v2r:cf:' . $token);
        (new V2RayHandler())->handleCallback($replayBot, 'cf:' . $token);
        $this->assertStringContainsString('منقضی شده', $this->lastRequest($replayBot)['body']);
        $this->assertFalse((bool) $account->fresh()->is_enabled);
    }

    public function test_admin_delete_confirmation_removes_only_service(): void
    {
        [$admin, , , $customer] = $this->actors();
        $account = $this->makeV2RayAccount($customer);

        $bot = $this->callbackBot($admin, 'v2r:delete:' . $account->id);
        (new V2RayHandler())->handleCallback($bot, 'delete:' . $account->id);
        $body = $this->lastRequest($bot)['body'];
        $this->assertStringContainsString('تأیید حذف', $body);
        preg_match('/v2r:cf:([a-z0-9]+)/', $body, $m);

        $confirmBot = $this->callbackBot($admin, 'v2r:cf:' . ($m[1] ?? ''));
        (new V2RayHandler())->handleCallback($confirmBot, 'cf:' . ($m[1] ?? ''));
        $this->assertNull(Accounts::find($account->id));
        $this->assertNotNull(User::find($customer->id));
    }

    public function test_customer_renew_callback_flow_charges_wallet_and_updates_panel(): void
    {
        [, $agent, , $customer] = $this->actors();
        $this->credit($customer, 500000);
        $this->credit($agent, 500000);
        $oldGroup = $this->makeV2RayPlan(['name' => 'V2Ray Old']);
        $newGroup = $this->makeV2RayPlan(['name' => 'V2Ray New', 'price' => 120000, 'price_reseler' => 80000, 'group_volume' => 50]);
        $account = $this->makeV2RayAccount($customer, $oldGroup);
        $oldExpiry = $account->expire_date->copy();

        $plansBot = $this->callbackBot($customer, 'v2r:renew:' . $account->id);
        (new V2RayHandler())->handleCallback($plansBot, 'renew:' . $account->id);
        $this->assertStringContainsString('v2r:rq:' . $account->id . ':' . $newGroup->id, $this->lastRequest($plansBot)['body']);

        $previewBot = $this->callbackBot($customer, 'v2r:rq:' . $account->id . ':' . $newGroup->id);
        (new V2RayHandler())->handleCallback($previewBot, 'rq:' . $account->id . ':' . $newGroup->id);
        $previewBody = $this->lastRequest($previewBot)['body'];
        $this->assertStringContainsString('تأیید نهایی تمدید V2Ray', $previewBody);
        preg_match('/v2r:rc:([a-z0-9]+)/', $previewBody, $m);
        $token = $m[1] ?? '';
        $this->assertNotSame('', $token);

        $confirmBot = $this->callbackBot($customer, 'v2r:rc:' . $token);
        (new V2RayHandler())->handleCallback($confirmBot, 'rc:' . $token);
        $this->assertStringContainsString('با موفقیت تمدید شد', $this->lastRequest($confirmBot)['body']);
        $fresh = $account->fresh();
        $this->assertSame((int) $newGroup->id, (int) $fresh->group_id);
        $this->assertGreaterThan($oldExpiry, $fresh->expire_date);
        $this->assertSame(50 * 1024 * 1024 * 1024, (int) $fresh->max_usage);
        $this->assertSame(500000 - 120000, $customer->fresh()->balance);
        $this->assertSame(500000 - 80000, $agent->fresh()->balance);

        $replayBot = $this->callbackBot($customer, 'v2r:rc:' . $token);
        (new V2RayHandler())->handleCallback($replayBot, 'rc:' . $token);
        $this->assertStringContainsString('قبلاً', $this->lastRequest($replayBot)['body']);
        $this->assertSame(500000 - 120000, $customer->fresh()->balance);
    }

    public function test_customer_addon_callback_flow_charges_and_increases_volume(): void
    {
        [, $agent, , $customer] = $this->actors();
        $this->credit($customer, 500000);
        $this->credit($agent, 500000);
        $agent->update(['discount_percent' => 40]);
        $group = $this->makeV2RayPlan();
        $account = $this->makeV2RayAccount($customer, $group);
        $oldMax = (int) $account->max_usage;

        $menuBot = $this->callbackBot($customer, 'v2r:add:' . $account->id);
        (new V2RayHandler())->handleCallback($menuBot, 'add:' . $account->id);
        $menuBody = $this->lastRequest($menuBot)['body'];
        $this->assertStringContainsString('v2r:aq:' . $account->id . ':10', $menuBody);
        $this->assertStringContainsString('100,000', $menuBody);

        $previewBot = $this->callbackBot($customer, 'v2r:aq:' . $account->id . ':10');
        (new V2RayHandler())->handleCallback($previewBot, 'aq:' . $account->id . ':10');
        $previewBody = $this->lastRequest($previewBot)['body'];
        $this->assertStringContainsString('تأیید خرید ترافیک اضافه V2Ray', $previewBody);
        preg_match('/v2r:ac:([a-z0-9]+)/', $previewBody, $m);
        $token = $m[1] ?? '';

        $confirmBot = $this->callbackBot($customer, 'v2r:ac:' . $token);
        (new V2RayHandler())->handleCallback($confirmBot, 'ac:' . $token);
        $this->assertStringContainsString('با موفقیت اضافه شد', $this->lastRequest($confirmBot)['body']);
        $this->assertSame($oldMax + 10 * 1024 * 1024 * 1024, (int) $account->fresh()->max_usage);
        $this->assertSame(500000 - 100000, $customer->fresh()->balance);
        $this->assertSame(500000 - 60000, $agent->fresh()->balance);

        $replay = $this->callbackBot($customer, 'v2r:ac:' . $token);
        (new V2RayHandler())->handleCallback($replay, 'ac:' . $token);
        $this->assertStringContainsString('قبلاً', $this->lastRequest($replay)['body']);
        $this->assertSame($oldMax + 10 * 1024 * 1024 * 1024, (int) $account->fresh()->max_usage);
    }

    public function test_customer_creation_conversation_creates_v2ray_service(): void
    {
        [, $agent, , $customer] = $this->actors();
        $this->credit($customer, 500000);
        $this->credit($agent, 500000);
        [$group, $server] = $this->makeSaleablePlan();
        $tg = (int) $customer->telegram_id;

        $bot = $this->fakeBot($tg);
        $bot->hearCallbackQueryData('v2r:create');
        $this->syncUpdate($bot);
        $conversation = V2RayCreateConversation::begin($bot, $tg, $tg);

        $bot->hearCallbackQueryData('v2c:plan:' . $group->id);
        $this->syncUpdate($bot);
        $conversation($bot);

        $bot->hearCallbackQueryData('v2c:node:' . $server->id);
        $this->syncUpdate($bot);
        $conversation($bot);

        $body = $this->lastRequest($bot)['body'];
        $this->assertStringContainsString('پیش‌فاکتور ایجاد سرویس V2Ray', $body);
        preg_match('/v2c:confirm:([a-z0-9]+)/', $body, $m);
        $token = $m[1] ?? '';
        $this->assertNotSame('', $token);

        $bot->hearCallbackQueryData('v2c:confirm:' . $token);
        $this->syncUpdate($bot);
        $conversation($bot);

        $successBody = $this->lastRequest($bot)['body'];
        $this->assertStringContainsString('با موفقیت ایجاد شد', $successBody);
        $this->assertStringContainsString('/v2ray/sub/', $successBody);
        $account = Accounts::where('service_group', 'v2ray')->first();
        $this->assertNotNull($account);
        $this->assertNotNull(XuiClient::where('account_id', $account->id)->first());
        $this->assertSame(500000 - 100000, $customer->fresh()->balance);
        $this->assertSame(500000 - 60000, $agent->fresh()->balance);
    }

    public function test_admin_creation_conversation_creates_for_existing_customer_without_charge(): void
    {
        [$admin, , , $customer] = $this->actors();
        [$group, $server] = $this->makeSaleablePlan();
        $tg = (int) $admin->telegram_id;

        $bot = $this->fakeBot($tg);
        $bot->hearCallbackQueryData('v2r:create');
        $this->syncUpdate($bot);
        $conversation = V2RayCreateConversation::begin($bot, $tg, $tg);

        $bot->hearCallbackQueryData('v2c:csel:' . $customer->id);
        $this->syncUpdate($bot);
        $conversation($bot);

        $bot->hearCallbackQueryData('v2c:plan:' . $group->id);
        $this->syncUpdate($bot);
        $conversation($bot);

        $bot->hearCallbackQueryData('v2c:node:' . $server->id);
        $this->syncUpdate($bot);
        $conversation($bot);

        $bot->hearCallbackQueryData('v2c:skip_title');
        $this->syncUpdate($bot);
        $conversation($bot);

        $body = $this->lastRequest($bot)['body'];
        $this->assertStringContainsString('صدور مدیریتی', $body);
        preg_match('/v2c:confirm:([a-z0-9]+)/', $body, $m);

        $bot->hearCallbackQueryData('v2c:confirm:' . ($m[1] ?? ''));
        $this->syncUpdate($bot);
        $conversation($bot);

        $account = Accounts::where('service_group', 'v2ray')->first();
        $this->assertNotNull($account);
        $this->assertSame((int) $customer->id, (int) $account->creator);
        $this->assertSame(0, Financial::where('type', 'minus')->count());
        $this->assertStringContainsString('با موفقیت ایجاد شد', $this->lastRequest($bot)['body']);
    }

    public function test_admin_can_disable_and_enable_reseller_v2ray_access_with_confirmation(): void
    {
        [$admin, $agent, $sub, $customer] = $this->actors();
        $creation = app(V2RayCreationService::class);
        $this->assertTrue($creation->canCreate($agent));

        $bot = $this->callbackBot($admin, 'v2r:vtg:' . $agent->id);
        (new V2RayHandler())->handleCallback($bot, 'vtg:' . $agent->id);
        $body = $this->lastRequest($bot)['body'];
        $this->assertStringContainsString('تأیید تغییر دسترسی فروش V2Ray', $body);
        preg_match('/v2r:cf:([a-z0-9]+)/', $body, $m);
        $this->assertNotSame('', $m[1] ?? '');

        $confirmBot = $this->callbackBot($admin, 'v2r:cf:' . $m[1]);
        (new V2RayHandler())->handleCallback($confirmBot, 'cf:' . $m[1]);
        $this->assertSame(0, (int) $agent->fresh()->v2ray_enabled);
        $this->assertDatabaseHas('audit_logs', ['action' => 'v2ray.reseller_access_changed', 'entity_id' => $agent->id]);
        $this->assertStringContainsString('غیرفعال شد', $this->lastRequest($confirmBot)['body']);

        $this->assertFalse($creation->canCreate($agent->fresh()));
        $this->assertFalse($creation->canCreate($sub->fresh()));
        $this->assertFalse($creation->canCreate($customer->fresh()));

        $denyBot = $this->callbackBot($agent->fresh(), 'v2r:vtg:' . $agent->id);
        (new V2RayHandler())->handleCallback($denyBot, 'vtg:' . $agent->id);
        $this->assertStringContainsString('فقط توسط مدیر کل', $this->lastRequest($denyBot)['body']);

        $enableBot = $this->callbackBot($admin, 'v2r:vtg:' . $agent->id);
        (new V2RayHandler())->handleCallback($enableBot, 'vtg:' . $agent->id);
        preg_match('/v2r:cf:([a-z0-9]+)/', $this->lastRequest($enableBot)['body'], $m2);
        $confirm2 = $this->callbackBot($admin, 'v2r:cf:' . ($m2[1] ?? ''));
        (new V2RayHandler())->handleCallback($confirm2, 'cf:' . ($m2[1] ?? ''));
        $this->assertSame(1, (int) $agent->fresh()->v2ray_enabled);
        $this->assertTrue($creation->canCreate($agent->fresh()));
    }

    public function test_text_input_conversation_handles_admin_expiry_date_and_syncs_panel(): void
    {
        [$admin, , , $customer] = $this->actors();
        $account = $this->makeV2RayAccount($customer);
        $tg = (int) $admin->telegram_id;

        $bot = $this->fakeBot($tg);
        $bot->hearCallbackQueryData('v2r:custom:' . $account->id . ':expiry');
        $this->syncUpdate($bot);
        $conversation = V2RayTextInputConversation::begin($bot, $tg, $tg, ['expiry', $account->id]);

        $bot->hearText('not-a-date');
        $this->syncUpdate($bot);
        $conversation($bot);
        $this->assertStringContainsString('قالب', $this->lastRequest($bot)['body']);

        $bot->hearText('1405/08/21 14:30');
        $this->syncUpdate($bot);
        $conversation($bot);
        $body = $this->lastRequest($bot)['body'];
        $this->assertStringContainsString('تأیید تغییر تاریخ انقضا', $body);
        preg_match('/v2r:cf:([a-z0-9]+)/', $body, $m);

        $confirmBot = $this->callbackBot($admin, 'v2r:cf:' . ($m[1] ?? ''));
        (new V2RayHandler())->handleCallback($confirmBot, 'cf:' . ($m[1] ?? ''));
        $fresh = $account->fresh();
        $this->assertSame('1405/08/21', \Morilog\Jalali\Jalalian::fromCarbon($fresh->expire_date)->format('Y/m/d'));
        $this->assertStringContainsString('تاریخ انقضا با موفقیت تغییر کرد', $this->lastRequest($confirmBot)['body']);
        Http::assertSent(fn ($request) => str_contains($request->url(), '/panel/api/clients/update/'));
    }

    public function test_admin_agent_report_shows_margin_and_access_button(): void
    {
        [$admin, $agent] = $this->actors();
        $this->makeSaleablePlan();

        $bot = $this->callbackBot($admin, 'v2r:agent:' . $agent->id);
        (new V2RayHandler())->handleCallback($bot, 'agent:' . $agent->id);
        $body = $this->lastRequest($bot)['body'];
        $this->assertStringContainsString('اختلاف قیمت خرید و فروش', $body);
        $this->assertStringContainsString('v2r:vtg:' . $agent->id, $body);
        $this->assertStringContainsString('دسترسی فروش V2Ray', $body);

        $salesBot = $this->callbackBot($agent, 'v2r:sales:1');
        (new V2RayHandler())->handleCallback($salesBot, 'sales:1');
        $this->assertStringContainsString('اختلاف قیمت خرید و فروش', $this->lastRequest($salesBot)['body']);
    }
}
