<?php

namespace Modules\Rental\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Modules\Rental\Entities\Trips;

/**
 * Vehicle units or drivers were put on the trip (`$what`: vehicle | driver). `$swapped` when they
 * replaced ones assigned before, so the customer hears "changed" rather than "assigned".
 */
class TripAssignmentChanged
{
    use Dispatchable;

    public const VEHICLE = 'vehicle';

    public const DRIVER = 'driver';

    public function __construct(
        public readonly Trips $trip,
        public readonly string $what,
        public readonly bool $swapped = false,
    ) {}
}
