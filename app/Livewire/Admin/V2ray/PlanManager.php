<?php

namespace App\Livewire\Admin\V2ray;

use App\Models\Group;
use App\Modules\V2ray\Models\XuiGroupInbound;
use App\Modules\V2ray\Models\XuiGroupSetting;
use App\Modules\V2ray\Models\XuiInbound;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Title('پلن‌های V2Ray | همراه سیمرغ')]
#[Layout('layouts.admin')]
class PlanManager extends Component
{
    public $editingId = null;

    public $isFormOpen = false;

    public $protocol = 'vless';

    public $flow = '';

    public $limit_ip = 0;

    public $allow_renew = true;

    public $allow_user_server_choice = false;

    public $strategy = 'priority';

    public $note = '';

    public array $selectedInbounds = [];

    public function mount(): void
    {
        Gate::authorize('v2ray.plans.manage');
    }

    public function edit(int $groupId): void
    {
        $group = Group::findOrFail($groupId);
        $settings = XuiGroupSetting::firstOrNew(['group_id' => $group->id]);

        $this->editingId = $group->id;
        $this->protocol = (string) ($settings->protocol ?: 'vless');
        $this->flow = (string) ($settings->flow ?? '');
        $this->limit_ip = (int) ($settings->limit_ip ?? 0);
        $this->allow_renew = (bool) ($settings->allow_renew ?? true);
        $this->allow_user_server_choice = (bool) ($settings->allow_user_server_choice ?? false);
        $this->strategy = (string) ($settings->strategy ?: 'priority');
        $this->note = (string) ($settings->note ?? '');
        $this->selectedInbounds = XuiGroupInbound::where('group_id', $group->id)
            ->orderBy('priority')
            ->pluck('xui_inbound_id')
            ->map(fn ($id) => (int) $id)
            ->all();
        $this->isFormOpen = true;
        $this->resetValidation();
    }

    protected function rules(): array
    {
        return [
            'protocol' => 'required|in:vless,vmess,trojan,ss',
            'flow' => 'nullable|in:,xtls-rprx-vision',
            'limit_ip' => 'integer|min:0|max:100',
            'allow_renew' => 'boolean',
            'allow_user_server_choice' => 'boolean',
            'strategy' => 'required|in:priority,least_loaded,random',
            'note' => 'nullable|string|max:2000',
            'selectedInbounds' => 'array',
            'selectedInbounds.*' => 'integer|exists:xui_inbounds,id',
        ];
    }

    public function save(): void
    {
        Gate::authorize('v2ray.plans.manage');
        $this->validate();

        if (! $this->editingId) {
            return;
        }

        XuiGroupSetting::updateOrCreate(
            ['group_id' => $this->editingId],
            [
                'protocol' => $this->protocol,
                'flow' => $this->flow !== '' ? $this->flow : null,
                'limit_ip' => max(0, (int) $this->limit_ip),
                'allow_renew' => (bool) $this->allow_renew,
                'allow_user_server_choice' => (bool) $this->allow_user_server_choice,
                'strategy' => $this->strategy,
                'note' => $this->note !== '' ? $this->note : null,
            ]
        );

        XuiGroupInbound::where('group_id', $this->editingId)->delete();
        $priority = 1;
        foreach (array_values(array_unique(array_map('intval', $this->selectedInbounds))) as $inboundId) {
            XuiGroupInbound::create([
                'group_id' => $this->editingId,
                'xui_inbound_id' => $inboundId,
                'priority' => $priority++,
            ]);
        }

        $this->isFormOpen = false;
        $this->dispatch('toast', type: 'success', message: 'تنظیمات فنی پلن ذخیره شد.');

        if (count($this->selectedInbounds) === 0) {
            $this->dispatch('toast', type: 'error', message: 'این پلن هیچ Inboundی ندارد و فعلاً قابل فروش نیست.');
        }
    }

    public function render()
    {
        $plans = Group::query()
            ->where('service_group', 'v2ray')
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();

        $settings = XuiGroupSetting::whereIn('group_id', $plans->pluck('id'))->get()->keyBy('group_id');
        $mappings = XuiGroupInbound::whereIn('group_id', $plans->pluck('id'))->get()->groupBy('group_id');

        $allInbounds = XuiInbound::with('server')->get()->keyBy('id');

        $inbounds = $allInbounds
            ->filter(fn (XuiInbound $inbound) => $inbound->enable)
            ->sortBy([['xui_server_id', 'asc'], ['remark', 'asc']])
            ->groupBy(fn (XuiInbound $inbound) => $inbound->server?->name ?? 'بدون سرور');

        // A plan is sellable only when it is enabled and at least one of its
        // mapped inbounds is usable on an enabled, saleable server.
        $readiness = $plans->mapWithKeys(function (Group $plan) use ($mappings, $allInbounds) {
            $ids = ($mappings->get($plan->id) ?? collect())->pluck('xui_inbound_id');

            $valid = $ids->filter(function ($id) use ($allInbounds) {
                $inbound = $allInbounds->get($id);

                return $inbound
                    && $inbound->enable
                    && $inbound->is_saleable
                    && $inbound->server?->is_enabled
                    && $inbound->server?->is_saleable;
            })->count();

            return [$plan->id => [
                'mapped' => $ids->count(),
                'valid' => $valid,
                'ready' => (bool) $plan->is_enabled && $valid > 0,
                'disabled' => ! (bool) $plan->is_enabled,
            ]];
        });

        $editingGroup = $this->editingId ? $plans->firstWhere('id', $this->editingId) : null;

        return view('livewire.admin.v2ray.plan-manager', [
            'plans' => $plans,
            'settings' => $settings,
            'mappings' => $mappings,
            'inboundGroups' => $inbounds,
            'readiness' => $readiness,
            'editingGroup' => $editingGroup,
        ]);
    }
}
