<?php

namespace App\Telegram\Handlers;

use App\Models\Accounts;
use App\Models\Financial;
use App\Models\Group;
use App\Modules\V2ray\Models\XuiClient;
use App\Modules\V2ray\Models\XuiServer;
use App\Models\RenewalOperation;
use App\Models\User;
use App\Services\Renewal\AccountAccessService;
use App\Services\Renewal\RenewalService;
use App\Services\V2Ray\V2RayAccountService;
use App\Services\V2Ray\V2RayAddonService;
use App\Services\V2Ray\V2RayCreationService;
use App\Services\V2Ray\V2RayManagementService;
use App\Services\V2Ray\V2RayNotifier;
use App\Services\V2Ray\V2RayService;
use App\Telegram\Conversations\V2RayCreateConversation;
use App\Telegram\Conversations\V2RaySearchConversation;
use App\Telegram\Conversations\V2RayTextInputConversation;
use App\Telegram\Services\BotAuth;
use App\Telegram\Services\BotMenuService;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use SergiX44\Nutgram\Nutgram;
use SergiX44\Nutgram\Telegram\Types\Internal\InputFile;
use SergiX44\Nutgram\Telegram\Types\Keyboard\InlineKeyboardButton;
use SergiX44\Nutgram\Telegram\Types\Keyboard\InlineKeyboardMarkup;

class V2RayHandler
{
    private V2RayService $v2ray;
    private V2RayAccountService $accounts;
    private V2RayManagementService $management;
    private V2RayAddonService $addon;
    private V2RayCreationService $creation;
    private V2RayNotifier $notifier;

    public function __construct()
    {
        $this->v2ray = app(V2RayService::class);
        $this->accounts = app(V2RayAccountService::class);
        $this->management = app(V2RayManagementService::class);
        $this->addon = app(V2RayAddonService::class);
        $this->creation = app(V2RayCreationService::class);
        $this->notifier = app(V2RayNotifier::class);
    }

    /* ================================================================== */
    /* Entry points                                                       */
    /* ================================================================== */

    public function open(Nutgram $bot, bool $fromCallback = false): void
    {
        $actor = BotAuth::requireUser($bot);
        if (! $actor) {
            return;
        }

        if (! $this->allowed($actor)) {
            BotAuth::deny($bot);
            return;
        }

        if ($fromCallback) {
            $this->ack($bot);
        }

        [$text, $keyboard] = $this->mainMenu($actor);
        $this->view($bot, $text, $keyboard, $fromCallback && $bot->isCallbackQuery());
    }

    public function handleCallback(Nutgram $bot, ?string $payload = null): void
    {
        $actor = BotAuth::requireUser($bot);
        if (! $actor) {
            return;
        }

        if (! $this->allowed($actor)) {
            BotAuth::deny($bot);
            return;
        }

        $payload = (string) $payload;
        $parts = explode(':', $payload);
        $action = array_shift($parts) ?: '';

        switch ($action) {
            case 'menu':
                $this->open($bot, true);
                break;

            case 'noop':
                $this->ack($bot);
                break;

            case 'back':
                $this->ack($bot);
                $this->open($bot, true);
                break;

            case 'list':
                $this->ack($bot);
                $this->renderList($bot, $actor, [
                    'status' => $this->accounts->normalizeFilter($parts[0] ?? 'all'),
                    'node_id' => (int) ($parts[1] ?? 0),
                    'customer_id' => (int) ($parts[2] ?? 0),
                    'agent_id' => (int) ($parts[3] ?? 0),
                ], max(1, (int) ($parts[4] ?? 1)), true);
                break;

            case 'sq':
                $this->ack($bot);
                $this->renderSearchResults($bot, $actor, (string) ($parts[0] ?? ''), max(1, (int) ($parts[1] ?? 1)));
                break;

            case 'search':
                $this->ack($bot);
                $this->beginConversation($bot, V2RaySearchConversation::class);
                break;

            case 'create':
                $this->ack($bot);
                $this->beginConversation($bot, V2RayCreateConversation::class);
                break;

            case 'show':
                $this->ack($bot);
                $this->showAccount($bot, $actor, (int) ($parts[0] ?? 0), [
                    'status' => $this->accounts->normalizeFilter($parts[1] ?? 'all'),
                    'node' => (int) ($parts[2] ?? 0),
                    'customer' => (int) ($parts[3] ?? 0),
                    'agent' => (int) ($parts[4] ?? 0),
                    'page' => max(1, (int) ($parts[5] ?? 1)),
                    'search' => (string) ($parts[6] ?? '0'),
                ]);
                break;

            case 'cfg':
                $this->ack($bot);
                $this->showConfig($bot, $actor, (int) ($parts[0] ?? 0));
                break;

            case 'qr':
                $this->showQr($bot, $actor, (int) ($parts[0] ?? 0));
                break;

            case 'send':
                $this->sendConfigToCustomer($bot, $actor, (int) ($parts[0] ?? 0));
                break;

            case 'links':
                $this->ack($bot);
                $this->showDirectLinks($bot, $actor, (int) ($parts[0] ?? 0));
                break;

            case 'hist':
                $this->ack($bot);
                $this->showHistory($bot, $actor, (int) ($parts[0] ?? 0));
                break;

            case 'renew':
                $this->ack($bot);
                $this->startRenew($bot, $actor, (int) ($parts[0] ?? 0));
                break;

            case 'rq':
                $this->ack($bot);
                $this->renewPreview($bot, $actor, (int) ($parts[0] ?? 0), (int) ($parts[1] ?? 0));
                break;

            case 'rc':
                $this->renewConfirm($bot, $actor, (string) ($parts[0] ?? ''));
                break;

            case 'add':
                $this->ack($bot);
                $this->startAddon($bot, $actor, (int) ($parts[0] ?? 0));
                break;

            case 'aq':
                $this->ack($bot);
                $this->addonPreview($bot, $actor, (int) ($parts[0] ?? 0), (int) ($parts[1] ?? 0));
                break;

            case 'ac':
                $this->addonConfirm($bot, $actor, (string) ($parts[0] ?? ''));
                break;

            case 'vol':
                $this->ack($bot);
                $this->renderVolumeMenu($bot, $actor, (int) ($parts[0] ?? 0));
                break;

            case 'volp':
                $this->ack($bot);
                $this->sendVolumeConfirmation($bot, $actor, (int) ($parts[0] ?? 0), (string) ($parts[1] ?? 'add'), (float) ($parts[2] ?? 0), true);
                break;

            case 'exp':
                $this->ack($bot);
                $this->renderExpiryMenu($bot, $actor, (int) ($parts[0] ?? 0));
                break;

            case 'expp':
                $this->ack($bot);
                $this->sendAddDaysConfirmation($bot, $actor, (int) ($parts[0] ?? 0), (int) ($parts[1] ?? 0), true);
                break;

            case 'node':
                $this->ack($bot);
                $this->renderNodeMenu($bot, $actor, (int) ($parts[0] ?? 0));
                break;

            case 'nodep':
                $this->ack($bot);
                $this->sendNodeConfirmation($bot, $actor, (int) ($parts[0] ?? 0), (int) ($parts[1] ?? 0), true);
                break;

            case 'label':
                $this->ack($bot);
                $this->startTextInput($bot, $actor, (int) ($parts[0] ?? 0), 'label');
                break;

            case 'custom':
                $this->ack($bot);
                $this->startTextInput($bot, $actor, (int) ($parts[0] ?? 0), (string) ($parts[1] ?? ''));
                break;

            case 'toggle':
                $this->ack($bot);
                $this->showToggleConfirm($bot, $actor, (int) ($parts[0] ?? 0));
                break;

            case 'delete':
                $this->ack($bot);
                $this->showDeleteConfirm($bot, $actor, (int) ($parts[0] ?? 0));
                break;

            case 'cf':
                $this->handleConfirm($bot, $actor, (string) ($parts[0] ?? ''));
                break;

            case 'nodes':
                $this->ack($bot);
                $this->showNodes($bot, $actor, max(1, (int) ($parts[0] ?? 1)));
                break;

            case 'fcust':
                $this->ack($bot);
                $this->showCustomerFilter($bot, $actor, max(1, (int) ($parts[0] ?? 1)));
                break;

            case 'fagent':
                $this->ack($bot);
                $this->showAgentFilter($bot, $actor, max(1, (int) ($parts[0] ?? 1)));
                break;

            case 'report':
                $this->ack($bot);
                $this->showReports($bot, $actor, max(1, (int) ($parts[0] ?? 1)));
                break;

            case 'agent':
                $this->ack($bot);
                $this->showAgentReport($bot, $actor, (int) ($parts[0] ?? 0));
                break;

            case 'vtg':
                $this->ack($bot);
                $this->showResellerAccessConfirm($bot, $actor, (int) ($parts[0] ?? 0));
                break;

            case 'sales':
                $this->ack($bot);
                $this->showSalesReport($bot, $actor, max(1, (int) ($parts[0] ?? 1)));
                break;

            case 'wallet':
                $this->ack($bot);
                $this->showWallet($bot, $actor, max(1, (int) ($parts[0] ?? 1)));
                break;

            case 'usage':
                $this->ack($bot);
                $this->showUsageReport($bot, $actor);
                break;

            case 'myhistory':
                $this->ack($bot);
                $this->showMyHistory($bot, $actor);
                break;

            default:
                $this->ack($bot, 'عملیات نامعتبر است.', true);
                break;
        }
    }

    /* ================================================================== */
    /* Role helpers and menu                                              */
    /* ================================================================== */

    private function allowed(User $actor): bool
    {
        return in_array($actor->role, ['admin', 'manager', 'superadmin', 'agent', 'sub_agent', 'customer'], true);
    }

    private function isStaff(User $actor): bool
    {
        return in_array($actor->role, ['admin', 'manager', 'superadmin'], true);
    }

    private function isReseller(User $actor): bool
    {
        return in_array($actor->role, ['agent', 'sub_agent'], true);
    }

    private function isCustomer(User $actor): bool
    {
        return $actor->role === 'customer';
    }

    private function ack(Nutgram $bot, ?string $text = null, bool $alert = false): void
    {
        if (! $bot->isCallbackQuery()) {
            return;
        }

        try {
            $bot->answerCallbackQuery(text: $text, show_alert: $alert);
        } catch (\Throwable) {
        }
    }

    private function view(Nutgram $bot, string $text, InlineKeyboardMarkup $keyboard, bool $edit = false): void
    {
        try {
            if ($edit && $bot->isCallbackQuery()) {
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

    /** @return array{0:string,1:InlineKeyboardMarkup} */
    private function mainMenu(User $actor): array
    {
        $keyboard = InlineKeyboardMarkup::make();

        if ($this->isStaff($actor)) {
            $text = "🟣 <b>مدیریت سرویس‌های V2Ray</b>\n\n"
                . "از طریق منوی زیر سرویس‌های V2Ray را مدیریت کنید:\n"
                . '• ایجاد، جستجو و مدیریت سرویس‌ها' . "\n"
                . '• مدیریت نودها، گزارش فروش و مصرف';

            $keyboard->addRow(
                InlineKeyboardButton::make('➕ ایجاد سرویس', callback_data: 'v2r:create'),
                InlineKeyboardButton::make('📋 لیست سرویس‌ها', callback_data: 'v2r:list:all:0:0:0:1')
            )->addRow(
                InlineKeyboardButton::make('🔍 جستجوی سرویس', callback_data: 'v2r:search'),
                InlineKeyboardButton::make('🖥 مدیریت نودها', callback_data: 'v2r:nodes:1')
            )->addRow(
                InlineKeyboardButton::make('📈 گزارش فروش نمایندگان', callback_data: 'v2r:report:1'),
                InlineKeyboardButton::make('📊 گزارش مصرف', callback_data: 'v2r:usage')
            )->addRow(
                InlineKeyboardButton::make('⏳ منقضی‌شده‌ها', callback_data: 'v2r:list:expired:0:0:0:1'),
                InlineKeyboardButton::make('🔴 غیرفعال‌ها', callback_data: 'v2r:list:disabled:0:0:0:1')
            )->addRow(
                InlineKeyboardButton::make('👥 فیلتر مشتری', callback_data: 'v2r:fcust:1'),
                InlineKeyboardButton::make('🧑‍💼 فیلتر نماینده', callback_data: 'v2r:fagent:1')
            )->addRow(
                InlineKeyboardButton::make('🏠 بازگشت به منوی اصلی', callback_data: 'back_to_admin_menu')
            );

            return [$text, $keyboard];
        }

        if ($this->isReseller($actor)) {
            $roleLabel = $actor->role === 'sub_agent' ? 'زیرنماینده' : 'نماینده';
            $text = "🟣 <b>سرویس‌های V2Ray</b>\n\n"
                . "سلام {$this->h($actor->name ?: 'همکار')} ({$roleLabel}) عزیز؛\n"
                . 'سرویس‌های V2Ray خود و مشتریانتان را از این بخش مدیریت کنید.';

            $keyboard->addRow(
                InlineKeyboardButton::make('➕ ایجاد سرویس', callback_data: 'v2r:create'),
                InlineKeyboardButton::make('📋 سرویس‌های من و مشتریان', callback_data: 'v2r:list:all:0:0:0:1')
            )->addRow(
                InlineKeyboardButton::make('🔍 جستجو', callback_data: 'v2r:search'),
                InlineKeyboardButton::make('🖥 فیلتر نود', callback_data: 'v2r:nodes:1')
            )->addRow(
                InlineKeyboardButton::make('👥 مشتریان من', callback_data: 'v2r:fcust:1'),
                InlineKeyboardButton::make('📊 گزارش فروش', callback_data: 'v2r:sales:1')
            )->addRow(
                InlineKeyboardButton::make('⏳ نزدیک انقضا', callback_data: 'v2r:list:near_expiry:0:0:0:1'),
                InlineKeyboardButton::make('📉 اتمام حجم', callback_data: 'v2r:list:quota_exhausted:0:0:0:1')
            )->addRow(
                InlineKeyboardButton::make('💰 اعتبار و تراکنش‌ها', callback_data: 'v2r:wallet:1')
            )->addRow(
                InlineKeyboardButton::make('🏠 بازگشت به منوی اصلی', callback_data: 'back_to_admin_menu')
            );

            return [$text, $keyboard];
        }

        $text = "🟣 <b>سرویس‌های V2Ray من</b>\n\n"
            . "سلام {$this->h($actor->name ?: 'کاربر')} عزیز؛\n"
            . 'سرویس‌های V2Ray خود را مدیریت و تمدید کنید.';

        $keyboard->addRow(
            InlineKeyboardButton::make('📦 سرویس‌های V2Ray من', callback_data: 'v2r:list:all:0:0:0:1')
        );

        if ($this->creation->canCreate($actor)) {
            $keyboard->addRow(
                InlineKeyboardButton::make('🛍 خرید سرویس V2Ray جدید', callback_data: 'v2r:create')
            );
        }

        $keyboard->addRow(
            InlineKeyboardButton::make('🔍 جستجوی سرویس‌های من', callback_data: 'v2r:search'),
            InlineKeyboardButton::make('📜 تاریخچه خریدها و تمدیدها', callback_data: 'v2r:myhistory')
        )->addRow(
            InlineKeyboardButton::make('💰 کیف پول و تراکنش‌ها', callback_data: 'v2r:wallet:1')
        )->addRow(
            InlineKeyboardButton::make('🏠 بازگشت به منوی اصلی', callback_data: 'back_to_admin_menu')
        );

        return [$text, $keyboard];
    }

    /* ================================================================== */
    /* List / search                                                      */
    /* ================================================================== */

    public function renderSearchResults(Nutgram $bot, User $actor, string $token, int $page): void
    {
        $token = preg_replace('/[^A-Za-z0-9]/', '', $token);
        $cached = $token !== '' ? Cache::get("v2ray:search:{$actor->id}:{$token}") : null;
        if (! is_array($cached)) {
            $this->view($bot, "❌ نتایج جستجو منقضی شده است. لطفاً دوباره جستجو کنید.", $this->simpleBackKeyboard('v2r:search'), true);

            return;
        }

        $this->renderList($bot, $actor, [
            'status' => 'all',
            'node_id' => 0,
            'customer_id' => 0,
            'agent_id' => 0,
            'search' => (string) ($cached['search'] ?? ''),
        ], $page, true, $token);
    }

    private function renderList(Nutgram $bot, User $actor, array $filters, int $page, bool $edit = true, ?string $searchToken = null): void
    {
        $page = max(1, $page);
        $filters['status'] = $this->accounts->normalizeFilter($filters['status'] ?? 'all');
        $filters['node_id'] = (int) ($filters['node_id'] ?? 0);
        $filters['customer_id'] = (int) ($filters['customer_id'] ?? 0);
        $filters['agent_id'] = (int) ($filters['agent_id'] ?? 0);
        $filters['search'] = (string) ($filters['search'] ?? '');

        // Non-staff actors may only filter by customers/agents inside their scope.
        if (! $this->isStaff($actor)) {
            if (! $this->isReseller($actor)) {
                $filters['agent_id'] = 0;
            }
            if ($filters['agent_id'] > 0 && ! $this->isStaff($actor)) {
                $filters['agent_id'] = 0;
            }
        }

        $paginator = $this->accounts->paginate($actor, $filters, $page);
        $lastPage = max(1, $paginator->lastPage());

        $title = match (true) {
            $this->isStaff($actor) => 'مدیریت سرویس‌های V2Ray',
            $this->isReseller($actor) => 'سرویس‌های V2Ray من و مشتریان',
            default => 'سرویس‌های V2Ray من',
        };

        $text = "📋 <b>{$title}</b>\n➖➖➖➖➖➖➖➖➖➖\n";

        $filterLabel = $this->accounts->filterLabels()[$filters['status']] ?? 'همه';
        $text .= '🔎 فیلتر وضعیت: ' . $filterLabel . "\n";
        if ($filters['node_id'] > 0) {
            $node = XuiServer::withTrashed()->find($filters['node_id']);
            $text .= '🖥 فیلتر سرور: ' . $this->h($node?->name ?: ('#' . $filters['node_id'])) . "\n";
        }
        if ($filters['customer_id'] > 0) {
            $customer = User::find($filters['customer_id']);
            $text .= '👤 فیلتر مشتری: ' . $this->h($customer?->name ?: ('#' . $filters['customer_id'])) . "\n";
        }
        if ($filters['agent_id'] > 0) {
            $agent = User::find($filters['agent_id']);
            $text .= '🧑‍💼 فیلتر نماینده: ' . $this->h($agent?->name ?: ('#' . $filters['agent_id'])) . "\n";
        }
        if ($filters['search'] !== '') {
            $text .= '🔍 جستجو: <code>' . $this->h($filters['search']) . "</code>\n";
        }
        $text .= '📊 تعداد نتایج: ' . $paginator->total() . ' | صفحه ' . $paginator->currentPage() . ' از ' . $lastPage . "\n\n";

        $keyboard = InlineKeyboardMarkup::make();

        if ($paginator->total() === 0) {
            $text .= 'هیچ سرویس V2Ray با این مشخصات یافت نشد.';
        } else {
            foreach ($paginator->items() as $account) {
                $status = $this->v2ray->status($account);
                $remaining = $this->v2ray->remainingBytes($account);
                $expire = $account->expire_date
                    ? \Morilog\Jalali\Jalalian::fromCarbon(Carbon::parse($account->expire_date))->format('Y/m/d')
                    : 'بدون انقضا';
                $label = $status['icon'] . ' ' . $account->username
                    . ' | ' . $this->v2ray->nodeName($account)
                    . ' | ' . ($remaining === null ? 'نامحدود' : $this->accounts->formatBytes($remaining))
                    . ' | ' . $expire;

                $ctx = $this->contextSuffix($filters, $paginator->currentPage(), $searchToken);
                $keyboard->addRow(InlineKeyboardButton::make(mb_substr($label, 0, 60), callback_data: "v2r:show:{$account->id}:{$ctx}"));
            }
        }

        $nav = $this->listNavKeyboard($filters, $paginator->currentPage(), $lastPage, $searchToken);
        foreach ($nav as $row) {
            $keyboard->addRow(...$row);
        }

        if ($searchToken !== null) {
            $keyboard->addRow(
                InlineKeyboardButton::make('🔍 جستجوی جدید', callback_data: 'v2r:search'),
                InlineKeyboardButton::make('📋 همه سرویس‌ها', callback_data: 'v2r:list:all:0:0:0:1')
            );
        } else {
            // Status filter buttons.
            $base = "{$filters['node_id']}:{$filters['customer_id']}:{$filters['agent_id']}";
            $keyboard->addRow(
                InlineKeyboardButton::make('همه', callback_data: "v2r:list:all:{$base}:1"),
                InlineKeyboardButton::make('فعال', callback_data: "v2r:list:active:{$base}:1"),
                InlineKeyboardButton::make('نزدیک انقضا', callback_data: "v2r:list:near_expiry:{$base}:1")
            )->addRow(
                InlineKeyboardButton::make('منقضی', callback_data: "v2r:list:expired:{$base}:1"),
                InlineKeyboardButton::make('اتمام حجم', callback_data: "v2r:list:quota_exhausted:{$base}:1"),
                InlineKeyboardButton::make('غیرفعال', callback_data: "v2r:list:disabled:{$base}:1")
            );

            if ($this->isStaff($actor) || $this->isReseller($actor)) {
                $keyboard->addRow(
                    InlineKeyboardButton::make('🖥 فیلتر نود', callback_data: 'v2r:nodes:1'),
                    InlineKeyboardButton::make('👥 فیلتر مشتری', callback_data: 'v2r:fcust:1')
                );
            }

            if ($this->isStaff($actor)) {
                $keyboard->addRow(InlineKeyboardButton::make('🧑‍💼 فیلتر نماینده', callback_data: 'v2r:fagent:1'));
            }

            $createButtons = [InlineKeyboardButton::make('🔍 جستجو', callback_data: 'v2r:search')];
            if ($this->creation->canCreate($actor)) {
                $createButtons[] = InlineKeyboardButton::make('➕ ایجاد سرویس', callback_data: 'v2r:create');
            }
            $keyboard->addRow(...$createButtons);
        }

        $keyboard->addRow(
            InlineKeyboardButton::make('🟣 منوی V2Ray', callback_data: 'v2r:menu'),
            InlineKeyboardButton::make('🏠 منوی اصلی', callback_data: 'back_to_admin_menu')
        );

        $this->view($bot, $text, $keyboard, $edit);
    }

    private function contextSuffix(array $filters, int $page, ?string $searchToken): string
    {
        $token = $searchToken !== null ? preg_replace('/[^A-Za-z0-9]/', '', $searchToken) : '0';
        $token = $token !== '' ? $token : '0';

        return $this->accounts->normalizeFilter($filters['status'] ?? 'all')
            . ':' . (int) ($filters['node_id'] ?? 0)
            . ':' . (int) ($filters['customer_id'] ?? 0)
            . ':' . (int) ($filters['agent_id'] ?? 0)
            . ':' . $page
            . ':' . $token;
    }

    /** @return array<int,array<int,InlineKeyboardButton>> */
    private function listNavKeyboard(array $filters, int $page, int $lastPage, ?string $searchToken): array
    {
        $rows = [];
        $buttons = [];

        if ($searchToken !== null) {
            $token = preg_replace('/[^A-Za-z0-9]/', '', $searchToken);
            if ($page > 1) {
                $buttons[] = InlineKeyboardButton::make('◀️ صفحه قبل', callback_data: 'v2r:sq:' . $token . ':' . ($page - 1));
            }
            if ($page < $lastPage) {
                $buttons[] = InlineKeyboardButton::make('صفحه بعد ▶️', callback_data: 'v2r:sq:' . $token . ':' . ($page + 1));
            }
        } else {
            $base = $this->accounts->normalizeFilter($filters['status'] ?? 'all')
                . ':' . (int) ($filters['node_id'] ?? 0)
                . ':' . (int) ($filters['customer_id'] ?? 0)
                . ':' . (int) ($filters['agent_id'] ?? 0);
            if ($page > 1) {
                $buttons[] = InlineKeyboardButton::make('◀️ صفحه قبل', callback_data: "v2r:list:{$base}:" . ($page - 1));
            }
            if ($page < $lastPage) {
                $buttons[] = InlineKeyboardButton::make('صفحه بعد ▶️', callback_data: "v2r:list:{$base}:" . ($page + 1));
            }
        }

        if ($buttons) {
            $rows[] = $buttons;
        }

        return $rows;
    }

    /* ================================================================== */
    /* Service detail, config, history                                    */
    /* ================================================================== */

    private function showAccount(Nutgram $bot, User $actor, int $id, array $ctx = []): void
    {
        $account = $this->accounts->findVisible($actor, $id);
        if (! $account) {
            $this->view($bot, '❌ سرویس مورد نظر یافت نشد یا به آن دسترسی ندارید.', $this->simpleBackKeyboard('v2r:list:all:0:0:0:1'), true);

            return;
        }

        $status = $this->v2ray->status($account);
        $connection = $this->v2ray->connection($account);
        $canManage = $this->accounts->canManage($actor, $account);

        $text = "🟣 <b>سرویس V2Ray</b> #<code>{$account->id}</code>\n"
            . "➖➖➖➖➖➖➖➖➖➖\n"
            . '👤 نام کاربری: <code>' . $this->h($account->username) . "</code>\n"
            . '📦 پلن: ' . $this->h($account->group?->name ?: 'بدون پلن') . "\n"
            . '🧑‍💼 مالک: ' . $this->h($this->accounts->ownerLabel($account)) . "\n"
            . '🖥 نود: ' . $this->h($this->v2ray->nodeName($account)) . ' (' . $this->h($this->v2ray->nodeLocation($account)) . ")\n"
            . '🌐 پروتکل: ' . $this->h($this->v2ray->protocolLabel($account->protocol_v2ray ?: ($connection['connection']['protocol'] ?? null))) . "\n"
            . '📊 وضعیت: ' . $status['icon'] . ' ' . $status['label'] . "\n"
            . '💾 حجم: ' . $this->h($this->accounts->volumeText($account)) . "\n"
            . '📅 انقضا: ' . $this->h($this->accounts->expiryText($account)) . "\n";

        if (! ($connection['status'] ?? false)) {
            $text .= "\n⚠️ " . $this->h($connection['message'] ?? 'کانفیگ در دسترس نیست.');
        }

        $keyboard = InlineKeyboardMarkup::make();

        if ($connection['status'] ?? false) {
            $keyboard->addRow(
                InlineKeyboardButton::make('🔗 دریافت کانفیگ', callback_data: "v2r:cfg:{$account->id}"),
                InlineKeyboardButton::make('📱 QR Code', callback_data: "v2r:qr:{$account->id}")
            );
        }

        $keyboard->addRow(
            InlineKeyboardButton::make('📜 تاریخچه سرویس', callback_data: "v2r:hist:{$account->id}")
        );

        if ($canManage) {
            $keyboard->addRow(
                InlineKeyboardButton::make('🔄 تمدید سرویس', callback_data: "v2r:renew:{$account->id}"),
                InlineKeyboardButton::make('➕ افزایش حجم', callback_data: "v2r:add:{$account->id}")
            );

            if ($this->isStaff($actor) || $this->isReseller($actor)) {
                $keyboard->addRow(
                    InlineKeyboardButton::make('📤 ارسال کانفیگ به مشتری', callback_data: "v2r:send:{$account->id}")
                );
            }
        }

        if ($this->isStaff($actor)) {
            $keyboard->addRow(
                InlineKeyboardButton::make('⚙️ مدیریت حجم (دستی)', callback_data: "v2r:vol:{$account->id}"),
                InlineKeyboardButton::make('📅 تغییر تاریخ انقضا', callback_data: "v2r:exp:{$account->id}")
            )->addRow(
                InlineKeyboardButton::make('🖥 تغییر نود', callback_data: "v2r:node:{$account->id}"),
                InlineKeyboardButton::make('✏️ تغییر عنوان', callback_data: "v2r:label:{$account->id}")
            );
        }

        if ($this->isStaff($actor) || $this->isReseller($actor)) {
            $toggleText = $account->is_enabled ? '🔴 غیرفعال‌سازی' : '🟢 فعال‌سازی';
            $keyboard->addRow(
                InlineKeyboardButton::make($toggleText, callback_data: "v2r:toggle:{$account->id}")
            );
        }

        if ($this->isStaff($actor)) {
            $keyboard->addRow(
                InlineKeyboardButton::make('🗑 حذف / ابطال سرویس', callback_data: "v2r:delete:{$account->id}")
            );
        }

        $keyboard->addRow(
            InlineKeyboardButton::make('🔙 بازگشت به لیست', callback_data: $this->backCallback($ctx)),
            InlineKeyboardButton::make('🟣 منوی V2Ray', callback_data: 'v2r:menu')
        );

        $this->view($bot, $text, $keyboard, true);
    }

    private function backCallback(array $ctx): string
    {
        $search = (string) ($ctx['search'] ?? '0');
        $page = max(1, (int) ($ctx['page'] ?? 1));
        if ($search !== '0' && $search !== '') {
            return 'v2r:sq:' . preg_replace('/[^A-Za-z0-9]/', '', $search) . ':' . $page;
        }

        return 'v2r:list:' . $this->accounts->normalizeFilter($ctx['status'] ?? 'all')
            . ':' . (int) ($ctx['node'] ?? 0)
            . ':' . (int) ($ctx['customer'] ?? 0)
            . ':' . (int) ($ctx['agent'] ?? 0)
            . ':' . $page;
    }

    private function simpleBackKeyboard(string $callback): InlineKeyboardMarkup
    {
        return InlineKeyboardMarkup::make()->addRow(
            InlineKeyboardButton::make('🔙 بازگشت', callback_data: $callback),
            InlineKeyboardButton::make('🟣 منوی V2Ray', callback_data: 'v2r:menu')
        );
    }

    private function showConfig(Nutgram $bot, User $actor, int $id): void
    {
        $account = $this->accounts->findVisible($actor, $id);
        if (! $account) {
            $this->view($bot, '❌ سرویس مورد نظر یافت نشد یا به آن دسترسی ندارید.', $this->simpleBackKeyboard('v2r:list:all:0:0:0:1'), true);

            return;
        }

        $result = $this->v2ray->connection($account);
        if (! ($result['status'] ?? false)) {
            $this->view($bot, '❌ ' . $this->h($result['message'] ?? 'کانفیگ در دسترس نیست.'), $this->simpleBackKeyboard("v2r:show:{$account->id}"), true);

            return;
        }

        $connection = $result['connection'];
        $text = "🔗 <b>لینک اتصال V2Ray</b>\n"
            . "➖➖➖➖➖➖➖➖➖➖\n"
            . '📝 نام سرویس: <code>' . $this->h($connection['remark']) . "</code>\n"
            . '🌐 پروتکل: ' . $this->h($connection['protocol_label']) . "\n"
            . '🖥 سرور: ' . $this->h($connection['node']['name']) . ($connection['node']['location'] ? ' (' . $this->h($connection['node']['location']) . ')' : '') . "\n\n"
            . "📋 لینک اشتراک (برای وارد کردن در کلاینت V2Ray روی آن بزنید تا کپی شود):\n"
            . '<code>' . $this->h($connection['subscription_url']) . '</code>';
        if (! empty($connection['status_url'])) {
            $text .= "\n\n📊 صفحه وضعیت سرویس:\n<code>" . $this->h($connection['status_url']) . '</code>';
        }

        $keyboard = InlineKeyboardMarkup::make()
            ->addRow(
                InlineKeyboardButton::make('📱 QR Code', callback_data: "v2r:qr:{$account->id}"),
                InlineKeyboardButton::make('🔄 دریافت مجدد کانفیگ', callback_data: "v2r:cfg:{$account->id}")
            )
            ->addRow(
                InlineKeyboardButton::make('📡 لینک‌های مستقیم از سرور', callback_data: "v2r:links:{$account->id}")
            );

        if ($this->isStaff($actor) || $this->isReseller($actor)) {
            $keyboard->addRow(InlineKeyboardButton::make('📤 ارسال کانفیگ به مشتری', callback_data: "v2r:send:{$account->id}"));
        }

        $keyboard->addRow(
            InlineKeyboardButton::make('🔙 بازگشت به سرویس', callback_data: "v2r:show:{$account->id}"),
            InlineKeyboardButton::make('🟣 منوی V2Ray', callback_data: 'v2r:menu')
        );

        $this->view($bot, $text, $keyboard, true);
    }

    private function showDirectLinks(Nutgram $bot, User $actor, int $id): void
    {
        $account = $this->accounts->findVisible($actor, $id);
        if (! $account) {
            $this->view($bot, '❌ سرویس مورد نظر یافت نشد یا به آن دسترسی ندارید.', $this->simpleBackKeyboard('v2r:list:all:0:0:0:1'), true);

            return;
        }

        $connection = $this->v2ray->connection($account);
        if (! ($connection['status'] ?? false)) {
            $this->view($bot, '❌ ' . $this->h($connection['message'] ?? 'کانفیگ در دسترس نیست.'), $this->simpleBackKeyboard("v2r:show:{$account->id}"), true);

            return;
        }

        $links = $this->v2ray->directLinks($account, 3);
        if ($links === []) {
            $this->view($bot, "⚠️ دریافت لینک مستقیم از پنل V2Ray در حال حاضر ممکن نیست.\nلطفاً از لینک اشتراک استفاده کنید:", InlineKeyboardMarkup::make()
                ->addRow(InlineKeyboardButton::make('🔗 مشاهده لینک اشتراک', callback_data: "v2r:cfg:{$account->id}"))
                ->addRow(InlineKeyboardButton::make('🔙 بازگشت به سرویس', callback_data: "v2r:show:{$account->id}")), true);

            return;
        }

        $text = "📡 <b>لینک‌های مستقیم اتصال V2Ray</b>\n"
            . "➖➖➖➖➖➖➖➖➖➖\n"
            . '👤 سرویس: <code>' . $this->h($account->username) . "</code>\n\n";
        foreach ($links as $link) {
            $addition = '<code>' . $this->h($link) . "</code>\n";
            if (mb_strlen($text . $addition) > 3800) {
                break;
            }
            $text .= $addition;
        }

        $keyboard = InlineKeyboardMarkup::make()
            ->addRow(
                InlineKeyboardButton::make('🔗 لینک اشتراک', callback_data: "v2r:cfg:{$account->id}"),
                InlineKeyboardButton::make('📱 QR Code', callback_data: "v2r:qr:{$account->id}")
            )
            ->addRow(InlineKeyboardButton::make('🔙 بازگشت به سرویس', callback_data: "v2r:show:{$account->id}"));

        $this->view($bot, $text, $keyboard, true);
    }

    private function showQr(Nutgram $bot, User $actor, int $id): void
    {
        $account = $this->accounts->findVisible($actor, $id);
        if (! $account) {
            $this->ack($bot, '❌ سرویس مورد نظر یافت نشد یا به آن دسترسی ندارید.', true);

            return;
        }

        $qr = $this->v2ray->qrPng($account);
        if (! ($qr['status'] ?? false)) {
            $this->ack($bot);
            try {
                $bot->sendMessage('❌ ' . ($qr['message'] ?? 'تولید QR Code ناموفق بود.'), parse_mode: 'HTML');
            } catch (\Throwable) {
            }

            return;
        }

        $this->ack($bot);

        try {
            $stream = fopen('php://temp', 'r+');
            fwrite($stream, $qr['bytes']);
            rewind($stream);
            $file = InputFile::make($stream, filename: "v2ray-{$account->id}.png");
            $bot->sendPhoto($file, caption: "📱 <b>QR Code سرویس V2Ray</b>\nنام کاربری: <code>{$this->h($account->username)}</code>", parse_mode: 'HTML');
        } catch (\Throwable) {
            try {
                $bot->sendMessage('❌ ارسال تصویر QR Code ناموفق بود.');
            } catch (\Throwable) {
            }
        }
    }

    private function sendConfigToCustomer(Nutgram $bot, User $actor, int $id): void
    {
        if (! $this->isStaff($actor) && ! $this->isReseller($actor)) {
            $this->ack($bot, '⛔ شما اجازه انجام این عملیات را ندارید.', true);

            return;
        }

        $account = $this->accounts->findVisible($actor, $id);
        if (! $account || ! $this->accounts->canManage($actor, $account)) {
            $this->ack($bot, '❌ سرویس مورد نظر یافت نشد یا به آن دسترسی ندارید.', true);

            return;
        }

        $customer = $this->accounts->customerFor($account) ?: $account->creatorUser;
        if (! $customer) {
            $this->ack($bot, '❌ مشتری این سرویس یافت نشد.', true);

            return;
        }

        if ((int) $customer->id === (int) $actor->id) {
            $this->ack($bot, 'این سرویس متعلق به خود شماست؛ از دکمه کانفیگ استفاده کنید.', true);

            return;
        }

        if (empty($customer->telegram_id)) {
            $this->ack($bot, '❌ حساب تلگرام این مشتری به ربات متصل نیست.', true);

            return;
        }

        $result = $this->v2ray->connection($account);
        if (! ($result['status'] ?? false)) {
            $this->ack($bot, '❌ ' . ($result['message'] ?? 'کانفیگ در دسترس نیست.'), true);

            return;
        }

        $connection = $result['connection'];
        $text = "🔗 <b>لینک اتصال V2Ray</b>\n"
            . "➖➖➖➖➖➖➖➖➖➖\n"
            . '📝 نام سرویس: <code>' . $this->h($connection['remark']) . "</code>\n"
            . '🌐 پروتکل: ' . $this->h($connection['protocol_label']) . "\n"
            . '🖥 سرور: ' . $this->h($connection['node']['name']) . "\n\n"
            . '<code>' . $this->h($connection['subscription_url']) . '</code>';

        try {
            $bot->sendMessage($text, chat_id: (string) $customer->telegram_id, parse_mode: 'HTML');
            $this->ack($bot, '✅ کانفیگ برای مشتری ارسال شد.', true);
        } catch (\Throwable $e) {
            $this->ack($bot, '❌ ارسال کانفیگ به مشتری ناموفق بود.', true);
        }
    }

    private function showHistory(Nutgram $bot, User $actor, int $id): void
    {
        $account = $this->accounts->findVisible($actor, $id);
        if (! $account) {
            $this->view($bot, '❌ سرویس مورد نظر یافت نشد یا به آن دسترسی ندارید.', $this->simpleBackKeyboard('v2r:list:all:0:0:0:1'), true);

            return;
        }

        $history = $this->accounts->history($account, 15);
        $text = "📜 <b>تاریخچه سرویس</b> <code>{$this->h($account->username)}</code>\n"
            . "➖➖➖➖➖➖➖➖➖➖\n";

        if ($history->isEmpty()) {
            $text .= 'تاریخچه‌ای ثبت نشده است.';
        } else {
            foreach ($history as $item) {
                $at = $item['at'] ? \Morilog\Jalali\Jalalian::fromCarbon(Carbon::parse($item['at']))->format('Y/m/d H:i') : '—';
                $text .= '• ' . $at . "\n" . '  ' . $this->h($item['title']) . "\n";
            }
        }

        $keyboard = InlineKeyboardMarkup::make()
            ->addRow(InlineKeyboardButton::make('🔙 بازگشت به سرویس', callback_data: "v2r:show:{$account->id}"))
            ->addRow(InlineKeyboardButton::make('🟣 منوی V2Ray', callback_data: 'v2r:menu'));

        $this->view($bot, $text, $keyboard, true);
    }

    /* ================================================================== */
    /* Renewal                                                            */
    /* ================================================================== */

    private function renewOptions(User $actor): array
    {
        if ($this->isStaff($actor)) {
            return ['pay_from_user_wallet' => false, 'pay_from_agent_wallet' => false, 'source' => 'telegram'];
        }

        if ($this->isReseller($actor)) {
            return ['pay_from_user_wallet' => false, 'pay_from_agent_wallet' => true, 'source' => 'telegram'];
        }

        return ['pay_from_user_wallet' => true, 'pay_from_agent_wallet' => true, 'source' => 'telegram'];
    }

    private function startRenew(Nutgram $bot, User $actor, int $id): void
    {
        $account = $this->accounts->findVisible($actor, $id);
        if (! $account || ! $this->accounts->canManage($actor, $account)) {
            $this->view($bot, '❌ سرویس مورد نظر یافت نشد یا به آن دسترسی ندارید.', $this->simpleBackKeyboard('v2r:list:all:0:0:0:1'), true);

            return;
        }

        $hidden = app(AccountAccessService::class)->hiddenGroupIds($actor, $account);
        $groups = Group::query()
            ->where('is_enabled', 1)
            ->forServiceGroup('v2ray')
            ->orderBy('sort_order')
            ->orderBy('price')
            ->get()
            ->reject(fn (Group $group) => in_array((int) $group->id, $hidden, true))
            ->values();

        if ($groups->isEmpty()) {
            $this->view($bot, '❌ هیچ پلن V2Ray فعالی برای تمدید این سرویس در دسترس نیست.', $this->simpleBackKeyboard("v2r:show:{$account->id}"), true);

            return;
        }

        $renewal = app(RenewalService::class);
        $keyboard = InlineKeyboardMarkup::make();

        foreach ($groups as $group) {
            $price = $renewal->priceFor($account, $group, $actor);
            $priceLabel = $this->isStaff($actor) ? 'بدون کسر' : (number_format((int) round($price)) . ' تومان');
            $label = '📦 ' . $group->name . ' | ' . $priceLabel;
            $keyboard->addRow(InlineKeyboardButton::make(mb_substr($label, 0, 60), callback_data: "v2r:rq:{$account->id}:{$group->id}"));
        }

        $keyboard->addRow(InlineKeyboardButton::make('🔙 بازگشت به سرویس', callback_data: "v2r:show:{$account->id}"));

        $text = "🔄 <b>تمدید سرویس V2Ray</b>\n"
            . "➖➖➖➖➖➖➖➖➖➖\n"
            . '👤 سرویس: <code>' . $this->h($account->username) . "</code>\n"
            . '📅 انقضای فعلی: ' . $this->h($this->accounts->expiryText($account)) . "\n"
            . '💾 حجم فعلی: ' . $this->h($this->accounts->volumeText($account)) . "\n\n"
            . 'لطفاً پلن تمدید را انتخاب کنید:';

        $this->view($bot, $text, $keyboard, true);
    }

    private function renewPreview(Nutgram $bot, User $actor, int $id, int $groupId): void
    {
        $account = $this->accounts->findVisible($actor, $id);
        $group = Group::find($groupId);

        if (! $account || ! $this->accounts->canManage($actor, $account) || ! $group) {
            $this->view($bot, '❌ سرویس یا پلن انتخاب‌شده معتبر نیست.', $this->simpleBackKeyboard('v2r:list:all:0:0:0:1'), true);

            return;
        }

        if ($group->resolvedServiceGroup() !== V2RayService::SERVICE_GROUP || (int) $group->is_enabled !== 1) {
            $this->view($bot, '❌ پلن انتخاب‌شده برای V2Ray معتبر یا فعال نیست.', $this->simpleBackKeyboard("v2r:renew:{$account->id}"), true);

            return;
        }

        $hidden = app(AccountAccessService::class)->hiddenGroupIds($actor, $account);
        if (in_array((int) $group->id, $hidden, true)) {
            $this->view($bot, '❌ این پلن برای سطح دسترسی شما مجاز نیست.', $this->simpleBackKeyboard("v2r:renew:{$account->id}"), true);

            return;
        }

        $renewal = app(RenewalService::class);
        $quote = $renewal->quote($account, $group, $actor, $this->renewOptions($actor));

        if (! ($quote['allowed'] ?? false)) {
            $error = $quote['errors'][0] ?? 'این تمدید در حال حاضر امکان‌پذیر نیست.';
            $this->view($bot, '❌ ' . $this->h($error), $this->simpleBackKeyboard("v2r:renew:{$account->id}"), true);

            return;
        }

        $price = (int) round((float) ($quote['pricing']['actor_payable'] ?? 0));
        $token = strtolower(Str::random(12));
        Cache::put("v2ray:renew:{$actor->id}:{$token}", [
            'account_id' => (int) $account->id,
            'group_id' => (int) $group->id,
            'price' => $price,
        ], now()->addMinutes(20));

        $expiry = $quote['expiry']['text'] ?? '—';
        $balance = (int) ($actor->balance ?? 0);

        $text = "🧾 <b>تأیید نهایی تمدید V2Ray</b>\n"
            . "➖➖➖➖➖➖➖➖➖➖\n"
            . '👤 سرویس: <code>' . $this->h($account->username) . "</code>\n"
            . '📦 پلن جدید: ' . $this->h($group->name) . "\n"
            . '⏳ انقضای جدید: ' . $this->h($expiry) . "\n"
            . '💵 هزینه این عملیات: ' . ($price > 0 ? number_format($price) . ' تومان' : 'بدون کسر از کیف پول') . "\n"
            . '💰 موجودی کیف پول شما: ' . number_format($balance) . " تومان\n";

        if (! empty($quote['warnings'])) {
            $text .= "\n⚠️ " . $this->h($quote['warnings'][0]);
        }

        $keyboard = InlineKeyboardMarkup::make()
            ->addRow(InlineKeyboardButton::make('✅ تأیید و تمدید', callback_data: "v2r:rc:{$token}"))
            ->addRow(
                InlineKeyboardButton::make('🔙 انتخاب پلن دیگر', callback_data: "v2r:renew:{$account->id}"),
                InlineKeyboardButton::make('🏠 منوی V2Ray', callback_data: 'v2r:menu')
            );

        $this->view($bot, $text, $keyboard, true);
    }

    private function renewConfirm(Nutgram $bot, User $actor, string $token): void
    {
        $token = preg_replace('/[^A-Za-z0-9]/', '', $token);
        $cached = $token !== '' ? Cache::get("v2ray:renew:{$actor->id}:{$token}") : null;
        if (! is_array($cached)) {
            $this->ack($bot, '❌ این درخواست منقضی شده یا قبلاً پردازش شده است.', true);

            return;
        }

        $account = Accounts::find((int) ($cached['account_id'] ?? 0));
        $group = Group::find((int) ($cached['group_id'] ?? 0));
        if (! $account || ! $group) {
            $this->ack($bot, '❌ سرویس یا پلن یافت نشد.', true);

            return;
        }

        $result = $this->management->renew($account, $group, $actor, 'tg-' . $token);

        if (! ($result['status'] ?? false)) {
            $this->ack($bot, '❌ ' . ($result['message'] ?? 'تمدید ناموفق بود.'), true);
            $this->view($bot, '❌ <b>تمدید ناموفق بود</b>' . "\n" . $this->h($result['message'] ?? 'خطای نامشخص'), InlineKeyboardMarkup::make()->addRow(
                InlineKeyboardButton::make('🔙 بازگشت به سرویس', callback_data: "v2r:show:{$account->id}")
            ), true);

            return;
        }

        $idempotent = (bool) ($result['idempotent'] ?? false);
        $fresh = $result['account'] ?? $account->fresh();

        if (! $idempotent) {
            $this->notifier->serviceRenewed($fresh, $actor, $group, (float) ($cached['price'] ?? 0));
        }

        $this->ack($bot, $idempotent ? 'این تمدید قبلاً انجام شده است.' : '✅ سرویس با موفقیت تمدید شد.', true);

        $text = ($idempotent ? '✅ <b>این تمدید قبلاً با موفقیت انجام شده است.</b>' : '🎉 <b>سرویس V2Ray با موفقیت تمدید شد!</b>') . "\n"
            . "➖➖➖➖➖➖➖➖➖➖\n"
            . '👤 نام کاربری: <code>' . $this->h($fresh->username) . "</code>\n"
            . '📦 پلن: ' . $this->h($group->name) . "\n"
            . '📅 انقضای جدید: ' . $this->h($this->accounts->expiryText($fresh)) . "\n"
            . '💾 حجم جدید: ' . $this->h($this->accounts->volumeText($fresh));

        $keyboard = InlineKeyboardMarkup::make()
            ->addRow(
                InlineKeyboardButton::make('🔗 دریافت کانفیگ', callback_data: "v2r:cfg:{$fresh->id}"),
                InlineKeyboardButton::make('📱 QR Code', callback_data: "v2r:qr:{$fresh->id}")
            )
            ->addRow(
                InlineKeyboardButton::make('🔙 بازگشت به سرویس', callback_data: "v2r:show:{$fresh->id}"),
                InlineKeyboardButton::make('🟣 منوی V2Ray', callback_data: 'v2r:menu')
            );

        $this->view($bot, $text, $keyboard, true);
    }

    /* ================================================================== */
    /* Extra traffic                                                      */
    /* ================================================================== */

    private function startAddon(Nutgram $bot, User $actor, int $id): void
    {
        $account = $this->accounts->findVisible($actor, $id);
        if (! $account || ! $this->accounts->canManage($actor, $account)) {
            $this->view($bot, '❌ سرویس مورد نظر یافت نشد یا به آن دسترسی ندارید.', $this->simpleBackKeyboard('v2r:list:all:0:0:0:1'), true);

            return;
        }

        if ($this->isStaff($actor)) {
            $this->renderVolumeMenu($bot, $actor, $id);

            return;
        }

        if ((int) $account->max_usage <= 0) {
            $this->view($bot, '❌ این سرویس نامحدود است و افزایش حجم برای آن معنا ندارد.', $this->simpleBackKeyboard("v2r:show:{$account->id}"), true);

            return;
        }

        $pricePerGb = $this->addon->pricePerGb();
        if ($pricePerGb <= 0) {
            $this->view($bot, '❌ تعرفه فروش ترافیک اضافه هنوز در سیستم تنظیم نشده است. لطفاً با پشتیبانی تماس بگیرید.', $this->simpleBackKeyboard("v2r:show:{$account->id}"), true);

            return;
        }

        $keyboard = InlineKeyboardMarkup::make();
        foreach ([5, 10, 20, 50] as $gb) {
            $quote = $this->addon->quote($account, $gb, $actor);
            if (! ($quote['status'] ?? false)) {
                continue;
            }
            $label = "{$gb} گیگابایت | " . number_format((int) ($quote['payable'] ?? 0)) . ' تومان';
            $keyboard->addRow(InlineKeyboardButton::make($label, callback_data: "v2r:aq:{$account->id}:{$gb}"));
        }

        $keyboard->addRow(
            InlineKeyboardButton::make('✏️ حجم دلخواه', callback_data: "v2r:custom:{$account->id}:addon_gb")
        )->addRow(
            InlineKeyboardButton::make('🔙 بازگشت به سرویس', callback_data: "v2r:show:{$account->id}")
        );

        $balance = (int) ($actor->balance ?? 0);

        $text = "➕ <b>افزایش حجم سرویس V2Ray</b>\n"
            . "➖➖➖➖➖➖➖➖➖➖\n"
            . '👤 سرویس: <code>' . $this->h($account->username) . "</code>\n"
            . '💾 حجم فعلی: ' . $this->h($this->accounts->volumeText($account)) . "\n"
            . '💵 قیمت هر گیگابایت: ' . number_format($pricePerGb) . " تومان\n"
            . '💰 موجودی کیف پول شما: ' . number_format($balance) . " تومان\n\n"
            . 'حجم مورد نیاز را انتخاب یا وارد کنید:';

        $this->view($bot, $text, $keyboard, true);
    }

    private function addonPreview(Nutgram $bot, User $actor, int $id, int $gb): void
    {
        $this->sendAddonConfirmation($bot, $actor, $id, $gb, true);
    }

    private function sendAddonConfirmation(Nutgram $bot, User $actor, int $id, int $gb, bool $edit = false): void
    {
        $account = $this->accounts->findVisible($actor, $id);
        if (! $account || ! $this->accounts->canManage($actor, $account)) {
            $this->view($bot, '❌ سرویس مورد نظر یافت نشد یا به آن دسترسی ندارید.', $this->simpleBackKeyboard('v2r:list:all:0:0:0:1'), $edit);

            return;
        }

        $quote = $this->addon->quote($account, $gb, $actor);
        if (! ($quote['status'] ?? false)) {
            $this->view($bot, '❌ ' . $this->h($quote['message'] ?? 'این عملیات امکان‌پذیر نیست.'), $this->simpleBackKeyboard("v2r:show:{$account->id}"), $edit);

            return;
        }

        $token = strtolower(Str::random(12));
        Cache::put("v2ray:addon:{$actor->id}:{$token}", [
            'account_id' => (int) $account->id,
            'gb' => (int) $quote['gb'],
        ], now()->addMinutes(20));

        $balance = (int) ($actor->balance ?? 0);
        $payable = (int) ($quote['payable'] ?? 0);
        $newMax = (int) $account->max_usage + (int) $quote['bytes'];

        $text = "🧾 <b>تأیید خرید ترافیک اضافه V2Ray</b>\n"
            . "➖➖➖➖➖➖➖➖➖➖\n"
            . '👤 سرویس: <code>' . $this->h($account->username) . "</code>\n"
            . '➕ حجم اضافه: ' . (int) $quote['gb'] . " گیگابایت\n"
            . '💾 حجم کل جدید: ' . $this->h($this->accounts->formatBytes($newMax)) . "\n"
            . '💵 مبلغ قابل پرداخت از کیف پول شما: ' . number_format($payable) . " تومان\n"
            . '💰 موجودی فعلی: ' . number_format($balance) . " تومان\n\n"
            . 'آیا از خرید و کسر مبلغ از کیف پول اطمینان دارید؟';

        $keyboard = InlineKeyboardMarkup::make()
            ->addRow(InlineKeyboardButton::make('✅ تأیید و خرید ترافیک', callback_data: "v2r:ac:{$token}"))
            ->addRow(
                InlineKeyboardButton::make('🔙 بازگشت', callback_data: "v2r:add:{$account->id}"),
                InlineKeyboardButton::make('🟣 منوی V2Ray', callback_data: 'v2r:menu')
            );

        $this->view($bot, $text, $keyboard, $edit);
    }

    private function addonConfirm(Nutgram $bot, User $actor, string $token): void
    {
        $token = preg_replace('/[^A-Za-z0-9]/', '', $token);
        $cached = $token !== '' ? Cache::get("v2ray:addon:{$actor->id}:{$token}") : null;
        if (! is_array($cached)) {
            $this->ack($bot, '❌ این درخواست منقضی شده یا قبلاً پردازش شده است.', true);

            return;
        }

        $account = Accounts::find((int) ($cached['account_id'] ?? 0));
        if (! $account) {
            $this->ack($bot, '❌ سرویس یافت نشد.', true);

            return;
        }

        $result = $this->addon->purchase($account, (int) ($cached['gb'] ?? 0), $actor, 'tg-' . $token);

        if (! ($result['status'] ?? false)) {
            $this->ack($bot, '❌ ' . ($result['message'] ?? 'خرید ترافیک ناموفق بود.'), true);
            $this->view($bot, '❌ <b>خرید ترافیک ناموفق بود</b>' . "\n" . $this->h($result['message'] ?? 'خطای نامشخص'), InlineKeyboardMarkup::make()->addRow(
                InlineKeyboardButton::make('🔙 بازگشت به سرویس', callback_data: "v2r:show:{$account->id}")
            ), true);

            return;
        }

        $idempotent = (bool) ($result['idempotent'] ?? false);
        $fresh = $result['account'] ?? $account->fresh();

        if (! $idempotent) {
            $this->notifier->trafficAdded($fresh, $actor, (int) ($result['gb'] ?? 0), (int) ($result['charged'] ?? 0));
        }

        $this->ack($bot, $idempotent ? 'این خرید قبلاً انجام شده است.' : '✅ ترافیک اضافه با موفقیت اضافه شد.', true);

        $text = ($idempotent ? '✅ <b>این خرید قبلاً با موفقیت انجام شده است.</b>' : '🎉 <b>ترافیک اضافه با موفقیت اضافه شد!</b>') . "\n"
            . "➖➖➖➖➖➖➖➖➖➖\n"
            . '👤 سرویس: <code>' . $this->h($fresh->username) . "</code>\n"
            . '➕ حجم اضافه‌شده: ' . (int) ($result['gb'] ?? 0) . " گیگابایت\n"
            . '💾 حجم فعلی: ' . $this->h($this->accounts->volumeText($fresh)) . "\n"
            . '📅 انقضا: ' . $this->h($this->accounts->expiryText($fresh));

        $keyboard = InlineKeyboardMarkup::make()
            ->addRow(InlineKeyboardButton::make('🔙 بازگشت به سرویس', callback_data: "v2r:show:{$fresh->id}"))
            ->addRow(InlineKeyboardButton::make('🟣 منوی V2Ray', callback_data: 'v2r:menu'));

        $this->view($bot, $text, $keyboard, true);
    }

    /* ================================================================== */
    /* Admin operations                                                   */
    /* ================================================================== */

    private function adminAccount(Nutgram $bot, User $actor, int $id, string $back = 'v2r:list:all:0:0:0:1'): ?Accounts
    {
        if (! $this->isStaff($actor)) {
            $this->ack($bot, '⛔ این عملیات فقط توسط مدیر کل مجاز است.', true);

            return null;
        }

        $account = $this->accounts->findVisible($actor, $id);
        if (! $account) {
            $this->view($bot, '❌ سرویس مورد نظر یافت نشد.', $this->simpleBackKeyboard($back), true);

            return null;
        }

        return $account;
    }

    private function renderVolumeMenu(Nutgram $bot, User $actor, int $id): void
    {
        $account = $this->adminAccount($bot, $actor, $id);
        if (! $account) {
            return;
        }

        if ((int) $account->max_usage <= 0) {
            $this->view($bot, '❌ این سرویس نامحدود است و حجم قابل تغییر نیست.', $this->simpleBackKeyboard("v2r:show:{$account->id}"), true);

            return;
        }

        $keyboard = InlineKeyboardMarkup::make();
        $keyboard->addRow(
            InlineKeyboardButton::make('➕ ۵ گیگ', callback_data: "v2r:volp:{$account->id}:add:5"),
            InlineKeyboardButton::make('➕ ۱۰ گیگ', callback_data: "v2r:volp:{$account->id}:add:10"),
            InlineKeyboardButton::make('➕ ۲۰ گیگ', callback_data: "v2r:volp:{$account->id}:add:20")
        )->addRow(
            InlineKeyboardButton::make('➖ ۵ گیگ', callback_data: "v2r:volp:{$account->id}:reduce:5"),
            InlineKeyboardButton::make('➖ ۱۰ گیگ', callback_data: "v2r:volp:{$account->id}:reduce:10"),
            InlineKeyboardButton::make('➖ ۲۰ گیگ', callback_data: "v2r:volp:{$account->id}:reduce:20")
        )->addRow(
            InlineKeyboardButton::make('✏️ افزایش حجم دلخواه', callback_data: "v2r:custom:{$account->id}:volume_add")
        )->addRow(
            InlineKeyboardButton::make('✏️ کاهش حجم دلخواه', callback_data: "v2r:custom:{$account->id}:volume_reduce")
        )->addRow(
            InlineKeyboardButton::make('🔙 بازگشت به سرویس', callback_data: "v2r:show:{$account->id}")
        );

        $text = "⚙️ <b>مدیریت دستی حجم</b> (مدیر)\n"
            . "➖➖➖➖➖➖➖➖➖➖\n"
            . '👤 سرویس: <code>' . $this->h($account->username) . "</code>\n"
            . '💾 حجم فعلی: ' . $this->h($this->accounts->volumeText($account)) . "\n"
            . '📊 مصرف‌شده: ' . $this->h($this->accounts->formatBytes((int) $account->usage)) . "\n\n"
            . 'افزایش یا کاهش دستی توسط مدیر بدون کسر از کیف پول انجام می‌شود.';

        $this->view($bot, $text, $keyboard, true);
    }

    public function sendVolumeConfirmation(Nutgram $bot, User $actor, int $id, string $mode, float $gb, bool $edit = false): void
    {
        $account = $this->adminAccount($bot, $actor, $id);
        if (! $account) {
            return;
        }

        if (! in_array($mode, ['add', 'reduce'], true) || ! is_finite($gb) || $gb <= 0 || $gb > 100000) {
            $this->view($bot, '❌ مقدار حجم معتبر نیست.', $this->simpleBackKeyboard("v2r:vol:{$account->id}"), $edit);

            return;
        }

        if ((int) $account->max_usage <= 0) {
            $this->view($bot, '❌ این سرویس نامحدود است و حجم قابل تغییر نیست.', $this->simpleBackKeyboard("v2r:show:{$account->id}"), $edit);

            return;
        }

        $bytes = V2RayService::gbToBytes($gb);
        $newMax = $mode === 'add' ? (int) $account->max_usage + $bytes : (int) $account->max_usage - $bytes;

        if ($mode === 'reduce') {
            if ($newMax < (int) $account->usage) {
                $this->view($bot, '❌ حجم جدید نمی‌تواند کمتر از ترافیک مصرف‌شده باشد. (مصرف: ' . $this->h($this->accounts->formatBytes((int) $account->usage)) . ')', $this->simpleBackKeyboard("v2r:vol:{$account->id}"), $edit);

                return;
            }
            if ($newMax <= 0) {
                $this->view($bot, '❌ حجم جدید باید بیشتر از صفر باشد.', $this->simpleBackKeyboard("v2r:vol:{$account->id}"), $edit);

                return;
            }
        }

        $token = $this->putConfirm($actor, [
            'op' => 'volume',
            'account_id' => (int) $account->id,
            'mode' => $mode,
            'gb' => $gb,
        ]);

        $verb = $mode === 'add' ? 'افزایش' : 'کاهش';
        $text = "⚠️ <b>تأیید {$verb} دستی حجم</b>\n"
            . "➖➖➖➖➖➖➖➖➖➖\n"
            . '👤 سرویس: <code>' . $this->h($account->username) . "</code>\n"
            . '📊 حجم فعلی: ' . $this->h($this->accounts->formatBytes((int) $account->max_usage)) . "\n"
            . '📊 حجم جدید: ' . $this->h($this->accounts->formatBytes($newMax)) . "\n\n"
            . 'این تغییر بدون کسر از کیف پول اعمال می‌شود.';

        $keyboard = InlineKeyboardMarkup::make()
            ->addRow(InlineKeyboardButton::make('✅ تأیید', callback_data: "v2r:cf:{$token}"))
            ->addRow(InlineKeyboardButton::make('🔙 انصراف', callback_data: "v2r:vol:{$account->id}"));

        $this->view($bot, $text, $keyboard, $edit);
    }

    private function renderExpiryMenu(Nutgram $bot, User $actor, int $id): void
    {
        $account = $this->adminAccount($bot, $actor, $id);
        if (! $account) {
            return;
        }

        $keyboard = InlineKeyboardMarkup::make()
            ->addRow(
                InlineKeyboardButton::make('➕ ۷ روز', callback_data: "v2r:expp:{$account->id}:7"),
                InlineKeyboardButton::make('➕ ۳۰ روز', callback_data: "v2r:expp:{$account->id}:30"),
                InlineKeyboardButton::make('➕ ۹۰ روز', callback_data: "v2r:expp:{$account->id}:90")
            )
            ->addRow(
                InlineKeyboardButton::make('➖ ۷ روز', callback_data: "v2r:expp:{$account->id}:-7"),
                InlineKeyboardButton::make('➖ ۳۰ روز', callback_data: "v2r:expp:{$account->id}:-30")
            )
            ->addRow(InlineKeyboardButton::make('✏️ تعیین تاریخ و ساعت دلخواه', callback_data: "v2r:custom:{$account->id}:expiry"))
            ->addRow(InlineKeyboardButton::make('🔙 بازگشت به سرویس', callback_data: "v2r:show:{$account->id}"));

        $text = "📅 <b>تغییر تاریخ انقضای سرویس</b>\n"
            . "➖➖➖➖➖➖➖➖➖➖\n"
            . '👤 سرویس: <code>' . $this->h($account->username) . "</code>\n"
            . '📅 انقضای فعلی: ' . $this->h($this->accounts->expiryText($account)) . "\n\n"
            . 'یکی از گزینه‌ها را انتخاب کنید:';

        $this->view($bot, $text, $keyboard, true);
    }

    public function sendAddDaysConfirmation(Nutgram $bot, User $actor, int $id, int $days, bool $edit = false): void
    {
        $account = $this->adminAccount($bot, $actor, $id);
        if (! $account) {
            return;
        }

        if ($days === 0) {
            $this->view($bot, '❌ تعداد روز نامعتبر است.', $this->simpleBackKeyboard("v2r:exp:{$account->id}"), $edit);

            return;
        }

        $base = $account->expire_date ? Carbon::parse($account->expire_date) : Carbon::now();
        $target = $days > 0 ? $base->copy()->addDays($days) : $base->copy()->subDays(abs($days));

        $token = $this->putConfirm($actor, [
            'op' => 'expiry_days',
            'account_id' => (int) $account->id,
            'days' => $days,
        ]);

        $actionLabel = $days > 0 ? "افزایش {$days} روز" : 'کاهش ' . abs($days) . ' روز';
        $text = "⚠️ <b>تأیید تغییر تاریخ انقضا</b>\n"
            . "➖➖➖➖➖➖➖➖➖➖\n"
            . '👤 سرویس: <code>' . $this->h($account->username) . "</code>\n"
            . '📅 انقضای فعلی: ' . $this->h($this->accounts->expiryText($account)) . "\n"
            . '📅 انقضای جدید: ' . $this->h(\Morilog\Jalali\Jalalian::fromCarbon($target)->format('Y/m/d H:i')) . "\n"
            . '🔧 عملیات: ' . $actionLabel;

        $keyboard = InlineKeyboardMarkup::make()
            ->addRow(InlineKeyboardButton::make('✅ تأیید', callback_data: "v2r:cf:{$token}"))
            ->addRow(InlineKeyboardButton::make('🔙 انصراف', callback_data: "v2r:exp:{$account->id}"));

        $this->view($bot, $text, $keyboard, $edit);
    }

    public function sendExpiryConfirmation(Nutgram $bot, User $actor, int $id, string $datetime, bool $edit = false): void
    {
        $account = $this->adminAccount($bot, $actor, $id);
        if (! $account) {
            return;
        }

        try {
            $date = Carbon::parse($datetime);
        } catch (\Throwable) {
            $this->view($bot, '❌ تاریخ وارد شده معتبر نیست.', $this->simpleBackKeyboard("v2r:exp:{$account->id}"), $edit);

            return;
        }

        $token = $this->putConfirm($actor, [
            'op' => 'expiry',
            'account_id' => (int) $account->id,
            'datetime' => $date->toDateTimeString(),
        ]);

        $text = "⚠️ <b>تأیید تغییر تاریخ انقضا</b>\n"
            . "➖➖➖➖➖➖➖➖➖➖\n"
            . '👤 سرویس: <code>' . $this->h($account->username) . "</code>\n"
            . '📅 انقضای فعلی: ' . $this->h($this->accounts->expiryText($account)) . "\n"
            . '📅 انقضای جدید: ' . $this->h(\Morilog\Jalali\Jalalian::fromCarbon($date)->format('Y/m/d H:i')) . "\n\n"
            . 'در صورت قرار گرفتن تاریخ در گذشته، سرویس منقضی علامت می‌خورد.';

        $keyboard = InlineKeyboardMarkup::make()
            ->addRow(InlineKeyboardButton::make('✅ تأیید', callback_data: "v2r:cf:{$token}"))
            ->addRow(InlineKeyboardButton::make('🔙 انصراف', callback_data: "v2r:exp:{$account->id}"));

        $this->view($bot, $text, $keyboard, $edit);
    }

    private function renderNodeMenu(Nutgram $bot, User $actor, int $id): void
    {
        $account = $this->adminAccount($bot, $actor, $id);
        if (! $account) {
            return;
        }

        $nodes = $this->v2ray->serversForAccount($account);
        if ($nodes->isEmpty()) {
            $this->view($bot, '❌ برای پلن این سرویس هیچ سرور V2Ray فعالی تعریف نشده است.', $this->simpleBackKeyboard("v2r:show:{$account->id}"), true);

            return;
        }

        $mapping = XuiClient::where('account_id', $account->id)->first();
        $currentServerId = (int) ($mapping?->xui_server_id ?? $account->v2ray_location);

        $keyboard = InlineKeyboardMarkup::make();
        foreach ($nodes as $node) {
            $current = $currentServerId === (int) $node->id ? ' ✅' : '';
            $label = '🖥 ' . $node->name . ($node->region ? ' (' . $node->region . ')' : '') . $current;
            $keyboard->addRow(InlineKeyboardButton::make(mb_substr($label, 0, 60), callback_data: "v2r:nodep:{$account->id}:{$node->id}"));
        }
        $keyboard->addRow(InlineKeyboardButton::make('🔙 بازگشت به سرویس', callback_data: "v2r:show:{$account->id}"));

        $text = "🖥 <b>تغییر سرور سرویس V2Ray</b>\n"
            . "➖➖➖➖➖➖➖➖➖➖\n"
            . '👤 سرویس: <code>' . $this->h($account->username) . "</code>\n"
            . '🖥 سرور فعلی: ' . $this->h($this->v2ray->nodeName($account)) . "\n\n"
            . '⚠️ با تغییر سرور، کلاینت جدید روی سرور مقصد ساخته و کلاینت قبلی حذف می‌شود. لینک اشتراک کاربر تغییر نمی‌کند.';

        $this->view($bot, $text, $keyboard, true);
    }

    public function sendNodeConfirmation(Nutgram $bot, User $actor, int $id, int $nodeId, bool $edit = false): void
    {
        $account = $this->adminAccount($bot, $actor, $id);
        if (! $account) {
            return;
        }

        $group = $account->group;
        $node = $group ? $this->v2ray->findServerForPlan($group, $nodeId) : null;
        if (! $node) {
            $this->view($bot, '❌ سرور انتخاب‌شده برای پلن این سرویس مجاز یا فعال نیست.', $this->simpleBackKeyboard("v2r:node:{$account->id}"), $edit);

            return;
        }

        $mapping = XuiClient::where('account_id', $account->id)->first();
        $currentServerId = (int) ($mapping?->xui_server_id ?? $account->v2ray_location);
        if ($currentServerId === (int) $node->id) {
            $this->view($bot, 'سرویس هم‌اکنون روی همین سرور قرار دارد.', $this->simpleBackKeyboard("v2r:show:{$account->id}"), $edit);

            return;
        }

        $token = $this->putConfirm($actor, [
            'op' => 'node',
            'account_id' => (int) $account->id,
            'node_id' => (int) $node->id,
        ]);

        $text = "⚠️ <b>تأیید تغییر سرور سرویس V2Ray</b>\n"
            . "➖➖➖➖➖➖➖➖➖➖\n"
            . '👤 سرویس: <code>' . $this->h($account->username) . "</code>\n"
            . '🖥 سرور فعلی: ' . $this->h($this->v2ray->nodeName($account)) . "\n"
            . '🖥 سرور جدید: ' . $this->h($node->name) . ($node->region ? ' (' . $this->h($node->region) . ')' : '') . "\n\n"
            . 'کلاینت جدید روی سرور مقصد ساخته و کلاینت قبلی از سرور قبلی حذف می‌شود. در صورت خطا، عملیات برگشت داده می‌شود.';

        $keyboard = InlineKeyboardMarkup::make()
            ->addRow(InlineKeyboardButton::make('✅ تأیید و تغییر سرور', callback_data: "v2r:cf:{$token}"))
            ->addRow(InlineKeyboardButton::make('🔙 انصراف', callback_data: "v2r:node:{$account->id}"));

        $this->view($bot, $text, $keyboard, $edit);
    }

    public function sendLabelConfirmation(Nutgram $bot, User $actor, int $id, string $remark, bool $edit = false): void
    {
        $account = $this->adminAccount($bot, $actor, $id);
        if (! $account) {
            return;
        }

        $remark = trim($remark);
        if ($remark === '' || mb_strlen($remark) > 60) {
            $this->view($bot, '❌ عنوان باید بین ۱ تا ۶۰ کاراکتر باشد.', $this->simpleBackKeyboard("v2r:show:{$account->id}"), $edit);

            return;
        }

        $token = $this->putConfirm($actor, [
            'op' => 'label',
            'account_id' => (int) $account->id,
            'remark' => $remark,
        ]);

        $text = "⚠️ <b>تأیید تغییر عنوان سرویس</b>\n"
            . "➖➖➖➖➖➖➖➖➖➖\n"
            . '👤 سرویس: <code>' . $this->h($account->username) . "</code>\n"
            . '📝 عنوان قبلی: ' . $this->h($account->remark_v2ray ?: $account->name ?: '—') . "\n"
            . '📝 عنوان جدید: ' . $this->h($remark);

        $keyboard = InlineKeyboardMarkup::make()
            ->addRow(InlineKeyboardButton::make('✅ تأیید', callback_data: "v2r:cf:{$token}"))
            ->addRow(InlineKeyboardButton::make('🔙 انصراف', callback_data: "v2r:show:{$account->id}"));

        $this->view($bot, $text, $keyboard, $edit);
    }

    private function showToggleConfirm(Nutgram $bot, User $actor, int $id): void
    {
        if (! $this->isStaff($actor) && ! $this->isReseller($actor)) {
            $this->ack($bot, '⛔ شما اجازه انجام این عملیات را ندارید.', true);

            return;
        }

        $account = $this->accounts->findVisible($actor, $id);
        if (! $account || ! $this->accounts->canManage($actor, $account)) {
            $this->ack($bot, '❌ سرویس مورد نظر یافت نشد یا به آن دسترسی ندارید.', true);

            return;
        }

        $enable = ! (bool) $account->is_enabled;
        $token = $this->putConfirm($actor, [
            'op' => 'toggle',
            'account_id' => (int) $account->id,
            'enable' => $enable,
        ]);

        $action = $enable ? 'فعال‌سازی' : 'غیرفعال‌سازی';
        $text = "⚠️ <b>تأیید {$action} سرویس</b>\n"
            . "➖➖➖➖➖➖➖➖➖➖\n"
            . '👤 سرویس: <code>' . $this->h($account->username) . "</code>\n"
            . '📊 وضعیت فعلی: ' . ((bool) $account->is_enabled ? 'فعال' : 'غیرفعال') . "\n\n"
            . ($enable ? 'با فعال‌سازی، سرویس مجدداً برای کاربر قابل استفاده می‌شود.' : 'با غیرفعال‌سازی، دسترسی کاربر به سرویس قطع می‌شود.');

        $keyboard = InlineKeyboardMarkup::make()
            ->addRow(InlineKeyboardButton::make($enable ? '✅ فعال‌سازی' : '✅ غیرفعال‌سازی', callback_data: "v2r:cf:{$token}"))
            ->addRow(InlineKeyboardButton::make('🔙 انصراف', callback_data: "v2r:show:{$account->id}"));

        $this->view($bot, $text, $keyboard, true);
    }

    private function showDeleteConfirm(Nutgram $bot, User $actor, int $id): void
    {
        $account = $this->adminAccount($bot, $actor, $id);
        if (! $account) {
            return;
        }

        $token = $this->putConfirm($actor, [
            'op' => 'delete',
            'account_id' => (int) $account->id,
        ]);

        $text = "🗑 <b>تأیید حذف / ابطال سرویس V2Ray</b>\n"
            . "➖➖➖➖➖➖➖➖➖➖\n"
            . '👤 سرویس: <code>' . $this->h($account->username) . "</code>\n"
            . '🧑‍💼 مالک: ' . $this->h($this->accounts->ownerLabel($account)) . "\n"
            . '📦 پلن: ' . $this->h($account->group?->name ?: '—') . "\n\n"
            . '⚠️ این عملیات غیرقابل بازگشت است و سرویس از سیستم حذف می‌شود. حساب کاربری و سوابق مالی حذف نمی‌شوند.';

        $keyboard = InlineKeyboardMarkup::make()
            ->addRow(InlineKeyboardButton::make('🗑 بله، حذف کن', callback_data: "v2r:cf:{$token}"))
            ->addRow(InlineKeyboardButton::make('🔙 انصراف', callback_data: "v2r:show:{$account->id}"));

        $this->view($bot, $text, $keyboard, true);
    }

    private function putConfirm(User $actor, array $payload, int $ttlSeconds = 900): string
    {
        $token = strtolower(Str::random(12));
        Cache::put("v2ray:confirm:{$actor->id}:{$token}", $payload, now()->addSeconds($ttlSeconds));

        return $token;
    }

    private function showResellerAccessConfirm(Nutgram $bot, User $actor, int $id): void
    {
        if (! $this->isStaff($actor)) {
            $this->ack($bot, '⛔ این عملیات فقط توسط مدیر کل مجاز است.', true);

            return;
        }

        $agent = User::find($id);
        if (! $agent || ! $this->isReseller($agent)) {
            $this->ack($bot, '❌ نماینده مورد نظر یافت نشد.', true);

            return;
        }

        if (! \Illuminate\Support\Facades\Schema::hasColumn('users', 'v2ray_enabled')) {
            $this->ack($bot, '❌ ستون دسترسی V2Ray هنوز در دیتابیس ایجاد نشده است (migration را اجرا کنید).', true);

            return;
        }

        $current = $agent->getAttribute('v2ray_enabled');
        $currentlyEnabled = $current === null || (int) $current === 1;
        $enable = ! $currentlyEnabled;

        $token = $this->putConfirm($actor, [
            'op' => 'reseller_access',
            'user_id' => (int) $agent->id,
            'enable' => $enable,
        ]);

        $text = "⚠️ <b>تأیید تغییر دسترسی فروش V2Ray نماینده</b>\n"
            . "➖➖➖➖➖➖➖➖➖➖\n"
            . '🧑‍💼 نماینده: ' . $this->h($agent->name ?: ('#' . $agent->id)) . "\n"
            . '🔐 وضعیت فعلی: ' . ($currentlyEnabled ? 'فعال' : 'غیرفعال') . "\n"
            . '🔐 وضعیت جدید: ' . ($enable ? 'فعال' : 'غیرفعال') . "\n\n"
            . ($enable ? 'با فعال‌سازی، این نماینده و زیرمجموعه‌اش می‌توانند سرویس V2Ray ایجاد و تمدید کنند.' : 'با غیرفعال‌سازی، این نماینده، زیرنماینده‌ها و مشتریان زیرمجموعه او امکان خرید/ایجاد سرویس V2Ray نخواهند داشت. سرویس‌های موجود حذف نمی‌شوند.');

        $keyboard = InlineKeyboardMarkup::make()
            ->addRow(InlineKeyboardButton::make('✅ تأیید', callback_data: "v2r:cf:{$token}"))
            ->addRow(InlineKeyboardButton::make('🔙 انصراف', callback_data: "v2r:agent:{$agent->id}"));

        $this->view($bot, $text, $keyboard, true);
    }

    private function handleResellerAccessConfirm(Nutgram $bot, User $actor, array $payload): void
    {
        if (! $this->isStaff($actor)) {
            $this->ack($bot, '⛔ این عملیات فقط توسط مدیر کل مجاز است.', true);

            return;
        }

        $agent = User::find((int) ($payload['user_id'] ?? 0));
        if (! $agent || ! $this->isReseller($agent)) {
            $this->ack($bot, '❌ نماینده مورد نظر یافت نشد.', true);

            return;
        }

        if (! \Illuminate\Support\Facades\Schema::hasColumn('users', 'v2ray_enabled')) {
            $this->ack($bot, '❌ ستون دسترسی V2Ray در دیتابیس موجود نیست.', true);

            return;
        }

        $old = $agent->getAttribute('v2ray_enabled');
        $enable = (bool) ($payload['enable'] ?? false);
        $agent->setAttribute('v2ray_enabled', $enable ? 1 : 0);
        $agent->save();

        try {
            if (\Illuminate\Support\Facades\Schema::hasTable('audit_logs')) {
                \App\Models\AuditLog::create([
                    'user_id' => $actor->id,
                    'action' => 'v2ray.reseller_access_changed',
                    'entity' => 'user',
                    'entity_id' => $agent->id,
                    'old_value' => ['v2ray_enabled' => $old],
                    'new_value' => ['v2ray_enabled' => $enable ? 1 : 0],
                ]);
            }
        } catch (\Throwable) {
        }

        $this->ack($bot, $enable ? '✅ دسترسی V2Ray نماینده فعال شد.' : '✅ دسترسی V2Ray نماینده غیرفعال شد.', true);

        $text = '✅ <b>دسترسی فروش V2Ray نماینده ' . ($enable ? 'فعال' : 'غیرفعال') . ' شد.</b>' . "\n"
            . "➖➖➖➖➖➖➖➖➖➖\n"
            . '🧑‍💼 نماینده: ' . $this->h($agent->name ?: ('#' . $agent->id)) . "\n"
            . '🔐 وضعیت جدید: ' . ($enable ? 'فعال' : 'غیرفعال');

        $keyboard = InlineKeyboardMarkup::make()
            ->addRow(InlineKeyboardButton::make('🔙 بازگشت به گزارش نماینده', callback_data: "v2r:agent:{$agent->id}"))
            ->addRow(InlineKeyboardButton::make('🟣 منوی V2Ray', callback_data: 'v2r:menu'));

        $this->view($bot, $text, $keyboard, true);
    }

    private function handleConfirm(Nutgram $bot, User $actor, string $token): void
    {
        $token = preg_replace('/[^A-Za-z0-9]/', '', $token);
        $payload = $token !== '' ? Cache::pull("v2ray:confirm:{$actor->id}:{$token}") : null;

        if (! is_array($payload)) {
            $this->ack($bot, '❌ این درخواست منقضی شده یا قبلاً پردازش شده است.', true);

            return;
        }

        $op = (string) ($payload['op'] ?? '');

        if ($op === 'reseller_access') {
            $this->handleResellerAccessConfirm($bot, $actor, $payload);

            return;
        }

        $accountId = (int) ($payload['account_id'] ?? 0);
        $account = Accounts::find($accountId);
        if (! $account) {
            $this->ack($bot, '❌ سرویس مورد نظر یافت نشد.', true);

            return;
        }
        $result = ['status' => false, 'message' => 'عملیات نامعتبر است.'];

        switch ($op) {
            case 'toggle':
                $result = $this->management->setStatus($account, (bool) ($payload['enable'] ?? false), $actor);
                if (($result['status'] ?? false)) {
                    $fresh = $result['account'] ?? $account->fresh();
                    $this->notifier->statusChanged($fresh, $actor, (bool) $fresh->is_enabled);
                }
                break;

            case 'delete':
                $result = $this->management->deleteAccount($account, $actor);
                break;

            case 'volume':
                $result = $this->management->adjustVolume($account, (float) ($payload['gb'] ?? 0), (string) ($payload['mode'] ?? 'add'), $actor);
                break;

            case 'expiry_days':
                $result = $this->management->addDays($account, (int) ($payload['days'] ?? 0), $actor);
                break;

            case 'expiry':
                try {
                    $date = Carbon::parse((string) ($payload['datetime'] ?? ''));
                    $result = $this->management->setExpiry($account, $date, $actor);
                } catch (\Throwable $e) {
                    $result = ['status' => false, 'message' => 'تاریخ نامعتبر است.'];
                }
                break;

            case 'node':
                $result = $this->management->changeNode($account, (int) ($payload['node_id'] ?? 0), $actor);
                break;

            case 'label':
                $result = $this->management->renameLabel($account, (string) ($payload['remark'] ?? ''), $actor);
                break;
        }

        if (! ($result['status'] ?? false)) {
            $this->ack($bot, '❌ ' . ($result['message'] ?? 'عملیات ناموفق بود.'), true);
            $this->view($bot, '❌ <b>عملیات ناموفق بود</b>' . "\n" . $this->h($result['message'] ?? 'خطای نامشخص'), InlineKeyboardMarkup::make()->addRow(
                InlineKeyboardButton::make('🔙 بازگشت به سرویس', callback_data: "v2r:show:{$account->id}")
            ), true);

            return;
        }

        $this->ack($bot, '✅ ' . ($result['message'] ?? 'عملیات با موفقیت انجام شد.'), true);

        if ($op === 'delete') {
            $text = "🗑 <b>سرویس V2Ray حذف شد</b>\n\n" . $this->h($result['message'] ?? '');
            $keyboard = InlineKeyboardMarkup::make()
                ->addRow(InlineKeyboardButton::make('📋 لیست سرویس‌ها', callback_data: 'v2r:list:all:0:0:0:1'))
                ->addRow(InlineKeyboardButton::make('🟣 منوی V2Ray', callback_data: 'v2r:menu'));

            $this->view($bot, $text, $keyboard, true);

            return;
        }

        $fresh = $result['account'] ?? $account->fresh();
        $text = '✅ <b>' . $this->h($result['message'] ?? 'عملیات با موفقیت انجام شد.') . "</b>\n"
            . "➖➖➖➖➖➖➖➖➖➖\n"
            . '👤 سرویس: <code>' . $this->h($fresh->username) . "</code>\n"
            . '📊 وضعیت: ' . $this->v2ray->status($fresh)['icon'] . ' ' . $this->v2ray->status($fresh)['label'] . "\n"
            . '💾 حجم: ' . $this->h($this->accounts->volumeText($fresh)) . "\n"
            . '📅 انقضا: ' . $this->h($this->accounts->expiryText($fresh)) . "\n"
            . '🖥 نود: ' . $this->h($this->v2ray->nodeName($fresh));

        $keyboard = InlineKeyboardMarkup::make()
            ->addRow(InlineKeyboardButton::make('🔙 بازگشت به سرویس', callback_data: "v2r:show:{$fresh->id}"))
            ->addRow(InlineKeyboardButton::make('🟣 منوی V2Ray', callback_data: 'v2r:menu'));

        $this->view($bot, $text, $keyboard, true);
    }

    /* ================================================================== */
    /* Filters, nodes, reports, wallet                                    */
    /* ================================================================== */

    private function showNodes(Nutgram $bot, User $actor, int $page): void
    {
        if ($this->isCustomer($actor)) {
            $this->view($bot, '⛔ مشاهده اطلاعات نودها برای کاربران نهایی مجاز نیست.', $this->simpleBackKeyboard('v2r:menu'), true);

            return;
        }

        $servers = $this->isStaff($actor) ? $this->v2ray->allServers() : $this->v2ray->saleableServers();
        $perPage = 6;
        $lastPage = max(1, (int) ceil($servers->count() / $perPage));
        $page = min(max(1, $page), $lastPage);
        $slice = $servers->forPage($page, $perPage);

        $text = "🖥 <b>سرورهای V2Ray (3x-ui)</b>\n"
            . "➖➖➖➖➖➖➖➖➖➖\n"
            . '📊 تعداد سرورها: ' . $servers->count() . ' | صفحه ' . $page . ' از ' . $lastPage . "\n\n";

        $keyboard = InlineKeyboardMarkup::make();

        if ($slice->isEmpty()) {
            $text .= 'هیچ سرور V2Ray ثبت نشده است.';
        }

        foreach ($slice as $node) {
            $count = XuiClient::query()->where('xui_server_id', $node->id)->count();
            $isDeleted = method_exists($node, 'trashed') && $node->trashed();
            $saleable = (bool) $node->is_saleable;
            $text .= ($isDeleted ? '🗑' : ((bool) $node->is_enabled ? '🟢' : '🔴')) . ' <b>' . $this->h($node->name) . '</b>'
                . ($node->region ? ' — ' . $this->h($node->region) : '') . "\n"
                . '   🔌 قابل فروش: ' . ($saleable ? 'بله' : 'خیر')
                . ' | کلاینت‌ها: ' . $count . "\n";

            $keyboard->addRow(InlineKeyboardButton::make('📋 سرویس‌های این سرور: ' . mb_substr($node->name, 0, 25), callback_data: "v2r:list:all:{$node->id}:0:0:1"));
        }

        if ($page > 1) {
            $keyboard->addRow(InlineKeyboardButton::make('◀️ صفحه قبل', callback_data: 'v2r:nodes:' . ($page - 1)));
        }
        if ($page < $lastPage) {
            $keyboard->addRow(InlineKeyboardButton::make('صفحه بعد ▶️', callback_data: 'v2r:nodes:' . ($page + 1)));
        }

        $keyboard->addRow(
            InlineKeyboardButton::make('📋 همه سرویس‌ها', callback_data: 'v2r:list:all:0:0:0:1'),
            InlineKeyboardButton::make('🟣 منوی V2Ray', callback_data: 'v2r:menu')
        );

        $this->view($bot, $text, $keyboard, true);
    }

    private function showCustomerFilter(Nutgram $bot, User $actor, int $page): void
    {
        $customers = $this->accounts->customerOptions($actor);
        $perPage = 10;
        $lastPage = max(1, (int) ceil($customers->count() / $perPage));
        $page = min(max(1, $page), $lastPage);
        $slice = $customers->forPage($page, $perPage);

        $text = "👥 <b>فیلتر بر اساس مشتری</b>\n"
            . "➖➖➖➖➖➖➖➖➖➖\n"
            . 'برای جستجوی دقیق‌تر از دکمه «جستجو» در منو استفاده کنید.' . "\n\n";

        if ($slice->isEmpty()) {
            $text .= 'مشتری‌ای یافت نشد.';
        }

        $keyboard = InlineKeyboardMarkup::make();
        foreach ($slice as $customer) {
            $label = '👤 ' . ($customer->name ?: ('#' . $customer->id)) . ($customer->phone ? ' | ' . $customer->phone : '');
            $keyboard->addRow(InlineKeyboardButton::make(mb_substr($label, 0, 60), callback_data: "v2r:list:all:0:{$customer->id}:0:1"));
        }

        if ($page > 1) {
            $keyboard->addRow(InlineKeyboardButton::make('◀️ صفحه قبل', callback_data: 'v2r:fcust:' . ($page - 1)));
        }
        if ($page < $lastPage) {
            $keyboard->addRow(InlineKeyboardButton::make('صفحه بعد ▶️', callback_data: 'v2r:fcust:' . ($page + 1)));
        }

        $keyboard->addRow(
            InlineKeyboardButton::make('📋 همه سرویس‌ها', callback_data: 'v2r:list:all:0:0:0:1'),
            InlineKeyboardButton::make('🟣 منوی V2Ray', callback_data: 'v2r:menu')
        );

        $this->view($bot, $text, $keyboard, true);
    }

    private function showAgentFilter(Nutgram $bot, User $actor, int $page): void
    {
        if (! $this->isStaff($actor)) {
            $this->view($bot, '⛔ این بخش فقط برای مدیر کل است.', $this->simpleBackKeyboard('v2r:menu'), true);

            return;
        }

        $agents = $this->accounts->activeResellers();
        $perPage = 8;
        $lastPage = max(1, (int) ceil($agents->count() / $perPage));
        $page = min(max(1, $page), $lastPage);
        $slice = $agents->forPage($page, $perPage);

        $text = "🧑‍💼 <b>فیلتر بر اساس نماینده</b>\n"
            . "➖➖➖➖➖➖➖➖➖➖\n"
            . 'نماینده مورد نظر را برای مشاهده گزارش و سرویس‌هایش انتخاب کنید:' . "\n\n";

        $keyboard = InlineKeyboardMarkup::make();
        foreach ($slice as $agent) {
            $stats = $this->accounts->statsForReseller($agent);
            $label = '🧑‍💼 ' . ($agent->name ?: ('#' . $agent->id)) . " | سرویس: {$stats['services']} | فعال: {$stats['active']}";
            $keyboard->addRow(InlineKeyboardButton::make(mb_substr($label, 0, 60), callback_data: "v2r:agent:{$agent->id}"));
        }

        if ($page > 1) {
            $keyboard->addRow(InlineKeyboardButton::make('◀️ صفحه قبل', callback_data: 'v2r:fagent:' . ($page - 1)));
        }
        if ($page < $lastPage) {
            $keyboard->addRow(InlineKeyboardButton::make('صفحه بعد ▶️', callback_data: 'v2r:fagent:' . ($page + 1)));
        }

        $keyboard->addRow(
            InlineKeyboardButton::make('📋 همه سرویس‌ها', callback_data: 'v2r:list:all:0:0:0:1'),
            InlineKeyboardButton::make('🟣 منوی V2Ray', callback_data: 'v2r:menu')
        );

        $this->view($bot, $text, $keyboard, true);
    }

    private function showReports(Nutgram $bot, User $actor, int $page): void
    {
        if (! $this->isStaff($actor)) {
            $this->showSalesReport($bot, $actor, $page);

            return;
        }

        $agents = $this->accounts->activeResellers();
        $perPage = 8;
        $lastPage = max(1, (int) ceil($agents->count() / $perPage));
        $page = min(max(1, $page), $lastPage);
        $slice = $agents->forPage($page, $perPage);

        $text = "📈 <b>گزارش فروش نمایندگان V2Ray</b>\n"
            . "➖➖➖➖➖➖➖➖➖➖\n"
            . 'صفحه ' . $page . ' از ' . $lastPage . "\n\n";

        $keyboard = InlineKeyboardMarkup::make();

        if ($slice->isEmpty()) {
            $text .= 'نماینده فعالی یافت نشد.';
        }

        foreach ($slice as $agent) {
            $stats = $this->accounts->statsForReseller($agent);
            $text .= '👤 <b>' . $this->h($agent->name ?: ('#' . $agent->id)) . '</b>' . "\n"
                . '   🟣 سرویس‌ها: ' . $stats['services'] . ' | فعال: ' . $stats['active'] . ' | منقضی: ' . $stats['expired'] . "\n"
                . '   🔄 تمدیدها: ' . $stats['renewals'] . ' | 💾 مصرف: ' . $this->h($this->accounts->formatBytes((int) $stats['usage'])) . "\n"
                . '   💰 موجودی: ' . number_format($stats['wallet_balance']) . ' | 📉 کل مصرف اعتبار: ' . number_format($stats['total_spent']) . " تومان\n\n";

            $keyboard->addRow(InlineKeyboardButton::make('🧾 گزارش کامل: ' . mb_substr($agent->name ?: ('#' . $agent->id), 0, 25), callback_data: "v2r:agent:{$agent->id}"));
        }

        if ($page > 1) {
            $keyboard->addRow(InlineKeyboardButton::make('◀️ صفحه قبل', callback_data: 'v2r:report:' . ($page - 1)));
        }
        if ($page < $lastPage) {
            $keyboard->addRow(InlineKeyboardButton::make('صفحه بعد ▶️', callback_data: 'v2r:report:' . ($page + 1)));
        }

        $keyboard->addRow(
            InlineKeyboardButton::make('📊 گزارش مصرف', callback_data: 'v2r:usage'),
            InlineKeyboardButton::make('🟣 منوی V2Ray', callback_data: 'v2r:menu')
        );

        $this->view($bot, $text, $keyboard, true);
    }

    private function showAgentReport(Nutgram $bot, User $actor, int $id): void
    {
        if (! $this->isStaff($actor)) {
            $this->view($bot, '⛔ این بخش فقط برای مدیر کل است.', $this->simpleBackKeyboard('v2r:menu'), true);

            return;
        }

        $agent = User::find($id);
        if (! $agent || ! $this->isReseller($agent)) {
            $this->view($bot, '❌ نماینده مورد نظر یافت نشد.', $this->simpleBackKeyboard('v2r:fagent:1'), true);

            return;
        }

        $stats = $this->accounts->statsForReseller($agent);
        $network = app(AccountAccessService::class)->resellerNetworkIds($agent);
        $subAgents = User::query()->whereIn('role', ['agent', 'sub_agent'])
            ->whereIn('id', $network)->where('id', '!=', $agent->id)->get();
        $ownFlag = $agent->getAttribute('v2ray_enabled');
        $accessLabel = ($ownFlag === null || (int) $ownFlag === 1) ? '🟢 فعال' : '🔴 غیرفعال';

        $text = "🧑‍💼 <b>گزارش نماینده</b> — " . $this->h($agent->name ?: ('#' . $agent->id)) . "\n"
            . "➖➖➖➖➖➖➖➖➖➖\n"
            . '🏷 نقش: ' . ($agent->role === 'sub_agent' ? 'زیرنماینده' : 'نماینده') . "\n"
            . '🔐 دسترسی فروش V2Ray: ' . $accessLabel . "\n"
            . '🟣 سرویس‌های V2Ray: ' . $stats['services'] . "\n"
            . '🟢 فعال: ' . $stats['active'] . ' | ⚫ منقضی: ' . $stats['expired'] . "\n"
            . '🔄 تمدیدها: ' . $stats['renewals'] . "\n"
            . '💾 مجموع مصرف: ' . $this->h($this->accounts->formatBytes((int) $stats['usage'])) . "\n"
            . '💰 موجودی کیف پول: ' . number_format($stats['wallet_balance']) . " تومان\n"
            . '📉 مجموع کسر از کیف پول: ' . number_format($stats['total_spent']) . " تومان\n";

        $margins = $this->accounts->priceMargins($agent);
        if (! empty($margins)) {
            $text .= "\n💹 اختلاف قیمت خرید و فروش (بر اساس پلن‌های فعال):\n";
            foreach (array_slice($margins, 0, 6) as $margin) {
                $text .= '• ' . $this->h($margin['name']) . ': خرید ' . number_format($margin['buy']) . ' | فروش ' . number_format($margin['sell']) . ' | سود ' . number_format($margin['margin']) . " تومان\n";
            }
        }

        if ($subAgents->isNotEmpty()) {
            $text .= "\n👥 زیرمجموعه‌ها: " . $this->h($subAgents->pluck('name')->filter()->implode('، ')) . "\n";
        }

        $keyboard = InlineKeyboardMarkup::make()
            ->addRow(InlineKeyboardButton::make('📋 سرویس‌های این نماینده', callback_data: "v2r:list:all:0:0:{$agent->id}:1"))
            ->addRow(InlineKeyboardButton::make(
                ($ownFlag === null || (int) $ownFlag === 1) ? '🚫 غیرفعال‌سازی فروش V2Ray این نماینده' : '✅ فعال‌سازی فروش V2Ray این نماینده',
                callback_data: "v2r:vtg:{$agent->id}"
            ))
            ->addRow(
                InlineKeyboardButton::make('🔙 بازگشت به گزارش‌ها', callback_data: 'v2r:report:1'),
                InlineKeyboardButton::make('🟣 منوی V2Ray', callback_data: 'v2r:menu')
            );

        $this->view($bot, $text, $keyboard, true);
    }

    private function showSalesReport(Nutgram $bot, User $actor, int $page): void
    {
        if (! $this->isReseller($actor)) {
            $this->view($bot, '⛔ این بخش فقط برای نمایندگان و زیرنمایندگان است.', $this->simpleBackKeyboard('v2r:menu'), true);

            return;
        }

        $stats = $this->accounts->statsForReseller($actor);

        $text = "📊 <b>گزارش فروش V2Ray شما</b>\n"
            . "➖➖➖➖➖➖➖➖➖➖\n"
            . '🟣 سرویس‌های شبکه شما: ' . $stats['services'] . "\n"
            . '🟢 فعال: ' . $stats['active'] . ' | ⚫ منقضی: ' . $stats['expired'] . "\n"
            . '🔄 تمدیدهای شما: ' . $stats['renewals'] . "\n"
            . '💾 مجموع مصرف سرویس‌ها: ' . $this->h($this->accounts->formatBytes((int) $stats['usage'])) . "\n"
            . '💰 موجودی فعلی کیف پول: ' . number_format((int) ($actor->balance ?? 0)) . " تومان\n"
            . '📉 مجموع کسر از کیف پول: ' . number_format($stats['total_spent']) . " تومان\n";

        $margins = $this->accounts->priceMargins($actor);
        if (! empty($margins)) {
            $text .= "\n💹 اختلاف قیمت خرید و فروش شما:\n";
            foreach (array_slice($margins, 0, 6) as $margin) {
                $text .= '• ' . $this->h($margin['name']) . ': خرید ' . number_format($margin['buy']) . ' | فروش ' . number_format($margin['sell']) . ' | سود ' . number_format($margin['margin']) . " تومان\n";
            }
        }

        $keyboard = InlineKeyboardMarkup::make()
            ->addRow(InlineKeyboardButton::make('📋 مشاهده سرویس‌ها', callback_data: 'v2r:list:all:0:0:0:1'))
            ->addRow(InlineKeyboardButton::make('💰 تراکنش‌های کیف پول', callback_data: 'v2r:wallet:1'))
            ->addRow(InlineKeyboardButton::make('🟣 منوی V2Ray', callback_data: 'v2r:menu'));

        $this->view($bot, $text, $keyboard, true);
    }

    private function showWallet(Nutgram $bot, User $actor, int $page): void
    {
        if (! $this->isReseller($actor) && ! $this->isCustomer($actor)) {
            $this->view($bot, 'این بخش برای مدیران کاربردی ندارد.', $this->simpleBackKeyboard('v2r:menu'), true);

            return;
        }

        $perPage = 8;
        $page = max(1, $page);
        $total = Financial::query()
            ->where('for', $actor->id)
            ->where('approved', 1)
            ->whereIn('type', ['plus', 'minus'])
            ->count();
        $lastPage = max(1, (int) ceil($total / $perPage));
        $page = min($page, $lastPage);

        $transactions = Financial::query()
            ->where('for', $actor->id)
            ->where('approved', 1)
            ->whereIn('type', ['plus', 'minus'])
            ->orderByDesc('id')
            ->forPage($page, $perPage)
            ->get();

        $text = "💰 <b>کیف پول و تراکنش‌ها</b>\n"
            . "➖➖➖➖➖➖➖➖➖➖\n"
            . '💳 موجودی فعلی: ' . number_format((int) ($actor->balance ?? 0)) . " تومان\n"
            . '📄 تعداد تراکنش‌ها: ' . $total . ' | صفحه ' . $page . ' از ' . $lastPage . "\n\n";

        if ($transactions->isEmpty()) {
            $text .= 'تراکنشی ثبت نشده است.';
        }

        foreach ($transactions as $transaction) {
            $sign = $transaction->type === 'plus' ? '➕' : '➖';
            $at = $transaction->created_at ? \Morilog\Jalali\Jalalian::fromCarbon(Carbon::parse($transaction->created_at))->format('Y/m/d H:i') : '—';
            $text .= $sign . ' ' . number_format((int) $transaction->price) . " تومان | {$at}\n"
                . '   ' . $this->h(mb_substr((string) $transaction->description, 0, 80)) . "\n";
        }

        $keyboard = InlineKeyboardMarkup::make();
        $nav = [];
        if ($page > 1) {
            $nav[] = InlineKeyboardButton::make('◀️ صفحه قبل', callback_data: 'v2r:wallet:' . ($page - 1));
        }
        if ($page < $lastPage) {
            $nav[] = InlineKeyboardButton::make('صفحه بعد ▶️', callback_data: 'v2r:wallet:' . ($page + 1));
        }
        if ($nav) {
            $keyboard->addRow(...$nav);
        }
        $keyboard->addRow(InlineKeyboardButton::make('🟣 منوی V2Ray', callback_data: 'v2r:menu'));

        $this->view($bot, $text, $keyboard, true);
    }

    private function showUsageReport(Nutgram $bot, User $actor): void
    {
        if (! $this->isStaff($actor)) {
            $this->view($bot, '⛔ این بخش فقط برای مدیر کل است.', $this->simpleBackKeyboard('v2r:menu'), true);

            return;
        }

        $query = Accounts::query()->where('service_group', 'v2ray');
        $total = (clone $query)->count();
        $active = (clone $query)->where('is_enabled', 1)->where(function ($q) {
            $q->where('expired', 0)->orWhereNull('expired');
        })->where(function ($q) {
            $q->whereNull('expire_date')->orWhere('expire_date', '>', now());
        })->count();
        $usage = (int) (clone $query)->sum('usage');
        $maxUsage = (int) (clone $query)->where('max_usage', '>', 0)->sum('max_usage');
        $unlimited = (clone $query)->where('max_usage', '<=', 0)->count();
        $quotaDone = (clone $query)->where('max_usage', '>', 0)->whereColumn('usage', '>=', 'max_usage')->count();

        $top = (clone $query)->orderByDesc('usage')->limit(5)->get();

        $text = "📊 <b>گزارش مصرف سرویس‌های V2Ray</b>\n"
            . "➖➖➖➖➖➖➖➖➖➖\n"
            . '🟣 کل سرویس‌ها: ' . $total . ' | 🟢 فعال: ' . $active . "\n"
            . '💾 مجموع مصرف: ' . $this->h($this->accounts->formatBytes($usage)) . "\n"
            . '📦 مجموع حجم تعریف‌شده: ' . $this->h($this->accounts->formatBytes($maxUsage)) . "\n"
            . '♾ سرویس‌های نامحدود: ' . $unlimited . ' | 🟠 اتمام حجم: ' . $quotaDone . "\n\n";

        if ($top->isNotEmpty()) {
            $text .= "🏆 بیشترین مصرف:\n";
            foreach ($top as $account) {
                $text .= '• <code>' . $this->h($account->username) . '</code> — ' . $this->h($this->accounts->formatBytes((int) $account->usage)) . "\n";
            }
        }

        $keyboard = InlineKeyboardMarkup::make()
            ->addRow(
                InlineKeyboardButton::make('⏳ منقضی‌شده‌ها', callback_data: 'v2r:list:expired:0:0:0:1'),
                InlineKeyboardButton::make('📉 اتمام حجم', callback_data: 'v2r:list:quota_exhausted:0:0:0:1')
            )
            ->addRow(InlineKeyboardButton::make('🟣 منوی V2Ray', callback_data: 'v2r:menu'));

        $this->view($bot, $text, $keyboard, true);
    }

    private function showMyHistory(Nutgram $bot, User $actor): void
    {
        if (! $this->isCustomer($actor)) {
            $this->view($bot, 'این بخش برای کاربران نهایی است.', $this->simpleBackKeyboard('v2r:menu'), true);

            return;
        }

        $accounts = $this->accounts->visibleQuery($actor)->orderByDesc('id')->limit(10)->get();
        $items = collect();
        foreach ($accounts as $account) {
            foreach ($this->accounts->history($account, 5) as $item) {
                $item['account'] = $account->username;
                $items->push($item);
            }
        }
        $items = $items->sortByDesc(fn ($item) => optional($item['at'])->getTimestamp() ?? 0)->take(15)->values();

        $text = "📜 <b>تاریخچه خریدها و تمدیدها</b>\n"
            . "➖➖➖➖➖➖➖➖➖➖\n";

        if ($items->isEmpty()) {
            $text .= 'هنوز تاریخچه‌ای ثبت نشده است.';
        }

        foreach ($items as $item) {
            $at = $item['at'] ? \Morilog\Jalali\Jalalian::fromCarbon(Carbon::parse($item['at']))->format('Y/m/d H:i') : '—';
            $text .= '• ' . $at . ' — <code>' . $this->h($item['account']) . "</code>\n"
                . '  ' . $this->h($item['title']) . "\n";
        }

        $keyboard = InlineKeyboardMarkup::make()
            ->addRow(InlineKeyboardButton::make('📦 سرویس‌های من', callback_data: 'v2r:list:all:0:0:0:1'))
            ->addRow(InlineKeyboardButton::make('🟣 منوی V2Ray', callback_data: 'v2r:menu'));

        $this->view($bot, $text, $keyboard, true);
    }

    /* ================================================================== */
    /* Conversations helpers                                              */
    /* ================================================================== */

    private function beginConversation(Nutgram $bot, string $class, array $data = []): void
    {
        $userId = $bot->userId();
        $chatId = $bot->chatId() ?? $userId;
        if ($userId === null || $chatId === null) {
            $class::begin($bot);

            return;
        }

        $class::begin($bot, (int) $userId, (int) $chatId, $data);
    }

    private function startTextInput(Nutgram $bot, User $actor, int $id, string $mode): void
    {
        if (! in_array($mode, ['addon_gb', 'volume_add', 'volume_reduce', 'expiry', 'label'], true)) {
            $this->ack($bot, 'عملیات نامعتبر است.', true);

            return;
        }

        $account = $this->accounts->findVisible($actor, $id);
        if (! $account || ! $this->accounts->canManage($actor, $account)) {
            $this->ack($bot, '❌ سرویس مورد نظر یافت نشد یا به آن دسترسی ندارید.', true);

            return;
        }

        $adminOnly = in_array($mode, ['volume_add', 'volume_reduce', 'expiry', 'label'], true);
        if ($adminOnly && ! $this->isStaff($actor)) {
            $this->ack($bot, '⛔ این عملیات فقط توسط مدیر کل مجاز است.', true);

            return;
        }

        if ($mode === 'addon_gb' && $this->isStaff($actor)) {
            $this->ack($bot, 'برای مدیر، افزایش حجم به‌صورت دستی انجام می‌شود.', true);

            return;
        }

        $this->beginConversation($bot, V2RayTextInputConversation::class, [$mode, (int) $account->id]);
    }
}
