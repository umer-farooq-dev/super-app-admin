<?php

namespace App\Events\Prescription;

use App\Models\PrescriptionRequest;
use Illuminate\Foundation\Events\Dispatchable;

class PrescriptionRequestCancelled
{
    use Dispatchable;

    public function __construct(
        public readonly PrescriptionRequest $prescriptionRequest,
    ) {}
}
