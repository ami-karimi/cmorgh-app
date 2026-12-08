<?php

namespace Tests\Feature;

use App\Models\TelegramPanelLoginToken;
use App\Models\User;
use App\Services\TelegramPanelLoginService;
use App\Telegram\Handlers\PanelLoginHandler;
use App\Telegram\Services\BotMenuService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use SergiX44\Nutgram\Nutgram;
use SergiX44\Nutgram\RunningMode\RunningMode;
use SergiX44\Nutgram\Telegram\Types\User\User as TelegramUser;
use Tests\TestCase;

class TelegramPanelLoginTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Keep the existing login-flow tests on the local test host.
        config(['telegram.panel_url' => config('app.url')]);

        Schema::create('users', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('phone', 20)->nullable();
            $t->string('email')->nullable()->unique();
            $t->string('telegram_id')->nullable();
            $t->string('password')->nullable();
            $t->string('role')->default('customer');
            $t->unsignedInteger('creator')->default(0);
            $t->boolean('is_active')->default(true);
            $t->string('remember_token', 100)->nullable();
            $t->timestamps();
        });

        Schema::create('telegram_panel_login_tokens', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('user_id')->index();
            $t->string('token_hash', 64)->unique();
            $t->timestamp('expires_at')->index();
            $t->timestamp('used_at')->nullable();
            $t->string('ip', 45)->nullable();
            $t->string('user_agent', 500)->nullable();
            $t->timestamps();
        });
    }

    private function user(string $role = 'customer', bool $active = true): User
    {
        return User::create([
            'name' => 'Panel User',
            'email' => Str::random(8).'@example.test',
            'telegram_id' => (string) random_int(1000000, 9999999),
            'password' => Hash::make('secret'),
            'role' => $role,
            'creator' => 0,
            'is_active' => $active ? 1 : 0,
        ]);
    }

    private function tokenFromUrl(string $url): string
    {
        return basename((string) parse_url($url, PHP_URL_PATH));
    }

    public function test_panel_link_logs_user_in_once(): void
    {
        $user = $this->user('customer');
        $url = app(TelegramPanelLoginService::class)->createLink($user);
        $token = $this->tokenFromUrl($url);

        $this->assertNotSame($token, TelegramPanelLoginToken::first()->token_hash);
        $this->assertSame(hash('sha256', $token), TelegramPanelLoginToken::first()->token_hash);

        $this->get($url)
            ->assertRedirect($user->dashboard_url);
        $this->assertAuthenticatedAs($user);

        Auth::logout();
        $this->flushSession();

        $this->get($url)
            ->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_expired_panel_link_is_rejected(): void
    {
        $user = $this->user();
        $url = app(TelegramPanelLoginService::class)->createLink($user);

        $this->travel(6)->minutes();

        $this->get($url)->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_inactive_user_cannot_use_panel_link(): void
    {
        $user = $this->user('customer', false);
        $url = app(TelegramPanelLoginService::class)->createLink($user);

        $this->get($url)->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_bot_handler_sends_a_working_panel_link(): void
    {
        $user = $this->user('customer');
        $telegramId = (int) $user->telegram_id;

        $bot = Nutgram::fake();
        $tgUser = new TelegramUser;
        $tgUser->id = $telegramId;
        $tgUser->is_bot = false;
        $tgUser->first_name = 'Panel';
        $bot->setCommonUser($tgUser);
        $bot->hearText('/start');
        $this->syncUpdate($bot);

        (new PanelLoginHandler)($bot);

        $bot->assertCalled('sendMessage', 1);
        $history = array_values($bot->getRequestHistory());
        $this->assertNotEmpty($history);
        $pair = array_values($history[count($history) - 1]);
        $body = (string) $pair[0]->getBody();
        $payload = json_decode($body, true);

        $this->assertStringContainsString('telegram/panel-login', (string) $payload['text']);
        $this->assertSame(1, TelegramPanelLoginToken::count());

        $this->assertSame(1, preg_match('/href="([^"]+)"/', (string) $payload['text'], $matches));
        $url = html_entity_decode($matches[1]);

        $this->get($url)->assertRedirect($user->dashboard_url);
        $this->assertAuthenticatedAs($user);
    }

    public function test_bot_handler_uses_the_configured_public_url_and_shows_a_url_button(): void
    {
        config(['telegram.panel_url' => 'https://www.arta20.top']);

        $user = $this->user('manager');
        $telegramId = (int) $user->telegram_id;

        $bot = Nutgram::fake();
        $tgUser = new TelegramUser;
        $tgUser->id = $telegramId;
        $tgUser->is_bot = false;
        $tgUser->first_name = 'Panel';
        $bot->setCommonUser($tgUser);
        $bot->hearText('/start');
        $this->syncUpdate($bot);

        (new PanelLoginHandler)($bot);

        $history = array_values($bot->getRequestHistory());
        $pair = array_values($history[count($history) - 1]);
        $payload = json_decode((string) $pair[0]->getBody(), true);

        $this->assertStringContainsString('https://www.arta20.top/telegram/panel-login', (string) $payload['text']);
        $this->assertStringContainsString('https://www.arta20.top/telegram/panel-login', json_encode($payload['reply_markup'], JSON_UNESCAPED_SLASHES));
        $this->assertSame(1, TelegramPanelLoginToken::count());
    }

    public function test_agent_panel_link_redirects_to_reseller_dashboard(): void
    {
        $agent = $this->user('agent');
        $url = app(TelegramPanelLoginService::class)->createLink($agent);

        $this->get($url)->assertRedirect(route('reseller.dashboard'));
        $this->assertAuthenticatedAs($agent);
    }

    public function test_manager_panel_link_redirects_to_admin_dashboard(): void
    {
        $manager = $this->user('manager');
        $url = app(TelegramPanelLoginService::class)->createLink($manager);

        $this->get($url)->assertRedirect(route('admin.dashboard'));
        $this->assertAuthenticatedAs($manager);
    }

    public function test_admin_and_agent_menus_contain_panel_login_buttons(): void
    {
        $bot = Nutgram::fake();
        $tgUser = new TelegramUser;
        $tgUser->id = 1234567;
        $tgUser->is_bot = false;
        $tgUser->first_name = 'Menu';
        $bot->setCommonUser($tgUser);
        $bot->hearText('/start');
        $this->syncUpdate($bot);

        BotMenuService::showAdminMenu($bot, 'Admin');
        $adminBody = (string) array_values(array_values($bot->getRequestHistory())[count($bot->getRequestHistory()) - 1])[0]->getBody();
        $this->assertStringContainsString('ورود به پنل مدیریت', $adminBody);

        $bot->hearText('/start');
        $this->syncUpdate($bot);
        BotMenuService::showAgentMenu($bot, 'Agent');
        $agentHistory = array_values($bot->getRequestHistory());
        $agentBody = (string) array_values($agentHistory[count($agentHistory) - 1])[0]->getBody();
        $this->assertStringContainsString('ورود به پنل نمایندگی', $agentBody);
    }

    private function syncUpdate(Nutgram $bot): void
    {
        $mode = $bot->getContainer()->get(RunningMode::class);
        $modeProperty = new \ReflectionProperty($mode, 'update');
        $modeProperty->setAccessible(true);

        $botProperty = new \ReflectionProperty($bot, 'update');
        $botProperty->setAccessible(true);
        $botProperty->setValue($bot, $modeProperty->getValue($mode));
    }
}
