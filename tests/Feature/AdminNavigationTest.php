<?php

namespace Tests\Feature;

use App\Models\User;
use App\Navigation\AdminNavigation;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class AdminNavigationTest extends TestCase
{
    public function test_every_admin_get_route_has_a_menu_entry_or_a_declared_parent(): void
    {
        $menu = AdminNavigation::allRouteNames();
        $contextual = AdminNavigation::contextualRouteNames();

        $adminRoutes = collect(Route::getRoutes())
            ->filter(fn ($route) => str_starts_with((string) $route->getName(), 'admin.')
                && in_array('GET', $route->methods(), true))
            ->map(fn ($route) => $route->getName())
            ->values();

        $this->assertNotEmpty($adminRoutes);
        $this->assertSame([], $adminRoutes->diff(array_merge($menu, array_keys($contextual)))->values()->all());

        foreach (array_keys($contextual) as $child) {
            $this->assertTrue(Route::has($child), $child . ' is not registered');
        }

        foreach ($contextual as $child => $parent) {
            $this->assertTrue(in_array($parent, $menu, true), $child . ' has an unknown parent ' . $parent);
        }

        $this->assertSame($menu, array_values(array_unique($menu)));
        $this->assertSame([], array_values(array_filter($menu, fn ($name) => ! Route::has($name))));
    }

    public function test_registry_is_grouped_and_visible_to_both_admin_roles(): void
    {
        $admin = $this->makeUser('admin');
        $manager = $this->makeUser('manager');

        $adminGroups = AdminNavigation::groups($admin);
        $managerGroups = AdminNavigation::groups($manager);

        $this->assertCount(8, $adminGroups);
        $this->assertSame(array_column($adminGroups, 'id'), array_column($managerGroups, 'id'));

        foreach ($adminGroups as $group) {
            $this->assertNotEmpty($group['items'], $group['id'] . ' must not be empty');
            $this->assertNotSame('', $group['label']);

            foreach ($group['items'] as $item) {
                $this->assertNotSame('', $item['label']);
                $this->assertNotEmpty($item['match']);
                $this->assertStringStartsWith('http', $item['url']);
            }
        }

        $routes = collect($adminGroups)->flatMap(fn ($group) => array_column($group['items'], 'route'));
        $this->assertSame(
            $routes->count(),
            $routes->unique()->count(),
            'A route is listed twice in the navigation registry.'
        );
    }

    public function test_navigation_follows_the_real_gates_not_just_the_role_label(): void
    {
        $this->assertNotEmpty(AdminNavigation::groups($this->makeUser('admin')));
        $this->assertNotEmpty(AdminNavigation::groups($this->makeUser('manager')));

        $customer = $this->makeUser('customer');
        $inactive = $this->makeUser('admin', false);

        $this->assertSame([], AdminNavigation::groups($customer));
        $this->assertSame([], AdminNavigation::groups($inactive));
        $this->assertSame([], AdminNavigation::groups(null));

        $v2ray = collect(AdminNavigation::groups($this->makeUser('manager')))
            ->firstWhere('id', 'v2ray');
        $this->assertNotNull($v2ray);

        foreach ($v2ray['items'] as $item) {
            $this->assertStringStartsWith('v2ray.', (string) $item['ability']);
        }

        $radius = collect(AdminNavigation::groups($this->makeUser('manager')))
            ->firstWhere('id', 'radius');
        $this->assertNotNull($radius);

        foreach ($radius['items'] as $item) {
            $this->assertSame('radius.view', $item['ability']);
        }
    }

    public function test_active_item_and_group_follow_nested_routes(): void
    {
        $admin = $this->makeUser('admin');

        $cases = [
            'admin.v2ray.servers' => ['v2ray', 'v2ray-servers'],
            'admin.v2ray.inbounds' => ['v2ray', 'v2ray-servers'],
            'admin.accounts.create' => ['services', 'account-create'],
            'admin.accounts.show' => ['services', 'accounts'],
            'admin.users.show' => ['users', 'customers'],
            'admin.radius.audit' => ['radius', 'radius-audit'],
            'admin.dashboard' => [null, 'dashboard'],
            'admin.settings' => [null, 'settings'],
        ];

        foreach ($cases as $routeName => [$expectedGroup, $expectedItem]) {
            request()->setRouteResolver(fn () => Route::getRoutes()->getByName($routeName));

            $active = AdminNavigation::activeItem($admin);
            $this->assertNotNull($active, $routeName . ' has no active item');
            $this->assertSame($expectedItem, $active['id'], $routeName . ' matched the wrong item');
            $this->assertSame($expectedGroup, AdminNavigation::activeGroupId($admin), $routeName . ' matched the wrong group');

            $activeItems = collect(AdminNavigation::groups($admin))
                ->flatMap(fn ($group) => $group['items'])
                ->filter(fn ($item) => $item['active'])
                ->pluck('id')
                ->all();

            if ($expectedGroup !== null) {
                $this->assertSame([$expectedItem], $activeItems, $routeName . ' activates more than one menu entry');
            }
        }
    }

    public function test_search_index_covers_the_menu_and_carries_persian_keywords(): void
    {
        $admin = $this->makeUser('admin');
        $index = AdminNavigation::searchIndex($admin);

        $this->assertCount(count(AdminNavigation::allRouteNames()), $index);

        $servers = collect($index)->firstWhere('id', 'servers');
        $this->assertNotNull($servers);
        $this->assertStringContainsString('سرور', $servers['keywords']);
        $this->assertSame('/admin/nas/list', $servers['path']);

        foreach ($index as $entry) {
            $this->assertNotSame('', $entry['label']);
            $this->assertNotSame('', $entry['group']);
            $this->assertStringStartsWith('http', $entry['url']);
        }
    }

    public function test_mobile_admin_navigation_opens_the_shared_drawer(): void
    {
        $admin = $this->makeUser('admin');
        $this->actingAs($admin);

        $navigation = \App\Mobile\MobileNavigation::for($admin);
        $labels = array_column($navigation['items'], 'label');

        $this->assertSame(['داشبورد', 'تیکت‌ها', 'ایجاد اکانت', 'اکانت‌ها', 'بیشتر'], $labels);
        $this->assertSame('action', $navigation['items'][4]['type']);
        $this->assertSame('admin-nav:open', $navigation['items'][4]['event']);
        $this->assertArrayNotHasKey('more', $navigation);

        $html = view('components.mobile.bottom-navigation', [
            'navigation' => $navigation,
            'badges' => [],
        ])->render();

        $this->assertStringContainsString('admin-nav:open', $html);
        $this->assertStringContainsString('admin-sidebar', $html);
        $this->assertStringContainsString('m-bottom-nav', $html);
    }

    public function test_admin_pages_return_403_for_accounts_without_the_ability(): void
    {
        $this->withoutVite();

        $this->actingAs($this->makeUser('customer'))
            ->get('/admin')
            ->assertForbidden();

        $this->actingAs($this->makeUser('admin', false))
            ->get('/admin')
            ->assertForbidden();
    }

    private function makeUser(string $role, bool $active = true): User
    {
        return (new User())->forceFill([
            'id' => random_int(10, 999999),
            'name' => 'کاربر تست',
            'role' => $role,
            'is_active' => $active ? 1 : 0,
        ]);
    }
}