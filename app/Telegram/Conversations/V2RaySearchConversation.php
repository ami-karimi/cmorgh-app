<?php

namespace App\Telegram\Conversations;

use App\Models\User;
use App\Services\V2Ray\V2RayAccountService;
use App\Telegram\Handlers\V2RayHandler;
use App\Telegram\Services\BotAuth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use SergiX44\Nutgram\Conversations\Conversation;
use SergiX44\Nutgram\Nutgram;
use SergiX44\Nutgram\Telegram\Types\Keyboard\InlineKeyboardButton;
use SergiX44\Nutgram\Telegram\Types\Keyboard\InlineKeyboardMarkup;

class V2RaySearchConversation extends Conversation
{
    public function start(Nutgram $bot): void
    {
        $actor = BotAuth::requireUser($bot);
        if (! $actor) {
            $this->end();

            return;
        }

        if ($bot->isCallbackQuery()) {
            try {
                $bot->answerCallbackQuery();
            } catch (\Throwable) {
            }
        }

        $keyboard = InlineKeyboardMarkup::make()->addRow(
            InlineKeyboardButton::make('❌ انصراف', callback_data: 'v2r:cancel_search')
        );

        try {
            $bot->sendMessage(
                "🔍 <b>جستجوی سرویس V2Ray</b>\n\n"
                . 'عبارت مورد نظر (نام کاربری، شناسه سرویس، نام مشتری، شماره موبایل یا Telegram ID) را ارسال کنید:',
                parse_mode: 'HTML',
                reply_markup: $keyboard
            );
        } catch (\Throwable) {
        }

        $this->next('handleInput');
    }

    public function handleInput(Nutgram $bot): void
    {
        $actor = BotAuth::requireUser($bot);
        if (! $actor) {
            $this->end();

            return;
        }

        if ($bot->isCallbackQuery()) {
            try {
                $bot->answerCallbackQuery();
            } catch (\Throwable) {
            }
            $this->end();
            (new V2RayHandler())->open($bot, true);

            return;
        }

        $term = trim((string) ($bot->message()?->text ?? ''));
        if ($term === '' || mb_strlen($term) > 100) {
            try {
                $bot->sendMessage('⚠️ عبارت جستجو باید بین ۱ تا ۱۰۰ کاراکتر باشد. دوباره ارسال کنید:');
            } catch (\Throwable) {
            }

            return;
        }

        $token = strtolower(Str::random(12));
        Cache::put("v2ray:search:{$actor->id}:{$token}", ['search' => $term], now()->addHour());

        (new V2RayHandler())->renderSearchResults($bot, $actor, $token, 1);
        $this->end();
    }
}
