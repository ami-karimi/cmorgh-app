<?php

namespace App\Livewire\Agent;

use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithFileUploads;
use Livewire\WithPagination;
use App\Models\AuditLog;
use App\Models\Financial;
use App\Models\User;
use App\Models\AgentBankAccount;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use App\Services\Telegram\ReceiptNotifier;
use App\Models\TopupRequest;

#[Title('مدیریت مالی | پنل نمایندگی')]
#[Layout('layouts.agent')]
class FinancialManager extends Component
{
    use WithFileUploads, WithPagination;

    public $activeTab = 'my_wallet';
    public $chargeAmount; // مبلغ ورودی نماینده
    public $activeRequest = null; // درخواست فعال جاری
    public $isWaiting = false; // برای نمایش وضعیت انتظار

    // متغیرهای فرم آپلود فیش نماینده
    public $myAmount, $myDescription, $myReceipt;
    public $myTransactionSearch = '';

    // متغیرهای فرم شارژ/کسر مستقیم زیرنماینده
    public $subAgentId, $subAmount, $subType = 'plus', $subDescription;
    public $subTransactionSearch = '';

    // متغیرهای حساب بانکی
    public $bankAccount;

    // متغیرهای مودال بررسی فیش
    public $isReviewModalOpen = false;
    public $reviewTransactionId;
    public $reviewTransaction;
    public $reviewSubAgentName;
    public $showBankDetails = false; // وضعیت نمایش اطلاعات حساس


    public function mount()
    {

        $this->activeRequest = TopupRequest::where('user_id', auth()->id())->active()->first();
        if ($this->activeRequest) {
            $this->isWaiting = true;
        }

        $this->loadBankAccount();
    }

    // ایجاد درخواست جدید
    public function createTopupRequest()
    {
        if (!in_array(auth()->user()->role, ['agent','sub_agent'], true)) {
            abort(403);
        }

        $this->validate([
            'chargeAmount' => 'required|integer|min:1000|max:100000000',
        ]);

        $this->loadBankAccount();
        if (!$this->bankAccount?->account_number) {
            $this->addError('chargeAmount', 'شماره حساب پیام بانکی برای شارژ خودکار تنظیم نشده است.');
            return;
        }
        try {
            $request = app(\App\Services\BankPaymentService::class)->createRequest(auth()->id(), (int) $this->chargeAmount, null, $this->bankAccount->account_number);
        } catch (\Illuminate\Validation\ValidationException $e) {
            $this->addError('chargeAmount', collect($e->errors())->flatten()->first());
            return;
        } catch (\Throwable $e) {
            report($e);
            $this->addError('chargeAmount', 'ثبت درخواست انجام نشد؛ لطفاً دوباره تلاش کنید.');
            return;
        }

        $this->activeRequest = $request;
        $this->isWaiting = true;
        $this->chargeAmount = null;
        session()->flash('success', 'درخواست ثبت شد. لطفاً مبلغ مشخص شده را واریز کنید.');
    }

// لغو درخواست
    public function cancelRequest()
    {
        if ($this->activeRequest && app(\App\Services\BankPaymentService::class)->cancelRequest($this->activeRequest->id, auth()->id())) {
            $this->activeRequest = null;
            $this->isWaiting = false;
            session()->flash('success', 'درخواست لغو شد.');
        }
    }

// بررسی خودکار وضعیت (از طریق Polling)
    public function checkStatus()
    {
        if (!$this->activeRequest) {
            return;
        }

        $this->activeRequest = TopupRequest::where('user_id', auth()->id())->find($this->activeRequest->id);
        if (!$this->activeRequest) {
            $this->isWaiting = false;
            return;
        }

        // Check fresh settlement first; stale polling must never expire a successful payment.
        if (in_array($this->activeRequest->status, ['completed', 'approved'], true)) {
            $this->isWaiting = false;
            session()->flash('success', 'کیف پول شما با موفقیت شارژ شد!');
            $this->activeRequest = null;
            // می‌توانید موجودی را مجدداً از دیتابیس بخوانید
            return;
        }

        if ($this->activeRequest->status === 'rejected') {
            session()->flash('error', $this->activeRequest->rejection_reason ?: 'درخواست توسط مدیریت رد شد.');
            $this->activeRequest = null;
            $this->isWaiting = false;
            return;
        }
        if ($this->activeRequest->status === 'expired' || ($this->activeRequest->expires_at && $this->activeRequest->expires_at->lte(now()))) {
            if ($this->activeRequest->status === 'pending') {
                app(\App\Services\BankPaymentService::class)->cancelRequest($this->activeRequest->id, auth()->id());
                $this->activeRequest->refresh();
                if (in_array($this->activeRequest->status, ['completed', 'approved'], true)) {
                    session()->flash('success', 'کیف پول شما با موفقیت شارژ شد!');
                    $this->activeRequest = null;
                    $this->isWaiting = false;
                    return;
                }
            }
            $this->activeRequest = null;
            $this->isWaiting = false;
            session()->flash('error', 'زمان پرداخت به پایان رسید.');
        }
    }



    public function toggleBankDetails()
    {
        $this->showBankDetails = !$this->showBankDetails;
    }

    public function maskCardNumber($cardNumber)
    {
        $cardNumber = preg_replace('/\s+/', '', $cardNumber);
        $length = strlen($cardNumber);
        if ($length < 8) {
            return str_repeat('*', $length);
        }
        $lastFour = substr($cardNumber, -4);
        $masked = str_repeat('*', $length - 4) . $lastFour;

        // فرمت کردن با خط تیره (مانند کارت بانکی)
        return implode('-', str_split($masked, 4));
    }

    public function maskShebaNumber($shebaNumber)
    {
        $shebaNumber = preg_replace('/\s+/', '', $shebaNumber);
        $length = strlen($shebaNumber);
        if ($length < 8) {
            return str_repeat('*', $length);
        }
        $lastFour = substr($shebaNumber, -4);
        $masked = str_repeat('*', $length - 4) . $lastFour;

        // فرمت کردن با خط تیره هر ۴ رقم
        return implode('-', str_split($masked, 4));
    }


    // ==========================================
    // 📋 بارگذاری اطلاعات حساب بانکی مدیر اصلی
    // ==========================================
    private function loadBankAccount()
    {

        $user = auth()->user();
        $bankAccount = null;

        if ($user->creator) {
            $bankAccount = AgentBankAccount::where('user_id', $user->creator)
                ->where('is_show', 1)
                ->where('type', 'card')
                ->first();
        }

        if (!$bankAccount) {
            $bankAccount = AgentBankAccount::whereHas('user', function($query) {
                $query->where('role', 'manager');
            })
                ->where('is_show', 1)
                ->orderBy('id', 'asc')
                ->first();
        }
        $this->bankAccount = $bankAccount;
    }

    // ==========================================
    // 🔴 ۱. ثبت فیش واریزی توسط خود نماینده
    // ==========================================
    public function submitMyReceipt()
    {
        $this->validate([
            'myAmount' => 'required|integer|min:1000|max:100000000',
            'myReceipt' => 'required|image|max:2048',
            'myDescription' => 'nullable|string|max:255',
        ]);

        $agent = Auth::user();
        $path = $this->myReceipt->store('attachments/payments', 'public');

        $receipt =  Financial::create([
            'creator' => $agent->id,
            'for' => $agent->id,
            'type' => 'plus',
            'price' => (int) $this->myAmount,
            'description' => $this->myDescription ?? 'ثبت فیش واریزی',
            'attachment' => $path,
            'approved' => 0,
        ]);

        try {
            (new ReceiptNotifier())->notifyNewReceipt($receipt);
        } catch (\Exception $e) {
            \Illuminate\Support\Facades\Log::error('خطا در ارسال نوتیف تلگرام: ' . $e->getMessage());
        }

        $this->reset(['myAmount', 'myReceipt', 'myDescription']);
        $this->dispatch('toast', [
            'type' => 'success',
            'title' => 'فیش ثبت شد',
            'message' => 'فیش شما با موفقیت ثبت شد و منتظر تایید مدیریت است.'
        ]);
    }

    // ==========================================
    // 🔵 ۲. شارژ یا کسر مستقیم زیرنماینده
    // ==========================================
    public function manageSubAgentBalance()
    {
        $this->validate([
            'subAgentId' => 'required|exists:users,id',
            'subAmount' => 'required|numeric|min:1000',
            'subType' => 'required|in:plus,minus',
            'subDescription' => 'nullable|string|max:255',
        ]);

        $agent = Auth::user();

        // بررسی اینکه زیرنماینده واقعاً زیرمجموعه این نماینده باشد
        $subAgent = User::where('creator', $agent->id)
            ->where('role', 'sub_agent')
            ->find($this->subAgentId);

        if (!$subAgent) {
            $this->addError('subAgentId', 'زیرنماینده انتخاب شده معتبر نیست.');
            return;
        }

        try {
            DB::transaction(function () use ($agent, $subAgent) {
                $child = User::lockForUpdate()->findOrFail($subAgent->id);
                $amount = (int) $this->subAmount;

                // Manual adjustment is an allowance, not a wallet transfer.
                // The upline agent is charged only when the sub-agent buys.
                if ($this->subType === 'plus') {
                    Financial::create([
                        'creator' => $agent->id, 'for' => $child->id, 'type' => 'plus', 'price' => $amount,
                        'description' => $this->subDescription ?? 'افزایش موجودی زیرنماینده',
                        'approved' => 1, 'entry_kind' => 'wallet_adjustment',
                    ]);
                } else {
                    if (Financial::lockedBalance($child->id) < $amount) {
                        throw new \RuntimeException('موجودی کیف پول زیرنماینده برای این کسر کافی نیست!');
                    }
                    Financial::create([
                        'creator' => $agent->id, 'for' => $child->id, 'type' => 'minus', 'price' => $amount,
                        'description' => $this->subDescription ?? 'کسر از موجودی زیرنماینده',
                        'approved' => 1, 'entry_kind' => 'wallet_adjustment',
                    ]);
                }
            });
        } catch (\Throwable $e) {
            $this->addError('subAmount', $e->getMessage());
            return;
        }

        $this->reset(['subAgentId', 'subAmount', 'subDescription', 'subType']);
        $this->dispatch('toast', [
            'type' => 'success',
            'title' => 'عملیات موفق',
            'message' => 'عملیات مالی روی زیرنماینده با موفقیت انجام شد.'
        ]);
    }

    // ==========================================
    // 🟢 ۳. باز کردن مودال بررسی فیش
    // ==========================================
    public function previewReceipt($transactionId): void
    {
        $this->openReviewModal($transactionId);
    }

    public function openReviewModal($transactionId)
    {
        $transaction = Financial::findOrFail($transactionId);
        $agent = Auth::user();

        // بررسی امنیتی
        $isMySubAgent = User::where('creator', $agent->id)
            ->where('id', $transaction->for)
            ->exists();

        if (!$isMySubAgent) {
            $this->dispatch('toast', [
                'type' => 'error',
                'title' => 'خطا',
                'message' => 'شما مجاز به بررسی این فیش نیستید.'
            ]);
            return;
        }

        $this->reviewTransactionId = $transactionId;
        $this->reviewTransaction = $transaction;
        $this->reviewSubAgentName = User::find($transaction->for)->name ?? 'کاربر نامشخص';
        $this->isReviewModalOpen = true;
    }

    // ==========================================
    // 🟢 ۴. تایید یا رد فیش زیرنماینده
    // ==========================================
    public function toggleSubAgentReceipt($transactionId, $status)
    {
        $agent = Auth::user();

        try {
            DB::transaction(function () use ($transactionId, $status, $agent) {
                $transaction = Financial::lockForUpdate()->findOrFail($transactionId);
                $child = User::where('creator', $agent->id)
                    ->whereIn('role', ['sub_agent', 'customer'])
                    ->find($transaction->for);

                if (! $child) {
                    throw new \RuntimeException('شما مجاز به بررسی این فیش نیستید.');
                }
                if ($transaction->type !== 'plus') {
                    throw new \RuntimeException('فقط فیش‌های واریزی قابل بررسی هستند.');
                }
                if ((int) $transaction->approved !== 0) {
                    throw new \RuntimeException('این فیش قبلاً بررسی شده است.');
                }

                $newStatus = ((int) $status === 1) ? 1 : 2;
                $oldStatus = $transaction->approved;

                // Receipt confirmation credits the child; the agent is charged
                // wholesale only when that child actually buys a plan.
                $transaction->update(['approved' => $newStatus]);

                AuditLog::create([
                    'user_id' => $agent->id,
                    'action' => $newStatus === 1 ? 'approve_receipt' : 'reject_receipt',
                    'entity' => 'financial',
                    'entity_id' => $transaction->id,
                    'old_value' => ['approved' => $oldStatus],
                    'new_value' => ['approved' => $newStatus],
                ]);
            });
        } catch (\Throwable $e) {
            $this->addError('subAmount', $e->getMessage());
            $this->isReviewModalOpen = false;
            return;
        }

        $this->isReviewModalOpen = false;
        $this->dispatch('toast', [
            'type' => 'success',
            'title' => ((int) $status === 1) ? 'فیش تایید شد' : 'فیش رد شد',
            'message' => ((int) $status === 1) ? 'فیش تایید شد.' : 'درخواست فیش رد شد.',
        ]);
    }

    // ==========================================
    // 📝 تبدیل عدد به حروف فارسی (برای نمایش)
    // ==========================================
    public function convertToPersianWords($number)
    {
        if (!$number || $number == 0) return 'صفر';

        $number = (int)$number;
        $negative = $number < 0;
        if ($negative) $number = abs($number);

        $units = ['', 'هزار', 'میلیون', 'میلیارد', 'تریلیون'];
        $words = [
            0 => 'صفر', 1 => 'یک', 2 => 'دو', 3 => 'سه', 4 => 'چهار',
            5 => 'پنج', 6 => 'شش', 7 => 'هفت', 8 => 'هشت', 9 => 'نه',
            10 => 'ده', 11 => 'یازده', 12 => 'دوازده', 13 => 'سیزده',
            14 => 'چهارده', 15 => 'پانزده', 16 => 'شانزده', 17 => 'هفده',
            18 => 'هجده', 19 => 'نوزده', 20 => 'بیست', 30 => 'سی',
            40 => 'چهل', 50 => 'پنجاه', 60 => 'شصت', 70 => 'هفتاد',
            80 => 'هشتاد', 90 => 'نود', 100 => 'صد', 200 => 'دویست',
            300 => 'سیصد', 400 => 'چهارصد', 500 => 'پانصد',
            600 => 'ششصد', 700 => 'هفتصد', 800 => 'هشتصد', 900 => 'نهصد'
        ];

        // تابع کمکی برای تبدیل اعداد کمتر از ۱۰۰۰
        $convertLessThanThousand = function($num) use ($words) {
            if ($num == 0) return '';
            if (isset($words[$num])) return $words[$num];

            $result = '';
            if ($num >= 100) {
                $hundreds = floor($num / 100) * 100;
                $result .= $words[$hundreds];
                $num %= 100;
                if ($num > 0) $result .= ' و ';
            }
            if ($num >= 20) {
                $tens = floor($num / 10) * 10;
                $result .= $words[$tens];
                $num %= 10;
                if ($num > 0) $result .= ' و ' . $words[$num];
            } elseif ($num > 0) {
                $result .= $words[$num];
            }
            return $result;
        };

        // تقسیم عدد به گروه‌های سه‌رقمی
        $groups = [];
        while ($number > 0) {
            $groups[] = $number % 1000;
            $number = floor($number / 1000);
        }

        $resultParts = [];
        foreach ($groups as $index => $group) {
            if ($group == 0) continue;
            $groupText = $convertLessThanThousand($group);
            if ($index > 0 && $groupText) {
                $groupText .= ' ' . $units[$index];
            }
            $resultParts[] = $groupText;
        }

        $result = implode(' و ', array_reverse($resultParts));
        return ($negative ? 'منفی ' : '') . $result;
    }

    // ==========================================
    // 📊 RENDER
    // ==========================================
    public function render()
    {
        $agent = Auth::user();

        // تراکنش‌های خود نماینده
        $myQuery = Financial::where('for', $agent->id);
        if (!empty($this->myTransactionSearch)) {
            $myQuery->where('description', 'like', '%' . $this->myTransactionSearch . '%');
        }
        $myTransactions = $myQuery->latest()->paginate(10);

        // استخراج زیرنمایندگان
        $subAgents = User::where('creator', $agent->id)
            ->where('role', 'sub_agent')
            ->get();

        $subAgentIds = $subAgents->pluck('id')->toArray();

        // تراکنش‌های زیرنمایندگان
        $subQuery = Financial::whereIn('for', $subAgentIds);
        if (!empty($this->subTransactionSearch)) {
            $subQuery->where('description', 'like', '%' . $this->subTransactionSearch . '%');
        }
        $subTransactions = $subQuery->latest()->paginate(10);

        return view('livewire.agent.financial-manager', [
            'myTransactions' => $myTransactions,
            'subAgents' => $subAgents,
            'subTransactions' => $subTransactions,
            'balance' => $agent->balance,
        ]);
    }
}
