<?php

namespace App\Events\Account;

use App\Models\ProCustomerSubscription;
use App\Models\User;
use Illuminate\Foundation\Events\Dispatchable;

class ProSubscriptionCanceled
{
    use Dispatchable;

    public function __construct(
        public readonly User $user,
        public readonly ProCustomerSubscription $subscription,
    ) {}
}
