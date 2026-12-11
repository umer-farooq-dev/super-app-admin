<?php

namespace App\Events\Account;

use App\Models\DeliveryMan;
use App\Models\DeliverymanLoyaltyPointHistory;
use Illuminate\Foundation\Events\Dispatchable;

class DeliveryManLoyaltyPointsChanged
{
    use Dispatchable;

    public function __construct(
        public readonly DeliveryMan $deliveryMan,
        public readonly DeliverymanLoyaltyPointHistory $transaction,
        public readonly mixed $points,
        public readonly bool $earned,
    ) {}
}
