<?php

namespace App\Telegram\Handlers;

use App\Services\TelegramPanelLoginService;
use App\Telegram\Services\BotAuth;
use SergiX44\Nutgram\Nutgram;

class PanelLoginHandler
{
    public function __invoke(Nutgram $bot): void
    {
        $user = BotAuth::requireUser($bot);
        if (! $user) {
            return;
        }

        if ($bot->isCallbackQuery()) {
            try { $bot->answerCallbackQuery(); } catch (\Exception $e) {}
        }

        $url = app(TelegramPanelLoginService::class)->createLink($user);
        $safeUrl = htmlspecialchars($url, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

        $bot->sendMessage(
            "🌐 <b>ورود به پنل</b>\n\nلینک اختصاصی شما برای ورود به پنل (۵ دقیقه اعتبار و یک‌بار مصرف):\n<a href=\"{$safeUrl}\">ورود به پنل</a>",
            parse_mode: 'HTML',
            disable_web_page_preview: true
        );
    }
}
