<?php

namespace App\Services\V2Ray;

use App\Models\Accounts;
use App\Models\Group;
use App\Models\User;
use App\Services\NotificationService;
use App\Services\TelegramNotificationService;
use App\Support\TelegramNotificationEvent;

/**
 * Bridges V2Ray operations to the existing notification infrastructure:
 *  - in-app notifications through NotificationService (user/agent/admin rows)
 *  - admin Telegram events through TelegramNotificationService, so per-event
 *    enable/template/recipient settings are respected.
 * Nothing here may throw into the primary business flow.
 */
class V2RayNotifier
{
    public function serviceCreated(Accounts $account, User $actor, ?Group $group = null): void
    {
        $owner = $this->owner($account);
        $agent = $this->agent($account);
        $group ??= $account->group;
        $text = "سرویس V2Ray «{$account->username}» با پلن " . ($group?->name ?: '—') . ' ایجاد شد.';

        $this->inApp($owner, 'سرویس V2Ray ایجاد شد', $text, $account);
        if ($agent && (! $owner || (int) $agent->id !== (int) $owner->id)) {
            $this->inApp($agent, 'ایجاد سرویس V2Ray توسط زیرمجموعه', $text, $account);
        }

        $data = $this->data($account, $owner, $agent, [
            'plan' => $group?->name,
            'node' => $this->v2ray()->nodeName($account),
            'actor' => $actor->name ?: ('#' . $actor->id),
        ]);

        $this->adminTelegram(TelegramNotificationEvent::V2RayServiceCreated, $data, 'created:' . $account->id, 'سرویس V2Ray جدید ایجاد شد', $text);
    }

    public function serviceRenewed(Accounts $account, User $actor, Group $group, float $price = 0.0): void
    {
        $owner = $this->owner($account);
        $agent = $this->agent($account);
        $text = "سرویس V2Ray «{$account->username}» با پلن {$group->name} تمدید شد.";

        $this->inApp($owner, 'تمدید موفق سرویس V2Ray', $text, $account);
        if ($agent && (! $owner || (int) $agent->id !== (int) $owner->id)) {
            $this->inApp($agent, 'تمدید سرویس V2Ray مشتری', $text, $account);
        }

        $data = $this->data($account, $owner, $agent, [
            'plan' => $group->name,
            'price' => number_format($price),
            'expire_date' => $this->expiryLabel($account),
            'actor' => $actor->name ?: ('#' . $actor->id),
        ]);

        $this->adminTelegram(TelegramNotificationEvent::V2RayServiceRenewed, $data, 'renewed:' . $account->id . ':' . ($account->expire_date?->timestamp ?? now()->timestamp), 'سرویس V2Ray تمدید شد', $text);
    }

    public function trafficAdded(Accounts $account, User $actor, int $gb, int $charged): void
    {
        $owner = $this->owner($account);
        $agent = $this->agent($account);
        $text = "{$gb} گیگابایت ترافیک اضافه به سرویس V2Ray «{$account->username}» اضافه شد.";

        $this->inApp($owner, 'خرید موفق ترافیک اضافه V2Ray', $text, $account);
        if ($agent && (! $owner || (int) $agent->id !== (int) $owner->id)) {
            $this->inApp($agent, 'خرید ترافیک اضافه V2Ray مشتری', $text, $account);
        }

        $data = $this->data($account, $owner, $agent, [
            'gb' => $gb,
            'amount' => number_format($charged),
            'expire_date' => $this->expiryLabel($account),
        ]);

        $this->adminTelegram(TelegramNotificationEvent::V2RayTrafficAdded, $data, 'traffic:' . $account->id . ':' . $account->max_usage, 'ترافیک اضافه V2Ray', $text);
    }

    public function statusChanged(Accounts $account, User $actor, bool $enabled): void
    {
        $owner = $this->owner($account);
        $text = 'سرویس V2Ray «' . $account->username . '» ' . ($enabled ? 'فعال' : 'غیرفعال') . ' شد.';
        $this->inApp($owner, 'تغییر وضعیت سرویس V2Ray', $text, $account);
    }

    public function provisionFailed(User $actor, string $error, ?Accounts $account = null, ?string $username = null, ?User $customer = null): void
    {
        $username = $username ?: ($account->username ?? '—');
        $text = "ایجاد/همگام‌سازی سرویس V2Ray «{$username}» ناموفق بود: {$error}";

        try {
            NotificationService::admins('خطای ایجاد سرویس V2Ray', $text, 'v2ray', null, ['account_id' => $account?->id, 'username' => $username]);
        } catch (\Throwable) {
        }

        $data = [
            'account_id' => $account?->id ?? '—',
            'username' => $username,
            'customer' => $customer?->name ?? '—',
            'actor' => $actor->name ?: ('#' . $actor->id),
            'error' => mb_substr($error, 0, 300),
            'url' => '',
            'time' => $this->now(),
        ];

        $this->adminTelegram(TelegramNotificationEvent::V2RayProvisionFailed, $data, 'failed:' . $actor->id . ':' . substr(md5($username . $error . microtime()), 0, 12), 'خطای ایجاد سرویس V2Ray', $text);
    }

    public function serviceExpiring(Accounts $account, int $daysLeft): void
    {
        $owner = $this->owner($account);
        $agent = $this->agent($account);
        $text = "سرویس V2Ray «{$account->username}» تا {$daysLeft} روز دیگر منقضی می‌شود.";

        $this->inApp($owner, 'نزدیک شدن به انقضای سرویس V2Ray', $text, $account);
        $this->directTelegram($owner, $text, TelegramNotificationEvent::V2RayServiceExpiring);
        if ($agent && (! $owner || (int) $agent->id !== (int) $owner->id)) {
            $this->inApp($agent, 'انقضای نزدیک سرویس V2Ray مشتری', $text, $account);
            $this->directTelegram($agent, $text, TelegramNotificationEvent::V2RayServiceExpiring);
        }

        $data = $this->data($account, $owner, $agent, [
            'expire_date' => $this->expiryLabel($account),
            'days_left' => $daysLeft,
        ]);
        $this->adminTelegram(TelegramNotificationEvent::V2RayServiceExpiring, $data, 'expiring:' . $account->id . ':' . ($account->expire_date?->format('Y-m-d') ?? ''), 'انقضای نزدیک سرویس V2Ray', $text);
    }

    public function quotaExhausted(Accounts $account, bool $tooLow = false): void
    {
        $owner = $this->owner($account);
        $agent = $this->agent($account);
        $volume = app(V2RayAccountService::class)->volumeText($account);
        $label = $tooLow ? 'حجم سرویس V2Ray «' . $account->username . '» در حال اتمام است.' : 'حجم سرویس V2Ray «' . $account->username . '» به پایان رسید.';
        $title = $tooLow ? 'کمبود حجم سرویس V2Ray' : 'اتمام حجم سرویس V2Ray';

        $this->inApp($owner, $title, $label . ' ' . $volume, $account);
        $this->directTelegram($owner, $label . ' ' . $volume, TelegramNotificationEvent::V2RayQuotaExhausted);
        if ($agent && (! $owner || (int) $agent->id !== (int) $owner->id)) {
            $this->inApp($agent, $title . ' مشتری', $label . ' ' . $volume, $account);
            $this->directTelegram($agent, $label . ' ' . $volume, TelegramNotificationEvent::V2RayQuotaExhausted);
        }

        $data = $this->data($account, $owner, $agent, ['usage' => $volume, 'limit' => app(V2RayAccountService::class)->formatBytes((int) $account->max_usage)]);
        $dedupeSuffix = $tooLow ? 'low' : 'done';
        $this->adminTelegram(TelegramNotificationEvent::V2RayQuotaExhausted, $data, 'quota:' . $dedupeSuffix . ':' . $account->id . ':' . (int) $account->usage, $title, $label);
    }

    /* ------------------------------------------------------------------ */

    private function v2ray(): V2RayService
    {
        return app(V2RayService::class);
    }

    private function owner(Accounts $account): ?User
    {
        if ($account->creator) {
            $owner = User::find((int) $account->creator);
            if ($owner) {
                return $owner;
            }
        }

        return $account->users()->first();
    }

    private function agent(Accounts $account): ?User
    {
        $owner = $this->owner($account);
        $cursor = $owner;

        while ($cursor && $cursor->parentAgent && (int) $cursor->parentAgent->id !== (int) $cursor->id) {
            $parent = $cursor->parentAgent;
            if (in_array($parent->role, ['agent', 'sub_agent'], true)) {
                return $parent;
            }
            $cursor = $parent;
        }

        if ($owner && in_array($owner->role, ['agent', 'sub_agent'], true)) {
            return $owner;
        }

        return null;
    }

    private function inApp(?User $user, string $title, string $message, Accounts $account): void
    {
        try {
            if ($user) {
                NotificationService::send($user, $title, $message, 'v2ray', null, ['account_id' => $account->id]);
            }
            NotificationService::admins($title, $message, 'v2ray', null, ['account_id' => $account->id]);
        } catch (\Throwable) {
        }
    }

    /**
     * Best-effort Telegram DM for expiry/quota alerts to a linked user/agent.
     * Respects the existing global switch and the per-event settings row.
     */
    private function directTelegram(?User $user, string $text, TelegramNotificationEvent $event): void
    {
        if (! $user || empty($user->telegram_id)) {
            return;
        }

        try {
            if (! \Illuminate\Support\Facades\Schema::hasTable('telegram_notification_settings')
                || ! \Illuminate\Support\Facades\Schema::hasTable('telegram_bot_settings')) {
                return;
            }

            $service = app(TelegramNotificationService::class);
            if (! $service->isConfigured()) {
                return;
            }

            $setting = \App\Models\TelegramNotificationSetting::forEvent($event);
            if (! $setting->enabled) {
                return;
            }

            $service->client()->sendMessage((string) $user->telegram_id, $text, 'HTML');
        } catch (\Throwable) {
        }
    }

    private function adminTelegram(TelegramNotificationEvent $event, array $data, string $dedupe, string $title, string $message): void
    {
        try {
            app(TelegramNotificationService::class)->notify($event, $data, $dedupe);
        } catch (\Throwable) {
        }
    }

    private function data(Accounts $account, ?User $owner, ?User $agent, array $extra = []): array
    {
        return array_merge([
            'account_id' => $account->id,
            'username' => $account->username,
            'customer' => $owner?->name ?: '—',
            'agent' => $agent?->name ?: '—',
            'url' => '',
            'time' => $this->now(),
        ], $extra);
    }

    private function expiryLabel(Accounts $account): string
    {
        return (string) app(V2RayAccountService::class)->expiryText($account);
    }

    private function now(): string
    {
        try {
            return \Morilog\Jalali\Jalalian::now()->format('Y/m/d H:i');
        } catch (\Throwable) {
            return now()->toDateTimeString();
        }
    }
}
