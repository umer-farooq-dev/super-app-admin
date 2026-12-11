<?php

namespace App\Events\Account;

use App\Models\User;
use Illuminate\Foundation\Events\Dispatchable;

class CustomerReferralCodeUsed
{
    use Dispatchable;

    public function __construct(
        public readonly User $referrer,
        public readonly string $firstName,
        public readonly string $lastName,
    ) {}
}
