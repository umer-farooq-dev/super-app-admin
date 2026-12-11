<?php

namespace App\Events\Order;

use App\Models\Order;
use Illuminate\Foundation\Events\Dispatchable;

class OrderRefundRequestReviewed
{
    use Dispatchable;

    public function __construct(
        public readonly Order $order,
        public readonly bool $approved,
    ) {}
}
