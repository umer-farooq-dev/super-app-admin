<?php

namespace Modules\Rental\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Modules\Rental\Entities\TripCancelReason;

/**
 * A trip cancellation reason from the Rental Booking Setup tab: the reason in every language the
 * panel offers (reason[] beside lang[], the default first) and the user type it is for.
 */
class TripCancelReasonRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'reason' => 'required|array',
            'reason.0' => 'required|string|max:255',
            'reason.*' => 'nullable|string|max:255',
            'lang' => 'required|array',
            'user_type' => ['required', Rule::in(TripCancelReason::USER_TYPES)],
        ];
    }

    public function messages(): array
    {
        return [
            'reason.0.required' => translate('Default reason is required'),
        ];
    }

    /** The default-language reason and user type. */
    public function reasonData(): array
    {
        $defaultIndex = array_search('default', (array) $this->input('lang'), true);

        return [
            'reason' => (string) $this->input('reason.'.($defaultIndex === false ? 0 : $defaultIndex)),
            'user_type' => $this->input('user_type'),
        ];
    }

    public function translationInput(): array
    {
        return $this->only(['reason', 'lang']);
    }
}
