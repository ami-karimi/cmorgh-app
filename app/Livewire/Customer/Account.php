<?php

namespace App\Livewire\Customer;

use App\Models\Financial;
use App\Models\StoreOrder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts.customer')]
#[Title('حساب کاربری من')]
class Account extends Component
{
    public string $current_password = '';
    public string $password = '';
    public string $password_confirmation = '';

    public function boot(): void
    {
        abort_unless(auth()->check() && auth()->user()->role === 'customer', 403);
    }

    public function updatePassword(): void
    {
        $this->validate([
            'current_password' => 'required|string',
            'password' => 'required|string|min:8|confirmed',
        ], [
            'current_password.required' => 'رمز عبور فعلی را وارد کنید.',
            'password.required' => 'رمز عبور جدید را وارد کنید.',
            'password.min' => 'رمز عبور جدید باید حداقل ۸ کاراکتر باشد.',
            'password.confirmed' => 'تکرار رمز عبور جدید مطابقت ندارد.',
        ]);

        $key = 'customer-password-change:' . auth()->id();

        if (RateLimiter::tooManyAttempts($key, 5)) {
            $this->addError('current_password', 'تلاش‌های ناموفق زیاد است؛ چند دقیقه بعد دوباره تلاش کنید.');
            return;
        }

        if (! Hash::check($this->current_password, (string) auth()->user()->password)) {
            RateLimiter::hit($key, 300);
            $this->addError('current_password', 'رمز عبور فعلی صحیح نیست.');
            return;
        }

        RateLimiter::clear($key);

        // The model's "hashed" cast takes care of hashing the new value.
        auth()->user()->update(['password' => $this->password]);

        $this->reset(['current_password', 'password', 'password_confirmation']);
        session()->flash('account_success', 'رمز عبور شما با موفقیت تغییر کرد.');
    }

    public function render()
    {
        $user = auth()->user();

        return view('livewire.customer.account', [
            'user' => $user,
            'balance' => (int) $user->balance,
            'ordersCount' => StoreOrder::where('user_id', $user->id)->count(),
            'transactionsCount' => Financial::where('for', $user->id)->count(),
        ]);
    }
}
