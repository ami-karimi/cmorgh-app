<?php
namespace App\Livewire\Auth;

use App\Utility\Functions;
use Livewire\Component;
use Livewire\Attributes\Title;
use Livewire\Attributes\Layout;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use App\Services\SmsService;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Support\Facades\RateLimiter;

#[Title('ورود یا ثبت‌نام | همراه سیمرغ')]
#[Layout('layouts.app')]
class Login extends Component
{
    public $step = 'check_identifier';

    public $identifier = '';
    public $loginType = 'phone';

    public $password = '';
    public $name = '';
    public $email = '';
    public $otp = '';
    public $remember = false;

    // متد اول: بررسی هوشمند ورودی (ایمیل یا شماره)
    public function checkIdentifier()
    {
        $this->validate([
            'identifier' => 'required'
        ], [
            'identifier.required' => 'شماره موبایل یا ایمیل خود را وارد کنید.'
        ]);

        // تشخیص ایمیل یا شماره تماس
        if (filter_var($this->identifier, FILTER_VALIDATE_EMAIL)) {
            $this->loginType = 'email';
            $existing = User::where('email', $this->identifier)->first();
        } else {
            $this->loginType = 'phone';

            if (!preg_match('/^(0|\+98|0098)?9\d{9}$/', $this->identifier)) {
                $this->addError('identifier', 'فرمت ایمیل یا شماره موبایل صحیح نیست.');
                return;
            }

            $formattedPhone = $this->normalizePhoneNumber($this->identifier);
            $existing = User::where('phone', $formattedPhone)->first();
        }

        if ($existing && (int) $existing->is_active !== 1) {
            $this->addError('identifier', 'این حساب کاربری غیرفعال شده است. با پشتیبانی تماس بگیرید.');
            return;
        }

        $userExists = (bool) $existing;

        if ($userExists) {
            $this->step = 'login_password';
        } else {
            \App\Services\SiteFeatures::ensureEnabled(\App\Services\SiteFeatures::REGISTRATION, 'identifier');
            if ($this->loginType === 'email') {
                $this->addError('identifier', 'حساب کاربری با این ایمیل یافت نشد. برای ثبت‌نام از شماره موبایل استفاده کنید.');
                return;
            }
            $this->requestLoginOtp();
            $this->step = 'register';
        }
    }

    public function loginWithPassword()
    {
        $this->validate(['password' => 'required'], ['password.required' => 'رمز عبور را وارد کنید.']);

        $credentials = [];
        if ($this->loginType === 'email') {$credentials = ['email' => $this->identifier, 'password' =>$this->password];
        } else {
            $formattedPhone =$this->normalizePhoneNumber($this->identifier);$credentials = ['phone' => $formattedPhone, 'password' =>$this->password];
        }

        $rateKey = 'web-login:' . sha1((string) $this->identifier) . '|' . request()->ip();
        if (RateLimiter::tooManyAttempts($rateKey, 5)) {
            $this->addError('password', 'تلاش‌های ناموفق زیاد است؛ لطفاً چند دقیقه بعد دوباره تلاش کنید.');
            return;
        }

        if (Auth::attempt($credentials + ['is_active' => 1], $this->remember)) {
            if (Auth::user()->isArchiveCustomer()) {
                Auth::logout();
                $this->addError('password', 'حساب آرشیو نماینده اجازه ورود به پنل کاربری ندارد.');
                return;
            }
            RateLimiter::clear($rateKey);
            session()->regenerate();
            return $this->redirect(Auth::user()->dashboard_url, navigate: true);
        }

        RateLimiter::hit($rateKey, 300);
        $this->addError('password', 'ایمیل/شماره یا رمز عبور اشتباه است.');
    }

    public function requestLoginOtp()
    {
        if ($this->loginType === 'email') return;

        if (! User::where('phone', $this->normalizePhoneNumber($this->identifier))->exists()) {
            \App\Services\SiteFeatures::ensureEnabled(\App\Services\SiteFeatures::REGISTRATION, 'identifier');
        }

        $otpKey = 'otp:' . sha1((string) $this->identifier);
        if (RateLimiter::tooManyAttempts($otpKey, 5)) {
            $this->addError('otp', 'تعداد درخواست کد تایید زیاد است؛ لطفاً بعداً تلاش کنید.');
            return;
        }
        RateLimiter::hit($otpKey, 3600);

        $otpCode = Functions::otp(5);
        session()->put('login_otp_' . $this->identifier, [
            'code' => $otpCode,
            'expires' => time() + 300,
            'attempts' => 0,
        ]);

        $smsService = new SmsService();
        $result =$smsService->sendPattern(
            $this->normalizePhoneNumber($this->identifier),
            config('ippanel.verify_pattern'),
            ['code' => $otpCode]
        );

        if (!$result['success']) {
            $this->addError('otp',$result['message']);
            return;
        }

        $this->step = 'login_otp';
    }

    public function verifyLoginOtp()
    {
        $this->validate(['otp' => 'required|numeric']);

        if (! $this->otpIsValid()) {
            $this->addError('otp', 'کد تایید اشتباه یا منقضی شده است.');
            return;
        }

        $formattedPhone = $this->normalizePhoneNumber($this->identifier);
        $user = User::where('phone', $formattedPhone)->where('is_active', 1)->first();
        if (! $user || $user->isArchiveCustomer()) {
            $this->addError('otp', 'حساب کاربری فعال یافت نشد.');
            return;
        }

        session()->forget('login_otp_' . $this->identifier);
        Auth::login($user, $this->remember);
        session()->regenerate();
        return $this->redirect(Auth::user()->dashboard_url, navigate: true);
    }

    private function otpIsValid(): bool
    {
        $key = 'login_otp_' . $this->identifier;
        $state = session()->get($key);

        if (is_string($state)) {
            $state = ['code' => $state, 'expires' => time() + 300, 'attempts' => 0];
        }
        if (! is_array($state) || ! isset($state['code'])) {
            return false;
        }
        if ((int) ($state['expires'] ?? 0) < time()) {
            session()->forget($key);
            return false;
        }
        if ((int) ($state['attempts'] ?? 0) >= 5) {
            session()->forget($key);
            return false;
        }
        if (! hash_equals((string) $state['code'], (string) $this->otp)) {
            $state['attempts'] = (int) ($state['attempts'] ?? 0) + 1;
            session()->put($key, $state);
            return false;
        }

        return true;
    }
    public function NavigateLink(){

    }

    public function submitForm()
    {
        if ($this->step === 'check_identifier') {
            $this->checkIdentifier();
        } elseif ($this->step === 'login_password') {
            $this->loginWithPassword();
        } elseif ($this->step === 'login_otp') {
            $this->verifyLoginOtp();
        } elseif ($this->step === 'register') {
            $this->registerNewUser();
        }
    }

    public function registerNewUser()
    {
        \App\Services\SiteFeatures::ensureEnabled(\App\Services\SiteFeatures::REGISTRATION, 'identifier');
        $this->validate([
            'name' => 'required|min:3',
            'email' => 'nullable|email|unique:users,email',
            'password' => 'required|min:6',
            'otp' => 'required|numeric'
        ], [
            'name.required' => 'نام خود را وارد کنید.',
            'email.email' => 'فرمت ایمیل نامعتبر است.',
            'email.unique' => 'این ایمیل قبلاً در سیستم ثبت شده است.',
            'password.min' => 'رمز عبور باید حداقل ۶ کاراکتر باشد.',
            'otp.required' => 'کد پیامک شده را وارد کنید.'
        ]);

        if (! $this->otpIsValid()) {
            $this->addError('otp', 'کد تایید اشتباه یا منقضی شده است.');
            return;
        }

        $formattedPhone = $this->normalizePhoneNumber($this->identifier);

        $user = User::create([
            'name' => $this->name,
            'email' => $this->email ?: null,
            'role' => 'customer',
            'phone' => $formattedPhone,
            'password' => Hash::make($this->password),
            'is_active' => 1,
        ]);

        session()->forget('login_otp_' . $this->identifier);
        Auth::login($user);
        session()->regenerate();
        return $this->redirect(Auth::user()->dashboard_url, navigate: true);
    }

    public function resetIdentifier()
    {
        $this->reset(['step', 'password', 'otp', 'name', 'email', 'loginType']);
        $this->step = 'check_identifier';
    }

    private function normalizePhoneNumber($number)
    {
        if (empty($number)) return$number;
        $persian = ['۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹'];
        $arabic  = ['٠', '١', '٢', '٣', '٤', '٥', '٦', '٧', '٨', '٩'];$english = ['0', '1', '2', '3', '4', '5', '6', '7', '8', '9'];
        $number  = str_replace($persian, $english,$number);
        $number  = str_replace($arabic, $english,$number);
        $number = preg_replace('/[^0-9\+]/', '',$number);

        if (preg_match('/^09[0-9]{9}$/', $number)) return '+98' . substr($number, 1);
        if (preg_match('/^0098(9[0-9]{9})$/',$number, $matches)) return '+98' .$matches[1];
        if (preg_match('/^9[0-9]{9}$/', $number)) return '+98' .$number;

        return $number;
    }

    public function render()
    {
        return view('livewire.auth.login');
    }
}
