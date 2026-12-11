<?php

namespace App\Http\Requests\Panel\Admin\Pos;

use App\Rules\PhoneNumber;
use App\Services\System\ValidationErrorService;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

/**
 * The delivery address a POS order is going to, as the ADMIN's POS screen posts it.
 *
 * Same rules and the same failure reply as the vendor panel's `Vendor\Pos\DeliveryAddressRequest`, but a separate class on purpose
 * (D15: the two panels are kept apart). The reply is the legacy `{errors: [{code, message}]}` list at HTTP 200, because the POS
 * screen's JS reads `data.errors[i].message`. It used to be built inline in `POSController::addDeliveryInfo()` (doc section 128).
 */
class DeliveryAddressRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array|string>
     */
    public function rules(): array
    {
        return [
            'contact_person_name' => 'required',
            'contact_person_number' => PhoneNumber::rules(),
            'longitude' => 'required',
            'latitude' => 'required',
        ];
    }

    protected function failedValidation(Validator $validator): void
    {
        throw new HttpResponseException(
            response()->json(['errors' => app(ValidationErrorService::class)->format($validator)])
        );
    }
}
