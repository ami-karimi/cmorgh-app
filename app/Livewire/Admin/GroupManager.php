<?php
namespace App\Livewire\Admin;

use Livewire\Component;
use Livewire\WithPagination;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Title;
use Livewire\Attributes\Layout;
use App\Models\Group; // مدل جدول گروه ها
use App\Models\Charge; // برای لیست کردن رول‌های شارژ در دراپ‌داون
use App\Models\Accounts;

#[Title('مدیریت گروه‌ها و تعرفه‌ها | همراه سیمرغ')]
#[Layout('layouts.admin')]
class GroupManager extends Component
{
    use WithPagination;

    public $search = '';
    public $statusFilter = '';
    public $protocolFilter = '';
    public $planTypeFilter = '';
    public $accountFilter = '';
    public $viewMode = 'list';
    public $perPage = 25;

    public function updated($property)
    {
        if (in_array($property, ['search', 'statusFilter', 'protocolFilter', 'planTypeFilter', 'accountFilter', 'perPage'], true)) {
            $this->resetPage();
        }
    }

    public function resetFilters()
    {
        $this->reset(['search', 'statusFilter', 'protocolFilter', 'planTypeFilter', 'accountFilter']);
        $this->resetPage();
    }

    public $groupId = null;
    public $isFormOpen = false;

    // فیلدهای دیتابیس
    public $name, $charge_id;
    public $price = 0, $price_reseler = 0;
    public $group_type = 'expire', $group_volume = 0;
    public $service_group = 'l2tp_cisco';
    public $expire_type = 'days', $expire_value;
    public $multi_login = 200, $first_login = 1, $is_enabled = 1;

    public function resetForm()
    {
        $this->reset(['groupId', 'isFormOpen', 'name', 'charge_id', 'price', 'price_reseler',
            'group_type', 'group_volume', 'service_group', 'expire_type', 'expire_value',
            'multi_login', 'first_login', 'is_enabled']);
        $this->resetValidation();
        $this->group_type = 'expire';
        $this->service_group = 'l2tp_cisco';
        $this->expire_type = 'days';
        $this->multi_login = 200;
        $this->first_login = 1;
        $this->is_enabled = 1;
    }

    public function edit($id)
    {
        $group = Group::findOrFail($id);

        $this->groupId = $group->id;
        $this->name = $group->name;
        $this->charge_id = $group->charge_id;
        $this->price = $group->price;
        $this->price_reseler = $group->price_reseler;
        $this->group_type = $group->group_type;
        $this->service_group = $group->resolvedServiceGroup();
        $this->group_volume = $group->group_volume;
        $this->expire_type = $group->expire_type;
        $this->expire_value = $group->expire_value;
        $this->multi_login = $group->multi_login;
        $this->first_login = $group->first_login;
        $this->is_enabled = $group->is_enabled;

        $this->isFormOpen = true;
    }

    public function save()
    {
        $this->validate([
            'name' => 'required|string|max:255',
            'charge_id' => 'required|integer|exists:charge_lists,id',
            'price' => 'required|numeric|min:0',
            'price_reseler' => 'required|numeric|min:0',
            'group_volume' => 'required|numeric|min:0',
            'service_group' => 'required|in:wireguard,l2tp_cisco,openvpn,v2ray',
            'expire_value' => 'required|numeric|min:0',
        ]);

        $oldPrice = $this->groupId ? Group::find($this->groupId)?->only(['price', 'price_reseler']) : null;

        if ($this->groupId) {
            $existing = Group::find($this->groupId);
            $newProtocol = Group::normalizeServiceGroup($this->service_group);
            if ($existing && $existing->resolvedServiceGroup() !== $newProtocol
                && Accounts::where('group_id', $existing->id)->exists()) {
                $this->addError('service_group', 'این گروه روی سرویس‌های فعال استفاده شده است؛ برای تغییر پروتکل، گروه جدید بسازید و سرویس‌ها را از صفحه تمدید Migrate کنید.');
                return;
            }
        }

        $payload = [
            'name' => $this->name,
            'charge_id' => $this->charge_id,
            'price' => $this->price,
            'price_reseler' => $this->price_reseler,
            'group_type' => $this->group_type,
            'group_volume' => $this->group_volume,
            'expire_type' => $this->expire_type,
            'expire_value' => $this->expire_value,
            'multi_login' => $this->multi_login,
            'first_login' => $this->first_login ? 1 : 0,
            'is_enabled' => $this->is_enabled ? 1 : 0,
            // برای ردیف‌های جدید، مقدار sort_order را به صورت پیش‌فرض در آخر قرار می‌دهیم
            'sort_order' => $this->groupId ? Group::find($this->groupId)->sort_order : Group::max('sort_order') + 1,
        ];

        if (\Illuminate\Support\Facades\Schema::hasColumn('groups', 'service_group')) {
            $payload['service_group'] = \App\Models\Group::normalizeServiceGroup($this->service_group);
        }

        Group::updateOrCreate(['id' => $this->groupId], $payload);

        if ($oldPrice) {
            \App\Models\AuditLog::create([
                'user_id' => auth()->id(),
                'action' => 'update_group_price',
                'entity' => 'group',
                'entity_id' => $this->groupId,
                'old_value' => $oldPrice,
                'new_value' => ['price' => $this->price, 'price_reseler' => $this->price_reseler],
                'ip' => request()->ip(),
            ]);
        }

        session()->flash('message', $this->groupId ? 'گروه کاربری ویرایش شد.' : 'گروه جدید با موفقیت ایجاد شد.');
        $this->resetForm();
    }

    // متد اختصاصی برای دریافت اکشن Drag & Drop از فرانت‌اند
    public function updateOrder($orderedItems)
    {
        Gate::authorize('admin.access');
        if (! is_array($orderedItems)) {
            return;
        }
        $ids = collect($orderedItems)->sortBy('order')->pluck('value')->map(fn ($id) => (int) $id)->all();
        $visible = $this->groupsQuery()->paginate($this->pageSize())->pluck('id')->all();
        if (count($ids) !== count($visible) || count(array_unique($ids)) !== count($ids)
            || array_diff($ids, $visible)) {
            return;
        }
        DB::transaction(function () use ($ids) {
            $all = Group::orderBy('sort_order')->orderBy('id')->pluck('id')->all();
            $replacement = $ids;
            foreach ($all as $position => $id) {
                $orderedId = in_array($id, $ids, true) ? array_shift($replacement) : $id;
                Group::whereKey($orderedId)->update(['sort_order' => $position + 1]);
            }
        });
    }

    public function delete($id)
    {
        Gate::authorize('admin.access');
        $this->resetValidation('deleteGroup');
        $deleted = DB::transaction(function () use ($id) {
            $group = Group::lockForUpdate()->findOrFail($id);
            if ($group->accounts()->exists()) {
                $this->addError('deleteGroup', 'این پلن دارای اکانت است. ابتدا اکانت‌ها را به پلن دیگری منتقل کنید یا پلن را غیرفعال کنید.');
                return false;
            }
            foreach (['store_orders' => ['group_id'], 'renewal_operations' => ['from_group_id', 'to_group_id'],
                'accounts_back' => ['group_id'], 'users_last' => ['group_id']] as $table => $columns) {
                foreach ($columns as $column) {
                    if (DB::table($table)->where($column, $id)->exists()) {
                        $this->addError('deleteGroup', 'این پلن در سوابق سفارش یا سرویس استفاده شده است؛ برای حفظ سوابق، آن را غیرفعال کنید.');
                        return false;
                    }
                }
            }
            foreach (['agent_hidden_groups', 'agent_plan_prices', 'xui_group_inbounds', 'xui_group_settings'] as $table) {
                DB::table($table)->where('group_id', $id)->delete();
            }
            $group->delete();
            return true;
        });
        if ($deleted) {
            if ((string) $this->groupId === (string) $id) {
                $this->resetForm();
            }
            $this->resetPage();
            session()->flash('message', 'گروه با موفقیت حذف شد.');
        }
    }

    public function toggleStatus($id)
    {
        $group = Group::findOrFail($id);
        $group->is_enabled = !$group->is_enabled;
        $group->save();
    }

    private function pageSize(): int
    {
        return in_array((int) $this->perPage, [25, 50, 100], true) ? (int) $this->perPage : 25;
    }

    private function groupsQuery()
    {
        $query = Group::withCount('accounts');
        $search = trim((string) $this->search);
        if ($search !== '') {
            $query->where(function ($query) use ($search) {
                $query->where('name', 'like', '%'.$search.'%');
                $numeric = strtr($search, array_combine(preg_split('//u', '۰۱۲۳۴۵۶۷۸۹٠١٢٣٤٥٦٧٨٩', -1, PREG_SPLIT_NO_EMPTY), str_split('01234567890123456789')));
                if (ctype_digit($numeric)) {
                    $query->orWhere('id', $numeric);
                }
            });
        }
        if (in_array((string) $this->statusFilter, ['0', '1'], true)) {
            $query->where('is_enabled', $this->statusFilter);
        }
        if (in_array($this->protocolFilter, ['wireguard', 'l2tp_cisco', 'openvpn', 'v2ray'], true)) {
            $query->forServiceGroup($this->protocolFilter);
        }
        if (in_array($this->planTypeFilter, ['volume', 'unlimited'], true)) {
            $query->forPlanType($this->planTypeFilter);
        }
        if ($this->accountFilter === 'with') {
            $query->has('accounts');
        } elseif ($this->accountFilter === 'without') {
            $query->doesntHave('accounts');
        }
        return $query->orderBy('sort_order')->orderBy('id');
    }

    public function render()
    {
        $groups = $this->groupsQuery()->paginate($this->pageSize());
        $charges = Charge::where('status', 1)->get(); // فقط رول‌های فعال

        return view('livewire.admin.groups-list', compact('groups', 'charges'));
    }
}
