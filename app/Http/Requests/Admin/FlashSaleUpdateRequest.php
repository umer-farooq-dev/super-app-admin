<?php

namespace App\Http\Requests\Admin;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * The flash-sale form (Update).
 *
 * The add and edit forms validate identically, so this pair exists only to keep the folder's
 * Add/Update convention; both extend the same rule set.
 *
 * `start_date` and `end_date` now carry `date` as well as `required`. They did not, and the service
 * then built `new DateTime($value)` from whatever arrived — which throws `DateMalformedStringException`
 * on an unparseable string, so the screen answered **500** instead of showing the field as invalid
 * (doc section 49, family B).
 *
 * The rule is not a tightening: Laravel's `date` passes exactly when `strtotime()` succeeds, and
 * `new DateTime()` throws exactly when it fails, so every value the form could previously save still
 * validates. Only the values that used to crash now come back as a field error.
 */
class FlashSaleUpdateRequest extends FormRequest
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
            'title' => 'required|max:100',
            'title.0' => 'required',
            'start_date' => 'required|date',
            'end_date' => 'required|date',
            'admin_discount_percentage' => 'required|min:0.01|max:100',
            'vendor_discount_percentage' => 'required|min:0.01|max:100',
        ];
    }

    public function messages(): array
    {
        return [
            'title.required' => translate('messages.Title is required'),
            'title.0.required' => translate('Default data is required'),
        ];
    }
}
