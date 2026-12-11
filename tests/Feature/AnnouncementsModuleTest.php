<?php

namespace Tests\Feature;

use App\Livewire\Admin\AnnouncementEditor;
use App\Livewire\Admin\AnnouncementsManager;
use App\Livewire\Shared\AnnouncementCenter;
use App\Models\Announcement;
use App\Models\AnnouncementCategory;
use App\Models\User;
use App\Services\Announcements\AnnouncementAudience;
use App\Services\Announcements\AnnouncementCache;
use App\Services\Announcements\AnnouncementDisplay;
use App\Services\Announcements\AnnouncementImageService;
use App\Services\Announcements\AnnouncementStateStore;
use App\Services\Announcements\AnnouncementStats;
use App\Support\HtmlSanitizer;
use App\Support\SafeLink;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use Tests\TestCase;

class AnnouncementsModuleTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        foreach (['announcement_daily_stats', 'announcement_events', 'announcement_user_states', 'announcement_media', 'announcements', 'announcement_categories', 'user_accounts', 'accounts', 'financial', 'audit_logs', 'users'] as $table) {
            Schema::dropIfExists($table);
        }

        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('phone', 16)->nullable();
            $table->string('email')->nullable();
            $table->string('password')->default('x');
            $table->string('role')->default('customer');
            $table->unsignedInteger('creator')->default(0);
            $table->boolean('is_active')->default(true);
            $table->decimal('discount_percent', 5, 2)->default(0);
            $table->decimal('sub_agent_markup', 5, 2)->default(0);
            $table->timestamps();
        });

        Schema::create('announcement_categories', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->string('color')->default('#3b82f6');
            $table->string('bg_color')->default('#3b82f614');
            $table->string('icon')->default('bell');
            $table->string('description')->nullable();
            $table->integer('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('announcements', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->text('content');
            $table->string('target')->default('all');
            $table->boolean('is_active')->default(true);
            $table->unsignedBigInteger('category_id')->nullable();
            $table->string('short_description', 500)->nullable();
            $table->string('image_path', 500)->nullable();
            $table->string('image_alt')->nullable();
            $table->string('image_link', 500)->nullable();
            $table->string('banner_path', 500)->nullable();
            $table->string('banner_alt')->nullable();
            $table->string('banner_link', 500)->nullable();
            $table->string('link_url', 500)->nullable();
            $table->string('button_text', 80)->nullable();
            $table->string('status', 20)->default('draft');
            $table->integer('priority')->default(0);
            $table->timestamp('published_at')->nullable();
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->json('channels')->nullable();
            $table->json('audience_roles')->nullable();
            $table->json('placement_pages')->nullable();
            $table->json('targeting')->nullable();
            $table->json('theme')->nullable();
            $table->json('popup_settings')->nullable();
            $table->string('template', 40)->nullable();
            $table->string('content_format', 20)->default('html');
            $table->boolean('allow_raw_html')->default(false);
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->unsignedBigInteger('impressions_count')->default(0);
            $table->unsignedBigInteger('unique_viewers_count')->default(0);
            $table->unsignedBigInteger('banner_clicks_count')->default(0);
            $table->unsignedBigInteger('cta_clicks_count')->default(0);
            $table->unsignedBigInteger('dismissals_count')->default(0);
            $table->unsignedBigInteger('reads_count')->default(0);
            $table->timestamps();
        });

        Schema::create('announcement_user_states', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('announcement_id');
            $table->unsignedBigInteger('user_id');
            $table->timestamp('bar_dismissed_at')->nullable();
            $table->timestamp('popup_dismissed_at')->nullable();
            $table->unsignedInteger('popup_view_count')->default(0);
            $table->timestamp('popup_last_viewed_at')->nullable();
            $table->timestamp('read_at')->nullable();
            $table->timestamp('clicked_at')->nullable();
            $table->timestamps();
            $table->unique(['announcement_id', 'user_id']);
        });

        Schema::create('announcement_events', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('announcement_id');
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('user_key', 64);
            $table->string('role', 20)->nullable();
            $table->string('event', 30);
            $table->dateTime('occurred_at');
            $table->date('occurred_on');
            $table->string('dedupe_key', 64)->unique();
            $table->timestamp('created_at')->nullable();
        });

        Schema::create('announcement_daily_stats', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('announcement_id');
            $table->date('stat_date');
            $table->string('event', 30);
            $table->string('role', 20)->default('all');
            $table->unsignedBigInteger('total')->default(0);
            $table->timestamps();
            $table->unique(['announcement_id', 'stat_date', 'event', 'role']);
        });

        Schema::create('announcement_media', function (Blueprint $table) {
            $table->id();
            $table->string('path', 500);
            $table->string('thumb_path', 500)->nullable();
            $table->string('original_name')->nullable();
            $table->string('mime')->default('image/webp');
            $table->unsignedBigInteger('size_bytes')->default(0);
            $table->unsignedInteger('width')->default(0);
            $table->unsignedInteger('height')->default(0);
            $table->string('alt')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
        });

        Schema::create('accounts', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('creator')->default(0);
            $table->boolean('is_enabled')->default(true);
            $table->timestamp('expire_date')->nullable();
            $table->timestamp('archived_at')->nullable();
            $table->string('name')->nullable();
            $table->string('username')->nullable();
            $table->timestamps();
        });

        Schema::create('user_accounts', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('account_id');
            $table->timestamps();
        });

        Schema::create('financial', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('creator')->default(0);
            $table->unsignedInteger('for');
            $table->string('type')->nullable();
            $table->integer('approved')->default(1);
            $table->integer('price')->default(0);
            $table->string('description')->nullable();
            $table->timestamps();
        });

        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('action');
            $table->string('entity')->nullable();
            $table->unsignedBigInteger('entity_id')->nullable();
            $table->json('old_value')->nullable();
            $table->json('new_value')->nullable();
            $table->string('ip')->nullable();
            $table->timestamps();
        });

        AnnouncementCategory::create(['name' => 'عمومی', 'slug' => 'general', 'color' => '#3b82f6', 'icon' => 'bell']);
        AnnouncementCache::flush();
    }

    public function test_role_and_guest_targeting_is_enforced(): void
    {
        $agent = $this->makeUser('agent');
        $customer = $this->makeUser('customer');
        $audience = app(AnnouncementAudience::class);

        $guestCampaign = $this->makeAnnouncement(['audience_roles' => ['guest'], 'placement_pages' => ['login']]);
        $agentCampaign = $this->makeAnnouncement(['audience_roles' => ['agent'], 'placement_pages' => ['all_panel']]);
        $customerCampaign = $this->makeAnnouncement(['audience_roles' => ['customer'], 'placement_pages' => ['all_panel']]);

        $this->assertTrue($audience->canSee(null, $guestCampaign, 'login'));
        $this->assertFalse($audience->canSee($customer, $guestCampaign, 'login'));

        $this->assertTrue($audience->canSee($agent, $agentCampaign, 'reseller.dashboard'));
        $this->assertFalse($audience->canSee($customer, $agentCampaign, 'customer.dashboard'));
        $this->assertTrue($audience->canSee($customer, $customerCampaign, 'customer.dashboard'));
        $this->assertFalse($audience->canSee($agent, $customerCampaign, 'reseller.dashboard'));
    }

    public function test_page_placement_and_time_window_are_enforced(): void
    {
        $customer = $this->makeUser('customer');
        $audience = app(AnnouncementAudience::class);

        $wallet = $this->makeAnnouncement(['placement_pages' => ['customer.wallet']]);
        $allPanel = $this->makeAnnouncement(['placement_pages' => ['all_panel']]);

        $this->assertTrue($audience->canSee($customer, $wallet, 'customer.wallet'));
        $this->assertFalse($audience->canSee($customer, $wallet, 'customer.dashboard'));
        $this->assertTrue($audience->canSee($customer, $allPanel, 'customer.dashboard'));
        $this->assertFalse($audience->canSee($customer, $allPanel, 'login'));

        $expired = $this->makeAnnouncement(['ends_at' => now()->subMinute()]);
        $scheduled = $this->makeAnnouncement(['starts_at' => now()->addDay()]);
        $draft = $this->makeAnnouncement(['status' => 'draft']);

        $this->assertFalse($audience->canSee($customer, $expired, 'customer.dashboard'));
        $this->assertFalse($audience->canSee($customer, $scheduled, 'customer.dashboard'));
        $this->assertFalse($audience->canSee($customer, $draft, 'customer.dashboard'));

        AnnouncementCache::flush();
        $this->assertSame([$allPanel->id], app(AnnouncementDisplay::class)->candidates($customer, 'customer.dashboard')->pluck('id')->all());
    }

    public function test_agent_customer_and_active_service_filters_combine(): void
    {
        $agentA = $this->makeUser('agent');
        $agentB = $this->makeUser('agent');
        $customerOfA = $this->makeUser('customer', ['creator' => $agentA->id]);
        $customerWithoutService = $this->makeUser('customer', ['creator' => $agentA->id]);
        $customerOfB = $this->makeUser('customer', ['creator' => $agentB->id]);

        $account = DB::table('accounts')->insertGetId([
            'creator' => $agentA->id,
            'is_enabled' => 1,
            'expire_date' => now()->addMonth(),
            'name' => 'active-service',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('user_accounts')->insert(['user_id' => $customerOfA->id, 'account_id' => $account, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('user_accounts')->insert(['user_id' => $customerOfB->id, 'account_id' => $account, 'created_at' => now(), 'updated_at' => now()]);

        $campaign = $this->makeAnnouncement([
            'audience_roles' => ['customer'],
            'targeting' => [
                'parent_agent_ids' => [$agentA->id],
                'has_active_service' => true,
            ],
        ]);

        $audience = app(AnnouncementAudience::class);
        $this->assertTrue($audience->canSee($customerOfA, $campaign, 'customer.dashboard'));
        $this->assertFalse($audience->canSee($customerWithoutService, $campaign, 'customer.dashboard'));
        $this->assertFalse($audience->canSee($customerOfB, $campaign, 'customer.dashboard'));
        $this->assertFalse($audience->canSee(null, $campaign, 'login'));
    }

    public function test_popup_is_suppressed_after_dismissal_and_only_one_popup_is_selected(): void
    {
        $request = Request::create('/login', 'GET');
        $request->setRouteResolver(fn () => Route::getRoutes()->getByName('login'));
        $this->app->instance('request', $request);

        $first = $this->makeAnnouncement([
            'audience_roles' => ['guest'],
            'placement_pages' => ['login'],
            'channels' => ['popup'],
            'priority' => 10,
            'popup_settings' => ['display_mode' => 'once'],
        ]);
        $second = $this->makeAnnouncement([
            'audience_roles' => ['guest'],
            'placement_pages' => ['login'],
            'channels' => ['popup'],
            'priority' => 1,
            'popup_settings' => ['display_mode' => 'once'],
        ]);

        AnnouncementCache::flush();
        $display = app(AnnouncementDisplay::class);
        $this->assertSame($first->id, $display->popup()['id']);

        $request->cookies->set(AnnouncementStateStore::GUEST_COOKIE, json_encode([$first->id => ['popup' => time()]]));
        $this->app->instance('request', $request);
        $this->app->forgetInstance(AnnouncementDisplay::class);
        $display = app(AnnouncementDisplay::class);
        $this->assertSame($second->id, $display->popup()['id'] ?? null);

        $request->cookies->set(AnnouncementStateStore::GUEST_COOKIE, json_encode([$first->id => ['popup' => time()], $second->id => ['popup' => time()]]));
        $this->app->instance('request', $request);
        $this->app->forgetInstance(AnnouncementDisplay::class);
        $this->assertNull(app(AnnouncementDisplay::class)->popup());
    }

    public function test_stats_dedupe_and_counters(): void
    {
        $customer = $this->makeUser('customer');
        $announcement = $this->makeAnnouncement(['channels' => ['center', 'top_bar']]);
        $stats = app(AnnouncementStats::class);

        $this->assertTrue($stats->record($announcement, 'impression', $customer));
        $this->assertFalse($stats->record($announcement, 'impression', $customer));
        $this->assertTrue($stats->record($announcement, 'cta_click', $customer));
        $this->assertFalse($stats->record($announcement, 'cta_click', $customer));
        $this->assertTrue($stats->record($announcement, 'content_read', $customer));
        $this->assertFalse($stats->record($announcement, 'content_read', $customer));

        $announcement->refresh();
        $this->assertSame(1, $announcement->impressions_count);
        $this->assertSame(1, $announcement->unique_viewers_count);
        $this->assertSame(1, $announcement->cta_clicks_count);
        $this->assertSame(1, $announcement->reads_count);
        $this->assertSame(3, DB::table('announcement_events')->where('announcement_id', $announcement->id)->count());
        $this->assertSame(1, DB::table('announcement_daily_stats')->where('announcement_id', $announcement->id)->where('event', 'impression')->value('total'));

        $this->assertFalse($stats->record($announcement, 'not-a-real-event', $customer));
    }

    public function test_event_endpoint_records_guest_events_once(): void
    {
        $announcement = $this->makeAnnouncement([
            'audience_roles' => ['guest'],
            'placement_pages' => ['login'],
            'channels' => ['top_bar'],
        ]);

        $url = route('announcements.event', $announcement->id);
        $guestKey = '11111111-2222-3333-4444-555555555555';
        $this->withCredentials();
        $this->withUnencryptedCookies(['ann_guest_id' => $guestKey])->postJson($url, ['event' => 'impression'])->assertOk()->assertJson(['ok' => true]);
        $this->withUnencryptedCookies(['ann_guest_id' => $guestKey])->postJson($url, ['event' => 'impression'])->assertOk()->assertJson(['ok' => false]);
        $this->withUnencryptedCookies(['ann_guest_id' => $guestKey])->postJson($url, ['event' => 'made-up'])->assertStatus(422);

        $this->assertSame(1, $announcement->fresh()->impressions_count);
    }

    public function test_center_only_lists_announcements_the_user_may_see(): void
    {
        $customer = $this->makeUser('customer');
        $allowed = $this->makeAnnouncement(['title' => 'مجاز برای من', 'audience_roles' => ['customer'], 'channels' => ['center']]);
        $forbidden = $this->makeAnnouncement(['title' => 'فقط نمایندگان', 'audience_roles' => ['agent'], 'channels' => ['center']]);

        $this->actingAs($customer);
        Livewire::test(AnnouncementCenter::class)
            ->assertSee('مجاز برای من')
            ->assertDontSee('فقط نمایندگان');

        $this->assertFalse(app(AnnouncementDisplay::class)->centerItems($customer)->contains('id', $forbidden->id));
        $this->assertFalse(app(AnnouncementStats::class)->record($forbidden, 'content_read', $customer, null, null, true));
    }

    public function test_admin_screens_are_guarded_and_sanitization_strips_scripts(): void
    {
        $admin = $this->makeUser('admin');
        $manager = $this->makeUser('manager');
        $customer = $this->makeUser('customer');

        $this->assertTrue(Gate::forUser($admin)->allows('announcements.manage'));
        $this->assertTrue(Gate::forUser($manager)->allows('announcements.manage'));
        $this->assertFalse(Gate::forUser($customer)->allows('announcements.manage'));
        $this->assertTrue(Gate::forUser($admin)->allows('announcements.raw_html'));
        $this->assertFalse(Gate::forUser($manager)->allows('announcements.raw_html'));

        $content = '<p style="color:#ff0000;background-image:url(javascript:alert(1))">سلام<script>alert(1)</script><img src="javascript:alert(1)" onerror="alert(1)"></p>';
        $clean = HtmlSanitizer::clean($content, true);
        $this->assertStringNotContainsString('<script', $clean);
        $this->assertStringNotContainsString('onerror', $clean);
        $this->assertStringNotContainsString('javascript:', $clean);
        $this->assertStringContainsString('color: #ff0000', $clean);

        $this->assertNull(SafeLink::normalize('javascript:alert(1)'));
        $this->assertNull(SafeLink::normalize('//evil.example/path'));
        $this->assertSame('/customer/wallet', SafeLink::normalize('/customer/wallet'));
        $this->assertSame('https://example.com/a?b=1', SafeLink::normalize('https://example.com/a?b=1'));

        $this->actingAs($admin);
        Livewire::test(AnnouncementsManager::class)->assertSee('مدیریت اطلاعیه‌ها و تبلیغات');
    }

    public function test_editor_saves_a_sanitized_announcement_and_targeting(): void
    {
        $admin = $this->makeUser('admin');
        $agent = $this->makeUser('agent');
        $this->actingAs($admin);

        Livewire::test(AnnouncementEditor::class)
            ->set('title', 'کمپین آزمایشی')
            ->set('short_description', 'توضیح کوتاه')
            ->set('content', '<p>متن <b>آزمایشی</b><script>alert(1)</script></p>')
            ->set('status', 'published')
            ->set('channels', ['top_bar', 'center'])
            ->set('audience_roles', ['agent'])
            ->set('placement_pages', ['all_panel'])
            ->set('agent_ids', [$agent->id])
            ->call('save')
            ->assertHasNoErrors();

        $announcement = Announcement::where('title', 'کمپین آزمایشی')->firstOrFail();
        $this->assertSame('published', $announcement->status);
        $this->assertStringNotContainsString('<script', $announcement->content);
        $this->assertContains('top_bar', $announcement->channels);
        $this->assertSame([$agent->id], array_map('intval', $announcement->targeting['agent_ids']));
    }


    public function test_authenticated_bar_and_popup_dismissal_persists_in_database(): void
    {
        $customer = $this->makeUser('customer');
        $announcement = $this->makeAnnouncement([
            'audience_roles' => ['customer'],
            'placement_pages' => ['customer.dashboard'],
            'channels' => ['top_bar', 'popup'],
            'popup_settings' => ['display_mode' => 'once'],
        ]);

        $request = Request::create('/customer/dashboard', 'GET');
        $request->setRouteResolver(fn () => Route::getRoutes()->getByName('customer.dashboard'));
        $this->app->instance('request', $request);
        $this->actingAs($customer);

        $this->app->forgetInstance(AnnouncementDisplay::class);
        $display = app(AnnouncementDisplay::class);
        $this->assertNotNull($display->bar());
        $this->assertNotNull($display->popup());

        $stats = app(AnnouncementStats::class);
        $this->assertTrue($stats->record($announcement, 'bar_dismiss', $customer));
        $this->assertTrue($stats->record($announcement, 'popup_view', $customer));
        $this->assertTrue($stats->record($announcement, 'popup_dismiss', $customer));

        $this->app->forgetInstance(AnnouncementDisplay::class);
        $display = app(AnnouncementDisplay::class);
        $this->assertNull($display->bar());
        $this->assertNull($display->popup());

        $state = DB::table('announcement_user_states')->where('announcement_id', $announcement->id)->first();
        $this->assertSame(1, (int) $state->popup_view_count);
        $this->assertNotNull($state->bar_dismissed_at);
        $this->assertNotNull($state->popup_dismissed_at);
    }

    public function test_render_surfaces_escape_admin_input_and_keep_theme_colors(): void
    {
        $announcement = $this->makeAnnouncement([
            'title' => 'عنوان <script>alert(1)</script>',
            'short_description' => 'خلاصه امن',
            'channels' => ['top_bar', 'popup'],
            'theme' => ['bar_bg' => '#b91c1c', 'popup_bg' => '#111c2e'],
            'link_url' => 'https://example.com/offer',
            'button_text' => 'مشاهده',
        ]);

        $presenter = app(\App\Services\Announcements\AnnouncementPresenter::class);
        $bar = $presenter->bar($announcement);
        $html = view('components.announcements.top-bar', ['bar' => $bar])->render();

        $this->assertStringContainsString('--ann-bar-bg: #b91c1c', $html);
        $this->assertStringNotContainsString('<script>alert(1)</script>', $html);
        $this->assertStringContainsString('&lt;script&gt;', $html);
    }

    public function test_announcement_image_service_compresses_and_stores_a_thumbnail(): void
    {
        Storage::fake('public');

        $image = imagecreatetruecolor(300, 150);
        $background = imagecolorallocate($image, 30, 90, 180);
        imagefill($image, 0, 0, $background);
        ob_start();
        imagepng($image);
        $binary = (string) ob_get_clean();
        imagedestroy($image);

        $media = app(AnnouncementImageService::class)->storeBase64('data:image/png;base64,' . base64_encode($binary), null, 'تصویر آزمایشی');

        $this->assertNotSame('', $media->path);
        $this->assertNotSame('', (string) $media->thumb_path);
        $this->assertSame(300, $media->width);
        $this->assertSame(150, $media->height);
        $this->assertTrue(Storage::disk('public')->exists($media->path));
        $this->assertTrue(Storage::disk('public')->exists($media->thumb_path));
        $this->assertStringContainsString('announcements/', $media->path);
    }

    private function makeUser(string $role, array $attributes = []): User
    {
        return User::create(array_merge([
            'name' => ucfirst($role) . ' ' . uniqid(),
            'phone' => '+98912' . random_int(1000000, 9999999),
            'email' => uniqid() . '@example.test',
            'password' => 'password',
            'role' => $role,
            'is_active' => 1,
            'creator' => 0,
        ], $attributes));
    }

    private function makeAnnouncement(array $attributes = []): Announcement
    {
        return Announcement::create(array_merge([
            'title' => 'اطلاعیه ' . uniqid(),
            'content' => '<p>متن اطلاعیه</p>',
            'status' => 'published',
            'channels' => ['center', 'card'],
            'audience_roles' => ['all'],
            'placement_pages' => ['all_panel'],
            'priority' => 0,
            'published_at' => now(),
        ], $attributes));
    }
}
