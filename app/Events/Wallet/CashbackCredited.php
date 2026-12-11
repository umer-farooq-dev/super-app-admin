<?php

namespace App\Events\Wallet;

use App\Models\User;
use Illuminate\Foundation\Events\Dispatchable;

class CashbackCredited
{
    use Dispatchable;

    public function __construct(
        public readonly User $customer,
        public readonly mixed $amount,
        public readonly array $pushData,
    ) {}
}
