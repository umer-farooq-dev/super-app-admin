<?php

namespace App\Events\Account;

use App\Models\AccountTransaction;
use App\Models\DeliveryMan;
use Illuminate\Foundation\Events\Dispatchable;

class DeliveryManCashPaidOnline
{
    use Dispatchable;

    public function __construct(
        public readonly AccountTransaction $transaction,
        public readonly DeliveryMan $deliveryMan,
    ) {}
}
