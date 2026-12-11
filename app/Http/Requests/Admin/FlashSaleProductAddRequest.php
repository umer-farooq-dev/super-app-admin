<?php

namespace App\Http\Requests\Admin;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Adding one item to a flash sale.
 *
 * `discount` is `required_if:discount_type,percent,amount`, so the `current_active_discount` type
 * posts no figure and reads the item's own standing discount instead.
 */
class FlashSaleProductAddRequest extends FormRequest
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
            'item_id' => 'required',
            'stock' => 'required|min:1',
            'discount_type' => 'required',
            'discount' => 'required_if:discount_type,percent,amount',
        ];
    }

    public function messages(): array
    {
        return ['item_id.required' => translate('messages.Product is required')];
    }
}
