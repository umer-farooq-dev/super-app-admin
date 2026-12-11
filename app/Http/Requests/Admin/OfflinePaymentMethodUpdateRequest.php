<?php

namespace App\Http\Requests\Admin;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Editing an offline payment method.
 *
 * Same rules as the add request except that `method_name`'s uniqueness ignores the row being
 * edited. `id` itself carries no rule: a missing one simply matches nothing and the update affects
 * no rows, which is what the screen has always done.
 */
class OfflinePaymentMethodUpdateRequest extends FormRequest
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
            'method_name' => 'required|unique:offline_payment_methods,method_name,'.$this->input('id'),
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
