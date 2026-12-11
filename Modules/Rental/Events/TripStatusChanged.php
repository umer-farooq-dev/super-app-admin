<?php

namespace Modules\Rental\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Modules\Rental\Entities\Trips;

class TripStatusChanged
{
    use Dispatchable;

    public const BY_CUSTOMER = 'customer';

    public const BY_ADMIN = 'admin';

    public const BY_PROVIDER = 'provider';

    /**
     * `$changedBy`: who made the change. The provider is told about changes made by the customer
     * or the admin, never about its own (null = the provider, as its panel and app dispatch it).
     */
    public function __construct(
        public readonly Trips $trip,
        public readonly ?string $changedBy = null,
    ) {}
}
