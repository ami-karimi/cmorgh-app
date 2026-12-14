<?php

namespace App\Telegram\Conversations;

use App\Models\Group;
use App\Models\User;
use App\Modules\V2ray\Models\XuiServer;
use App\Services\V2Ray\V2RayCreationService;
use App\Services\V2Ray\V2RayService;
use App\Telegram\Services\BotAuth;
use Illuminate\Support\Str;
use SergiX44\Nutgram\Conversations\Conversation;
use SergiX44\Nutgram\Nutgram;
use SergiX44\Nutgram\Telegram\Types\Keyboard\InlineKeyboardButton;
use SergiX44\Nutgram\Telegram\Types\Keyboard\InlineKeyboardMarkup;

class V2RayCreateConversation extends Conversation
{
    public string $customerChoice = ''; // self, existing, new, archive
    public ?int $customerId = null;
    public ?string $newName = null;
    public ?string $newPhone = null;
    public ?string $newEmail = null;
    public ?int $ownerId = null;
    public ?int $groupId = null;
    public int $nodeId = 0; // selected 3x-ui server id, 0 = automatic
    public string $title = '';
    public string $token = '';

    private function ack(Nutgram $bot): void
    {
        if (! $bot->isCallbackQuery()) {
            return;
        }
        try {
            $bot->answerCallbackQuery();
        } catch (\Throwable) {
        }
    }

    private function reply(Nutgram $bot, string $text, InlineKeyboardMarkup $keyboard): void
    {
        try {
            if ($bot->isCallbackQuery()) {
                $bot->editMessageText($text, parse_mode: 'HTML', reply_markup: $keyboard);

                return;
            }
        } catch (\Throwable) {
        }

        try {
            $bot->sendMessage($text, parse_mode: 'HTML', reply_markup: $keyboard);
        } catch (\Throwable) {
        }
    }

    private function h($value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    private function actor(Nutgram $bot): ?User
    {
        $actor = BotAuth::requireUser($bot);
        if (! $actor || ! in_array($actor->role, ['admin', 'manager', 'superadmin', 'agent', 'sub_agent', 'customer'], true)) {
            if ($actor) {
                BotAuth::deny($bot);
            }
            $this->end();

            return null;
        }

        return $actor;
    }

    private function cancel(Nutgram $bot): void
    {
        $this->ack($bot);
        $this->end();
        try {
            $bot->sendMessage('❌ عملیات ایجاد سرویس لغو شد.', reply_markup: InlineKeyboardMarkup::make()->addRow(
                InlineKeyboardButton::make('🟣 منوی V2Ray', callback_data: 'v2r:menu')
            ));
        } catch (\Throwable) {
        }
    }

    /* ================================================================== */

    public function start(Nutgram $bot): void
    {
        $actor = $this->actor($bot);
        if (! $actor) {
            return;
        }

        $this->ack($bot);
        $creation = app(V2RayCreationService::class);

        if (! $creation->canCreate($actor)) {
            $this->reply($bot, '❌ امکان ایجاد سرویس V2Ray در حال حاضر برای شما فعال نیست.', InlineKeyboardMarkup::make()->addRow(
                InlineKeyboardButton::make('🔙 بازگشت', callback_data: 'v2r:menu')
            ));
            $this->end();

            return;
        }

        $this->token = strtolower(Str::random(12));

        if ($actor->role === 'customer') {
            $this->customerChoice = 'self';
            $this->customerId = (int) $actor->id;
            $this->askPlan($bot);

            return;
        }

        $this->askCustomer($bot);
    }

    private function askCustomer(Nutgram $bot): void
    {
        $actor = $this->actor($bot);
        if (! $actor) {
            return;
        }

        $keyboard = InlineKeyboardMarkup::make()
            ->addRow(InlineKeyboardButton::make('🔍 جستجوی مشتری', callback_data: 'v2c:search'))
            ->addRow(InlineKeyboardButton::make('➕ ثبت مشتری جدید', callback_data: 'v2c:new'));

        if (in_array($actor->role, ['agent', 'sub_agent'], true)) {
            $keyboard->addRow(InlineKeyboardButton::make('🗂️ آرشیو خودم (بدون مشتری)', callback_data: 'v2c:archive'));
        }

        $keyboard->addRow(InlineKeyboardButton::make('❌ انصراف', callback_data: 'v2c:cancel'));

        $text = "➕ <b>ایجاد سرویس V2Ray — انتخاب مشتری</b>\n\n"
            . 'این سرویس به نام کدام مشتری ثبت شود؟';

        $this->reply($bot, $text, $keyboard);
        $this->next('handleCustomer');
    }

    public function handleCustomer(Nutgram $bot): void
    {
        $actor = $this->actor($bot);
        if (! $actor) {
            return;
        }

        if (! $bot->isCallbackQuery()) {
            return;
        }

        $data = (string) ($bot->callbackQuery()?->data ?? '');
        $this->ack($bot);

        if ($data === 'v2c:cancel') {
            $this->cancel($bot);

            return;
        }

        if ($data === 'v2c:search') {
            $keyboard = \App\Telegram\Services\V2RayKeyboard::cancelKeyboard('v2c:back_customers');
            try {
                $bot->sendMessage("🔍 نام، شماره موبایل، ایمیل یا Telegram ID مشتری را ارسال کنید:", reply_markup: $keyboard);
            } catch (\Throwable) {
            }
            $this->next('handleCustomerSearch');

            return;
        }

        if ($data === 'v2c:new') {
            $keyboard = \App\Telegram\Services\V2RayKeyboard::cancelKeyboard('v2c:back_customers');
            try {
                $bot->sendMessage("👤 نام کامل مشتری جدید را وارد کنید:", reply_markup: $keyboard);
            } catch (\Throwable) {
            }
            $this->next('handleNewName');

            return;
        }

        if ($data === 'v2c:archive') {
            if (! in_array($actor->role, ['agent', 'sub_agent'], true)) {
                return;
            }
            $archive = app(V2RayCreationService::class)->archiveCustomer($actor);
            $this->customerChoice = 'archive';
            $this->customerId = (int) $archive->id;
            $this->ownerId = (int) $actor->id;
            $this->askPlan($bot);

            return;
        }

        if (str_starts_with($data, 'v2c:csel:')) {
            $customer = User::find((int) substr($data, strlen('v2c:csel:')));
            if (! $customer || ! app(V2RayCreationService::class)->canSelectCustomer($actor, $customer)) {
                try {
                    $bot->sendMessage('❌ مشتری انتخاب‌شده معتبر یا در محدوده دسترسی شما نیست.');
                } catch (\Throwable) {
                }

                return;
            }
            $this->customerChoice = 'existing';
            $this->customerId = (int) $customer->id;
            $this->askPlan($bot);
        }
    }

    public function handleCustomerSearch(Nutgram $bot): void
    {
        $actor = $this->actor($bot);
        if (! $actor) {
            return;
        }

        if ($bot->isCallbackQuery()) {
            $data = (string) ($bot->callbackQuery()?->data ?? '');
            $this->ack($bot);
            if ($data === 'v2c:back_customers' || $data === 'v2c:cancel') {
                if ($data === 'v2c:cancel') {
                    $this->cancel($bot);
                } else {
                    $this->askCustomer($bot);
                }

                return;
            }
            if (str_starts_with($data, 'v2c:csel:')) {
                $customer = User::find((int) substr($data, strlen('v2c:csel:')));
                if (! $customer || ! app(V2RayCreationService::class)->canSelectCustomer($actor, $customer)) {
                    try {
                        $bot->sendMessage('❌ مشتری انتخاب‌شده معتبر یا در محدوده دسترسی شما نیست.');
                    } catch (\Throwable) {
                    }

                    return;
                }
                $this->customerChoice = 'existing';
                $this->customerId = (int) $customer->id;
                $this->askPlan($bot);
            }

            return;
        }

        $term = trim((string) ($bot->message()?->text ?? ''));
        if ($term === '' || mb_strlen($term) > 100) {
            $bot->sendMessage('⚠️ عبارت جستجو معتبر نیست. دوباره ارسال کنید:');

            return;
        }

        $query = User::query()->where('role', 'customer')->where('is_active', 1);
        if (in_array($actor->role, ['agent', 'sub_agent'], true)) {
            $ids = app(\App\Services\Renewal\AccountAccessService::class)->resellerNetworkIds($actor);
            $query->whereIn('id', $ids);
        }

        $like = '%' . $term . '%';
        $customers = $query->where(function ($q) use ($like) {
            $q->where('name', 'like', $like)
                ->orWhere('phone', 'like', $like)
                ->orWhere('email', 'like', $like)
                ->orWhere('telegram_id', 'like', $like);
        })->orderBy('name')->limit(10)->get();

        $keyboard = \App\Telegram\Services\V2RayKeyboard::cancelKeyboard('v2c:back_customers');
        foreach ($customers as $customer) {
            $label = '👤 ' . ($customer->name ?: ('#' . $customer->id)) . ($customer->phone ? ' | ' . $customer->phone : '');
            $keyboard->addRow(InlineKeyboardButton::make(mb_substr($label, 0, 60), callback_data: "v2c:csel:{$customer->id}"));
        }

        $text = "🔍 <b>نتایج جستجوی مشتری</b>\n"
            . "➖➖➖➖➖➖➖➖➖➖\n"
            . 'عبارت: <code>' . $this->h($term) . "</code>\n"
            . 'تعداد نتایج: ' . $customers->count() . "\n\n"
            . ($customers->isEmpty() ? 'مشتری‌ای یافت نشد. عبارت دیگری امتحان کنید یا مشتری جدید ثبت کنید.' : 'مشتری مورد نظر را انتخاب کنید:');

        $this->reply($bot, $text, $keyboard);
        $this->next('handleCustomerSearch');
    }

    public function handleNewName(Nutgram $bot): void
    {
        $actor = $this->actor($bot);
        if (! $actor) {
            return;
        }

        if ($bot->isCallbackQuery()) {
            $data = (string) ($bot->callbackQuery()?->data ?? '');
            $this->ack($bot);
            if ($data === 'v2c:cancel') {
                $this->cancel($bot);
            } elseif ($data === 'v2c:back_customers') {
                $this->askCustomer($bot);
            }

            return;
        }

        $name = trim((string) ($bot->message()?->text ?? ''));
        if ($name === '' || mb_strlen($name) > 100) {
            $bot->sendMessage('⚠️ نام مشتری باید بین ۱ تا ۱۰۰ کاراکتر باشد. دوباره ارسال کنید:');

            return;
        }

        $this->newName = $name;
        $this->askNewPhone($bot);
    }

    private function askNewPhone(Nutgram $bot): void
    {
        $keyboard = InlineKeyboardMarkup::make()
            ->addRow(InlineKeyboardButton::make('⏩ رد کردن (بدون شماره)', callback_data: 'v2c:skip_phone'))
            ->addRow(
                InlineKeyboardButton::make('🔙 مرحله قبل', callback_data: 'v2c:back_customers'),
                InlineKeyboardButton::make('❌ انصراف', callback_data: 'v2c:cancel')
            );

        $this->reply($bot, "📱 شماره موبایل مشتری جدید را وارد کنید یا رد کنید:", $keyboard);
        $this->next('handleNewPhone');
    }

    public function handleNewPhone(Nutgram $bot): void
    {
        $actor = $this->actor($bot);
        if (! $actor) {
            return;
        }

        if ($bot->isCallbackQuery()) {
            $data = (string) ($bot->callbackQuery()?->data ?? '');
            $this->ack($bot);
            if ($data === 'v2c:cancel') {
                $this->cancel($bot);

                return;
            }
            if ($data === 'v2c:back_customers') {
                $this->askCustomer($bot);

                return;
            }
            if ($data === 'v2c:skip_phone') {
                $this->newPhone = null;
                $this->afterCustomerDetails($bot, $actor);

                return;
            }

            return;
        }

        $phone = trim((string) ($bot->message()?->text ?? ''));
        if ($phone !== '' && ! preg_match('/^[0-9+\- ]{6,20}$/', $phone)) {
            $bot->sendMessage('⚠️ شماره موبایل معتبر نیست. دوباره ارسال کنید یا رد کنید:');

            return;
        }

        $this->newPhone = $phone !== '' ? $phone : null;
        $this->afterCustomerDetails($bot, $actor);
    }

    private function afterCustomerDetails(Nutgram $bot, User $actor): void
    {
        if (in_array($actor->role, ['admin', 'manager', 'superadmin'], true)) {
            $this->askOwner($bot);

            return;
        }

        $this->ownerId = (int) $actor->id;
        $this->askPlan($bot);
    }

    private function askOwner(Nutgram $bot): void
    {
        $resellers = User::query()
            ->whereIn('role', ['agent', 'sub_agent'])
            ->where('is_active', 1)
            ->orderBy('name')
            ->limit(20)
            ->get();

        $keyboard = \App\Telegram\Services\V2RayKeyboard::cancelKeyboard('v2c:back_customers');
        foreach ($resellers as $reseller) {
            $keyboard->addRow(InlineKeyboardButton::make(
                '🧑‍💼 ' . mb_substr($reseller->name ?: ('#' . $reseller->id), 0, 40),
                callback_data: 'v2c:owner:' . $reseller->id
            ));
        }
        $keyboard->addRow(InlineKeyboardButton::make('👤 خودم (مدیر سیستم)', callback_data: 'v2c:owner_self'));

        $this->reply($bot, "🏢 مشتری جدید متعلق به کدام نماینده باشد؟\n(در صورت انتخاب مدیر، مشتری مستقیماً زیر مدیریت ساخته می‌شود.)", $keyboard);
        $this->next('handleOwner');
    }

    public function handleOwner(Nutgram $bot): void
    {
        $actor = $this->actor($bot);
        if (! $actor) {
            return;
        }

        if (! $bot->isCallbackQuery()) {
            return;
        }

        $data = (string) ($bot->callbackQuery()?->data ?? '');
        $this->ack($bot);

        if ($data === 'v2c:cancel') {
            $this->cancel($bot);

            return;
        }
        if ($data === 'v2c:back_customers') {
            $this->askCustomer($bot);

            return;
        }
        if ($data === 'v2c:owner_self') {
            $this->ownerId = (int) $actor->id;
            $this->askPlan($bot);

            return;
        }
        if (str_starts_with($data, 'v2c:owner:')) {
            $owner = User::find((int) substr($data, strlen('v2c:owner:')));
            if (! $owner || ! $owner->is_active || ! in_array($owner->role, ['admin', 'manager', 'superadmin', 'agent', 'sub_agent'], true)) {
                $bot->sendMessage('❌ مالک انتخاب‌شده معتبر نیست.');

                return;
            }
            $this->ownerId = (int) $owner->id;
            $this->askPlan($bot);
        }
    }

    /* ================================================================== */

    private function targetCustomer(User $actor): ?User
    {
        if ($this->customerChoice === 'existing' || $this->customerChoice === 'archive') {
            return $this->customerId ? User::find($this->customerId) : null;
        }

        if ($this->customerChoice === 'new') {
            return new User([
                'name' => $this->newName,
                'phone' => $this->newPhone,
                'role' => 'customer',
                'creator' => $this->ownerId ?: $actor->id,
            ]);
        }

        return $actor;
    }

    private function isCustomerActor(User $actor): bool
    {
        return $actor->role === 'customer';
    }

    private function customerLabel(User $actor): string
    {
        if ($this->customerChoice === 'self') {
            return (string) ($actor->name ?: 'خودم');
        }
        if ($this->customerChoice === 'new') {
            return (string) ($this->newName ?: 'مشتری جدید');
        }
        if ($this->customerChoice === 'archive') {
            return '🗂️ آرشیو خودم';
        }
        $customer = $this->customerId ? User::find($this->customerId) : null;

        return (string) ($customer?->name ?: 'مشتری');
    }

    private function askPlan(Nutgram $bot): void
    {
        $actor = $this->actor($bot);
        if (! $actor) {
            return;
        }

        $creation = app(V2RayCreationService::class);
        $target = $this->targetCustomer($actor);
        $plans = $creation->availablePlans($actor, $target);

        if ($plans->isEmpty()) {
            $this->reply($bot, '❌ هیچ پلن V2Ray قابل فروشی (با Inbound فعال و قابل فروش) برای شما وجود ندارد.', \App\Telegram\Services\V2RayKeyboard::cancelKeyboard('v2c:cancel'));
            $this->end();

            return;
        }

        $keyboard = \App\Telegram\Services\V2RayKeyboard::cancelKeyboard('v2c:cancel');
        foreach ($plans as $plan) {
            $quote = $creation->quotePrice($actor, $plan, $target);
            $priceLabel = $quote['free'] ? 'بدون کسر' : number_format($quote['payable']) . ' تومان';
            $facts = $plan->volumeLabel() . ' | ' . $plan->durationLabel();
            $label = '📦 ' . $plan->name . ' | ' . $facts . ' | ' . $priceLabel;
            $keyboard->addRow(InlineKeyboardButton::make(mb_substr($label, 0, 60), callback_data: "v2c:plan:{$plan->id}"));
        }

        if (! $this->isCustomerActor($actor)) {
            $keyboard->addRow(InlineKeyboardButton::make('🔙 بازگشت به انتخاب مشتری', callback_data: 'v2c:back_customers'));
        }

        $customerLabel = $this->customerLabel($actor);
        $text = "📦 <b>ایجاد سرویس V2Ray — انتخاب پلن</b>\n\n"
            . '👤 مشتری: ' . $this->h($customerLabel) . "\n"
            . 'لطفاً پلن مورد نظر را انتخاب کنید:';

        $this->reply($bot, $text, $keyboard);
        $this->next('handlePlan');
    }

    public function handlePlan(Nutgram $bot): void
    {
        $actor = $this->actor($bot);
        if (! $actor) {
            return;
        }

        if (! $bot->isCallbackQuery()) {
            return;
        }

        $data = (string) ($bot->callbackQuery()?->data ?? '');
        $this->ack($bot);

        if ($data === 'v2c:cancel') {
            $this->cancel($bot);

            return;
        }
        if ($data === 'v2c:back_customers') {
            if ($this->isCustomerActor($actor)) {
                $this->cancel($bot);
            } else {
                $this->askCustomer($bot);
            }

            return;
        }
        if (str_starts_with($data, 'v2c:plan:')) {
            $plan = Group::find((int) substr($data, strlen('v2c:plan:')));
            if (! $plan) {
                return;
            }
            $plans = app(V2RayCreationService::class)->availablePlans($actor, $this->targetCustomer($actor));
            if (! $plans->contains('id', $plan->id)) {
                $bot->sendMessage('❌ این پلن برای شما مجاز نیست.');

                return;
            }
            $this->groupId = (int) $plan->id;
            $this->nodeId = 0;
            $this->askNode($bot);
        }
    }

    private function askNode(Nutgram $bot): void
    {
        $plan = $this->groupId ? Group::find($this->groupId) : null;
        if (! $plan) {
            $this->reply($bot, '❌ پلن انتخاب‌شده معتبر نیست.', \App\Telegram\Services\V2RayKeyboard::cancelKeyboard('v2c:cancel'));
            $this->end();

            return;
        }

        $servers = app(V2RayService::class)->serversForPlan($plan);
        if ($servers->isEmpty()) {
            $this->reply($bot, '❌ برای این پلن هیچ سرور V2Ray قابل فروشی تنظیم نشده است. لطفاً با مدیر تماس بگیرید.', \App\Telegram\Services\V2RayKeyboard::cancelKeyboard('v2c:cancel'));
            $this->end();

            return;
        }

        $keyboard = \App\Telegram\Services\V2RayKeyboard::cancelKeyboard('v2c:cancel');
        foreach ($servers as $server) {
            $label = '🖥 ' . $server->name . ($server->region ? ' (' . $server->region . ')' : '');
            $keyboard->addRow(InlineKeyboardButton::make(mb_substr($label, 0, 60), callback_data: "v2c:node:{$server->id}"));
        }
        $keyboard->addRow(InlineKeyboardButton::make('♻️ انتخاب خودکار (طبق اولویت پلن)', callback_data: 'v2c:node:auto'));
        $keyboard->addRow(
            InlineKeyboardButton::make('🔙 تغییر پلن', callback_data: 'v2c:back_plan'),
            InlineKeyboardButton::make('❌ انصراف', callback_data: 'v2c:cancel')
        );

        $this->reply($bot, "🖥 <b>ایجاد سرویس V2Ray — انتخاب سرور</b>\n\nسرور مورد نظر را انتخاب کنید:", $keyboard);
        $this->next('handleNode');
    }

    public function handleNode(Nutgram $bot): void
    {
        $actor = $this->actor($bot);
        if (! $actor) {
            return;
        }

        if (! $bot->isCallbackQuery()) {
            return;
        }

        $data = (string) ($bot->callbackQuery()?->data ?? '');
        $this->ack($bot);

        if ($data === 'v2c:cancel') {
            $this->cancel($bot);

            return;
        }
        if ($data === 'v2c:back_plan') {
            $this->askPlan($bot);

            return;
        }
        if (str_starts_with($data, 'v2c:node:')) {
            $value = substr($data, strlen('v2c:node:'));
            $plan = Group::find($this->groupId);
            if (! $plan) {
                return;
            }

            if ($value === 'auto') {
                $this->nodeId = 0;
            } else {
                $server = app(V2RayService::class)->findServerForPlan($plan, (int) $value);
                if (! $server) {
                    $bot->sendMessage('❌ سرور انتخاب‌شده برای این پلن مجاز یا فعال نیست.');

                    return;
                }
                $this->nodeId = (int) $server->id;
            }

            if (in_array($actor->role, ['admin', 'manager', 'superadmin'], true)) {
                $this->askTitle($bot);
            } else {
                $this->askConfirm($bot);
            }
        }
    }

    private function askTitle(Nutgram $bot): void
    {
        $keyboard = \App\Telegram\Services\V2RayKeyboard::cancelKeyboard('v2c:cancel');
        $keyboard->addRow(
            InlineKeyboardButton::make('⏩ بدون عنوان اختصاصی', callback_data: 'v2c:skip_title'),
            InlineKeyboardButton::make('🔙 مرحله قبل', callback_data: 'v2c:back_node')
        );

        $this->reply($bot, "✏️ <b>عنوان سرویس (اختیاری)</b>\n\nعنوان یا توضیح کوتاهی برای این سرویس وارد کنید (حداکثر ۶۰ کاراکتر) یا رد کنید:", $keyboard);
        $this->next('handleTitle');
    }

    public function handleTitle(Nutgram $bot): void
    {
        $actor = $this->actor($bot);
        if (! $actor) {
            return;
        }

        if ($bot->isCallbackQuery()) {
            $data = (string) ($bot->callbackQuery()?->data ?? '');
            $this->ack($bot);
            if ($data === 'v2c:cancel') {
                $this->cancel($bot);
            } elseif ($data === 'v2c:back_node') {
                $this->askNode($bot);
            } elseif ($data === 'v2c:skip_title') {
                $this->title = '';
                $this->askConfirm($bot);
            }

            return;
        }

        $title = trim((string) ($bot->message()?->text ?? ''));
        if (mb_strlen($title) > 60) {
            $bot->sendMessage('⚠️ عنوان حداکثر ۶۰ کاراکتر است. دوباره ارسال کنید:');

            return;
        }

        $this->title = $title;
        $this->askConfirm($bot);
    }

    private function askConfirm(Nutgram $bot): void
    {
        $actor = $this->actor($bot);
        if (! $actor) {
            return;
        }

        $plan = $this->groupId ? Group::find($this->groupId) : null;
        $v2ray = app(V2RayService::class);
        $server = ($plan && $this->nodeId > 0) ? $v2ray->findServerForPlan($plan, $this->nodeId) : null;
        $inbound = $plan ? $v2ray->inboundForServer($plan, $this->nodeId > 0 ? $this->nodeId : null) : null;

        if (! $plan || ! $inbound) {
            $this->reply($bot, '❌ اطلاعات ناقص است یا Inbound قابل فروشی برای این پلن وجود ندارد.', \App\Telegram\Services\V2RayKeyboard::cancelKeyboard('v2c:cancel'));
            $this->end();

            return;
        }

        $creation = app(V2RayCreationService::class);
        $quote = $creation->quotePrice($actor, $plan, $this->targetCustomer($actor));
        $customerLabel = $this->customerLabel($actor);
        $owner = $this->ownerId ? User::find($this->ownerId) : null;
        $serverName = $server?->name ?: ($inbound->server?->name ?: 'انتخاب خودکار');
        $serverRegion = $server?->region ?: ($inbound->server?->region ?? '');

        if ($actor->role === 'customer') {
            $paymentText = 'مبلغ از کیف پول شما کسر می‌شود: ' . number_format($quote['payable']) . " تومان\n"
                . '💰 موجودی فعلی: ' . number_format($quote['wallet_balance']) . " تومان\n"
                . ($quote['sufficient'] ? '' : "⚠️ موجودی کافی نیست؛ در این صورت سرویس ساخته نمی‌شود.\n");
        } elseif (in_array($actor->role, ['agent', 'sub_agent'], true)) {
            $paymentText = 'هزینه از کیف پول شما و زنجیره نمایندگان کسر می‌شود: ' . number_format($quote['payable']) . " تومان\n"
                . '💰 موجودی فعلی: ' . number_format($quote['wallet_balance']) . " تومان\n";
        } else {
            $paymentText = "صدور مدیریتی — بدون کسر از کیف پول\n";
        }

        $text = "🧾 <b>پیش‌فاکتور ایجاد سرویس V2Ray</b>\n"
            . "➖➖➖➖➖➖➖➖➖➖\n"
            . '👤 مشتری: ' . $this->h($customerLabel) . "\n"
            . ($owner ? '🧑‍💼 نماینده مالک: ' . $this->h($owner->name ?: ('#' . $owner->id)) . "\n" : '')
            . '📦 پلن: ' . $this->h($plan->name) . ' | ' . $plan->volumeLabel() . ' | ' . $plan->durationLabel() . "\n"
            . '🖥 سرور: ' . $this->h($serverName) . ($serverRegion ? ' (' . $this->h($serverRegion) . ')' : '') . "\n"
            . '🌐 پروتکل: ' . $this->h($v2ray->protocolLabel($inbound->protocol)) . "\n";
        if ($this->title !== '') {
            $text .= '✏️ عنوان: ' . $this->h($this->title) . "\n";
        }
        $text .= "➖➖➖➖➖➖➖➖➖➖\n" . $paymentText . "\n"
            . 'آیا از ایجاد این سرویس اطمینان دارید؟';

        $keyboard = \App\Telegram\Services\V2RayKeyboard::cancelKeyboard('v2c:cancel');
        $keyboard->addRow(InlineKeyboardButton::make('✅ تأیید و ایجاد سرویس', callback_data: "v2c:confirm:{$this->token}"));
        $keyboard->addRow(InlineKeyboardButton::make('🔙 تغییر سرور/عنوان', callback_data: 'v2c:back_node'));

        $this->reply($bot, $text, $keyboard);
        $this->next('handleConfirm');
    }

    public function handleConfirm(Nutgram $bot): void
    {
        $actor = $this->actor($bot);
        if (! $actor) {
            return;
        }

        if (! $bot->isCallbackQuery()) {
            return;
        }

        $data = (string) ($bot->callbackQuery()?->data ?? '');
        $this->ack($bot);

        if ($data === 'v2c:cancel') {
            $this->cancel($bot);

            return;
        }
        if ($data === 'v2c:back_plan') {
            $this->askPlan($bot);

            return;
        }
        if ($data === 'v2c:back_node') {
            $this->askNode($bot);

            return;
        }

        if ($data !== "v2c:confirm:{$this->token}") {
            return;
        }

        $input = [
            'group_id' => (int) $this->groupId,
            'server_id' => (int) $this->nodeId,
            'title' => (string) $this->title,
        ];

        if ($actor->role === 'customer') {
            $input['customer_id'] = (int) $actor->id;
        } elseif ($this->customerChoice === 'new') {
            $input['customer_id'] = 'new';
            $input['new_customer'] = ['name' => $this->newName, 'phone' => $this->newPhone, 'email' => $this->newEmail];
            $input['owner_id'] = $this->ownerId ?: (int) $actor->id;
        } elseif ($this->customerChoice === 'archive') {
            $input['customer_id'] = 'archive';
        } else {
            $input['customer_id'] = (int) $this->customerId;
        }

        $result = app(V2RayCreationService::class)->create($actor, $input, $this->token);

        if (! ($result['status'] ?? false)) {
            $this->reply($bot, '❌ <b>ایجاد سرویس ناموفق بود</b>' . "\n" . $this->h($result['message'] ?? 'خطای نامشخص'), InlineKeyboardMarkup::make()
                ->addRow(InlineKeyboardButton::make('🟣 بازگشت به منوی V2Ray', callback_data: 'v2r:menu')));
            $this->end();

            return;
        }

        /** @var \App\Models\Accounts $account */
        $account = $result['account'];
        $customer = $result['customer'] ?? null;
        $group = $result['group'] ?? $account->group;
        $v2ray = app(V2RayService::class);
        $connection = $result['connection']['connection'] ?? null;
        $protocol = $connection['protocol'] ?? $account->protocol_v2ray;

        $text = "🎉 <b>سرویس V2Ray با موفقیت ایجاد شد!</b>\n"
            . "➖➖➖➖➖➖➖➖➖➖\n"
            . '🆔 شناسه سرویس: <code>' . $account->id . "</code>\n"
            . '👤 نام کاربری: <code>' . $this->h($account->username) . "</code>\n"
            . '🧑‍💼 مشتری: ' . $this->h($customer?->name ?: $this->customerLabel($actor)) . "\n"
            . '📦 پلن: ' . $this->h($group?->name ?: '—') . "\n"
            . '🖥 سرور: ' . $this->h($v2ray->nodeName($account)) . "\n"
            . '🌐 پروتکل: ' . $this->h($v2ray->protocolLabel($protocol)) . "\n"
            . '💾 حجم: ' . $this->h(app(\App\Services\V2Ray\V2RayAccountService::class)->volumeText($account)) . "\n"
            . '📅 انقضا: ' . $this->h(app(\App\Services\V2Ray\V2RayAccountService::class)->expiryText($account));

        if ($connection && ! empty($connection['subscription_url'])) {
            $text .= "\n\n🔗 <b>لینک اشتراک:</b>\n<code>" . $this->h($connection['subscription_url']) . '</code>';
        }

        $keyboard = InlineKeyboardMarkup::make()
            ->addRow(
                InlineKeyboardButton::make('🔗 دریافت کانفیگ', callback_data: "v2r:cfg:{$account->id}"),
                InlineKeyboardButton::make('📱 QR Code', callback_data: "v2r:qr:{$account->id}")
            );

        if ($customer && (int) $customer->id !== (int) $actor->id && $actor->role !== 'customer') {
            $keyboard->addRow(InlineKeyboardButton::make('📤 ارسال کانفیگ به مشتری', callback_data: "v2r:send:{$account->id}"));
        }

        $keyboard->addRow(
            InlineKeyboardButton::make('🔙 مشاهده سرویس', callback_data: "v2r:show:{$account->id}"),
            InlineKeyboardButton::make('🟣 منوی V2Ray', callback_data: 'v2r:menu')
        );

        $this->reply($bot, $text, $keyboard);
        $this->end();
    }
}
