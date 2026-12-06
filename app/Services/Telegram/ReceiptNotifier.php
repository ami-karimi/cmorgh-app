<?php

namespace App\Services\Telegram;

use App\Models\Financial;
use App\Models\User;
use App\Support\AttachmentPath;
use Illuminate\Support\Facades\Log;
use Morilog\Jalali\Jalalian;
use SergiX44\Nutgram\Configuration;
use SergiX44\Nutgram\Nutgram;
use SergiX44\Nutgram\Telegram\Types\Internal\InputFile;
use SergiX44\Nutgram\Telegram\Types\Keyboard\InlineKeyboardButton;
use SergiX44\Nutgram\Telegram\Types\Keyboard\InlineKeyboardMarkup;

/**
 * New-receipt alert for the customer-facing bot.
 *
 * This alert intentionally keeps using the bot from config/nutgram.php: its
 * inline approve/reject buttons are handled by that bot's webhook. The
 * generic admin notification pipeline uses its own token and recipients.
 */
class ReceiptNotifier
{
    public function notifyNewReceipt(Financial $receipt): void
    {
        $config = config('nutgram');
        $token = (string) ($config['token'] ?? '');

        if ($token === '') {
            throw new \RuntimeException('TELEGRAM_TOKEN برای ارسال اعلان تنظیم نشده است.');
        }

        $bot = new Nutgram($token, new Configuration(
            apiUrl: $config['config']['api_url'] ?? Configuration::DEFAULT_API_URL,
        ));

        $admins = User::whereIn('role', ['admin', 'manager'])
            ->whereNotNull('telegram_id')
            ->get();

        if ($admins->isEmpty()) {
            return;
        }

        $agent = User::find($receipt->creator);
        $agentName = $agent?->name ?? 'نامشخص';

        $caption = "🧾 <b>فیش واریزی جدید (نیازمند تایید)</b>\n";
        $caption .= "➖➖➖➖➖➖➖➖➖➖\n";
        $caption .= '👤 <b>نماینده:</b> '.e($agentName)."\n";
        $caption .= '💰 <b>مبلغ:</b> '.number_format($receipt->price)." تومان\n";
        $caption .= '📅 <b>تاریخ ثبت:</b> '.Jalalian::now()->format('Y/m/d - H:i')."\n";
        if ($receipt->description) {
            $caption .= '📝 <b>توضیحات:</b> '.e($receipt->description)."\n";
        }

        $keyboard = InlineKeyboardMarkup::make()
            ->addRow(InlineKeyboardButton::make(
                '✅ تایید و افزایش موجودی',
                callback_data: "admin_handle_receipt:{$receipt->id}:approve"
            ))
            ->addRow(InlineKeyboardButton::make(
                '❌ رد فیش',
                callback_data: "admin_handle_receipt:{$receipt->id}:reject"
            ));

        $attachmentPath = $receipt->attachment;

        foreach ($admins as $admin) {
            try {
                $localPath = AttachmentPath::diskPath($attachmentPath);

                if ($localPath && is_file($localPath)) {
                    $bot->sendPhoto(
                        photo: InputFile::make($localPath),
                        chat_id: $admin->telegram_id,
                        caption: $caption,
                        parse_mode: 'HTML',
                        reply_markup: $keyboard
                    );
                } else {
                    $bot->sendMessage(
                        chat_id: $admin->telegram_id,
                        text: $caption,
                        parse_mode: 'HTML',
                        reply_markup: $keyboard
                    );
                }
            } catch (\Exception $e) {
                Log::warning("خطا در ارسال نوتیف فیش به ادمین {$admin->id}: ".$e->getMessage());
            }
        }
    }
}
