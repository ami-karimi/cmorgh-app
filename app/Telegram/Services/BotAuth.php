<?php

namespace App\Telegram\Services;

use App\Models\Accounts;
use App\Models\User;
use SergiX44\Nutgram\Nutgram;

/**
 * Single authorization gate for Telegram handlers/conversations.
 * Telegram callback data and reply-keyboard text are client-controlled, so
 * every privileged action must resolve the actor and re-check role/ownership.
 */
class BotAuth
{
    public static function user(Nutgram $bot): ?User
    {
        $id = $bot->userId();
        return $id ? User::where('telegram_id', (string) $id)->first() : null;
    }

    public static function requireUser(Nutgram $bot): ?User
    {
        $user = self::user($bot);
        if (! $user || (int) $user->is_active !== 1) {
            self::deny($bot, '⛔ حساب شما فعال نیست یا به تلگرام متصل نشده است.');
            return null;
        }
        return $user;
    }

    /** @param array<int,string> $roles */
    public static function requireRole(Nutgram $bot, array $roles): ?User
    {
        $user = self::user($bot);
        if (! $user || (int) $user->is_active !== 1 || ! in_array($user->role, $roles, true)) {
            self::deny($bot);
            return null;
        }
        return $user;
    }

    public static function deny(Nutgram $bot, string $text = '⛔ شما دسترسی به این بخش را ندارید.'): void
    {
        if ($bot->isCallbackQuery()) {
            try { $bot->answerCallbackQuery(text: $text, show_alert: true); } catch (\Throwable) {}
            return;
        }
        try { $bot->sendMessage($text); } catch (\Throwable) {}
    }

    public static function isStaff(User $user): bool
    {
        return in_array($user->role, ['admin', 'manager'], true);
    }

    /**
     * Admin/manager can reach every account. An agent/sub-agent can reach an
     * account owned by themselves, a direct child, or a child of a child.
     */
    public static function canAccessAccount(User $user, Accounts $account): bool
    {
        if (self::isStaff($user)) {
            return true;
        }

        if ((int) $account->creator === (int) $user->id) {
            return true;
        }

        $current = $account->creatorUser;
        $guard = 0;
        while ($current && $guard++ < 10) {
            if ((int) $current->id === (int) $user->id || (int) $current->creator === (int) $user->id) {
                return true;
            }
            $current = $current->parentAgent;
        }

        return false;
    }
}
