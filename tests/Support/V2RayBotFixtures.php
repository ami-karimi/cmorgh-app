<?php

namespace Tests\Support;

use App\Models\Accounts;
use App\Models\Financial;
use App\Models\Group;
use App\Models\User;
use App\Modules\V2ray\Models\XuiGroupInbound;
use App\Modules\V2ray\Models\XuiInbound;
use App\Modules\V2ray\Models\XuiServer;
use App\Modules\V2ray\Services\Provisioner;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use SergiX44\Nutgram\Nutgram;
use SergiX44\Nutgram\Telegram\Types\User\User as TelegramUser;

trait V2RayBotFixtures
{
    protected const PANEL = 'https://panel.test:2053';

    protected function fakeXuiPanel(): void
    {
        Http::fake([
            self::PANEL . '/*' => Http::response(['success' => true, 'msg' => 'ok', 'obj' => null]),
        ]);
    }

    protected function makeUser(string $role, int $creator = 0, array $attrs = []): User
    {
        return User::create(array_merge([
            'name' => $role . ' ' . Str::random(4),
            'phone' => '09' . random_int(100000000, 999999999),
            'email' => Str::random(10) . '@example.test',
            'telegram_id' => (string) random_int(1000000, 9999999),
            'password' => Hash::make('secret'),
            'role' => $role,
            'creator' => $creator,
            'is_active' => 1,
        ], $attrs));
    }

    protected function makeV2RayPlan(array $attrs = []): Group
    {
        return Group::create(array_merge([
            'name' => 'V2Ray Test 30GB',
            'service_group' => 'v2ray',
            'first_login' => 0,
            'sort_order' => 1,
            'group_volume' => 30,
            'charge_id' => 0,
            'group_type' => 'expire',
            'price' => 100000,
            'price_reseler' => 60000,
            'expire_type' => 'days',
            'expire_value' => '30',
            'multi_login' => 1,
            'is_enabled' => 1,
        ], $attrs));
    }

    protected function makeXuiServer(array $attrs = []): XuiServer
    {
        return XuiServer::create(array_merge([
            'name' => 'DE-1',
            'base_url' => self::PANEL,
            'auth_mode' => 'token',
            'api_token' => 'tok',
            'is_enabled' => true,
            'is_saleable' => true,
            'priority' => 10,
            'region' => 'Germany',
        ], $attrs));
    }

    protected function makeXuiInbound(XuiServer $server, array $attrs = []): XuiInbound
    {
        return XuiInbound::create(array_merge([
            'xui_server_id' => $server->id,
            'remote_id' => 3,
            'remark' => 'VLESS-443',
            'tag' => 'in-443',
            'protocol' => 'vless',
            'port' => 443,
            'network' => 'tcp',
            'security' => 'reality',
            'settings' => ['clients' => []],
            'stream_settings' => ['network' => 'tcp', 'security' => 'reality'],
            'enable' => true,
            'is_saleable' => true,
        ], $attrs));
    }

    protected function attachPlanInbound(Group $group, XuiInbound $inbound, int $priority = 1): XuiGroupInbound
    {
        return XuiGroupInbound::create([
            'group_id' => $group->id,
            'xui_inbound_id' => $inbound->id,
            'priority' => $priority,
        ]);
    }

    /** @return array{0:Group,1:XuiServer,2:XuiInbound} */
    protected function makeSaleablePlan(array $groupAttrs = [], array $serverAttrs = []): array
    {
        $group = $this->makeV2RayPlan($groupAttrs);
        $server = $this->makeXuiServer($serverAttrs);
        $inbound = $this->makeXuiInbound($server);
        $this->attachPlanInbound($group, $inbound);

        return [$group, $server, $inbound];
    }

    protected function credit(User $user, int $amount, ?int $creator = null): Financial
    {
        return Financial::create([
            'creator' => $creator ?? $user->id,
            'for' => $user->id,
            'type' => 'plus',
            'price' => $amount,
            'approved' => 1,
            'description' => 'test credit',
        ]);
    }

    protected function makeV2RayAccount(User $owner, ?Group $group = null, array $attrs = [], ?XuiInbound $inbound = null): Accounts
    {
        $group ??= $this->makeV2RayPlan();
        if (\App\Modules\V2ray\Services\PlanCatalog::allowedInbounds($group)->isEmpty()) {
            $server = $this->makeXuiServer();
            $created = $this->makeXuiInbound($server);
            $this->attachPlanInbound($group, $created);
        }

        $account = Accounts::create(array_merge([
            'username' => 'v2_' . Str::random(6),
            'password' => Str::random(8),
            'name' => $owner->name,
            'phonenumber' => $owner->phone,
            'group_id' => $group->id,
            'creator' => $owner->id,
            'service_group' => 'v2ray',
            'multi_login' => 1,
            'expire_type' => 'days',
            'expire_value' => '30',
            'expire_date' => now()->addDays(20),
            'first_login' => now(),
            'expire_set' => 1,
            'usage' => 5 * 1024 * 1024 * 1024,
            'max_usage' => 30 * 1024 * 1024 * 1024,
            'is_enabled' => 1,
            'expired' => 0,
        ], $attrs));

        DB::table('user_accounts')->insert([
            'user_id' => $owner->id,
            'account_id' => $account->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        app(Provisioner::class)->provision($account, $group, $inbound);

        return $account->fresh(['group', 'v2rayClient.server', 'v2raySubscription']);
    }

    protected function telegramUser(int $id): TelegramUser
    {
        $user = new TelegramUser();
        $user->id = $id;
        $user->is_bot = false;
        $user->first_name = 'Test ' . $id;

        return $user;
    }

    protected function fakeBot(int $telegramId): Nutgram
    {
        $bot = Nutgram::fake();
        $bot->setCommonUser($this->telegramUser($telegramId));
        $bot->hearText('/start');
        $this->syncUpdate($bot);

        return $bot;
    }

    protected function syncUpdate(Nutgram $bot): void
    {
        $mode = $bot->getContainer()->get(\SergiX44\Nutgram\RunningMode\RunningMode::class);
        $modeProperty = new \ReflectionProperty($mode, 'update');
        $modeProperty->setAccessible(true);

        $botProperty = new \ReflectionProperty($bot, 'update');
        $botProperty->setAccessible(true);
        $botProperty->setValue($bot, $modeProperty->getValue($mode));
    }

    protected function callbackBot(User $user, string $data): Nutgram
    {
        $bot = $this->fakeBot((int) $user->telegram_id);
        $bot->hearCallbackQueryData($data);
        $this->syncUpdate($bot);

        return $bot;
    }

    /** Read the last recorded request body (json or form) from FakeNutgram. */
    protected function lastRequest(Nutgram $bot): array
    {
        $property = new \ReflectionProperty($bot, 'testingHistory');
        $property->setAccessible(true);
        $history = $property->getValue($bot);
        $last = end($history);
        if (! $last) {
            return ['path' => '', 'body' => '', 'json' => []];
        }

        $request = array_values($last)[0];
        $body = (string) $request->getBody();
        $decoded = json_decode($body, true);

        return ['path' => $request->getUri()->getPath(), 'body' => $body, 'json' => is_array($decoded) ? $decoded : []];
    }

    /** @return array<int,array{path:string,body:string}> */
    protected function allRequests(Nutgram $bot): array
    {
        $property = new \ReflectionProperty($bot, 'testingHistory');
        $property->setAccessible(true);
        $out = [];
        foreach ($property->getValue($bot) ?? [] as $entry) {
            $request = array_values($entry)[0];
            $out[] = ['path' => $request->getUri()->getPath(), 'body' => (string) $request->getBody()];
        }

        return $out;
    }

    protected function hasRequest(Nutgram $bot, string $path, string ...$needles): bool
    {
        foreach ($this->allRequests($bot) as $request) {
            if ($request['path'] !== ltrim($path, '/')) {
                continue;
            }
            foreach ($needles as $needle) {
                if (! str_contains($request['body'], $needle)) {
                    continue 2;
                }
            }

            return true;
        }

        return false;
    }
}
