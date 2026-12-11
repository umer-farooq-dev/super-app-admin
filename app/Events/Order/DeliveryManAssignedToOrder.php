<?php

namespace App\Events\Order;

use App\Models\DeliveryMan;
use App\Models\Order;
use Illuminate\Foundation\Events\Dispatchable;

class DeliveryManAssignedToOrder
{
    use Dispatchable;

    public function __construct(
        public readonly Order $order,
        public readonly DeliveryMan $deliveryMan,
        public readonly ?DeliveryMan $previousDeliveryMan,
    ) {}
}
