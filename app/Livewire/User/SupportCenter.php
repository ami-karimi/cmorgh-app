<?php

namespace App\Livewire\User;

use App\Events\TicketReplied;
use App\Models\Accounts;
use App\Models\SupportCategory;
use App\Models\SupportFaq;
use App\Models\SupportTicket;
use App\Services\SupportService;
use Livewire\Component;
use Livewire\WithFileUploads;

class SupportCenter extends Component
{
    use WithFileUploads;

    public string $tab = "tickets";

    // New ticket wizard
    public int $step = 1;
    public string $categoryId = "";
    public string $accountId = "";
    public string $subject = "";
    public string $message = "";
    public string $priority = "normal";
    public $attachment;

    // Ticket chat
    public ?int $selectedTicket = null;
    public string $reply = "";

    // FAQ navigation
    public string $search = "";
    public string $faqCategoryId = "";
    public ?int $selectedFaqId = null;

    public function showTicketsTab(): void
    {
        $this->tab = "tickets";
    }

    public function showFaqsTab(): void
    {
        $this->tab = "faqs";
    }

    public function startNewTicket(): void
    {
        $this->resetValidation();

        $this->reset([
            "categoryId",
            "accountId",
            "subject",
            "message",
            "attachment",
            "reply",
        ]);

        $this->priority = "normal";
        $this->step = 1;
        $this->tab = "new";
    }

    public function cancelNewTicket(): void
    {
        $this->tab = "tickets";
        $this->step = 1;
        $this->resetValidation();
    }

    public function backToList(): void
    {
        $this->selectedTicket = null;
        $this->selectedFaqId = null;
        $this->reply = "";
    }

    public function openTicket(int $id): void
    {
        $ticket = SupportTicket::visibleTo(auth()->user())->findOrFail($id);

        $this->selectedTicket = $ticket->id;
        $this->tab = "tickets";
        $this->reply = "";

        $this->resetValidation();
    }

    public function selectFaq(int $id): void
    {
        SupportFaq::published()->findOrFail($id);

        $this->selectedFaqId = $id;
        $this->tab = "faqs";
    }

    public function clearFaqSearch(): void
    {
        $this->search = "";
    }

    public function chooseCategory($id): void
    {
        $this->categoryId = (string) $id;
        $this->accountId = "";
        $this->step = 2;
        $this->tab = "new";

        $this->resetValidation();
    }

    public function chooseAccount($id): void
    {
        $this->accountId = (string) $id;
        $this->step = 3;

        $this->resetValidation();
    }

    public function chooseGeneralAccount(): void
    {
        $this->chooseAccount("");
    }

    public function backToCategory(): void
    {
        $this->step = 1;
    }

    public function backToAccount(): void
    {
        $this->step = 2;
    }

    public function startTicketFromFaq(): void
    {
        $faq = $this->selectedFaqId
            ? SupportFaq::published()->find($this->selectedFaqId)
            : null;

        $this->startNewTicket();

        if ($faq?->category_id) {
            $this->categoryId = (string) $faq->category_id;
            $this->step = 2;
        }
    }

    public function submitTicket(): void
    {
        $this->validate([
            "categoryId" => "nullable|exists:support_categories,id",
            "accountId" => "nullable|exists:accounts,id",
            "subject" => "required|string|max:255",
            "message" => "required|string|max:20000",
            "priority" => "required|in:low,normal,high",
            "attachment" => "nullable|file|max:10240|mimes:jpg,jpeg,png,webp,pdf,txt,zip",
        ], [
            "subject.required" => "موضوع درخواست را وارد کنید.",
            "message.required" => "توضیحات درخواست را وارد کنید.",
            "attachment.max" => "حجم فایل پیوست بیش از ۱۰ مگابایت است.",
            "attachment.mimes" => "فرمت فایل پیوست مجاز نیست.",
        ]);

        $account = $this->accountId
            ? Accounts::whereKey($this->accountId)
                ->where(function ($q) {
                    $q->where("creator", auth()->id())
                        ->orWhereHas("users", fn ($u) => $u->whereKey(auth()->id()));
                })
                ->firstOrFail()
            : null;

        $ticket = SupportService::createTicket([
            "user_id" => auth()->id(),
            "category_id" => $this->categoryId ?: null,
            "account_id" => $account?->id,
            "subject" => $this->subject,
            "initial_message" => $this->message,
            "priority" => $this->priority,
        ]);

        $ticket->messages()->create([
            "user_id" => auth()->id(),
            "message" => $this->message,
        ]);

        if ($this->attachment) {
            $path = $this->attachment->store("support/attachments", "local");

            $ticket->attachments()->create([
                "uploaded_by" => auth()->id(),
                "path" => $path,
                "name" => $this->attachment->getClientOriginalName(),
                "mime" => $this->attachment->getMimeType(),
                "size" => $this->attachment->getSize(),
            ]);
        }

        $this->selectedTicket = $ticket->id;
        $this->tab = "tickets";
        $this->step = 1;

        $this->reset(["categoryId", "accountId", "subject", "message", "attachment"]);
        $this->priority = "normal";

        $this->resetValidation();

        session()->flash("success", "تیکت شما با موفقیت ثبت شد. کد پیگیری: " . $ticket->number);
    }

    public function reply(): void
    {
        $this->validate([
            "reply" => "required|string|max:20000",
        ], [
            "reply.required" => "متن پاسخ را وارد کنید.",
            "reply.max" => "متن پاسخ بیش از حد طولانی است.",
        ]);

        $ticket = SupportTicket::visibleTo(auth()->user())
            ->findOrFail($this->selectedTicket);

        abort_if($ticket->status === "closed", 403);

        $message = $ticket->messages()->create([
            "user_id" => auth()->id(),
            "message" => trim($this->reply),
        ]);

        $ticket->update([
            "status" => "new",
            "last_reply_at" => now(),
        ]);

        event(new TicketReplied($message));

        $this->dispatch("user-support-reply-sent");
        $this->reply = "";

        session()->flash("success", "پاسخ شما ارسال شد.");
    }

    public function useQuickReply(string $text): void
    {
        $this->reply = trim($this->reply) === ""
            ? $text
            : trim($this->reply) . "\n" . $text;
    }

    public function render()
    {
        $user = auth()->user();

        $categories = SupportCategory::where("is_active", true)
            ->withCount(["faqs" => fn ($q) => $q->where("is_published", true)])
            ->orderBy("sort_order")
            ->orderBy("name")
            ->get();

        $faqs = SupportFaq::published()
            ->with("category")
            ->when(trim($this->search), function ($q) {
                $term = trim($this->search);

                $q->where(fn ($query) =>
                    $query->where("question", "like", "%{$term}%")
                        ->orWhere("answer", "like", "%{$term}%")
                );
            })
            ->when($this->faqCategoryId, fn ($q) => $q->where("category_id", $this->faqCategoryId))
            ->orderBy("sort_order")
            ->latest("id")
            ->get();

        $accounts = $this->step >= 2
            ? Accounts::with("group")
                ->where(fn ($q) =>
                    $q->where("creator", $user->id)
                        ->orWhereHas("users", fn ($u) => $u->whereKey($user->id))
                )
                ->latest()
                ->get()
            : collect();

        $tickets = SupportTicket::visibleTo($user)
            ->with(["category", "latestMessage"])
            ->orderByRaw("COALESCE(last_reply_at, created_at) DESC")
            ->orderByDesc("id")
            ->get();

        $selected = $this->selectedTicket
            ? SupportTicket::visibleTo($user)->with([
                "messages" => fn ($q) => $q->orderBy("created_at")->orderBy("id"),
                "messages.user",
                "category",
                "account",
            ])->find($this->selectedTicket)
            : null;

        $selectedFaq = $this->selectedFaqId
            ? SupportFaq::published()->with("category")->find($this->selectedFaqId)
            : null;

        $role = $user->role;
        $roleClass = in_array($role, ["agent", "sub_agent"], true)
            ? "tg-support--agent"
            : (in_array($role, ["admin", "manager"], true) ? "" : "tg-support--customer");

        $telegramSupport = setting("TELEGRAM_SUPPORT");

        $layout = in_array($role, ["admin", "manager"], true)
            ? "layouts.admin"
            : (in_array($role, ["agent", "sub_agent"], true) ? "layouts.agent" : "layouts.customer");

        return view("livewire.user.support-center", compact(
            "accounts",
            "categories",
            "faqs",
            "tickets",
            "selected",
            "selectedFaq",
            "role",
            "roleClass",
            "telegramSupport"
        ))->layout($layout)->title("مرکز پشتیبانی");
    }
}
