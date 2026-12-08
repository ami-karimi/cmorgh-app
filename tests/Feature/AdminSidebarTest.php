<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class AdminSidebarTest extends TestCase
{
    public function test_sidebar_marks_only_the_create_item_active(): void
    {
        Cache::put('site_setting_SITE_TITLE', 'همراه سیمرغ');
        Cache::put('site_setting_SITE_LOGO', '');
        request()->setRouteResolver(fn () => Route::getRoutes()->getByName('admin.accounts.create'));
        $html = view('layouts.partials.admin.sidebar', ['pendingOrdersCount' => 3])->render();
        $this->assertSame(1, substr_count($html, 'aria-current="page"'));
        $this->assertStringContainsString(route('admin.accounts.create'), $html);
        $this->assertStringContainsString('admin-menu-text', $html);
        $this->assertStringContainsString('تعرفه‌های شارژ', $html);
        $this->assertStringContainsString('رخدادهای اکانت', $html);
        $this->assertStringNotContainsString('<b>', $html);
    }
}
