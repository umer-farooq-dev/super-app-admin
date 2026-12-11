<?php

namespace App\Events\Order;

use App\Models\Order;
use Illuminate\Foundation\Events\Dispatchable;

class ParcelDeliveryChargeRefunded
{
    use Dispatchable;

    public function __construct(
        public readonly Order $order,
        public readonly bool $toWallet,
    ) {}
}
