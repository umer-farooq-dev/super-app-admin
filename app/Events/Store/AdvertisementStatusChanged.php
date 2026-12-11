<?php

namespace App\Events\Store;

use App\Models\Advertisement;
use Illuminate\Foundation\Events\Dispatchable;

class AdvertisementStatusChanged
{
    use Dispatchable;

    public function __construct(
        public readonly Advertisement $advertisement,
        public readonly string $status,
    ) {}
}
