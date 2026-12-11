<?php

namespace Modules\Rental\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Modules\Rental\Entities\Trips;

/** The customer paid the security deposit of a self-driven trip (gateway or wallet). */
class TripDepositPaid
{
    use Dispatchable;

    public function __construct(
        public readonly Trips $trip,
    ) {}
}
