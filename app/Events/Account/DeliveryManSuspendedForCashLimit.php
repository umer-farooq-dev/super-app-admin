<?php

namespace App\Events\Account;

use App\Models\DeliveryMan;
use Illuminate\Foundation\Events\Dispatchable;

class DeliveryManSuspendedForCashLimit
{
    use Dispatchable;

    public function __construct(
        public readonly DeliveryMan $deliveryMan,
    ) {}
}
