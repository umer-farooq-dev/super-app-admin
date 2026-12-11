<?php

namespace Modules\Rental\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Modules\Rental\Entities\Trips;

/** The admin approved the customer's deposit claim, with or without a deduction. */
class TripDepositClaimApproved
{
    use Dispatchable;

    public function __construct(
        public readonly Trips $trip,
    ) {}
}
