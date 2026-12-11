<?php

namespace App\Events\Store;

use App\Models\Vendor;
use Illuminate\Foundation\Events\Dispatchable;

/** The admin approved or denied a vendor ACCOUNT (multi-store plan, decision #3). */
class VendorAccountReviewed
{
    use Dispatchable;

    public function __construct(
        public readonly Vendor $vendor,
        public readonly bool $approved,
    ) {}
}
