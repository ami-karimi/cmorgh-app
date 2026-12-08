<?php

namespace Tests\Feature;

use App\Models\Accounts;
use App\Models\Group;
use App\Models\MobileToken;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class MobilePanelLoginTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $role = 'customer', bool $active = true): User
    {
        return User::factory()->create([
            'role' => $role,
            'creator' => 0,
            'is_active' => $active ? 1 : 0,
        ]);
    }

    private function account(array $attributes = []): Accounts
    {
        return Accounts::create(array_merge([
            'username' => 'vpn_'.Str::random(8),
            'password' => 'secret',
            'is_enabled' => 1,
        ], $attributes));
    }

    private function mobileToken(Accounts $account, ?int $expireTime = null): string
    {
        $token = bin2hex(random_bytes(24));

        MobileToken::create([
            'user_id' => $account->id,
            'token' => $token,
            'expire_time' => $expireTime ?? time() + 3600,
        ]);

        return $token;
    }

    public function test_valid_mobile_token_logs_the_linked_customer_in(): void
    {
        $user = $this->user();
        $account = $this->account();
        $account->users()->attach($user->id);
        $token = $this->mobileToken($account);

        $this->get(route('mobile.panel.login', ['token' => $token]))
            ->assertRedirect($user->dashboard_url);

        $this->assertAuthenticatedAs($user);
    }

    public function test_invalid_mobile_token_redirects_to_login_with_an_error(): void
    {
        $this->get(route('mobile.panel.login', ['token' => str_repeat('a', 48)]))
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors('identifier');

        $this->assertGuest();
    }

    public function test_expired_mobile_token_redirects_to_login_with_an_error(): void
    {
        $account = $this->account();
        $token = $this->mobileToken($account, time() - 1);

        $this->get(route('mobile.panel.login', ['token' => $token]))
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors('identifier');

        $this->assertGuest();
    }

    public function test_account_without_linked_user_falls_back_to_its_public_page(): void
    {
        $account = $this->account(['public_token' => 'pubtoken123']);
        $token = $this->mobileToken($account);

        $this->get(route('mobile.panel.login', ['token' => $token]))
            ->assertRedirect(route('public.account.show', ['hash' => 'pubtoken123']));

        $this->assertGuest();
    }

    public function test_account_without_linked_user_or_public_page_redirects_to_login_with_an_error(): void
    {
        $account = $this->account();
        $token = $this->mobileToken($account);

        $this->get(route('mobile.panel.login', ['token' => $token]))
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors('identifier');

        $this->assertGuest();
    }

    public function test_legacy_account_email_maps_to_a_provable_user_record(): void
    {
        $user = $this->user();
        $account = $this->account(['email' => 'legacy-owner@example.test']);
        $user->forceFill(['email' => 'legacy-owner@example.test'])->save();
        $token = $this->mobileToken($account);

        $this->get(route('mobile.panel.login', ['token' => $token]))
            ->assertRedirect($user->dashboard_url);

        $this->assertAuthenticatedAs($user);
    }

    public function test_deactivated_linked_user_is_not_logged_in(): void
    {
        $user = $this->user('customer', false);
        $account = $this->account();
        $account->users()->attach($user->id);
        $token = $this->mobileToken($account);

        $this->get(route('mobile.panel.login', ['token' => $token]))
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors('identifier');

        $this->assertGuest();
    }

    public function test_mobile_api_returns_a_working_configured_panel_link(): void
    {
        config(['telegram.panel_url' => 'https://panel.example.test']);

        $group = Group::create([
            'name' => 'Test group',
            'group_type' => 'expire',
            'expire_type' => 'no_expire',
        ]);

        $user = $this->user();
        $account = $this->account(['group_id' => $group->id]);
        $account->users()->attach($user->id);

        $response = $this->postJson('/api/mobile/sign-in', [
            'version' => '1.0',
            'username' => $account->username,
            'password' => 'secret',
        ]);

        $response->assertOk()->assertJsonPath('status', true);

        $link = (string) $response->json('result.panel_link');
        $token = (string) $response->json('result.token');

        $this->assertSame('https://panel.example.test/t/'.$token, $link);
        $this->assertSame($token, MobileToken::where('token', $token)->value('token'));

        $configResponse = $this->postJson('/api/mobile/config', [
            'version' => '1.0',
            'token' => $token,
        ]);

        $configResponse->assertOk();
        $this->assertSame($link, $configResponse->json('result.panel_link'));

        $this->get($link)->assertRedirect($user->dashboard_url);
        $this->assertAuthenticatedAs($user);
    }
}
