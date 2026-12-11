<?php

namespace App\Events\Store;

use App\Models\Store;
use Illuminate\Foundation\Events\Dispatchable;

class StoreStatusChanged
{
    use Dispatchable;

    public function __construct(
        public readonly Store $store,
        public readonly bool $active,
    ) {}
}
