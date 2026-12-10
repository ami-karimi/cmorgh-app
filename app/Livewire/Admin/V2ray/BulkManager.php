<?php

namespace App\Livewire\Admin\V2ray;

use App\Jobs\RunXuiBulkOperation;
use App\Models\Group;
use App\Models\User;
use App\Modules\V2ray\Models\XuiBulkItem;
use App\Modules\V2ray\Models\XuiBulkOperation;
use App\Modules\V2ray\Models\XuiInbound;
use App\Modules\V2ray\Models\XuiServer;
use App\Modules\V2ray\Services\BulkService;
use App\Modules\V2ray\Support\Units;
use Carbon\Carbon;
use Illuminate\Support\Facades\Gate;
use InvalidArgumentException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;
use Morilog\Jalali\Jalalian;

#[Title('عملیات گروهی V2Ray | همراه سیمرغ')]
#[Layout('layouts.admin')]
class BulkManager extends Component
{
    use WithPagination;

    public $type = XuiBulkOperation::TYPE_ADD_DAYS;

    public $amount = 30;

    public $statusFilter = 'all';

    public $server_id = '';

    public $inbound_id = '';

    public $group_id = '';

    public $creator_id = '';

    public $expiry_from = '';

    public $expiry_to = '';

    public $usage_min = '';

    public $usage_max = '';

    public array $previewRows = [];

    public int $previewCount = 0;

    public int $previewErrorCount = 0;

    public ?string $previewedAt = null;

    public ?string $previewSignature = null;

    public bool $confirmed = false;

    public ?int $selectedOperationId = null;

    public function mount(): void
    {
        Gate::authorize('v2ray.bulk.run');
    }

    public function updated(string $property): void
    {
        if (! in_array($property, [
            'type',
            'statusFilter',
            'server_id',
            'inbound_id',
            'group_id',
            'creator_id',
            'expiry_from',
            'expiry_to',
            'usage_min',
            'usage_max',
        ], true)) {
            return;
        }

        if ($property === 'type') {
            if (! in_array($this->type, XuiBulkOperation::AMOUNT_TYPES, true)) {
                $this->amount = 0;
            } elseif ((int) $this->amount <= 0) {
                $this->amount = in_array($this->type, [
                    XuiBulkOperation::TYPE_ADD_DAYS,
                    XuiBulkOperation::TYPE_SUB_DAYS,
                    XuiBulkOperation::TYPE_SET_EXPIRY,
                ], true) ? 30 : 1;
            }
        }

        if ($property === 'server_id') {
            $this->inbound_id = '';
        }

        $this->resetPreview();
    }

    protected function rules(): array
    {
        $days = in_array($this->type, [
            XuiBulkOperation::TYPE_ADD_DAYS,
            XuiBulkOperation::TYPE_SUB_DAYS,
            XuiBulkOperation::TYPE_SET_EXPIRY,
        ], true);

        $requiresAmount = in_array($this->type, XuiBulkOperation::AMOUNT_TYPES, true);

        return [
            'type' => 'required|in:' . implode(',', array_keys(XuiBulkOperation::TYPES)),
            'amount' => $requiresAmount
                ? 'required|integer|min:1|max:' . ($days ? BulkService::DAYS_MAX : BulkService::GB_MAX)
                : 'nullable|integer|min:0',
            'statusFilter' => 'required|in:all,active,expired,suspended',
            'server_id' => 'nullable|integer|exists:xui_servers,id',
            'inbound_id' => 'nullable|integer|exists:xui_inbounds,id',
            'group_id' => 'nullable|integer|exists:groups,id',
            'creator_id' => 'nullable|integer|exists:users,id',
            'expiry_from' => 'nullable|date',
            'expiry_to' => 'nullable|date',
            'usage_min' => 'nullable|numeric|min:0',
            'usage_max' => 'nullable|numeric|min:0',
        ];
    }

    public function preview(): void
    {
        Gate::authorize('v2ray.bulk.run');
        $this->validate();

        try {
            $result = app(BulkService::class)->preview($this->filters(), (string) $this->type, $this->amountValue());
        } catch (InvalidArgumentException $e) {
            $this->addError('amount', $e->getMessage());

            return;
        }

        $this->previewRows = $result['rows'];
        $this->previewCount = $result['count'];
        $this->previewErrorCount = $result['error_count'];
        $this->previewedAt = now()->format('H:i:s');
        $this->previewSignature = $this->signature();
        $this->confirmed = false;

        $message = $result['count'] === 0
            ? 'هیچ سرویسی با این فیلترها پیدا نشد.'
            : 'پیش‌نمایش آماده است: ' . number_format($result['count']) . ' سرویس هدف.';

        $this->dispatch('toast', type: $result['count'] === 0 ? 'error' : 'success', message: $message);
    }

    public function createAndRun(): void
    {
        Gate::authorize('v2ray.bulk.run');
        $this->validate();

        if (! $this->confirmed) {
            $this->addError('confirmed', 'برای اجرای عملیات گروهی باید تأیید صریح را فعال کنید.');

            return;
        }

        if ($this->previewCount <= 0 || $this->previewSignature === null) {
            $this->dispatch('toast', type: 'error', message: 'ابتدا پیش‌نمایش بگیرید؛ بدون پیش‌نمایش اجرا مجاز نیست.');

            return;
        }

        if ($this->previewSignature !== $this->signature()) {
            $this->resetPreview();
            $this->dispatch('toast', type: 'error', message: 'فیلترها پس از پیش‌نمایش تغییر کرده‌اند؛ دوباره پیش‌نمایش بگیرید.');

            return;
        }

        try {
            $operation = app(BulkService::class)->create(
                $this->filters(),
                (string) $this->type,
                $this->amountValue(),
                auth()->id()
            );
        } catch (InvalidArgumentException $e) {
            $this->addError('amount', $e->getMessage());

            return;
        }

        RunXuiBulkOperation::dispatch($operation->id);

        $this->dispatch('toast', type: 'success', message: 'عملیات #' . $operation->id . ' برای ' . number_format($operation->previewed_count) . ' سرویس ثبت و به صف اجرا سپرده شد.');

        $this->resetPreview();
        $this->resetPage('operationsPage');
    }

    public function retryFailed(int $id): void
    {
        Gate::authorize('v2ray.bulk.run');

        $operation = XuiBulkOperation::findOrFail($id);

        if ((int) $operation->failed === 0) {
            $this->dispatch('toast', type: 'error', message: 'این عملیات مورد ناموفقی برای تلاش دوباره ندارد.');

            return;
        }

        $result = app(BulkService::class)->retryFailed($operation);

        $this->dispatch(
            'toast',
            type: $result['failed'] > 0 ? 'error' : 'success',
            message: 'تلاش دوباره انجام شد: ' . number_format((int) $result['succeeded']) . ' موفق، ' . number_format((int) $result['failed']) . ' ناموفق.'
        );

        $this->selectedOperationId = $id;
        $this->resetPage('itemsPage');
    }

    public function viewResults(int $id): void
    {
        Gate::authorize('v2ray.bulk.run');

        $this->selectedOperationId = $id;
        $this->resetPage('itemsPage');
    }

    public function closeResults(): void
    {
        Gate::authorize('v2ray.bulk.run');
        $this->selectedOperationId = null;
    }

    public function formatBytes(int $bytes): string
    {
        return Units::formatBytes($bytes);
    }

    public function formatDate(?string $iso): string
    {
        if ($iso === null || $iso === '') {
            return '—';
        }

        try {
            return Jalalian::fromCarbon(Carbon::parse($iso))->format('Y/m/d H:i');
        } catch (\Throwable) {
            return '—';
        }
    }

    public function amountValue(): int
    {
        return in_array($this->type, XuiBulkOperation::AMOUNT_TYPES, true)
            ? max(0, (int) $this->amount)
            : 0;
    }

    /**
     * @return array<string,mixed>
     */
    private function filters(): array
    {
        return [
            'status' => $this->statusFilter,
            'server_id' => $this->server_id,
            'inbound_id' => $this->inbound_id,
            'group_id' => $this->group_id,
            'creator_id' => $this->creator_id,
            'expiry_from' => $this->expiry_from,
            'expiry_to' => $this->expiry_to,
            'usage_min' => $this->usage_min,
            'usage_max' => $this->usage_max,
        ];
    }

    private function signature(): string
    {
        return md5(json_encode([
            $this->filters(),
            (string) $this->type,
            $this->amountValue(),
        ]) ?: '');
    }

    private function resetPreview(): void
    {
        $this->previewRows = [];
        $this->previewCount = 0;
        $this->previewErrorCount = 0;
        $this->previewedAt = null;
        $this->previewSignature = null;
        $this->confirmed = false;
    }

    public function render()
    {
        $operations = XuiBulkOperation::query()
            ->with('creator')
            ->orderByDesc('id')
            ->paginate(10, ['*'], 'operationsPage');

        $selectedOperation = $this->selectedOperationId
            ? XuiBulkOperation::find($this->selectedOperationId)
            : null;

        $items = null;
        if ($selectedOperation) {
            $items = XuiBulkItem::query()
                ->with('account')
                ->where('bulk_id', $selectedOperation->id)
                ->orderByRaw("CASE WHEN status = 'failed' THEN 0 WHEN status = 'pending' THEN 1 ELSE 2 END")
                ->orderBy('id')
                ->paginate(20, ['*'], 'itemsPage');
        }

        $servers = XuiServer::query()
            ->orderBy('name')
            ->get(['id', 'name']);

        $inbounds = XuiInbound::query()
            ->when($this->server_id !== '', fn ($q) => $q->where('xui_server_id', (int) $this->server_id))
            ->orderBy('remark')
            ->get(['id', 'remark', 'remote_id', 'xui_server_id']);

        $groups = Group::query()
            ->forServiceGroup('v2ray')
            ->orderBy('name')
            ->get(['id', 'name']);

        $creators = User::query()
            ->whereIn('role', ['admin', 'manager', 'agent', 'sub_agent'])
            ->orderBy('name')
            ->limit(200)
            ->get(['id', 'name', 'role']);

        return view('livewire.admin.v2ray.bulk-manager', [
            'operations' => $operations,
            'selectedOperation' => $selectedOperation,
            'items' => $items,
            'servers' => $servers,
            'inbounds' => $inbounds,
            'groups' => $groups,
            'creators' => $creators,
            'types' => XuiBulkOperation::TYPES,
        ]);
    }
}
