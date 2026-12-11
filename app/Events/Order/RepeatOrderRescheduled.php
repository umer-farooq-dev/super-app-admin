<?php

namespace App\Events\Order;

use App\Models\Order;
use Illuminate\Foundation\Events\Dispatchable;

/** One upcoming order of a repeat series was moved to a new time from the admin or vendor panel. */
class RepeatOrderRescheduled
{
    use Dispatchable;

    public function __construct(
        public readonly Order $order,
        public readonly string $changedBy,
    ) {}
}
