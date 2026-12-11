<?php

namespace App\Events\Store;

use App\Models\Store;
use Illuminate\Foundation\Events\Dispatchable;

class StoreSubscriptionCanceled
{
    use Dispatchable;

    public function __construct(
        public readonly Store $store,
    ) {}
}
