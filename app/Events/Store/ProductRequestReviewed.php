<?php

namespace App\Events\Store;

use App\Models\Store;
use Illuminate\Foundation\Events\Dispatchable;

class ProductRequestReviewed
{
    use Dispatchable;

    public function __construct(
        public readonly Store $store,
        public readonly bool $approved,
        public readonly mixed $itemId = null,
    ) {}
}
