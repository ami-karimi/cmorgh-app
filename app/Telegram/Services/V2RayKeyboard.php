<?php

namespace App\Telegram\Services;

use SergiX44\Nutgram\Telegram\Types\Keyboard\InlineKeyboardButton;
use SergiX44\Nutgram\Telegram\Types\Keyboard\InlineKeyboardMarkup;

class V2RayKeyboard
{
    public static function cancelKeyboard(string $cancelCallback): InlineKeyboardMarkup
    {
        return InlineKeyboardMarkup::make()->addRow(
            InlineKeyboardButton::make('❌ انصراف', callback_data: $cancelCallback)
        );
    }
}
