<?php

namespace Tests\Feature\Store;

use App\Livewire\Store\PackageList;
use App\Models\Group;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

class HomePackageListTest extends TestCase
{
    use RefreshDatabase;

    private function plan(string $name, string $serviceGroup = 'v2ray', array $overrides = []): Group
    {
        return Group::create(array_merge([
            'name' => $name,
            'service_group' => $serviceGroup,
            'group_type' => 'volume',
            'group_volume' => 10,
            'expire_type' => 'days',
            'expire_value' => 30,
            'price' => 100000,
            'price_reseler' => 70000,
            'multi_login' => 1,
            'is_enabled' => 1,
        ], $overrides));
    }

    public function test_home_defaults_to_the_first_available_service_type_and_shows_v2ray(): void
    {
        $this->plan('V2Ray Home 10GB', 'v2ray');
        $this->plan('WireGuard Home', 'wireguard');

        Livewire::test(PackageList::class)
            ->assertOk()
            ->assertSee('V2Ray Home 10GB')
            ->assertDontSee('WireGuard Home');
    }

    public function test_disabled_groups_never_appear_on_the_home_page(): void
    {
        $this->plan('Hidden group', 'v2ray', ['is_enabled' => 0]);
        $this->plan('Visible group', 'v2ray');

        Livewire::test(PackageList::class)
            ->assertSee('Visible group')
            ->assertDontSee('Hidden group');
    }

    public function test_a_service_type_disabled_in_settings_is_removed_from_the_home_page(): void
    {
        Setting::set('CREATE_V2_ACCOUNT', '0');
        $this->plan('V2Ray disabled type', 'v2ray');
        $this->plan('WireGuard enabled type', 'wireguard');

        Livewire::test(PackageList::class)
            ->assertDontSee('V2Ray disabled type')
            ->assertDontSee('V2Ray')
            ->assertSee('WireGuard enabled type');
    }

    public function test_home_tabs_switch_between_real_service_groups(): void
    {
        $this->plan('V2 plan', 'v2ray');
        $this->plan('L2TP plan', 'l2tp_cisco');

        Livewire::test(PackageList::class)
            ->call('setCategory', 'l2tp_cisco')
            ->assertSee('L2TP plan')
            ->assertDontSee('V2 plan');
    }

    public function test_seller_hidden_groups_are_excluded(): void
    {
        $agent = User::create([
            'name' => 'Agent', 'email' => 'agent-home@test.local', 'password' => bcrypt('secret'),
            'role' => 'agent', 'creator' => 0, 'is_active' => 1,
        ]);
        $hidden = $this->plan('Hidden for agent', 'v2ray');
        $this->plan('Visible for agent', 'v2ray');
        DB::table('agent_hidden_groups')->insert([
            'agent_id' => $agent->id, 'group_id' => $hidden->id,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        Livewire::test(PackageList::class, ['sellerId' => $agent->id])
            ->assertSee('Visible for agent')
            ->assertDontSee('Hidden for agent');
    }
}
