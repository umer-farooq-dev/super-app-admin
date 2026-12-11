<?php

namespace App\Events\Wallet;

use App\Models\User;
use App\Models\WalletTransaction;
use Illuminate\Foundation\Events\Dispatchable;

class WalletFundAddedByPayment
{
    use Dispatchable;

    public function __construct(
        public readonly User $user,
        public readonly WalletTransaction|bool $transaction,
    ) {}
}
