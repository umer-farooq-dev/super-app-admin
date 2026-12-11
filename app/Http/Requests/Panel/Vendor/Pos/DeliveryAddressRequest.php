<?php

namespace App\Http\Requests\Panel\Vendor\Pos;

use App\CentralLogics\Helpers;
use App\Rules\PhoneNumber;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

/**
 * The delivery address a POS order is going to.
 *
 * The failure reply is the legacy list dialect at HTTP 200, because the POS screen's JS reads
 * `data.errors[i].message` (section 5 D2).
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
            response()->json(['errors' => Helpers::error_processor($validator)])
        );
    }
}
