<?php

namespace App\Http\Requests\Admin;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Adding an offline payment method.
 *
 * `method_name` is unique across the table. The three array rules carry the custom messages the
 * form shows; `customer_placeholder` and `is_required` are read but not validated, as before.
 */
class OfflinePaymentMethodAddRequest extends FormRequest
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
            'method_name' => 'required|unique:offline_payment_methods',
            'input_name' => 'required|array',
            'input_data' => 'required|array',
            'customer_input' => 'required|array',
        ];
    }

    public function messages(): array
    {
        return [
            'input_name.required' => translate('Payment information details required'),
            'input_data.required' => translate('Payment information details required'),
            'customer_input.required' => translate('Customer input information required'),
        ];
    }
}
