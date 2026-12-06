<?php

namespace App\Livewire\Admin;

use App\Models\AuditLog;
use App\Models\Financial;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rule;
use Livewire\Component;
use Livewire\Attributes\Locked;

class AgentTopUp extends Component
{
    public $agentId = '';
    public $amount = '';
    public string $step = 'form';
    #[Locked] public ?string $token = null;
    #[Locked] public ?array $receipt = null;
    #[Locked] public bool $processing = false;

    public function boot(): void
    {
        abort_unless(
            auth()->check() && in_array(auth()->user()->role, ['admin', 'manager'], true),
            403
        );
    }

    public function updatedAgentId(): void
    {
        $this->resetValidation();
    }

    public function getSelectedAgentProperty(): ?User
    {
        if (! is_numeric($this->agentId)) {
            return null;
        }

        return User::whereIn('role', ['agent', 'sub_agent'])
            ->where('is_active', 1)
            ->find((int) $this->agentId);
    }

    public function getCurrentBalanceProperty(): int
    {
        $agent = $this->selectedAgent;

        return $agent ? (int) $agent->balance : 0;
    }

    public function proceed(): void
    {
        if ($this->processing) {
            return;
        }

        $this->validate([
            'agentId' => [
                'required',
                Rule::exists('users', 'id')->where(fn ($query) => $query
                    ->whereIn('role', ['agent', 'sub_agent'])
                    ->where('is_active', 1)),
            ],
            'amount' => 'required|integer|min:1000|max:500000000',
        ], [
            'agentId.required' => 'یک نماینده فعال انتخاب کنید.',
            'agentId.exists' => 'نماینده انتخاب‌شده معتبر یا فعال نیست.',
            'amount.required' => 'مبلغ افزایش موجودی را وارد کنید.',
            'amount.integer' => 'مبلغ باید عدد صحیح باشد.',
            'amount.min' => 'حداقل مبلغ افزایش موجودی ۱,۰۰۰ تومان است.',
            'amount.max' => 'حداکثر مبلغ مجاز در این فرم ۵۰۰,۰۰۰,۰۰۰ تومان است.',
        ]);

        $this->token = (string) \Illuminate\Support\Str::uuid();
        Cache::put($this->cacheKey($this->token), auth()->id(), now()->addMinutes(10));
        $this->step = 'confirm';
    }

    public function back(): void
    {
        $this->forgetToken();
        $this->step = 'form';
        $this->resetValidation();
    }

    public function confirmTopUp(): void
    {
        if ($this->processing || $this->step !== 'confirm' || ! $this->token) {
            return;
        }

        $this->validate([
            'agentId' => [
                'required',
                Rule::exists('users', 'id')->where(fn ($query) => $query
                    ->whereIn('role', ['agent', 'sub_agent'])
                    ->where('is_active', 1)),
            ],
            'amount' => 'required|integer|min:1000|max:500000000',
        ]);

        $rateKey = 'mobile-agent-topup:' . auth()->id();

        if (RateLimiter::tooManyAttempts($rateKey, 20)) {
            $this->addError('amount', 'تعداد عملیات در بازه کوتاه زیاد است؛ کمی بعد دوباره تلاش کنید.');
            return;
        }

        $token = $this->token;
        $storedActor = Cache::pull($this->cacheKey($token));

        if ((int) $storedActor !== (int) auth()->id()) {
            $this->token = null;
            $this->step = 'form';
            $this->addError('amount', 'این درخواست منقضی شده است؛ لطفاً دوباره تلاش کنید.');
            return;
        }

        $this->processing = true;

        try {
            DB::transaction(function () {
                $agent = User::whereKey((int) $this->agentId)
                    ->whereIn('role', ['agent', 'sub_agent'])
                    ->where('is_active', 1)
                    ->lockForUpdate()
                    ->firstOrFail();

                $balanceBefore = Financial::lockedBalance((int) $agent->id);
                $amount = (int) $this->amount;

                $financial = Financial::create([
                    'creator' => auth()->id(),
                    'for' => $agent->id,
                    'type' => 'plus',
                    'price' => $amount,
                    'description' => 'افزایش موجودی از ناوبری موبایل',
                    'approved' => 1,
                ]);

                AuditLog::create([
                    'user_id' => auth()->id(),
                    'action' => 'create_financial',
                    'entity' => 'financial',
                    'entity_id' => $financial->id,
                    'old_value' => [],
                    'new_value' => [
                        'for' => $agent->id,
                        'type' => 'plus',
                        'price' => $amount,
                        'approved' => 1,
                        'source' => 'mobile_navigation',
                    ],
                    'ip' => request()->ip(),
                ]);

                $this->receipt = [
                    'id' => $financial->id,
                    'agent' => $agent->name,
                    'amount' => $amount,
                    'balance_before' => $balanceBefore,
                    'balance_after' => $balanceBefore + $amount,
                ];
            });

            RateLimiter::hit($rateKey, 60);
            $this->step = 'done';
            $this->token = null;
        } catch (\Throwable $exception) {
            report($exception);
            $this->addError('amount', 'ثبت افزایش موجودی انجام نشد. لطفاً دوباره تلاش کنید.');
            $this->step = 'form';
        } finally {
            $this->processing = false;
        }
    }

    public function handleSheetClosed(): void
    {
        if ($this->step === 'done') {
            $this->resetForm();
        }
    }

    public function resetForm(): void
    {
        $this->reset(['agentId', 'amount', 'step', 'token', 'receipt', 'processing']);
        $this->step = 'form';
        $this->resetValidation();
    }

    public function render()
    {
        return view('livewire.admin.agent-top-up', [
            'agents' => User::whereIn('role', ['agent', 'sub_agent'])
                ->where('is_active', 1)
                ->orderBy('name')
                ->get(['id', 'name', 'phone']),
        ]);
    }

    private function cacheKey(string $token): string
    {
        return 'mobile-agent-topup:' . auth()->id() . ':' . $token;
    }

    private function forgetToken(): void
    {
        if ($this->token) {
            Cache::forget($this->cacheKey($this->token));
        }
        $this->token = null;
    }
}
