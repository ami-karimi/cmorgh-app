<?php

namespace App\Telegram\Conversations;

use App\Services\V2Ray\V2RayAddonService;
use App\Support\JalaliDateTime;
use App\Telegram\Handlers\V2RayHandler;
use App\Telegram\Services\BotAuth;
use SergiX44\Nutgram\Conversations\Conversation;
use SergiX44\Nutgram\Nutgram;
use SergiX44\Nutgram\Telegram\Types\Keyboard\InlineKeyboardButton;
use SergiX44\Nutgram\Telegram\Types\Keyboard\InlineKeyboardMarkup;

class V2RayTextInputConversation extends Conversation
{
    public string $mode = '';
    public int $accountId = 0;

    public function start(Nutgram $bot, string $mode = '', int $accountId = 0): void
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

        $this->mode = $mode;
        $this->accountId = $accountId;

        $prompt = match ($mode) {
            'addon_gb' => "➕ <b>خرید حجم دلخواه V2Ray</b>\n\nتعداد گیگابایت مورد نظر را به‌صورت عدد صحیح (۱ تا ۱۰۰۰) وارد کنید:",
            'volume_add' => "➕ <b>افزایش دستی حجم</b>\n\nمقدار حجم افزودنی به گیگابایت را وارد کنید (مثلاً 10):",
            'volume_reduce' => "➖ <b>کاهش دستی حجم</b>\n\nمقدار حجم کاهنده به گیگابایت را وارد کنید (مثلاً 5):",
            'expiry' => "📅 <b>تغییر تاریخ انقضا</b>\n\nتاریخ و ساعت شمسی را با قالب <code>1405/08/21 14:30</code> ارسال کنید:",
            'label' => "✏️ <b>تغییر عنوان سرویس</b>\n\nعنوان جدید سرویس (حداکثر ۶۰ کاراکتر) را ارسال کنید:",
            default => '❌ حالت نامعتبر است.',
        };

        $keyboard = InlineKeyboardMarkup::make()->addRow(
            InlineKeyboardButton::make('❌ انصراف', callback_data: 'v2r:cancel_input')
        );

        if (! in_array($mode, ['addon_gb', 'volume_add', 'volume_reduce', 'expiry', 'label'], true)) {
            $bot->sendMessage('❌ حالت نامعتبر است.');
            $this->end();

            return;
        }

        try {
            $bot->sendMessage($prompt, parse_mode: 'HTML', reply_markup: $keyboard);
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

        $text = trim((string) ($bot->message()?->text ?? ''));
        $handler = new V2RayHandler();

        switch ($this->mode) {
            case 'addon_gb':
                $validated = app(V2RayAddonService::class)->validateGb($text);
                if (! $validated) {
                    $bot->sendMessage('⚠️ حجم باید یک عدد صحیح بین ۱ تا ۱۰۰۰ گیگابایت باشد. دوباره ارسال کنید:');

                    return;
                }
                $this->end();
                $handler->sendAddonConfirmation($bot, $actor, $this->accountId, (int) $validated['gb'], false);

                return;

            case 'volume_add':
            case 'volume_reduce':
                if (! is_numeric($text) || (float) $text <= 0 || (float) $text > 100000) {
                    $bot->sendMessage('⚠️ مقدار حجم باید عددی بزرگ‌تر از صفر و حداکثر ۱۰۰۰۰۰ باشد. دوباره ارسال کنید:');

                    return;
                }
                $this->end();
                $handler->sendVolumeConfirmation($bot, $actor, $this->accountId, $this->mode === 'volume_add' ? 'add' : 'reduce', (float) $text, false);

                return;

            case 'expiry':
                try {
                    $normalized = JalaliDateTime::parse($text);
                } catch (\InvalidArgumentException $e) {
                    $bot->sendMessage('⚠️ ' . $e->getMessage());

                    return;
                }
                $this->end();
                $handler->sendExpiryConfirmation($bot, $actor, $this->accountId, (string) $normalized, false);

                return;

            case 'label':
                $remark = trim($text);
                if ($remark === '' || mb_strlen($remark) > 60) {
                    $bot->sendMessage('⚠️ عنوان باید بین ۱ تا ۶۰ کاراکتر باشد. دوباره ارسال کنید:');

                    return;
                }
                $this->end();
                $handler->sendLabelConfirmation($bot, $actor, $this->accountId, $remark, false);

                return;
        }

        $this->end();
    }
}
