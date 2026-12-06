<?php

namespace App\Telegram\Handlers;

use App\Services\TelegramPanelLoginService;
use App\Telegram\Services\BotAuth;
use Illuminate\Support\Facades\Log;
use SergiX44\Nutgram\Nutgram;
use SergiX44\Nutgram\Telegram\Types\Keyboard\InlineKeyboardButton;
use SergiX44\Nutgram\Telegram\Types\Keyboard\InlineKeyboardMarkup;

class PanelLoginHandler
{
    public function __invoke(Nutgram $bot): void
    {
        $user = BotAuth::requireUser($bot);
        if (! $user) {
            return;
        }

        if ($bot->isCallbackQuery()) {
            try {
                $bot->answerCallbackQuery();
            } catch (\Exception $e) {
            }
        }

        try {
            $url = app(TelegramPanelLoginService::class)->createLink($user);
        } catch (\Throwable $e) {
            Log::error('ساخت لینک ورود تلگرام ناموفق بود: '.$e->getMessage(), [
                'user_id' => $user->id,
            ]);

            $bot->sendMessage(
                "⚠️ ساخت لینک ورود در حال حاضر ممکن نیست.\nلطفاً چند دقیقه دیگر دوباره تلاش کنید یا با پشتیبانی تماس بگیرید.",
                parse_mode: 'HTML'
            );

            return;
        }

        $safeUrl = htmlspecialchars($url, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

        $keyboard = InlineKeyboardMarkup::make()->addRow(
            InlineKeyboardButton::make('🌐 ورود به پنل', url: $url)
        );

        $bot->sendMessage(
            "🌐 <b>ورود به پنل</b>\n\n"
            ."لینک اختصاصی شما برای ورود به پنل (۵ دقیقه اعتبار و یک‌بار مصرف):\n"
            ."<a href=\"{$safeUrl}\">ورود به پنل</a>\n\n"
            ."اگر لینک قابل کلیک نبود، این آدرس را باز کنید:\n"
            .$safeUrl,
            parse_mode: 'HTML',
            disable_web_page_preview: true,
            reply_markup: $keyboard
        );
    }
}
