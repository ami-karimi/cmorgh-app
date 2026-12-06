<?php

namespace App\Livewire\Admin;

use App\Models\TelegramNotificationLog;
use App\Models\TelegramNotificationSetting;
use App\Models\TelegramRecipient;
use App\Services\TelegramNotificationService;
use App\Support\TelegramNotificationEvent;
use Illuminate\Support\Facades\Schema;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Title('تنظیمات اعلان‌های تلگرام | همراه سیمرغ')]
#[Layout('layouts.admin')]
class NotificationSettings extends Component
{
    public string $activeTab = 'connection';

    public bool $schemaReady = true;

    public bool $botEnabled = true;

    /** Write-only input; never populated from the stored token. */
    public string $botToken = '';

    public string $testRecipientId = '';

    public array $events = [];

    public string $recipientName = '';

    public string $recipientChatId = '';

    public string $statusMessage = '';

    public string $statusType = 'success';

    public function boot(): void
    {
        abort_unless(
            auth()->check() && in_array(auth()->user()->role, ['admin', 'manager'], true),
            403
        );
    }

    public function mount(): void
    {
        $this->schemaReady = Schema::hasTable('telegram_bot_settings')
            && Schema::hasTable('telegram_recipients')
            && Schema::hasTable('telegram_notification_settings')
            && Schema::hasTable('telegram_notification_logs');

        if (! $this->schemaReady) {
            $this->statusType = 'error';
            $this->statusMessage = 'جدول‌های اعلان تلگرام هنوز ساخته نشده‌اند. دستور php artisan migrate را اجرا کنید.';

            return;
        }

        $tab = (string) request()->query('tab', '');

        if (in_array($tab, ['connection', 'events', 'recipients', 'logs'], true)) {
            $this->activeTab = $tab;
        }

        $this->botEnabled = (bool) app(TelegramNotificationService::class)->botSettings()->enabled;
        $this->loadEvents();
    }

    public function setTab(string $tab): void
    {
        if (in_array($tab, ['connection', 'events', 'recipients', 'logs'], true)) {
            $this->activeTab = $tab;
        }
    }

    public function saveBotSettings(TelegramNotificationService $telegram): void
    {
        if (! $this->schemaReady) {
            return;
        }

        $this->validate([
            'botEnabled' => ['boolean'],
            'botToken' => ['nullable', 'string', 'max:200', 'regex:/^\d{5,}:[A-Za-z0-9_-]{20,}$/'],
        ], [
            'botToken.regex' => 'قالب توکن ربات معتبر نیست. نمونه: 123456789:AA....',
        ]);

        try {
            $settings = $telegram->botSettings();
            $data = ['enabled' => $this->botEnabled];

            if (filled($this->botToken)) {
                $data['bot_token'] = trim($this->botToken);
                $data['bot_username'] = null;
                $data['bot_name'] = null;
                $data['last_tested_at'] = null;
                $data['last_test_ok'] = null;
                $data['last_test_error'] = null;
                $data['last_success_at'] = null;
                $data['last_error'] = null;
                $data['last_error_at'] = null;
            }

            $settings->update($data);
            $this->botToken = '';
            $this->notifySuccess('تنظیمات ربات ذخیره شد.');
        } catch (\Throwable $e) {
            $this->notifyError('ذخیره تنظیمات ناموفق بود: '.$telegram->sanitize($e->getMessage()));
        }
    }

    public function clearStoredToken(TelegramNotificationService $telegram): void
    {
        if (! $this->schemaReady) {
            return;
        }

        try {
            $telegram->botSettings()->update([
                'bot_token' => null,
                'bot_username' => null,
                'bot_name' => null,
                'last_tested_at' => null,
                'last_test_ok' => null,
                'last_test_error' => null,
            ]);
            $this->notifySuccess('توکن ذخیره‌شده حذف شد. در صورت وجود توکن محیطی، از آن استفاده می‌شود.');
        } catch (\Throwable $e) {
            $this->notifyError('حذف توکن ناموفق بود: '.$telegram->sanitize($e->getMessage()));
        }
    }

    public function testConnection(TelegramNotificationService $telegram): void
    {
        if (! $this->schemaReady) {
            return;
        }

        $this->statusMessage = '';
        $result = $telegram->testConnection();

        if ($result['ok']) {
            $username = $result['bot']['username'] ?? null;
            $this->notifySuccess('اتصال برقرار است'.($username ? ' — @'.$username : ''));
        } else {
            $this->notifyError('اتصال برقرار نشد: '.($result['error'] ?? 'خطای نامشخص'));
        }
    }

    public function sendTestMessage(TelegramNotificationService $telegram): void
    {
        if (! $this->schemaReady) {
            return;
        }

        $recipientId = $this->testRecipientId !== '' ? (int) $this->testRecipientId : null;
        $result = $telegram->sendTestMessage($recipientId);

        if ($result['ok']) {
            $this->notifySuccess('پیام تست برای '.$result['sent'].' گیرنده ارسال شد.');

            return;
        }

        $error = $result['error'] ?? ($result['errors'][0] ?? 'ارسال پیام تست ناموفق بود.');

        if (($result['sent'] ?? 0) > 0) {
            $this->notifyError('برای '.$result['sent'].' گیرنده ارسال شد؛ '.$result['failed'].' مورد ناموفق: '.$error);
        } else {
            $this->notifyError('ارسال پیام تست ناموفق بود: '.$error);
        }
    }

    public function saveEvents(TelegramNotificationService $telegram): void
    {
        if (! $this->schemaReady) {
            return;
        }

        $this->validate([
            'events.*.enabled' => ['boolean'],
            'events.*.all_recipients' => ['boolean'],
            'events.*.parse_mode' => ['required', 'in:HTML,Markdown,MarkdownV2,plain'],
            'events.*.template' => ['required', 'string', 'max:4000'],
            'events.*.recipient_ids' => ['array'],
            'events.*.recipient_ids.*' => ['integer', 'exists:telegram_recipients,id'],
        ], [
            'events.*.template.required' => 'قالب پیام نمی‌تواند خالی باشد.',
            'events.*.template.max' => 'قالب پیام بیش از حد طولانی است.',
        ]);

        try {
            foreach (TelegramNotificationEvent::cases() as $event) {
                $key = $this->eventKey($event);
                $row = $this->events[$key] ?? null;

                if (! is_array($row)) {
                    continue;
                }

                $recipientIds = ($row['all_recipients'] ?? true)
                    ? []
                    : array_values(array_unique(array_map('intval', $row['recipient_ids'] ?? [])));

                TelegramNotificationSetting::forEvent($event)->update([
                    'enabled' => (bool) ($row['enabled'] ?? false),
                    'parse_mode' => (string) ($row['parse_mode'] ?? 'HTML'),
                    'template' => (string) ($row['template'] ?? $event->defaultTemplate()),
                    'recipient_ids' => $recipientIds === [] ? null : $recipientIds,
                ]);
            }

            $this->loadEvents();
            $this->notifySuccess('تنظیمات رویدادها ذخیره شد.');
        } catch (\Throwable $e) {
            $this->notifyError('ذخیره تنظیمات رویدادها ناموفق بود: '.$telegram->sanitize($e->getMessage()));
        }
    }

    public function resetEventTemplate(string $key, TelegramNotificationService $telegram): void
    {
        $event = collect(TelegramNotificationEvent::cases())
            ->first(fn (TelegramNotificationEvent $event) => $this->eventKey($event) === $key);

        if (! $event || ! isset($this->events[$key])) {
            return;
        }

        $this->events[$key]['template'] = $event->defaultTemplate();
        $this->notifySuccess('قالب پیش‌فرض «'.$event->label().'» بازگردانده شد؛ برای اعمال، ذخیره کنید.');
    }

    public function addRecipient(TelegramNotificationService $telegram): void
    {
        if (! $this->schemaReady) {
            return;
        }

        $this->resetValidation();

        $this->validate([
            'recipientName' => ['required', 'string', 'max:100'],
            'recipientChatId' => ['required', 'string', 'max:64', 'regex:/^(-?\d{5,20}|@[A-Za-z][A-Za-z0-9_]{4,31})$/', 'unique:telegram_recipients,chat_id'],
        ], [
            'recipientName.required' => 'نام گیرنده را وارد کنید.',
            'recipientChatId.required' => 'Chat ID را وارد کنید.',
            'recipientChatId.regex' => 'Chat ID باید عددی (مثلاً 123456789 یا -1001234567890) یا نام کاربری با @ باشد.',
            'recipientChatId.unique' => 'این Chat ID قبلاً ثبت شده است.',
        ]);

        try {
            TelegramRecipient::create([
                'name' => trim($this->recipientName),
                'chat_id' => trim($this->recipientChatId),
                'is_active' => true,
            ]);

            $this->reset(['recipientName', 'recipientChatId']);
            $this->notifySuccess('گیرنده جدید اضافه شد.');
        } catch (\Throwable $e) {
            $this->notifyError('افزودن گیرنده ناموفق بود: '.$telegram->sanitize($e->getMessage()));
        }
    }

    public function toggleRecipient(int $id, TelegramNotificationService $telegram): void
    {
        $recipient = TelegramRecipient::find($id);

        if (! $recipient) {
            return;
        }

        $recipient->update(['is_active' => ! $recipient->is_active]);
        $this->notifySuccess($recipient->is_active ? 'گیرنده فعال شد.' : 'گیرنده غیرفعال شد.');
    }

    public function deleteRecipient(int $id, TelegramNotificationService $telegram): void
    {
        $recipient = TelegramRecipient::find($id);

        if (! $recipient) {
            return;
        }

        try {
            TelegramNotificationSetting::query()
                ->whereNotNull('recipient_ids')
                ->get()
                ->each(function (TelegramNotificationSetting $setting) use ($id) {
                    $ids = array_values(array_diff($setting->recipientIds(), [$id]));
                    $setting->update(['recipient_ids' => $ids === [] ? null : $ids]);
                });

            $recipient->delete();
            $this->loadEvents();
            $this->notifySuccess('گیرنده حذف شد.');
        } catch (\Throwable $e) {
            $this->notifyError('حذف گیرنده ناموفق بود: '.$telegram->sanitize($e->getMessage()));
        }
    }

    public function retryLog(int $id, TelegramNotificationService $telegram): void
    {
        if ($telegram->retryLog($id)) {
            $this->notifySuccess('ارسال مجدد در صف قرار گرفت.');
        } else {
            $this->notifyError('این ارسال قابل تلاش مجدد نیست.');
        }
    }

    public function render(TelegramNotificationService $telegram)
    {
        $settings = null;
        $recipients = collect();
        $logs = collect();
        $stats = ['sent' => 0, 'failed' => 0, 'pending' => 0];
        $eventGroups = [];
        $activeEventCount = 0;

        if ($this->schemaReady) {
            $settings = $telegram->botSettings();
            $recipients = TelegramRecipient::query()->orderByDesc('is_active')->orderBy('name')->get();
            $logs = TelegramNotificationLog::query()->with('recipient')->latest('id')->limit(25)->get();
            $stats = [
                'sent' => TelegramNotificationLog::where('status', 'sent')->where('sent_at', '>=', now()->subDay())->count(),
                'failed' => TelegramNotificationLog::where('status', 'failed')->where('created_at', '>=', now()->subDay())->count(),
                'pending' => TelegramNotificationLog::where('status', 'pending')->count(),
            ];

            $activeEventCount = TelegramNotificationSetting::where('enabled', true)->count();

            foreach (TelegramNotificationEvent::cases() as $event) {
                $eventGroups[$event->categoryLabel()][] = [
                    'event' => $event,
                    'key' => $this->eventKey($event),
                ];
            }
        }

        return view('livewire.admin.notification-settings', [
            'settings' => $settings,
            'recipients' => $recipients,
            'logs' => $logs,
            'stats' => $stats,
            'eventGroups' => $eventGroups,
            'maskedToken' => $telegram->maskedToken(),
            'tokenSource' => $telegram->tokenSource(),
            'configured' => $telegram->isConfigured(),
            'activeEventCount' => $activeEventCount,
            'globallyEnabled' => $telegram->isGloballyEnabled(),
            'parseModeOptions' => $telegram->parseModeOptions(),
        ]);
    }

    private function loadEvents(): void
    {
        $this->events = [];

        foreach (TelegramNotificationEvent::cases() as $event) {
            $setting = TelegramNotificationSetting::forEvent($event);
            $ids = $setting->recipientIds();

            $this->events[$this->eventKey($event)] = [
                'enabled' => (bool) $setting->enabled,
                'parse_mode' => $setting->parse_mode ?: 'HTML',
                'template' => filled($setting->template) ? $setting->template : $event->defaultTemplate(),
                'all_recipients' => $ids === [],
                'recipient_ids' => $ids,
            ];
        }
    }

    private function eventKey(TelegramNotificationEvent $event): string
    {
        return str_replace('.', '_', $event->value);
    }

    private function notifySuccess(string $message): void
    {
        $this->statusType = 'success';
        $this->statusMessage = $message;
    }

    private function notifyError(string $message): void
    {
        $this->statusType = 'error';
        $this->statusMessage = $message;
    }
}
