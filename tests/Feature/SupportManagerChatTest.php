<?php

namespace Tests\Feature;

use App\Livewire\Admin\SupportManager;
use App\Models\SupportCategory;
use App\Models\SupportFaq;
use App\Models\SupportMessage;
use App\Models\SupportTicket;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use Tests\TestCase;

class SupportManagerChatTest extends TestCase
{
    private User $admin;

    private SupportTicket $ticket;

    protected function setUp(): void
    {
        parent::setUp();

        $this->assertSame("sqlite", config("database.default"));

        Schema::create("users", function (Blueprint $table) {
            $table->id();
            $table->string("name");
            $table->string("role")->default("customer");
            $table->string("password")->nullable();
            $table->rememberToken();
            $table->timestamps();
        });

        Schema::create("accounts", function (Blueprint $table) {
            $table->id();
            $table->string("username")->nullable();
            $table->timestamps();
        });

        (require database_path("migrations/2026_11_16_000008_create_support_center_tables.php"))->up();

        $this->admin = User::create(["name" => "پشتیبان", "role" => "admin"]);
        $customer = User::create(["name" => "کاربر آزمایشی", "role" => "customer"]);

        $this->ticket = SupportTicket::create([
            "number" => "TKT-TEST-1",
            "user_id" => $customer->id,
            "subject" => "مشکل اتصال",
            "initial_message" => "سلام، اتصال برقرار نمی‌شود.",
            "status" => "in_progress",
            "last_reply_at" => now(),
        ]);

        SupportMessage::create([
            "ticket_id" => $this->ticket->id,
            "user_id" => $customer->id,
            "message" => "سلام، اتصال برقرار نمی‌شود.",
        ]);

        $this->actingAs($this->admin);
    }

    public function test_chat_workspace_renders_and_replies(): void
    {
        Livewire::test(SupportManager::class)
            ->assertOk()
            ->assertSee("یک گفتگو را انتخاب کنید")
            ->assertSee("مشکل اتصال")
            ->call("openTicket", $this->ticket->id)
            ->assertSet("selectedTicket", $this->ticket->id)
            ->assertSee("موضوع تیکت")
            ->assertSee("سلام، اتصال برقرار نمی‌شود.")
            ->set("reply", "پاسخ آزمایشی")
            ->call("sendReply")
            ->assertHasNoErrors()
            ->assertSee("پاسخ آزمایشی");

        $this->assertDatabaseHas("support_messages", [
            "ticket_id" => $this->ticket->id,
            "message" => "پاسخ آزمایشی",
        ]);

        $this->assertSame("answered", $this->ticket->fresh()->status);
    }

    public function test_closed_ticket_shows_notice_and_can_reopen(): void
    {
        Livewire::test(SupportManager::class)
            ->call("openTicket", $this->ticket->id)
            ->call("setStatus", "closed")
            ->assertSee("این تیکت بسته شده است")
            ->call("reopenTicket")
            ->assertSee("پیام خود را بنویسید...");

        $this->assertSame("in_progress", $this->ticket->fresh()->status);
    }

    public function test_faq_and_category_panes_render_selections(): void
    {
        $category = SupportCategory::create([
            "name" => "اتصال",
            "slug" => "connection",
            "is_active" => true,
        ]);

        $faq = SupportFaq::create([
            "question" => "چطور متصل شوم؟",
            "answer" => "**راهنما**" . PHP_EOL . PHP_EOL . "- گام اول",
            "category_id" => $category->id,
            "is_published" => true,
        ]);

        Livewire::test(SupportManager::class)
            ->call("showFaqsTab")
            ->assertSet("tab", "faqs")
            ->call("selectFaq", $faq->id)
            ->assertSee("چطور متصل شوم؟")
            ->assertSee("<strong>راهنما</strong>", false)
            ->call("showCategoriesTab")
            ->call("selectCategory", $category->id)
            ->assertSee("اتصال")
            ->assertSee("دسته‌بندی");
    }

    public function test_faq_and_category_can_be_created_from_the_workspace(): void
    {
        Livewire::test(SupportManager::class)
            ->call("openFaq")
            ->assertSet("tab", "faqs")
            ->assertSet("faqModal", true)
            ->set("faqQuestion", "سؤال تازه")
            ->set("faqAnswer", "پاسخ تازه")
            ->call("saveFaq")
            ->assertHasNoErrors()
            ->assertSet("faqModal", false);

        $faq = SupportFaq::where("question", "سؤال تازه")->first();

        $this->assertNotNull($faq);
        $this->assertSame("پاسخ تازه", $faq->answer);

        Livewire::test(SupportManager::class)
            ->call("openCategory")
            ->assertSet("tab", "categories")
            ->assertSet("categoryModal", true)
            ->set("categoryName", "دسته آزمایشی")
            ->set("categoryDescription", "توضیح آزمایشی")
            ->set("categoryAudience", "all")
            ->call("saveCategory")
            ->assertHasNoErrors()
            ->assertSet("categoryModal", false);

        $category = SupportCategory::where("name", "دسته آزمایشی")->first();

        $this->assertNotNull($category);
        $this->assertTrue((bool) $category->is_active);
    }

    public function test_ticket_search_and_status_filter_work(): void
    {
        Livewire::test(SupportManager::class)
            ->set("search", "مشکل اتصال")
            ->assertSee("مشکل اتصال")
            ->set("statusFilter", "closed")
            ->assertDontSee("مشکل اتصال");
    }
}
