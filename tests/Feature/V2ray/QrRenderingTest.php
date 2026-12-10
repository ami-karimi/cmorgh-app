<?php

namespace Tests\Feature\V2ray;

use Tests\TestCase;

class QrRenderingTest extends TestCase
{
    private function account(array $overrides = []): array
    {
        return array_merge([
            'id' => 10,
            'username' => 'usr_qr',
            'password' => 'secret',
            'service_group' => 'v2ray',
            'protocol_name' => 'V2Ray',
            'group_name' => 'V2Ray 5GB',
            'server_name' => 'DE-1',
            'server_location' => null,
            'server_host' => null,
            'config_profile' => null,
            'config_url' => null,
            'config_text' => null,
            'qr_url' => null,
            'connection_hosts' => [],
            'is_v2ray' => true,
            'v2ray_protocol' => 'vless',
            'subscription_url' => 'https://panel.local/v2ray/sub/abc123',
        ], $overrides);
    }

    public function test_creation_result_modal_renders_a_qr_container_for_v2ray(): void
    {
        $view = $this->blade(
            '<x-account-creation.result-modal :accounts="$accounts" role="admin" listRoute="admin.accounts.list" detailRoute="admin.accounts.show" />',
            ['accounts' => [$this->account()]]
        );

        $view->assertSee('xui-qr');
        $view->assertSee('sub/abc123');
        $view->assertSee('لینک اشتراک');
    }

    public function test_creation_result_modal_without_subscription_shows_a_hint(): void
    {
        $view = $this->blade(
            '<x-account-creation.result-modal :accounts="$accounts" role="admin" listRoute="admin.accounts.list" detailRoute="admin.accounts.show" />',
            ['accounts' => [$this->account(['subscription_url' => null])]]
        );

        $view->assertSee('لینک اشتراک ساخته نشد');
        $view->assertDontSee('xui-qr');
    }
}
