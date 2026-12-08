<?php

namespace Tests\Feature;

use App\Events\TicketCreated;
use App\Events\TicketReplied;
use App\Livewire\User\SupportCenter;
use App\Models\SupportCategory;
use App\Models\SupportFaq;
use App\Models\SupportMessage;
use App\Models\SupportTicket;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use Tests\TestCase;

class UserSupportCenterTest extends TestCase
{
    private User $customer;

    private User $agent;

    private SupportTicket $ticket;

    private SupportCategory $category;

    private SupportFaq $faq;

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

        Schema::create("groups", function (Blueprint $table) {
            $table->id();
            $table->string("name")->nullable();
            $table->timestamps();
        });

        Schema::create("accounts", function (Blueprint $table) {
            $table->id();
            $table->string("username")->nullable();
            $table->unsignedBigInteger("group_id")->nullable();
            $table->unsignedBigInteger("creator")->nullable();
            $table->boolean("is_enabled")->default(true);
            $table->timestamps();
        });

        Schema::create("user_accounts", function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger("account_id");
            $table->unsignedBigInteger("user_id");
            $table->timestamps();
        });

        (require database_path("migrations/2026_11_16_000008_create_support_center_tables.php"))->up();

        Event::fake([TicketCreated::class, TicketReplied::class]);

        $this->customer = User::create(["name" => "مشتری آزمایشی", "role" => "customer"]);
        $this->agent = User::create(["name" => "نماینده آزمایشی", "role" => "agent"]);

        $this->category = SupportCategory::create([
            "name" => "مشکلات اتصال",
            "slug" => "connection",
            "is_active" => true,
            "sort_order" => 1,
        ]);

        $this->faq = SupportFaq::create([
            "question" => "چطور اتصال را بررسی کنم؟",
            "answer" => "**راهنما**" . PHP_EOL . PHP_EOL . "- اتصال اینترنت را بررسی کنید",
            "category_id" => $this->category->id,
            "is_published" => true,
            "sort_order" => 1,
        ]);

        $this->ticket = SupportTicket::create([
            "number" => "TKT-USER-1",
            "user_id" => $this->customer->id,
            "category_id" => $this->category->id,
            "subject" => "اتصال برقرار نمی‌شود",
            "initial_message" => "سلام، نیاز به راهنمایی دارم.",
            "status" => "resolved",
            "priority" => "normal",
            "last_reply_at" => now(),
        ]);

        SupportMessage::create([
            "ticket_id" => $this->ticket->id,
            "user_id" => $this->customer->id,
            "message" => "سلام، نیاز به راهنمایی دارم.",
        ]);
    }

    public function test_customer_workspace_only_lists_own_tickets(): void
    {
        $other = SupportTicket::create([
            "number" => "TKT-AGENT-1",
            "user_id" => $this->agent->id,
            "subject" => "تیکت سایر نمایندگان",
            "initial_message" => "پیام دیگر",
            "status" => "new",
            "priority" => "normal",
            "last_reply_at" => now(),
        ]);

        Livewire::actingAs($this->customer)
            ->test(SupportCenter::class)
            ->assertOk()
            ->assertSee("tg-support--customer")
            ->assertSee($this->ticket->subject)
            ->assertDontSee($other->subject)
            ->assertSee("گفتگو را انتخاب کنید")
            ->call("openTicket", $this->ticket->id)
            ->assertSet("tab", "tickets")
            ->assertSet("selectedTicket", $this->ticket->id)
            ->assertSee("موضوع تیکت")
            ->assertSee("سلام، نیاز به راهنمایی دارم.");
    }

    public function test_customer_can_reply_to_ticket(): void
    {
        Livewire::actingAs($this->customer)
            ->test(SupportCenter::class)
            ->call("openTicket", $this->ticket->id)
            ->call("useQuickReply", "ممنون از پشتیبانی")
            ->assertSet("reply", "ممنون از پشتیبانی")
            ->set("reply", "پاسخ مشتری")
            ->call("reply")
            ->assertHasNoErrors()
            ->assertSee("پاسخ مشتری");

        $this->assertDatabaseHas("support_messages", [
            "ticket_id" => $this->ticket->id,
            "message" => "پاسخ مشتری",
        ]);

        $fresh = $this->ticket->fresh();
        $this->assertSame("new", $fresh->status);
        $this->assertNotNull($fresh->last_reply_at);
    }

    public function test_faq_navigation_renders_markdown(): void
    {
        Livewire::actingAs($this->customer)
            ->test(SupportCenter::class)
            ->call("showFaqsTab")
            ->assertSet("tab", "faqs")
            ->assertSee($this->faq->question)
            ->call("selectFaq", $this->faq->id)
            ->assertSet("selectedFaqId", $this->faq->id)
            ->assertSee("راهنمای پشتیبانی")
            ->assertSee("<strong>راهنما</strong>", false)
            ->call("startTicketFromFaq")
            ->assertSet("tab", "new")
            ->assertSet("categoryId", (string) $this->category->id)
            ->assertSet("step", 2);
    }

    public function test_customer_can_create_a_ticket_through_wizard(): void
    {
        Livewire::actingAs($this->customer)
            ->test(SupportCenter::class)
            ->call("startNewTicket")
            ->assertSet("tab", "new")
            ->assertSet("step", 1)
            ->call("chooseCategory", $this->category->id)
            ->assertSet("step", 2)
            ->call("chooseGeneralAccount")
            ->assertSet("step", 3)
            ->set("subject", "موضوع آزمایشی")
            ->set("message", "توضیح آزمایشی")
            ->call("submitTicket")
            ->assertHasNoErrors()
            ->assertSet("tab", "tickets")
            ->assertSet("step", 1)
            ->assertSee("موضوع آزمایشی")
            ->assertSee("توضیح آزمایشی");

        $created = SupportTicket::where("subject", "موضوع آزمایشی")->first();

        $this->assertNotNull($created);
        $this->assertSame($this->customer->id, $created->user_id);
        $this->assertSame($this->category->id, $created->category_id);
        $this->assertDatabaseHas("support_messages", [
            "ticket_id" => $created->id,
            "message" => "توضیح آزمایشی",
        ]);
    }

    public function test_agent_role_class_and_closed_ticket_state(): void
    {
        $agentTicket = SupportTicket::create([
            "number" => "TKT-AGENT-2",
            "user_id" => $this->agent->id,
            "subject" => "تیکت بسته نماینده",
            "initial_message" => "پیام نماینده",
            "status" => "closed",
            "priority" => "normal",
            "last_reply_at" => now(),
            "closed_at" => now(),
        ]);

        Livewire::actingAs($this->agent)
            ->test(SupportCenter::class)
            ->assertSee("tg-support--agent")
            ->call("openTicket", $agentTicket->id)
            ->assertSee("این تیکت بسته شده است")
            ->assertDontSee("پیام خود را بنویسید...");
    }
}
