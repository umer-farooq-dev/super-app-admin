<?php

namespace App\Events\Store;

use App\Models\SubscriptionPackage;
use Illuminate\Foundation\Events\Dispatchable;

class SubscriptionPackageUpdated
{
    use Dispatchable;

    public function __construct(
        public readonly SubscriptionPackage $package,
    ) {}
}
