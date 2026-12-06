<?php

namespace App\Events;

use App\Models\BankMessage;

class BankPaymentNeedsReview
{
    public function __construct(
        public readonly BankMessage $message,
        public readonly string $reason,
    ) {}
}
