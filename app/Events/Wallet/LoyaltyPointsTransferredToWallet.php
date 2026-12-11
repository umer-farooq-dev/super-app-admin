<?php

namespace App\Events\Wallet;

use App\Models\User;
use App\Models\WalletTransaction;
use Illuminate\Foundation\Events\Dispatchable;

class LoyaltyPointsTransferredToWallet
{
    use Dispatchable;

    public function __construct(
        public readonly User $user,
        public readonly WalletTransaction $transaction,
    ) {}
}
