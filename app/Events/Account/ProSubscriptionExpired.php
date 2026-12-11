<?php

namespace App\Events\Account;

use App\Models\ProCustomerSubscription;
use Illuminate\Foundation\Events\Dispatchable;

class ProSubscriptionExpired
{
    use Dispatchable;

    public function __construct(
        public readonly ProCustomerSubscription $subscription,
    ) {}
}
