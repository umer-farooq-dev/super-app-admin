<?php

namespace App\Events\Store;

use App\Models\Store;
use App\Models\SubscriptionTransaction;
use Illuminate\Foundation\Events\Dispatchable;

class StoreSubscriptionPurchased
{
    use Dispatchable;

    public function __construct(
        public readonly Store $store,
        public readonly string $type,
        public readonly SubscriptionTransaction $transaction,
    ) {}
}
