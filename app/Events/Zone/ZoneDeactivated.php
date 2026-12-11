<?php

namespace App\Events\Zone;

use App\Models\Zone;
use Illuminate\Foundation\Events\Dispatchable;

class ZoneDeactivated
{
    use Dispatchable;

    public function __construct(
        public readonly Zone $zone,
    ) {}
}
