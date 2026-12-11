<?php

namespace App\Events\Wallet;

use App\Models\User;
use App\Models\WalletTransaction;
use Illuminate\Foundation\Events\Dispatchable;

class ReferralBonusCredited
{
    use Dispatchable;

    public function __construct(
        public readonly User $user,
        public readonly mixed $amount,
        public readonly ?string $referredName,
        public readonly WalletTransaction|bool $transaction,
        public readonly array $pushData,
    ) {}
}
