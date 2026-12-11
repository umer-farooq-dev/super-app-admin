<?php

namespace App\Events\Prescription;

use App\Models\PrescriptionOffer;
use Illuminate\Foundation\Events\Dispatchable;

class PrescriptionOfferSubmitted
{
    use Dispatchable;

    public function __construct(
        public readonly PrescriptionOffer $offer,
    ) {}
}
