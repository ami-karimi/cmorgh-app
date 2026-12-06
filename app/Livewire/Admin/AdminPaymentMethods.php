<?php

namespace App\Livewire\Admin;

use Livewire\Component;
use Illuminate\Support\Facades\DB;
use App\Models\AuditLog;
use Illuminate\Support\Facades\Auth;
use App\Models\User;

class AdminPaymentMethods extends Component
{
    public $isModalOpen = false;
    public $methodId = null;

    // فیلد نوع روش پرداخت
    public $type = 'card'; // card (تومانی), crypto (ارزی/کریپتو), custom (سایر)
    public $bank_name, $account_name, $card_number, $sheba_number, $account_number;

    public function boot(): void { abort_unless(auth()->check() && in_array(auth()->user()->role, ['admin','manager'], true), 403); }
    public $is_show = true;

    public function openModal($id = null)
    {
        $this->resetValidation();
        if ($id) {
            $method = DB::table('agent_bank_accounts')->where('id', $id)->first();
            $this->methodId = $method->id;
            $this->type = $method->type ?? (str_contains(strtolower($method->bank_name ?? ''), 'crypto') ? 'crypto' : 'card');
            $this->bank_name = $method->bank_name ?? '';
            $this->account_name = $method->account_name;
            $this->card_number = $method->card_number;
            $this->sheba_number = $method->sheba_number ?? '';
            $this->account_number = $method->account_number ?? '';
            $this->is_show = isset($method->is_show) ? (bool)$method->is_show : true;
        } else {
            $this->reset(['methodId', 'bank_name', 'account_name', 'card_number', 'sheba_number', 'account_number']);
            $this->type = 'card';
            $this->is_show = true;
        }
        $this->isModalOpen = true;
    }

    public function toggleShow($id)
    {
        $method = DB::table('agent_bank_accounts')->where('id', $id)->first();
        if ($method) {
            $currentStatus = isset($method->is_show) ? $method->is_show : 1;
            DB::table('agent_bank_accounts')->where('id', $id)->update([
                'is_show' => $currentStatus ? 0 : 1,
                'updated_at' => now()
            ]);
            session()->flash('success', 'وضعیت نمایش روش پرداخت تغییر کرد.');
        }
    }

    public function save()
    {
        if ($this->type === 'card') {
            $this->validate([
                'account_name' => 'required|string|max:255',
                'card_number'  => 'required|string|max:30',
                'bank_name'    => 'nullable|string|max:255',
                'sheba_number' => 'nullable|string|max:50',
                'account_number' => 'nullable|regex:/^[0-9.-]{1,50}$/',
            ], [
                'account_name.required' => 'نام صاحب حساب الزامی است.',
                'card_number.required'  => 'شماره کارت الزامی است.',
            ]);
        } else {
            // اعتبارسنجی برای پرداخت ارزی / کریپتو
            $this->validate([
                'account_name' => 'required|string|max:255', // نام ارز / شبکه مثلا Tether (TRC20)
                'card_number'  => 'required|string|max:255', // آدرس ولت
            ], [
                'account_name.required' => 'عنوان ارز / شبکه (مثلاً تتر TRC20) الزامی است.',
                'card_number.required'  => 'آدرس کیف‌پول (Wallet Address) الزامی است.',
            ]);
        }

        $data = [
            'user_id'      => $this->methodId ? DB::table('agent_bank_accounts')->where('id',$this->methodId)->value('user_id') : Auth::id(), // Preserve the bank-account owner on edits.
            'type'         => $this->type,
            'bank_name'    => $this->type === 'crypto' ? ($this->bank_name ?: 'کیف پول ارزی') : $this->bank_name,
            'account_name' => $this->account_name,
            'card_number'  => $this->card_number,
            'sheba_number' => $this->sheba_number,
            'account_number' => $this->type === 'card' ? ($this->account_number ?: null) : null,
            'is_show'      => $this->is_show ? 1 : 0,
            'updated_at'   => now()
        ];

        if ($this->methodId) {
            DB::table('agent_bank_accounts')->where('id', $this->methodId)->update($data);
            $id = $this->methodId;
        } else {
            $data['created_at'] = now();
            $id = DB::table('agent_bank_accounts')->insertGetId($data);
        }

        AuditLog::create([
            'user_id' => Auth::id(),
            'action' => $this->methodId ? 'update_payment_method' : 'create_payment_method',
            'entity' => 'agent_bank_account',
            'entity_id' => $id,
            'new_value' => ['type' => $this->type, 'card_number' => $this->card_number, 'account_number' => $this->account_number],
            'ip' => request()->ip(),
        ]);

        $this->isModalOpen = false;
        session()->flash('success', 'روش پرداخت با موفقیت ثبت/ویرایش شد.');
    }

    public function delete($id)
    {
        $method = DB::table('agent_bank_accounts')->where('id', $id)->first();
        AuditLog::create([
            'user_id' => Auth::id(),
            'action' => 'delete_payment_method',
            'entity' => 'agent_bank_account',
            'entity_id' => $id,
            'old_value' => $method ? (array) $method : [],
            'ip' => request()->ip(),
        ]);
        DB::table('agent_bank_accounts')->where('id', $id)->delete();
        session()->flash('success', 'روش پرداخت حذف شد.');
    }

    public function render()
    {
        $methods = DB::table('agent_bank_accounts')
            ->latest('id')
            ->get()
            ->map(function ($method) {
                // دریافت مشخصات ایجادکننده
                $creator = User::find($method->user_id);
                $method->creator_name = $creator ? $creator->name : 'مدیر کل';
                return $method;
            });

        return view('livewire.admin.admin-payment-methods', compact('methods'))
            ->layout('layouts.admin')->title('مدیریت شیوه‌های پرداخت');
    }
}
