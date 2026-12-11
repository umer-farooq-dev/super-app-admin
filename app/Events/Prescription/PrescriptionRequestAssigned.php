<?php

namespace App\Events\Prescription;

use App\Models\PrescriptionRequest;
use Illuminate\Foundation\Events\Dispatchable;

class PrescriptionRequestAssigned
{
    use Dispatchable;

    public function __construct(
        public readonly PrescriptionRequest $prescriptionRequest,
    ) {}
}
