<?php

namespace App\Telegram\Conversations;

use SergiX44\Nutgram\Conversations\Conversation;
use SergiX44\Nutgram\Nutgram;
use App\Models\User;
use App\Models\Accounts;
use App\Telegram\Services\BotAuth;
use App\Services\PromotionService;
use App\Services\VpnManagerService;
use SergiX44\Nutgram\Telegram\Types\Keyboard\InlineKeyboardButton;
use SergiX44\Nutgram\Telegram\Types\Keyboard\InlineKeyboardMarkup;

class CustomerRenewAccountConversation extends Conversation
{
    public ?int $accountId = null;
    public ?int $quotedTotal = null;
    public ?int $promotionReference = null;

    /**
     * مرحله ۱: دریافت آیدی اکانت، نمایش فاکتور و درخواست تایید از کاربر
     */
    public function start(Nutgram $bot, $id)
    {
        if ($bot->isCallbackQuery()) {
            try { $bot->answerCallbackQuery(); } catch (\Exception $e) {}
        }

        $this->accountId = (int) $id;

        $account = Accounts::find($this->accountId);
        $user = BotAuth::requireUser($bot);

        if (! $account || ! $user || ! $user->vpnAccounts()->whereKey($account->id)->exists()) {
            $bot->sendMessage("❌ اکانت یافت نشد یا شما دسترسی ندارید.");
            $this->end();
            return;
        }

        $group = $account->group; // پکیجی که این اکانت روی آن قرار دارد

        if (!$group || (int) $group->is_enabled !== 1) {
            $bot->sendMessage("❌ پکیج فعلی غیرفعال شده یا در دسترس نیست؛ برای تمدید، یک پکیج فعال از پنل انتخاب کنید.");
            $this->end();
            return;
        }

        $base = (int) round($group->getSellingPriceFor($user->parentAgent) ?? $group->price ?? 0);
        $quote = app(PromotionService::class)->quote($base, $user, $group->id, 'plan_discount');
        $this->quotedTotal = (int) $quote['total'];
        $this->promotionReference = app(PromotionService::class)->newReference();
        $price = $this->quotedTotal;
        $groupName = $group->name ?? 'سرویس';

        $text = "🔄 <b>تایید تمدید سرویس</b>\n";
        $text .= "➖➖➖➖➖➖➖➖➖➖\n";
        $text .= "👤 <b>نام‌کاربری اکانت:</b> <code>{$account->username}</code>\n";
        $text .= "📦 <b>پکیج اعمال شونده:</b> {$groupName}\n";
        $text .= "💵 <b>مبلغ تمدید:</b> " . number_format($price) . " تومان\n";
        $text .= "💰 <b>موجودی فعلی شما:</b> " . number_format($user->balance) . " تومان\n\n";
        $text .= "آیا از تمدید این سرویس و کسر مبلغ از کیف پول خود اطمینان دارید؟";

        $keyboard = InlineKeyboardMarkup::make()
            ->addRow(
                InlineKeyboardButton::make('✅ بله، کسر از ولت و تمدید', callback_data: 'confirm_renew')
            )
            ->addRow(
                InlineKeyboardButton::make('🔙 انصراف و بازگشت', callback_data: "cust_show_service:{$account->id}")
            );

        if ($bot->isCallbackQuery()) {
            $bot->editMessageText($text, parse_mode: 'HTML', reply_markup: $keyboard);
        } else {
            $bot->sendMessage($text, parse_mode: 'HTML', reply_markup: $keyboard);
        }

        $this->next('handleConfirmation');
    }

    /**
     * مرحله ۲: فراخوانی متد VpnManagerService::rechargeAccount و نمایش پاسخ
     */
    public function handleConfirmation(Nutgram $bot)
    {
        if ($bot->isCallbackQuery()) {
            try { $bot->answerCallbackQuery(); } catch (\Exception $e) {}

            $data = $bot->callbackQuery()->data;

            // اگر کاربر انصراف داد
            if (str_starts_with($data, 'cust_show_service:')) {
                $this->end();
                return;
            }

            // اگر کاربر تمدید را تایید کرد
            if ($data === 'confirm_renew') {
                $account = Accounts::find($this->accountId);
                $user = BotAuth::requireUser($bot);

                if (! $account || ! $user || ! $user->vpnAccounts()->whereKey($account->id)->exists()) {
                    $this->end();
                    return;
                }

                $group = $account->group;

                if (!$group || (int) $group->is_enabled !== 1) {
                    $bot->sendMessage("❌ پکیج فعلی غیرفعال شده یا در دسترس نیست؛ برای تمدید، یک پکیج فعال از پنل انتخاب کنید.");
                    $this->end();
                    return;
                }

                $base = (int) round($group->getSellingPriceFor($user->parentAgent) ?? $group->price ?? 0);
                $quote = app(PromotionService::class)->quote($base, $user, $group->id, 'plan_discount');
                $price = (int) $quote['total'];
                $reference = $this->promotionReference ?: app(PromotionService::class)->newReference();

                try {
                    $bot->editMessageText("⏳ <b>در حال ارتباط با سرور و تمدید اکانت...</b>", parse_mode: 'HTML');

                    app(PromotionService::class)->reserve(
                        $quote, $user, $group->id, 'plan_discount', $reference, now()->addMinutes(30)
                    );

                    // 🔴 فراخوانی متد اصلی سیستم شما جهت تمدید
                    $result = VpnManagerService::rechargeAccount(
                        $account,
                        $group,
                        true,      // payFromAgentWallet = true (هزینه عمده از زنجیره نمایندگان)
                        $user->id,  // executedByUserId = آیدی کاربر خریدار
                        true,        // payFromUserWallet = true (کسر از ولت مالک اکانت)
                        $price
                    );

                    // بررسی خروجی سرویس
                    if (isset($result['status']) && $result['status'] === true) {
                        app(PromotionService::class)->redeem('plan_discount', $reference);
                        $account->refresh();

                        $expireDateText = "پس از اولین اتصال";
                        if ($account->expire_date) {
                            $expireDateText = \Morilog\Jalali\Jalalian::forge($account->expire_date)->format('Y/m/d - H:i');
                        }

                        $successMsg = "🎉 <b>اکانت با موفقیت تمدید شد!</b>\n";
                        $successMsg .= "➖➖➖➖➖➖➖➖➖➖\n";
                        $successMsg .= "👤 <b>اکانت:</b> <code>{$account->username}</code>\n";
                        $successMsg .= "📦 <b>پکیج اعمال شده:</b> {$group->name}\n";
                        $successMsg .= "📅 <b>انقضای جدید:</b> {$expireDateText}\n\n";

                        if (!empty($result['message'])) {
                            $successMsg .= "💡 <i>{$result['message']}</i>";
                        }

                        $keyboard = InlineKeyboardMarkup::make()
                            ->addRow(InlineKeyboardButton::make('🔙 مشاهده وضعیت سرویس', callback_data: "cust_show_service:{$account->id}"))
                            ->addRow(InlineKeyboardButton::make('🏠 منوی اصلی', callback_data: 'back_to_admin_menu'));

                        $bot->editMessageText($successMsg, parse_mode: 'HTML', reply_markup: $keyboard);

                    } else {
                        // در صورت بروز خطا (مثلاً عدم موجودی، خطای ارتباط با سرور و...)
                        app(PromotionService::class)->release('plan_discount', $reference);
                        $failMsg = "❌ <b>خطا در تمدید سرویس:</b>\n" . ($result['message'] ?? 'خطای ناشناخته در ارتباط با سرور');

                        $keyboard = InlineKeyboardMarkup::make()
                            ->addRow(InlineKeyboardButton::make('💰 افزایش موجودی', callback_data: 'start_deposit_flow'))
                            ->addRow(InlineKeyboardButton::make('🔙 بازگشت به سرویس', callback_data: "cust_show_service:{$account->id}"));

                        $bot->editMessageText($failMsg, parse_mode: 'HTML', reply_markup: $keyboard);
                    }

                } catch (\Exception $e) {
                    app(PromotionService::class)->release('plan_discount', $reference);
                    $failKeyboard = InlineKeyboardMarkup::make()
                        ->addRow(InlineKeyboardButton::make('🔙 بازگشت به سرویس', callback_data: "cust_show_service:{$account->id}"));

                    $bot->editMessageText("❌ <b>خطا در پردازش تمدید:</b>\n" . $e->getMessage(), parse_mode: 'HTML', reply_markup: $failKeyboard);
                }

                $this->end();
            }
        }
    }
}
