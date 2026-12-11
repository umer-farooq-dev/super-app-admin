<?php

namespace App\Events\Promotion;

use App\Models\Bundle;
use Illuminate\Foundation\Events\Dispatchable;

class BundleCreatedByAdmin
{
    use Dispatchable;

    public function __construct(
        public readonly Bundle $bundle,
    ) {}
}
