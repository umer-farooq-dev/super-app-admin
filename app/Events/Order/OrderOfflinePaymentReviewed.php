<?php

namespace App\Events\Order;

use App\Models\Order;
use Illuminate\Foundation\Events\Dispatchable;

class OrderOfflinePaymentReviewed
{
    use Dispatchable;

    public function __construct(
        public readonly Order $order,
        public readonly bool $verified,
        public readonly ?string $note = null,
    ) {}
}
