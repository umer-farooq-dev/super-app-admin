<?php

namespace App\Events\Store;

use App\Models\Module;
use App\Models\Vendor;
use Illuminate\Foundation\Events\Dispatchable;

class StoreRegistered
{
    use Dispatchable;

    public function __construct(
        public readonly Vendor $vendor,
        public readonly ?Module $module,
    ) {}
}
