<?php

namespace Modules\Rental\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Modules\Rental\Entities\Trips;

/** The admin or the provider saved an edit of a pending trip (schedule, locations, quantities, prices). */
class TripEdited
{
    use Dispatchable;

    public function __construct(
        public readonly Trips $trip,
    ) {}
}
