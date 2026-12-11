<?php

namespace App\Events\Order;

use App\Models\Order;
use Illuminate\Foundation\Events\Dispatchable;

class OrderStatusChanged
{
    use Dispatchable;

    public const ACTOR_ADMIN = 'admin';

    public function __construct(
        public readonly Order $order,
        public readonly ?string $changedBy = null,
        // False when one push about the whole repeat series tells the customer instead.
        public readonly bool $notifyCustomer = true,
    ) {}
}
