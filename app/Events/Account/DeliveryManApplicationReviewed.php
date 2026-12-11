<?php

namespace App\Events\Account;

use App\Models\DeliveryMan;
use Illuminate\Foundation\Events\Dispatchable;

class DeliveryManApplicationReviewed
{
    use Dispatchable;

    public function __construct(
        public readonly DeliveryMan $deliveryMan,
        public readonly bool $approved,
    ) {}
}
