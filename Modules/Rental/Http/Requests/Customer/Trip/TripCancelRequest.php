<?php

namespace Modules\Rental\Http\Requests\Customer\Trip;

use Modules\Rental\Entities\TripCancelReason;
use Modules\Rental\Services\Trip\TripCancelReasonService;

class TripCancelRequest extends TripTargetRequest
{
    public function rules(): array
    {
        return parent::rules() + [
            // One of the active customer reasons (GET rental/customer/trip/cancellation-reasons).
            'cancellation_reason' => ['required', 'string', 'max:255', function ($attribute, $value, $fail) {
                if (! app(TripCancelReasonService::class)->isActiveReason(TripCancelReason::CUSTOMER, $value)) {
                    $fail(translate('messages.Select a valid cancellation reason'));
                }
            }],
            'cancellation_note' => 'nullable|string|max:1000',
        ];
    }
}
