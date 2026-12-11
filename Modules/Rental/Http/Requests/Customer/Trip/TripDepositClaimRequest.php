<?php

namespace Modules\Rental\Http\Requests\Customer\Trip;

/**
 * The customer claims a self-driven trip's security deposit: to the wallet, or offline through an
 * existing offline payment method with that method's customer fields (`offline_info`).
 */
class TripDepositClaimRequest extends TripTargetRequest
{
    public function rules(): array
    {
        return parent::rules() + [
            'method' => 'required|in:wallet,offline',
            'offline_method_id' => 'required_if:method,offline|nullable|integer',
            'offline_info' => 'nullable|array',
            'offline_info.*' => 'nullable|string|max:191',
        ];
    }
}
