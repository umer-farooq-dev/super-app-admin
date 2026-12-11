<?php

namespace App\Events\Account;

use App\Models\DeliveryMan;
use App\Models\DeliverymanReferralHistory;
use Illuminate\Foundation\Events\Dispatchable;

class DeliveryManReferralBonusCredited
{
    use Dispatchable;

    public function __construct(
        public readonly DeliveryMan $deliveryMan,
        public readonly mixed $amount,
        public readonly DeliverymanReferralHistory $referralHistory,
    ) {}
}
