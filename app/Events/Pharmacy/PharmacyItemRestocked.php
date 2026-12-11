<?php

namespace App\Events\Pharmacy;

use App\Models\PharmacyStoreItem;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

class PharmacyItemRestocked implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(
        public readonly PharmacyStoreItem $listing,
    ) {}
}
