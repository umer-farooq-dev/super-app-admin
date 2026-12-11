<?php

namespace App\Http\Requests\Panel\Vendor\Store;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/** Panel request — plain FormRequest (§5 D2). Rules and messages are the controller's, unchanged. */
class StoreSetupRequest extends FormRequest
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
            'minimum_order' => 'required|numeric|min:0.01',
            'gst' => 'required_if:gst_status,1',
            'extra_packaging_amount' => 'required_if:extra_packaging_status,1',
            'per_km_delivery_charge' => 'required_with:minimum_delivery_charge|nullable|numeric|min:0|max:999999999',
            'minimum_delivery_charge' => 'required_with:per_km_delivery_charge|nullable|numeric|min:0|max:99999999.99',
            'maximum_shipping_charge' => 'nullable|numeric|min:0|max:999999999',
        ];
    }

    public function messages(): array
    {
        return [
            'minimum_order.min' => translate('messages.Minimum order amount must be greater than 0'),
            'gst.required_if' => translate('GST can not be empty'),
            'extra_packaging_amount.required_if' => translate('messages.Extra packaging amount can not be empty'),
            'per_km_delivery_charge.min' => translate('messages.Delivery charge per unit cannot be negative'),
            'minimum_delivery_charge.min' => translate('messages.Minimum delivery charge cannot be negative'),
            'maximum_shipping_charge.min' => translate('messages.Maximum delivery charge cannot be negative'),
        ];
    }

    /**
     * True when a maximum was supplied and the minimum exceeds it.
     *
     * Left as a separate check rather than a `gte` rule because the old code answered it with a
     * Toastr and a redirect, not with an error bag entry, and the screen reads it that way.
     */
    public function deliveryChargeRangeIsInverted(): bool
    {
        return isset($this['maximum_shipping_charge'])
            && $this['minimum_delivery_charge'] > $this['maximum_shipping_charge'];
    }
}
