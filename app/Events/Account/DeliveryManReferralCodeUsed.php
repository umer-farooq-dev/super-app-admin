<?php

namespace App\Events\Account;

use App\Models\DeliveryMan;
use Illuminate\Foundation\Events\Dispatchable;

class DeliveryManReferralCodeUsed
{
    use Dispatchable;

    public function __construct(
        public readonly DeliveryMan $referrer,
    ) {}
}
