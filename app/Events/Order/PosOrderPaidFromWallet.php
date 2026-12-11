<?php

namespace App\Events\Order;

use App\Models\Order;
use App\Models\User;
use Illuminate\Foundation\Events\Dispatchable;

class PosOrderPaidFromWallet
{
    use Dispatchable;

    public function __construct(
        public readonly Order $order,
        public readonly User $customer,
    ) {}
}
