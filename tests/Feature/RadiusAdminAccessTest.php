<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class RadiusAdminAccessTest extends TestCase
{
    public function test_radius_routes_are_registered(): void
    {
        foreach ([
            'admin.radius.overview', 'admin.radius.sessions', 'admin.radius.authentication',
            'admin.radius.accounting', 'admin.radius.nas', 'admin.radius.policies',
            'admin.radius.multilogin', 'admin.radius.infrastructure', 'admin.radius.performance',
            'admin.radius.cache', 'admin.radius.workers', 'admin.radius.health',
            'admin.radius.configuration', 'admin.radius.audit',
        ] as $route) {
            $this->assertTrue(Route::has($route), $route . ' is not registered');
        }
    }

    public function test_radius_gates_separate_view_and_manage(): void
    {
        $admin = new User();
        $admin->role = 'admin';

        $manager = new User();
        $manager->role = 'manager';

        $customer = new User();
        $customer->role = 'customer';

        $this->assertTrue(Gate::forUser($admin)->allows('radius.view'));
        $this->assertTrue(Gate::forUser($admin)->allows('radius.manage'));
        $this->assertTrue(Gate::forUser($manager)->allows('radius.view'));
        $this->assertFalse(Gate::forUser($manager)->allows('radius.manage'));
        $this->assertFalse(Gate::forUser($customer)->allows('radius.view'));
    }
}
