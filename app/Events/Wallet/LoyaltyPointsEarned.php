<?php

namespace App\Events\Wallet;

use App\Models\User;
use Illuminate\Foundation\Events\Dispatchable;

class LoyaltyPointsEarned
{
    use Dispatchable;

    public function __construct(
        public readonly User $customer,
        public readonly mixed $points,
        public readonly array $pushData,
    ) {}
}
