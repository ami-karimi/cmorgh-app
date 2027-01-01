<?php

namespace App\Livewire\Admin;

use App\Models\AccountBulkOperation;
use App\Models\AccountSavedView;
use App\Models\AccountTableSetting;
use App\Models\Accounts;
use App\Models\Group;
use App\Models\User;
use App\Services\Accounts\AccountBulkService;
use App\Services\Accounts\AccountFilters;
use App\Services\Accounts\AccountStats;
use App\Services\VpnManagerService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;
use Symfony\Component\HttpFoundation\StreamedResponse;

#[Title('مدیریت اکانت‌ها | همراه سیمرغ')]
#[Layout('layouts.admin')]
class AccountManager extends Component
{
    use WithPagination;

    /** Columns the table knows about; the order here is the default order. */
    public const COLUMNS = [
        'id' => ['label' => 'شناسه', 'sortable' => true, 'default' => true],
        'username' => ['label' => 'نام کاربری', 'sortable' => true, 'default' => true],
        'name' => ['label' => 'نام مشتری', 'sortable' => true, 'default' => true],
        'phonenumber' => ['label' => 'موبایل', 'sortable' => true, 'default' => true],
        'service_group' => ['label' => 'پروتکل', 'sortable' => true, 'default' => true],
        'plan' => ['label' => 'نوع سرویس', 'sortable' => false, 'default' => true],
        'status' => ['label' => 'وضعیت', 'sortable' => false, 'default' => true],
        'server' => ['label' => 'سرور', 'sortable' => false, 'default' => true],
        'agent' => ['label' => 'نماینده', 'sortable' => false, 'default' => true],
        'max_usage' => ['label' => 'حجم کل', 'sortable' => true, 'default' => false],
        'usage' => ['label' => 'مصرف‌شده', 'sortable' => true, 'default' => true],
        'remaining' => ['label' => 'باقی‌مانده', 'sortable' => false, 'default' => false],
        'usage_percent' => ['label' => 'درصد مصرف', 'sortable' => false, 'default' => true],
        'created_at' => ['label' => 'تاریخ ایجاد', 'sortable' => true, 'default' => false],
        'expire_date' => ['label' => 'انقضا', 'sortable' => true, 'default' => true],
        'last_seen' => ['label' => 'آخرین اتصال', 'sortable' => false, 'default' => false],
        'is_online' => ['label' => 'اتصال', 'sortable' => true, 'default' => true],
        'multi_login' => ['label' => 'سقف اتصال', 'sortable' => true, 'default' => false],
        'actions' => ['label' => 'عملیات', 'sortable' => false, 'default' => true],
    ];

    #[Url(as: 'q', except: '')]
    public string $search = '';

    #[Url(except: [])]
    public array $filters = [];

    #[Url(except: 'id')]
    public string $sort = 'id';

    #[Url(except: 'desc')]
    public string $direction = 'desc';

    #[Url(as: 'pp', except: 25)]
    public int $perPage = 25;

    public array $visibleColumns = [];

    public array $columnOrder = [];

    public array $hiddenCards = [];

    public bool $showFilters = false;

    public bool $showColumns = false;

    public bool $showSavedViews = false;

    public bool $showHistory = false;

    public bool $showDetail = false;

    public bool $showBulkConfirm = false;

    public bool $showBulkPanel = false;

    public string $tagInput = '';

    public ?int $detailId = null;

    public array $detail = [];

    public ?int $expandedRow = null;

    public string $viewName = '';

    public ?int $activeViewId = null;

    public array $bulk = [
        'type' => '',
        'amount' => '',
        'date' => '',
        'group_id' => '',
        'creator_id' => '',
        'note' => '',
        'tags' => '',
        'customer_id' => '',
        'delete_server_config' => false,
    ];

    public string $customerSearch = '';

    public string $selectedCustomerLabel = '';

    public array $preview = [];

    public ?int $activeOperationId = null;

    public array $operationSnapshot = [];

    public string $flashType = '';

    public string $flashMessage = '';

    // --- selection ---
    public array $selectedIds = [];

    public bool $selectAllFiltered = false;

    public array $excludedIds = [];

    public string $selectionSignature = '';

    // --- legacy inline single-account form (kept for the existing admin flow) ---
    public $accountId = null;

    public $username, $password, $name, $phonenumber, $group_id;

    public $multi_login = 2, $service_group = 'l2tp_cisco';

    public $is_enabled = true, $in_app = true;

    public $can_create_wg = true, $can_create_op = true, $can_create_v2 = true;

    /** Danger zone option of the detail drawer. */
    public bool $deleteServerConfigForAccount = false;

    public function mount(): void
    {
        Gate::authorize('accounts.manage');

        $this->filters = AccountFilters::normalize($this->filters);
        $this->search = trim($this->search);

        $this->loadTableSettings();

        if (AccountFilters::active($this->filters) === [] && $this->search === '') {
            $this->applyDefaultView(quiet: true);
        }
    }

    /* ------------------------------------------------------------------ */
    /* Lifecycle hooks                                                     */
    /* ------------------------------------------------------------------ */

    public function updated(string $property): void
    {
        if ($property === 'search' || str_starts_with($property, 'filters') || in_array($property, ['sort', 'direction'], true)) {
            $this->resetPage();
            $this->clearSelection();
            return;
        }

        if ($property === 'bulk.type' && $this->bulk['type'] !== AccountBulkOperation::TYPE_ASSIGN_CUSTOMER) {
            $this->clearCustomerSelection();
        }

        if (in_array($property, ['perPage', 'visibleColumns', 'columnOrder'], true)) {
            $this->resetPage();
            $this->saveTableSettings();
            return;
        }

        if ($property === 'showDetail' && $this->showDetail === false) {
            $this->detailId = null;
            $this->detail = [];
        }
    }

    /* ------------------------------------------------------------------ */
    /* Filters, saved views and columns                                    */
    /* ------------------------------------------------------------------ */

    public function openFilters(): void
    {
        $this->showFilters = true;
    }

    public function applyFilters(): void
    {
        $this->filters = AccountFilters::normalize($this->filters);
        $this->resetPage();
        $this->clearSelection();
        $this->showFilters = false;
    }

    public function clearFilters(): void
    {
        $this->filters = AccountFilters::empty();
        $this->search = '';
        $this->activeViewId = null;
        $this->resetPage();
        $this->clearSelection();
        $this->dispatch('account-filters-cleared');
    }

    public function removeChip(string $key, ?int $index = null): void
    {
        $this->filters = AccountFilters::withoutChip($this->filters, $key, $index);
        $this->resetPage();
        $this->clearSelection();
    }

    public function sortBy(string $column): void
    {
        if (! array_key_exists($column, self::COLUMNS) || ! self::COLUMNS[$column]['sortable']) {
            return;
        }

        if ($this->sort === $column) {
            $this->direction = $this->direction === 'asc' ? 'desc' : 'asc';
        } else {
            $this->sort = $column;
            $this->direction = 'asc';
        }

        $this->resetPage();
    }

    public function addTagFilter(): void
    {
        $tag = trim($this->tagInput);

        if ($tag === '' || mb_strlen($tag) > 30) {
            return;
        }

        $this->filters = AccountFilters::normalize($this->filters);
        if (! in_array($tag, $this->filters['tags'], true)) {
            $this->filters['tags'][] = $tag;
        }
        $this->tagInput = '';
        $this->resetPage();
        $this->clearSelection();
    }

    public function openBulkPanel(?string $type = null): void
    {
        if ($this->selectionCount() === 0) {
            $this->flash('error', 'ابتدا حداقل یک اکانت انتخاب کنید.');
            return;
        }

        if ($type !== null && array_key_exists($type, AccountBulkOperation::TYPES)) {
            $this->bulk['type'] = $type;
        }

        $this->preview = [];
        $this->showBulkPanel = true;
    }

    public function applyCardFilter(string $key): void
    {
        $this->filters = AccountFilters::normalize($this->filters);

        if ($key === 'unlinked') {
            // Data-integrity card: services with no customer link at all.
            $this->filters['status'] = '';
            $this->filters['customer_link'] = $this->filters['customer_link'] === 'unlinked' ? '' : 'unlinked';
            $this->resetPage();
            $this->clearSelection();
            return;
        }

        $this->filters['status'] = $key === 'total' ? '' : $key;

        if ($key === 'total') {
            $this->filters['customer_link'] = '';
        }

        $this->resetPage();
        $this->clearSelection();
    }

    /** Customer picker used by the "assign customer" bulk action (server-side search). */
    public function selectCustomer(int $id): void
    {
        $customer = User::whereKey($id)->where('role', 'customer')->first();

        if (! $customer) {
            return;
        }

        $this->bulk['customer_id'] = (string) $customer->id;
        $this->selectedCustomerLabel = trim($customer->name . ($customer->phone ? ' — ' . $customer->phone : ''));
        $this->customerSearch = '';
        $this->resetErrorBag('bulk.customer_id');
    }

    public function clearCustomerSelection(): void
    {
        $this->bulk['customer_id'] = '';
        $this->selectedCustomerLabel = '';
        $this->customerSearch = '';
    }

    public function toggleCard(string $key): void
    {
        $this->hiddenCards = in_array($key, $this->hiddenCards, true)
            ? array_values(array_diff($this->hiddenCards, [$key]))
            : array_values(array_unique(array_merge($this->hiddenCards, [$key])));

        $this->saveTableSettings();
    }

    public function toggleColumn(string $key): void
    {
        if (! array_key_exists($key, self::COLUMNS)) {
            return;
        }

        $next = in_array($key, $this->visibleColumns, true)
            ? array_values(array_diff($this->visibleColumns, [$key]))
            : array_values(array_unique(array_merge($this->visibleColumns, [$key])));

        if (count($next) < 3) {
            $this->flash('error', 'حداقل سه ستون باید نمایش داده شود.');
            return;
        }

        $this->visibleColumns = $next;
        $this->saveTableSettings();
    }

    public function moveColumn(string $key, int $delta): void
    {
        $order = $this->columnOrder;
        $index = array_search($key, $order, true);

        if ($index === false) {
            return;
        }

        $target = $index + ($delta > 0 ? 1 : -1);
        if ($target < 0 || $target >= count($order)) {
            return;
        }

        $order[$index] = $order[$target];
        $order[$target] = $key;
        $this->columnOrder = $order;
        $this->saveTableSettings();
    }

    public function resetColumns(): void
    {
        $this->visibleColumns = $this->defaultColumns();
        $this->columnOrder = array_keys(self::COLUMNS);
        $this->perPage = 25;
        $this->saveTableSettings();
    }

    public function saveView(): void
    {
        $name = trim($this->viewName);

        if (mb_strlen($name) < 2 || mb_strlen($name) > 80) {
            $this->flash('error', 'نام نمای ذخیره‌شده باید بین ۲ تا ۸۰ کاراکتر باشد.');
            return;
        }

        if (! Schema::hasTable('account_saved_views')) {
            $this->flash('error', 'جدول نماهای ذخیره‌شده در دسترس نیست؛ ابتدا مهاجرت‌ها را اجرا کنید.');
            return;
        }

        $view = AccountSavedView::updateOrCreate(
            ['user_id' => auth()->id(), 'name' => $name],
            [
                'filters' => [
                    'filters' => AccountFilters::normalize($this->filters),
                    'search' => $this->search,
                    'sort' => $this->sort,
                    'direction' => $this->direction,
                    'per_page' => $this->perPage,
                    'columns' => $this->visibleColumns,
                    'column_order' => $this->columnOrder,
                ],
                'is_default' => AccountSavedView::where('user_id', auth()->id())->count() === 0,
            ]
        );

        $this->activeViewId = $view->id;
        $this->viewName = '';
        $this->flash('success', 'نمای «' . $name . '» ذخیره شد.');
    }

    public function applyView(int $id): void
    {
        $view = AccountSavedView::where('user_id', auth()->id())->find($id);

        if (! $view) {
            return;
        }

        $this->loadFromView($view);
        $this->activeViewId = $view->id;
        $this->showSavedViews = false;
    }

    public function deleteView(int $id): void
    {
        AccountSavedView::where('user_id', auth()->id())->whereKey($id)->delete();

        if ($this->activeViewId === $id) {
            $this->activeViewId = null;
        }
    }

    public function makeDefaultView(int $id): void
    {
        AccountSavedView::where('user_id', auth()->id())->update(['is_default' => false]);
        AccountSavedView::where('user_id', auth()->id())->whereKey($id)->update(['is_default' => true]);
        $this->flash('success', 'نمای پیش‌فرض به‌روزرسانی شد.');
    }

    public function clearDefaultView(): void
    {
        AccountSavedView::where('user_id', auth()->id())->update(['is_default' => false]);
        $this->flash('success', 'نمای پیش‌فرض حذف شد.');
    }

    private function loadFromView(AccountSavedView $view): void
    {
        $snapshot = $view->filters ?? [];

        $this->filters = AccountFilters::normalize(is_array($snapshot['filters'] ?? null) ? $snapshot['filters'] : []);
        $this->search = (string) ($snapshot['search'] ?? '');
        $this->sort = in_array($snapshot['sort'] ?? 'id', AccountFilters::SORTABLE, true) ? $snapshot['sort'] : 'id';
        $this->direction = ($snapshot['direction'] ?? 'desc') === 'asc' ? 'asc' : 'desc';
        $this->perPage = $this->sanitizePerPage($snapshot['per_page'] ?? 25);

        if (is_array($snapshot['columns'] ?? null) && $snapshot['columns'] !== []) {
            $this->visibleColumns = array_values(array_intersect($snapshot['columns'], array_keys(self::COLUMNS)));
        }

        if (is_array($snapshot['column_order'] ?? null) && $snapshot['column_order'] !== []) {
            $this->columnOrder = $this->sanitizeOrder($snapshot['column_order']);
        }

        $this->resetPage();
        $this->clearSelection();
    }

    private function applyDefaultView(bool $quiet = false): void
    {
        if (! Schema::hasTable('account_saved_views')) {
            return;
        }

        $view = AccountSavedView::where('user_id', auth()->id())->where('is_default', true)->first();

        if (! $view) {
            return;
        }

        $this->loadFromView($view);
        $this->activeViewId = $view->id;

        if (! $quiet) {
            $this->flash('success', 'نمای پیش‌فرض اعمال شد.');
        }
    }

    /* ------------------------------------------------------------------ */
    /* Selection                                                           */
    /* ------------------------------------------------------------------ */

    public function togglePageSelection(): void
    {
        $pageIds = array_map('intval', $this->pageIds());
        $selected = array_map('intval', $this->selectedIds);

        if (! $this->selectAllFiltered && $pageIds !== [] && count(array_intersect($pageIds, $selected)) === count($pageIds)) {
            $this->clearSelection();
            return;
        }

        $this->selectPage();
    }

    public function selectPage(): void
    {
        $this->selectedIds = $this->pageIds();
        $this->selectAllFiltered = false;
        $this->excludedIds = [];
        $this->selectionSignature = '';
    }

    public function selectAllFilteredRows(): void
    {
        $this->selectedIds = [];
        $this->excludedIds = [];
        $this->selectAllFiltered = true;
        $this->selectionSignature = AccountFilters::signature($this->filters, $this->search);
    }

    public function invertPageSelection(): void
    {
        $pageIds = $this->pageIds();
        $selected = array_map('intval', $this->selectedIds);

        $this->selectedIds = array_values(array_map(
            'strval',
            array_diff($pageIds, $selected)
        ));
        $this->selectAllFiltered = false;
        $this->excludedIds = [];
        $this->selectionSignature = '';
    }

    public function clearSelection(): void
    {
        $this->selectedIds = [];
        $this->excludedIds = [];
        $this->selectAllFiltered = false;
        $this->selectionSignature = '';
    }

    /** Toggle one row, including in "all filtered minus exceptions" mode. */
    public function toggleRowSelection(int $id): void
    {
        if ($this->isSelected($id)) {
            $this->removeFromSelection($id);
            return;
        }

        if ($this->selectAllFiltered) {
            $this->excludedIds = array_values(array_diff($this->excludedIds, [(string) $id]));
            return;
        }

        if (! in_array((string) $id, $this->selectedIds, true)) {
            $this->selectedIds[] = (string) $id;
        }
    }

    /** Remove one row from the current selection, also in "all filtered" mode. */
    public function removeFromSelection(int $id): void
    {
        if ($this->selectAllFiltered) {
            if (! in_array((string) $id, $this->excludedIds, true)) {
                $this->excludedIds[] = (string) $id;
            }
            return;
        }

        $this->selectedIds = array_values(array_filter($this->selectedIds, fn ($selected) => (int) $selected !== $id));
    }

    public function isSelected(int $id): bool
    {
        if ($this->selectAllFiltered) {
            return ! in_array((string) $id, $this->excludedIds, true);
        }

        return in_array((string) $id, $this->selectedIds, true);
    }

    public function selectionCount(): int
    {
        if (! $this->selectAllFiltered) {
            return count($this->selectedIds);
        }

        return max(0, $this->filteredCount() - count($this->excludedIds));
    }

    /* ------------------------------------------------------------------ */
    /* Bulk operations                                                     */
    /* ------------------------------------------------------------------ */

    public function previewBulk(): void
    {
        Gate::authorize('accounts.manage');
        $this->resetErrorBag();

        $this->validate(AccountFilters::rules() + $this->bulkRules());

        if ($this->bulk['type'] === AccountBulkOperation::TYPE_DELETE) {
            Gate::authorize('accounts.bulk.delete');
        }

        if ($this->selectionCount() === 0) {
            $this->flash('error', 'هیچ اکانتی انتخاب نشده است.');
            return;
        }

        try {
            $this->preview = app(AccountBulkService::class)->preview(
                $this->bulk['type'],
                $this->bulkPayload(),
                $this->filters,
                $this->search,
                $this->selectAllFiltered ? 'filtered' : 'ids',
                $this->selectedIds,
                $this->selectAllFiltered ? $this->excludedIds : []
            );
        } catch (\InvalidArgumentException $e) {
            $this->addError('bulk.type', $e->getMessage());
            return;
        }

        $this->showBulkPanel = true;
        $this->showBulkConfirm = true;
    }

    public function confirmBulk(): void
    {
        Gate::authorize('accounts.manage');

        if ($this->bulk['type'] === AccountBulkOperation::TYPE_DELETE) {
            Gate::authorize('accounts.bulk.delete');
        }

        if ($this->selectAllFiltered && AccountFilters::signature($this->filters, $this->search) !== $this->selectionSignature) {
            $this->showBulkConfirm = false;
            $this->flash('error', 'فیلترها تغییر کرده‌اند؛ لطفاً پیش‌نمایش را دوباره بگیرید.');
            return;
        }

        $mode = $this->selectAllFiltered ? 'filtered' : 'ids';

        try {
            $service = app(AccountBulkService::class);
            $excluded = $this->selectAllFiltered ? $this->excludedIds : [];
            $preview = $service->preview($this->bulk['type'], $this->bulkPayload(), $this->filters, $this->search, $mode, $this->selectedIds, $excluded);

            if ($preview['count'] === 0) {
                $this->showBulkConfirm = false;
                $this->flash('error', 'هیچ اکانت قابل اجرایی باقی نمانده است.');
                return;
            }

            $operation = $service->create(
                $this->bulk['type'],
                $preview['payload'],
                $this->filters,
                $this->search,
                $mode,
                $this->selectedIds,
                $preview['count'],
                auth()->user(),
                $excluded
            );
        } catch (\InvalidArgumentException $e) {
            $this->showBulkConfirm = false;
            $this->flash('error', $e->getMessage());
            return;
        }

        $this->activeOperationId = $operation->id;
        $this->operationSnapshot = $this->operationState($operation);
        $this->showBulkConfirm = false;
        $this->showBulkPanel = false;
        $this->preview = [];
        $this->bulk = array_merge($this->bulk, [
            'type' => '', 'amount' => '', 'date' => '', 'group_id' => '', 'creator_id' => '',
            'note' => '', 'tags' => '', 'customer_id' => '', 'delete_server_config' => false,
        ]);
        $this->selectedCustomerLabel = '';
        $this->customerSearch = '';
        $this->clearSelection();

        if ($operation->isFinished()) {
            $this->flash(
                $operation->failed > 0 ? 'error' : 'success',
                'عملیات انجام شد: ' . $operation->succeeded . ' موفق، ' . $operation->failed . ' ناموفق، ' . $operation->skipped . ' رد‌شده.'
            );
        } else {
            $this->flash('success', 'عملیات گروهی در صف اجرا قرار گرفت. برای اجرا باید Queue Worker روشن باشد یا از دکمه «اجرای فوری» استفاده کنید.');
        }
    }

    /** Execute an operation that is still pending (queue worker down or disabled). */
    public function runQueuedOperation(?int $id = null): void
    {
        Gate::authorize('accounts.manage');

        $operation = ($id ?? $this->activeOperationId)
            ? AccountBulkOperation::find($id ?? $this->activeOperationId)
            : null;

        if (! $operation || $operation->isFinished()) {
            return;
        }

        try {
            app(AccountBulkService::class)->run($operation);
        } catch (\Throwable $e) {
            $this->flash('error', 'اجرای عملیات ناموفق بود: ' . $e->getMessage());
        }

        $operation->refresh();
        $this->activeOperationId = $operation->id;
        $this->operationSnapshot = $this->operationState($operation);

        $this->flash(
            $operation->failed > 0 ? 'error' : 'success',
            'عملیات اجرا شد: ' . $operation->succeeded . ' موفق، ' . $operation->failed . ' ناموفق، ' . $operation->skipped . ' رد‌شده.'
        );
    }

    public function cancelBulk(): void
    {
        $this->showBulkConfirm = false;
        $this->showBulkPanel = false;
        $this->preview = [];
    }

    public function closeProgress(): void
    {
        $this->activeOperationId = null;
        $this->operationSnapshot = [];
    }

    public function pollOperation(): void
    {
        if (! $this->activeOperationId) {
            return;
        }

        $operation = AccountBulkOperation::find($this->activeOperationId);

        if ($operation) {
            $this->operationSnapshot = $this->operationState($operation);
        }
    }

    public function retryFailedItems(): void
    {
        Gate::authorize('accounts.manage');

        $operation = $this->activeOperationId ? AccountBulkOperation::find($this->activeOperationId) : null;

        if (! $operation) {
            return;
        }

        $count = app(AccountBulkService::class)->retryFailed($operation);

        if ($count === 0) {
            $this->flash('error', 'مورد ناموفقی برای تلاش دوباره وجود ندارد.');
            return;
        }

        $this->operationSnapshot = $this->operationState($operation->fresh());
        $this->flash('success', $count . ' مورد ناموفق دوباره در صف قرار گرفت.');
    }

    public function openOperation(int $id): void
    {
        $operation = AccountBulkOperation::with('creator')->find($id);

        if (! $operation) {
            return;
        }

        $this->activeOperationId = $operation->id;
        $this->operationSnapshot = $this->operationState($operation);
    }

    private function bulkPayload(): array
    {
        return [
            'amount' => $this->bulk['amount'],
            'date' => $this->bulk['date'],
            'group_id' => $this->bulk['group_id'],
            'creator_id' => $this->bulk['creator_id'],
            'note' => $this->bulk['note'],
            'tags' => $this->bulk['tags'],
            'customer_id' => $this->bulk['customer_id'],
            'delete_server_config' => (bool) $this->bulk['delete_server_config'],
        ];
    }

    private function bulkRules(): array
    {
        $type = $this->bulk['type'];
        $rules = ['bulk.type' => 'required|in:' . implode(',', array_keys(AccountBulkOperation::TYPES))];

        if (in_array($type, AccountBulkOperation::AMOUNT_TYPES, true)) {
            $isDays = in_array($type, [AccountBulkOperation::TYPE_ADD_DAYS, AccountBulkOperation::TYPE_REDUCE_DAYS], true);
            $rules['bulk.amount'] = $isDays
                ? 'required|integer|min:1|max:' . AccountBulkService::DAYS_MAX
                : 'required|numeric|min:0.1|max:' . AccountBulkService::GB_MAX;
        }

        if ($type === AccountBulkOperation::TYPE_SET_EXPIRE) {
            $rules['bulk.date'] = 'required|string|max:20';
        }

        if ($type === AccountBulkOperation::TYPE_CHANGE_GROUP) {
            $rules['bulk.group_id'] = 'required|integer|exists:groups,id';
        }

        if ($type === AccountBulkOperation::TYPE_CHANGE_CREATOR) {
            $rules['bulk.creator_id'] = 'required|integer|exists:users,id';
        }

        if ($type === AccountBulkOperation::TYPE_ADD_NOTE) {
            $rules['bulk.note'] = 'required|string|max:1000';
        }

        if ($type === AccountBulkOperation::TYPE_ASSIGN_CUSTOMER) {
            $rules['bulk.customer_id'] = 'required|integer|exists:users,id';
        }

        if (in_array($type, [AccountBulkOperation::TYPE_SET_TAGS, AccountBulkOperation::TYPE_REMOVE_TAGS], true)) {
            $rules['bulk.tags'] = 'required|string|max:300';
        }

        return $rules;
    }

    private function operationState(AccountBulkOperation $operation): array
    {
        return [
            'id' => $operation->id,
            'type' => $operation->type,
            'label' => $operation->typeLabel(),
            'status' => $operation->status,
            'processed' => $operation->processed,
            'succeeded' => $operation->succeeded,
            'failed' => $operation->failed,
            'skipped' => $operation->skipped,
            'total' => $operation->previewed_count,
            'percent' => $operation->progressPercent(),
            'error' => $operation->error,
            'finished' => $operation->isFinished(),
            'created_by' => $operation->creator?->name,
            'created_at' => $operation->created_at?->format('Y-m-d H:i'),
            'finished_at' => $operation->finished_at?->format('Y-m-d H:i'),
        ];
    }

    /* ------------------------------------------------------------------ */
    /* Detail drawer                                                       */
    /* ------------------------------------------------------------------ */

    public function openDetail(int $id): void
    {
        Gate::authorize('accounts.manage');

        $account = Accounts::with(['group', 'creatorUser:id,name,role', 'wgServer:id,name,server_location'])
            ->find($id);

        if (! $account) {
            return;
        }

        $sessions = Schema::hasTable('radacct') ? (int) DB::table('radacct')->where('username', $account->username)->whereNull('acctstoptime')->count() : 0;
        $lastSeen = Schema::hasTable('radacct')
            ? DB::table('radacct')->where('username', $account->username)->max(DB::raw(AccountFilters::sessionTimestampSql('radacct')))
            : null;

        $renewals = Schema::hasTable('renewal_operations')
            ? DB::table('renewal_operations')->where('account_id', $account->id)->latest('id')->take(5)->get()
            : collect();

        $activities = Schema::hasTable('users_activity')
            ? DB::table('users_activity')->where('user_id', $account->id)->latest('id')->take(8)->get()
            : collect();

        $issue = Schema::hasTable('reconciliation_issues')
            ? DB::table('reconciliation_issues')->where('account_id', $account->id)->whereIn('status', ['open', 'acknowledged'])->first()
            : null;

        $customers = $account->users()->get(['users.id', 'users.name', 'users.phone'])
            ->map(fn ($customer) => [
                'id' => (int) $customer->id,
                'name' => (string) $customer->name,
                'phone' => (string) ($customer->phone ?? ''),
            ])
            ->all();

        $this->detailId = $account->id;
        $this->detail = [
            'customers' => $customers,
            'id' => $account->id,
            'username' => $account->username,
            'name' => $account->name,
            'phone' => $account->phonenumber,
            'email' => $account->email,
            'protocol' => AccountFilters::PROTOCOLS[Group::normalizeServiceGroup((string) $account->service_group)] ?? $account->service_group,
            'plan' => $account->group?->name,
            'plan_type' => $account->group?->planTypeLabel(),
            'status' => $this->statusLabel($account),
            'server' => $account->wgServer?->name,
            'agent' => $account->creatorUser?->name,
            'agent_role' => $account->creatorUser?->role,
            'max_usage' => (int) $account->max_usage,
            'usage' => (int) $account->usage,
            'percent' => $account->usage_percentage,
            'expire' => $account->expire_date?->format('Y-m-d H:i'),
            'created_at' => $account->created_at?->format('Y-m-d H:i'),
            'first_login' => $account->first_login?->format('Y-m-d H:i'),
            'is_online' => (bool) (int) ($account->getAttributes()['is_online'] ?? 0),
            'multi_login' => (int) $account->multi_login,
            'note' => $account->admin_note,
            'tags' => $account->admin_tags ?? [],
            'sessions' => $sessions,
            'last_seen' => $lastSeen ? (string) $lastSeen : null,
            'renewals' => $renewals->map(fn ($row) => [
                'date' => $row->completed_at ?? $row->created_at,
                'price' => $row->price ?? null,
            ])->toArray(),
            'activities' => $activities->map(fn ($row) => [
                'content' => $row->content,
                'date' => $row->created_at,
            ])->toArray(),
            'issue' => $issue ? (string) ($issue->issue_type ?? 'issue') : null,
        ];

        $this->showDetail = true;
    }

    public function closeDetail(): void
    {
        $this->showDetail = false;
        $this->detailId = null;
        $this->detail = [];
    }

    /* ------------------------------------------------------------------ */
    /* Row actions                                                         */
    /* ------------------------------------------------------------------ */

    public function toggleAccount(int $id): void
    {
        Gate::authorize('accounts.manage');

        $account = Accounts::find($id);
        if (! $account) {
            return;
        }

        $ok = VpnManagerService::toggleAccount($account);
        $this->flash($ok ? 'success' : 'error', $ok ? 'وضعیت اکانت تغییر کرد.' : 'سرور وضعیت جدید را اعمال نکرد.');
    }

    /**
     * Permanent single-account delete. Admin-only (same gate as the bulk
     * variant); the customer login and its wallet are preserved.
     */
    public function deleteAccount(int $id): void
    {
        Gate::authorize('accounts.bulk.delete');

        $account = Accounts::find($id);

        if (! $account) {
            return;
        }

        $username = $account->username;
        $withServerConfig = $this->deleteServerConfigForAccount;

        try {
            app(AccountBulkService::class)->deletePermanently($account, $withServerConfig);
        } catch (\Throwable $e) {
            $this->flash('error', 'حذف اکانت انجام نشد: ' . $e->getMessage());
            return;
        }

        \App\Services\ActivityLogger::log(
            $id,
            'اکانت ' . $username . ' به‌صورت دائمی توسط ' . (auth()->user()?->name ?? 'مدیر') . ' حذف شد.'
        );

        \App\Models\AuditLog::create([
            'user_id' => auth()->id(),
            'action' => 'account_deleted',
            'entity' => 'account',
            'entity_id' => $id,
            'ip' => request()->ip(),
        ]);

        $this->selectedIds = array_values(array_filter($this->selectedIds, fn ($selected) => (int) $selected !== $id));

        if ($this->detailId === $id) {
            $this->closeDetail();
        }

        $this->deleteServerConfigForAccount = false;
        $this->flash('success', 'اکانت ' . $username . ' حذف شد.');
    }

    public function expandRow(int $id): void
    {
        $this->expandedRow = $this->expandedRow === $id ? null : $id;
    }

    public function exportCsv(): ?StreamedResponse
    {
        Gate::authorize('accounts.export');

        $filters = $this->filters;
        $search = $this->search;
        $sort = $this->sort;
        $direction = $this->direction;

        $query = app(AccountFilters::class)->apply(Accounts::query(), $filters, $search);
        app(AccountFilters::class)->sort($query, $sort, $direction);

        $total = (clone $query)->count();

        if ($total === 0) {
            $this->flash('error', 'نتیجه‌ای برای خروجی وجود ندارد.');
            return null;
        }

        if ($total > 50000) {
            $this->flash('error', 'تعداد ردیف‌های خروجی بیش از ۵۰٬۰۰۰ است؛ فیلتر را محدودتر کنید.');
            return null;
        }

        $exporter = app(\App\Services\Accounts\AccountExporter::class);
        $headers = $exporter->headers();
        $filename = 'accounts-' . now()->format('Ymd-His') . '.csv';

        return response()->streamDownload(function () use ($exporter, $headers, $filters, $search, $sort, $direction) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, $headers);

            foreach ($exporter->rows($filters, $search, $sort, $direction) as $row) {
                fputcsv($out, $row);
            }

            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /* ------------------------------------------------------------------ */
    /* Legacy inline form (kept so existing admin flows keep working)      */
    /* ------------------------------------------------------------------ */

    public function resetForm(): void
    {
        $this->reset(['accountId', 'username', 'password', 'name', 'phonenumber', 'group_id']);
        $this->multi_login = 2;
        $this->service_group = 'l2tp_cisco';
        $this->is_enabled = true;
        $this->in_app = true;
        $this->can_create_wg = true;
        $this->can_create_op = true;
        $this->can_create_v2 = true;
        $this->resetValidation();
    }

    public function save(): void
    {
        Gate::authorize('accounts.manage');

        $this->validate([
            'username' => 'required|string|max:20|unique:accounts,username,' . $this->accountId,
            'password' => 'required|string|max:255',
            'group_id' => 'required|integer|exists:groups,id',
            'multi_login' => 'required|integer|min:1',
        ]);

        $group = Group::find($this->group_id);

        if (! $group || (int) $group->is_enabled !== 1) {
            $this->addError('group_id', 'گروه انتخاب‌شده فعال نیست.');
            return;
        }

        if ($this->accountId) {
            $existingProtocol = Group::normalizeServiceGroup((string) Accounts::find($this->accountId)?->service_group);
            if ($group->resolvedServiceGroup() !== $existingProtocol) {
                $this->addError('group_id', 'تغییر پروتکل از این فرم مجاز نیست؛ از صفحه «تمدید و مدیریت سرویس» استفاده کنید.');
                return;
            }
        }

        $data = [
            'username' => $this->username,
            'password' => $this->password,
            'name' => $this->name,
            'phonenumber' => $this->phonenumber,
            'group_id' => $this->group_id,
            'multi_login' => $this->multi_login,
            'service_group' => $group->resolvedServiceGroup(),
            'is_enabled' => $this->is_enabled ? 1 : 0,
            'in_app' => $this->in_app ? 1 : 0,
            'can_create_wg' => $this->can_create_wg ? 1 : 0,
            'can_create_op' => $this->can_create_op ? 1 : 0,
            'can_create_v2' => $this->can_create_v2 ? 1 : 0,
        ];

        if (! $this->accountId) {
            $data['creator'] = auth()->id() ?? 1;
            $data['max_usage'] = $group->group_volume * 1073741824;
            $data['expire_type'] = $group->expire_type;
        }

        $account = Accounts::updateOrCreate(['id' => $this->accountId], $data);
        \App\Services\ActivityLogger::log($account->id, $this->accountId ? 'اکانت توسط ادمین ویرایش شد.' : 'اکانت توسط ادمین ساخته شد.');
        $this->flash('success', $this->accountId ? 'اکانت ویرایش شد.' : 'اکانت جدید ساخته شد.');
        $this->resetForm();
    }

    /* ------------------------------------------------------------------ */
    /* Render                                                              */
    /* ------------------------------------------------------------------ */

    public function render()
    {
        Gate::authorize('accounts.manage');

        $filters = AccountFilters::normalize($this->filters);
        $engine = app(AccountFilters::class);

        $this->perPage = $this->sanitizePerPage($this->perPage);
        $hasV2ray = Schema::hasTable('xui_clients');

        $relations = [
            'group:id,name,group_volume,expire_type,service_group',
            'creatorUser:id,name,role',
            'wgServer:id,name,server_location',
        ];

        if ($hasV2ray) {
            $relations[] = 'v2rayClient:id,account_id,xui_server_id';
            $relations[] = 'v2rayClient.server:id,name';
        }

        $query = $engine->apply(
            Accounts::query()->with($relations)->withCount('users'),
            $filters,
            $this->search
        );

        $engine->sort($query, $this->sort, $this->direction);
        $stats = app(AccountStats::class);
        $counts = $stats->summary($filters, $this->search);
        // The summary already counted the exact scope when no status is selected.
        $accounts = $query->paginate($this->perPage, total: $filters['status'] === '' ? $counts['total'] : null);
        $this->hydrateConnectionInfo($accounts);
        $cards = array_values(array_filter(
            $stats->cards($counts),
            fn (array $card) => ! in_array($card['key'], $this->hiddenCards, true)
        ));

        $order = array_values(array_intersect($this->columnOrder, array_keys(self::COLUMNS)));
        $order = array_merge($order, array_values(array_diff(array_keys(self::COLUMNS), $order)));

        // Closed drawers need neither their option lists nor their HTML.
        $needsCreators = $this->showFilters || $this->showBulkPanel;
        $creatorsCollection = $needsCreators || is_numeric($filters['agent']) ? User::query()
            ->when($needsCreators,
                fn ($q) => $q->where('is_active', 1)->whereIn('role', ['agent', 'sub_agent', 'admin', 'manager']),
                fn ($q) => $q->whereKey(is_numeric($filters['agent']) ? (int) $filters['agent'] : 0))
            ->orderBy('name')->get(['id', 'name', 'role']) : collect();

        $agentFilterOptions = ['none' => 'بدون نماینده', 'direct' => 'اکانت‌های مستقیم مدیر'];
        foreach (User::whereIn('role', ['agent', 'sub_agent', 'admin', 'manager'])
            ->orderBy('name')->get(['id', 'name', 'is_active']) as $agent) {
            $agentFilterOptions[(string) $agent->id] = $agent->name.' — #'.$agent->id
                .($agent->is_active ? '' : ' (غیرفعال)');
        }

        $hasNas = Schema::hasTable('nas');
        $serversCollection = $hasNas && ($this->showFilters || $filters['servers'] !== [])
            ? \App\Models\Nas::query()
                ->when($this->showFilters, fn ($q) => $q->where('is_enabled', 1), fn ($q) => $q->whereIn('id', $filters['servers']))
                ->orderBy('name')->get(['id', 'name', 'server_location'])
            : collect();

        // A value list counts every selected value: two protocols really are two filters.
        $activeFilterCount = collect(AccountFilters::active($filters))
            ->sum(fn ($value) => is_array($value) ? count($value) : 1);

        return view('livewire.admin.account-manager', [
            'accounts' => $accounts,
            'cards' => $cards,
            'counts' => $counts,
            'chips' => AccountFilters::chips(
                $filters,
                $serversCollection->pluck('name', 'id')->all(),
                $creatorsCollection->pluck('name', 'id')->all()
            ),
            'activeFilterCount' => (int) $activeFilterCount,
            'columns' => self::COLUMNS,
            'visibleColumns' => array_values(array_intersect($this->visibleColumns, array_keys(self::COLUMNS))),
            'columnOrder' => $order,
            'groups' => $this->showBulkPanel ? Group::where('is_enabled', 1)->orderBy('sort_order')->get(['id', 'name', 'service_group', 'group_volume', 'expire_type']) : collect(),
            'creators' => $creatorsCollection,
            'agentFilterOptions' => $agentFilterOptions,
            'servers' => $serversCollection,
            'locations' => $this->showFilters && $hasNas ? \App\Models\Nas::whereNotNull('server_location')->distinct()->orderBy('server_location')->pluck('server_location') : collect(),
            'savedViews' => $this->showSavedViews && Schema::hasTable('account_saved_views')
                ? AccountSavedView::where('user_id', auth()->id())->orderByDesc('is_default')->orderBy('name')->get()
                : collect(),
            'history' => $this->showHistory && Schema::hasTable('account_bulk_operations')
                ? AccountBulkOperation::with('creator:id,name')->latest('id')->take(15)->get()
                : collect(),
            'bulkTypes' => AccountBulkOperation::TYPES,
            'selectionCount' => $this->selectAllFiltered ? max(0, $accounts->total() - count($this->excludedIds)) : count($this->selectedIds),
            'filteredTotal' => $accounts->total(),
            'customerResults' => $this->customerResults(),
            'selectedCustomerLabel' => $this->selectedCustomerLabel,
            'hasV2ray' => $hasV2ray,
            'pageIds' => $accounts->pluck('id')->map(fn ($id) => (string) $id)->all(),
            'pageAllSelected' => $accounts->count() > 0 && ($this->selectAllFiltered
                ? count(array_intersect($accounts->pluck('id')->map(fn ($id) => (string) $id)->all(), $this->excludedIds)) === 0
                : count(array_intersect($accounts->pluck('id')->map(fn ($id) => (string) $id)->all(), $this->selectedIds)) === $accounts->count()),
        ]);
    }

    /* ------------------------------------------------------------------ */
    /* Helpers                                                             */
    /* ------------------------------------------------------------------ */

    private function pageIds(): array
    {
        $page = $this->getPage() ?: 1;
        $query = app(AccountFilters::class)->apply(
            Accounts::query(),
            AccountFilters::normalize($this->filters),
            $this->search
        );
        app(AccountFilters::class)->sort($query, $this->sort, $this->direction);

        return $query->forPage((int) $page, $this->perPage)->pluck('accounts.id')->map(fn ($id) => (string) $id)->all();
    }

    private function filteredCount(): int
    {
        return app(AccountFilters::class)
            ->apply(Accounts::query(), AccountFilters::normalize($this->filters), $this->search)
            ->count();
    }

    public function statusLabel(Accounts $account): string
    {
        return AccountFilters::statusLabel($account);
    }

    private function hydrateConnectionInfo($accounts): void
    {
        foreach ($accounts as $account) {
            $account->setAttribute('is_online_raw', (int) ($account->getAttributes()['is_online'] ?? 0));
        }

        $needsLastSeen = in_array('last_seen', $this->visibleColumns, true);
        $expanded = $accounts->firstWhere('id', $this->expandedRow);
        if ((! $needsLastSeen && ! $expanded) || $accounts->isEmpty() || ! Schema::hasTable('radacct')) {
            return;
        }

        // The live-session count is only displayed in the expanded row.
        if ($expanded) {
            $expanded->setAttribute('live_sessions', DB::table('radacct')
                ->where('username', $expanded->username)->whereNull('acctstoptime')->count());
        }

        if ($needsLastSeen) {
            $lastSeen = DB::table('radacct')
                ->whereIn('username', $accounts->pluck('username')->filter()->all())
                ->groupBy('username')
                ->select('username', DB::raw('MAX(' . AccountFilters::sessionTimestampSql() . ') as seen'))
                ->pluck('seen', 'username');

            foreach ($accounts as $account) {
                $account->setAttribute('last_seen', $lastSeen[$account->username] ?? null);
            }
        }
    }

    /** @return array<int, string> id => "name — phone" for the bulk customer picker. */
    private function customerResults(): array
    {
        $term = trim($this->customerSearch);

        if (mb_strlen($term) < 2) {
            return [];
        }

        $like = '%' . $term . '%';

        return User::query()
            ->where('role', 'customer')
            ->where(function ($query) use ($like) {
                $query->where('name', 'like', $like)
                    ->orWhere('phone', 'like', $like)
                    ->orWhere('phonenumber', 'like', $like)
                    ->orWhere('email', 'like', $like);
            })
            ->orderBy('name')
            ->limit(10)
            ->get(['id', 'name', 'phone', 'phonenumber'])
            ->mapWithKeys(fn (User $user) => [
                $user->id => trim($user->name . (($user->phone ?: $user->phonenumber) ? ' — ' . ($user->phone ?: $user->phonenumber) : '')),
            ])
            ->all();
    }

    private function defaultColumns(): array
    {
        $columns = [];
        foreach (self::COLUMNS as $key => $definition) {
            if ($definition['default']) {
                $columns[] = $key;
            }
        }

        return $columns;
    }

    private function loadTableSettings(): void
    {
        $settings = Schema::hasTable('account_table_settings')
            ? AccountTableSetting::where('user_id', auth()->id())->first()
            : null;
        $this->columnOrder = $settings && is_array($settings->column_order) && $settings->column_order !== []
            ? $this->sanitizeOrder($settings->column_order)
            : array_keys(self::COLUMNS);

        $this->visibleColumns = $settings && is_array($settings->columns) && $settings->columns !== []
            ? array_values(array_intersect($settings->columns, array_keys(self::COLUMNS)))
            : $this->defaultColumns();

        if ($this->visibleColumns === []) {
            $this->visibleColumns = $this->defaultColumns();
        }

        $this->hiddenCards = $settings && is_array($settings->cards) ? array_values($settings->cards) : [];

        if ($settings && (int) $settings->per_page > 0) {
            $this->perPage = $this->sanitizePerPage($settings->per_page);
        }
    }

    private function sanitizeOrder(array $order): array
    {
        $clean = array_values(array_intersect(array_map('strval', $order), array_keys(self::COLUMNS)));

        return array_merge($clean, array_values(array_diff(array_keys(self::COLUMNS), $clean)));
    }

    private function sanitizePerPage($value): int
    {
        $value = (int) $value;

        return in_array($value, [10, 25, 50, 100, 200], true) ? $value : 25;
    }

    private function saveTableSettings(): void
    {
        if (! Schema::hasTable('account_table_settings')) {
            return;
        }

        AccountTableSetting::updateOrCreate(
            ['user_id' => auth()->id()],
            [
                'columns' => array_values($this->visibleColumns),
                'column_order' => array_values($this->columnOrder),
                'per_page' => $this->sanitizePerPage($this->perPage),
                'cards' => array_values($this->hiddenCards),
            ]
        );
    }

    private function flash(string $type, string $message): void
    {
        $this->flashType = $type;
        $this->flashMessage = $message;
    }

    public function dismissFlash(): void
    {
        $this->flashType = '';
        $this->flashMessage = '';
    }
}
