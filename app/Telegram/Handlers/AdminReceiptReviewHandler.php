<?php
namespace App\Telegram\Handlers;

use SergiX44\Nutgram\Nutgram;
use App\Models\User;
use App\Models\AuditLog;
use App\Models\Financial;
use App\Telegram\Services\BotAuth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use SergiX44\Nutgram\Telegram\Types\Keyboard\InlineKeyboardButton;
use SergiX44\Nutgram\Telegram\Types\Keyboard\InlineKeyboardMarkup;
use Morilog\Jalali\Jalalian;

class AdminReceiptReviewHandler
{
    public function startReview(Nutgram $bot)
    {
        if (! BotAuth::requireRole($bot, ['admin', 'manager'])) {
            return;
        }

        $receipt = Financial::where('approved', 0)->where('type', 'plus')->whereNotNull('attachment')->oldest()->first();
        if (!$receipt) {
            $text = '🎉 هیچ فیش واریزی در انتظاری وجود ندارد!';
            if ($bot->isCallbackQuery()) {
                $bot->answerCallbackQuery(text: $text, show_alert: true);
            } else {
                $bot->sendMessage($text);
            }
            return;
        }

        if ($bot->isCallbackQuery()) {
            $bot->answerCallbackQuery();
        }
        $this->showReceiptToAdmin($bot, $receipt);
    }

    public function handle(Nutgram $bot, $id, $action)
    {
        $admin = BotAuth::requireRole($bot, ['admin', 'manager']);
        if (! $admin) {
            return;
        }

        try {
            DB::transaction(function () use ($id, $action, $admin) {
                $receipt = Financial::lockForUpdate()->find($id);
                if (! $receipt || (int) $receipt->approved !== 0 || $receipt->type !== 'plus') {
                    throw new \RuntimeException('فیش یافت نشد یا قبلاً بررسی شده است.');
                }

                $newStatus = ($action === 'approve') ? 1 : 2;
                $oldStatus = $receipt->approved;
                $receipt->update(['approved' => $newStatus]);

                AuditLog::create([
                    'user_id' => $admin->id,
                    'action' => $newStatus === 1 ? 'approve_receipt_telegram' : 'reject_receipt_telegram',
                    'entity' => 'financial',
                    'entity_id' => $receipt->id,
                    'old_value' => ['approved' => $oldStatus],
                    'new_value' => ['approved' => $newStatus],
                ]);
            });
        } catch (\Throwable $e) {
            $bot->answerCallbackQuery(text: '❌ ' . $e->getMessage(), show_alert: true);
            $this->checkNextReceipt($bot);
            return;
        }

        $receipt = Financial::find($id);
        if (! $receipt) {
            return;
        }

        $status = (int) $receipt->approved;
        $customer = User::find($receipt->for);
        if ($status === 1) {
            if ($customer) {
                if ($customer->telegram_id) {
                    try {
                        $bot->sendMessage(
                            "🎉 <b>فیش واریزی شما تایید شد!</b>\n\nمبلغ <b>" . number_format($receipt->price) . " تومان</b> به کیف پول شما اضافه گردید.",
                            chat_id: $customer->telegram_id,
                            parse_mode: 'HTML'
                        );
                    } catch (\Exception $e) {}
                }
            }
        } else {
            if ($customer && $customer->telegram_id) {
                try {
                    $bot->sendMessage(
                        "❌ <b>فیش واریزی شما رد شد!</b>\n\nمتاسفانه فیش واریزی شما به مبلغ " . number_format($receipt->price) . " تومان مورد تایید قرار نگرفت.",
                        chat_id: $customer->telegram_id,
                        parse_mode: 'HTML'
                    );
                } catch (\Exception $e) {}
            }
        }


        $bot->answerCallbackQuery(text: ($status === 1) ? '✅ فیش با موفقیت تایید شد.' : '❌ فیش رد شد.', show_alert: true);
        $this->checkNextReceipt($bot);
    }

    private function checkNextReceipt(Nutgram $bot)
    {
        $nextReceipt = Financial::where('approved', 0)->where('type', 'plus')->whereNotNull('attachment')->oldest()->first();
        if ($nextReceipt) {
            $this->showReceiptToAdmin($bot, $nextReceipt);
        } else {
            $keyboard = InlineKeyboardMarkup::make()->addRow(InlineKeyboardButton::make('🏠 بازگشت به منوی اصلی', callback_data: 'back_to_admin_menu'));
            $bot->sendMessage("🎉 <b>تبریک!</b>\nتمام فیش‌های در انتظار بررسی شدند و صف خالی است.", parse_mode: 'HTML', reply_markup: $keyboard);
        }
    }

    private function showReceiptToAdmin(Nutgram $bot, Financial $receipt)
    {
        $user = User::find($receipt->for);
        $userName = $user ? $user->name . " (@" . ($user->phone ?? $user->email ?? 'بدون_شناسه') . ")" : 'کاربر نامشخص';
        $amount = number_format($receipt->price);
        $jalaliDate = Jalalian::forge($receipt->created_at)->format('Y/m/d - H:i');

        $caption = "🧾 <b>بررسی فیش واریزی جدید</b>\n➖➖➖➖➖➖➖➖➖➖\n";
        $caption .= "👤 <b>متقاضی:</b> {$userName}\n💰 <b>مبلغ فیش:</b> {$amount} تومان\n";
        $caption .= "📅 <b>تاریخ ثبت:</b> {$jalaliDate}\n";

        $keyboard = InlineKeyboardMarkup::make()
            ->addRow(
                InlineKeyboardButton::make('✅ تایید فیش', callback_data: "admin_handle_receipt:{$receipt->id}:approve"),
                InlineKeyboardButton::make('❌ رد فیش', callback_data: "admin_handle_receipt:{$receipt->id}:reject")
            )->addRow(InlineKeyboardButton::make('🏠 انصراف و بازگشت به منو', callback_data: 'back_to_admin_menu'));

        $filePath = \App\Support\AttachmentPath::diskPath($receipt->attachment);
        if ($filePath && file_exists($filePath)) {
            $bot->sendPhoto(\SergiX44\Nutgram\Telegram\Types\Internal\InputFile::make($filePath), caption: $caption, parse_mode: 'HTML', reply_markup: $keyboard);
        } else {
            $bot->sendMessage($caption . "\n⚠️ <i>تصویر فیش در سرور یافت نشد.</i>", parse_mode: 'HTML', reply_markup: $keyboard);
        }
    }
}
