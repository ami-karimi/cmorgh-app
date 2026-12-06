<?php

namespace App\Livewire\Agent;

use Livewire\Component;
use Livewire\WithPagination;
use Livewire\Attributes\Title;
use Livewire\Attributes\Layout;
use App\Models\User;
use App\Models\AuditLog;
use App\Models\Financial;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;

#[Title('پرونده جامع مشتری و سرویس‌ها | پنل نمایندگی')]
#[Layout('layouts.agent')]
class UserDetails extends Component
{
    use WithPagination;

    public User $customer;
    public $creatorName;

    // متغیرهای ویرایش پروفایل
    public $isEditModalOpen = false;
    public $editName, $editPhone, $editEmail, $editPassword, $editRole;

    // متغیرهای بخش مالی
    public $newPrice, $newDescription, $newType = 'plus';
    public $isTrxModalOpen = false;

    // فیلترهای تراکنش
    public $transactionFilter = 'all';
    public $transactionSearch = '';

    public function mount($id)
    {
        $currentAgentId = Auth::id();

        $subAgentIds = User::where('creator', $currentAgentId)->pluck('id')->toArray();
        $allowedCreators = array_merge([$currentAgentId], $subAgentIds);

        $this->customer = User::with('vpnAccounts.group')
            ->whereIn('creator', $allowedCreators)
            ->findOrFail($id);

        if ($this->customer->creator == $currentAgentId) {
            $this->creatorName = 'شما (پروفایل شخصی نماینده)';
        } else {
            $creatorUser = User::find($this->customer->creator);
            $this->creatorName = $creatorUser ? $creatorUser->name . ' (زیرنماینده)' : 'نامشخص';
        }
    }

    public function updatedTransactionFilter()
    {
        $this->resetPage();
    }

    public function updatedTransactionSearch()
    {
        $this->resetPage();
    }

    public function openEditModal()
    {
        $this->editName = $this->customer->name;
        $this->editPhone = $this->customer->phone;
        $this->editEmail = $this->customer->email;
        $this->editRole = $this->customer->role;
        $this->editPassword = '';

        $this->resetValidation();
        $this->isEditModalOpen = true;
    }

    public function updateProfile()
    {
        $this->validate([
            'editName' => 'required|string|max:255',
            'editPhone' => 'nullable|string|max:20',
            'editEmail' => 'nullable|email|max:255',
            'editRole' => 'required|in:customer,sub_agent',
            'editPassword' => 'nullable|min:6',
        ]);

        $this->customer->name = $this->editName;
        $this->customer->phone = $this->editPhone;
        $this->customer->email = $this->editEmail;
        $this->customer->role = $this->editRole;

        if (!empty($this->editPassword)) {
            $this->customer->password = Hash::make($this->editPassword);
        }

        $this->customer->save();
        $this->isEditModalOpen = false;
        session()->flash('profile_msg', 'مشخصات کاربر با موفقیت بروزرسانی شد.');
    }

    public function toggleUserStatus()
    {
        $this->customer->is_active = $this->customer->is_active == 1 ? 0 : 1;
        $this->customer->save();
        session()->flash('profile_msg', 'وضعیت دسترسی کاربر تغییر کرد.');
    }

    public function openTrxModal()
    {
        $this->reset(['newPrice', 'newDescription', 'newType']);
        $this->resetValidation();
        $this->isTrxModalOpen = true;
    }

    public function addTransaction()
    {
        $this->validate([
            'newPrice' => 'required|integer|min:1|max:1000000000',
            'newType' => 'required|in:plus,minus',
            'newDescription' => 'required|string|max:255',
        ]);

        // بررسی کسر بیش از موجودی
        if ($this->newType === 'minus') {
            $balance = $this->getBalance();
            if ($this->newPrice > $balance) {
                $this->addError('newPrice', 'مبلغ برداشت بیشتر از موجودی فعلی است.');
                return;
            }
        }

        try {
            DB::transaction(function () {
                $me = User::lockForUpdate()->findOrFail(Auth::id());
                $target = User::lockForUpdate()->findOrFail($this->customer->id);
                $amount = (int) $this->newPrice;

                if ($this->newType === 'plus') {
                    // Manual credit/allowance; do not debit the upline agent here.
                    Financial::create(['creator' => $me->id, 'for' => $target->id, 'type' => 'plus', 'price' => $amount, 'description' => $this->newDescription, 'approved' => 1, 'entry_kind' => 'wallet_adjustment']);
                } else {
                    if (Financial::lockedBalance($target->id) < $amount) {
                        throw new \RuntimeException('موجودی کیف پول کاربر برای این کسر کافی نیست.');
                    }
                    Financial::create(['creator' => $me->id, 'for' => $target->id, 'type' => 'minus', 'price' => $amount, 'description' => $this->newDescription, 'approved' => 1, 'entry_kind' => 'wallet_adjustment']);
                }

                AuditLog::create([
                    'user_id' => $me->id,
                    'action' => 'agent_wallet_transfer',
                    'entity' => 'financial',
                    'entity_id' => $target->id,
                    'new_value' => ['type' => $this->newType, 'amount' => $amount],
                ]);
            });
        } catch (\Throwable $e) {
            $this->addError('newPrice', $e->getMessage());
            return;
        }

        $this->isTrxModalOpen = false;
        session()->flash('trx_msg', 'تراکنش مالی با موفقیت ثبت شد.');
    }

    private function getBalance()
    {
        // Keep the same definition as User::balance so screens agree.
        return (int) $this->customer->balance;
    }

    public function render()
    {
        $query = Financial::where('for', $this->customer->id);

        // فیلتر نوع
        if ($this->transactionFilter === 'plus') {
            $query->whereIn('type', ['plus', 'plus_amn']);
        } elseif ($this->transactionFilter === 'minus') {
            $query->whereIn('type', ['minus', 'minus_amn']);
        }

        // جستجو در شرح
        if (!empty($this->transactionSearch)) {
            $query->where('description', 'like', '%' . $this->transactionSearch . '%');
        }

        $transactions = $query->latest()->paginate(10);

        $balance = $this->getBalance();

        return view('livewire.agent.user-details', [
            'balance' => $balance,
            'transactions' => $transactions,
        ]);
    }
}
