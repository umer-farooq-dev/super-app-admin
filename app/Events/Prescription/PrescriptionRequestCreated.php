<?php

namespace App\Events\Prescription;

use App\Models\PrescriptionRequest;
use Illuminate\Foundation\Events\Dispatchable;

class PrescriptionRequestCreated
{
    use Dispatchable;

    public function __construct(
        public readonly PrescriptionRequest $prescriptionRequest,
    ) {}
}
