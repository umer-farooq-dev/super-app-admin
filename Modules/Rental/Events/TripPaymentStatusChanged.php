<?php

namespace Modules\Rental\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Modules\Rental\Entities\Trips;

class TripPaymentStatusChanged
{
    use Dispatchable;

    public function __construct(
        public readonly Trips $trip,
    ) {}
}
