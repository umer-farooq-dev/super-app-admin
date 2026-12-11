<?php

namespace App\Events\Promotion;

use Illuminate\Foundation\Events\Dispatchable;

class PromotionEnrollmentWentLive
{
    use Dispatchable;

    public function __construct(
        public readonly string $promotion,
        public readonly mixed $offer,
        public readonly mixed $store,
    ) {}
}
