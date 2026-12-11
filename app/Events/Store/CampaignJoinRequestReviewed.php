<?php

namespace App\Events\Store;

use App\Models\Campaign;
use App\Models\Store;
use Illuminate\Foundation\Events\Dispatchable;

class CampaignJoinRequestReviewed
{
    use Dispatchable;

    public function __construct(
        public readonly Campaign $campaign,
        public readonly Store $store,
        public readonly bool $approved,
    ) {}
}
