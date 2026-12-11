<?php

namespace Modules\Rental\Http\Requests\Vendor\Trip;

class TripStatusRequest extends TripTargetRequest
{
    public function rules(): array
    {
        return parent::rules() + [
            // Cancelling (deny) takes one of the active provider reasons (GET rental/vendor/trip/cancellation-reasons).
            'cancellation_reason' => ['required_if:trip_status,canceled', 'nullable', 'string', 'max:255', function ($attribute, $value, $fail) {
                if ($this->input('trip_status') === 'canceled'
                    && ! app(\Modules\Rental\Services\Trip\TripCancelReasonService::class)->isActiveReason(\Modules\Rental\Entities\TripCancelReason::PROVIDER, $value)) {
                    $fail(translate('messages.Select a valid cancellation reason'));
                }
            }],
            'cancellation_note' => 'nullable|string|max:1000',
            'trip_status' => [$this->is('*/settlement-preview') ? 'nullable' : 'required', 'in:confirmed,ongoing,completed,canceled'],
            // Completion: when the vehicle came back, and the fuel / toll the customer bears.
            'returned_at' => 'nullable|date',
            'fuel_cost' => 'nullable|numeric|min:0',
            'toll_cost' => 'nullable|numeric|min:0',
            'settlement_note' => 'nullable|string|max:500',
        ];
    }

    public function payload(): array
    {
        return [
            'trip_status' => $this->input('trip_status'),
            'cancellation_reason' => $this->input('cancellation_reason'),
            'cancellation_note' => $this->input('cancellation_note'),
            'returned_at' => $this->input('returned_at'),
            'fuel_cost' => $this->input('fuel_cost'),
            'toll_cost' => $this->input('toll_cost'),
            'settlement_note' => $this->input('settlement_note'),
        ];
    }
}
