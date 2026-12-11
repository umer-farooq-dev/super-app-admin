<?php

namespace App\Http\Requests\Admin;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * One reason on the order-cancellation settings screen — serves both `store` and `update`.
 *
 * Shared rather than split into Add/Update pairs because the controller validated the two with
 * byte-identical rules, and `update` does not validate `reason_id` at all: the service `findOrFail`s
 * it, so a bad id answers 404 rather than a validation error. Preserved.
 *
 * `'reason' => 'max:255'` looks like a length limit and is not. `reason` arrives as an **array**
 * of per-locale strings, and `max` on an array counts items — so a 300-character reason has always
 * been accepted and still is. Probed on both sides before this moved (doc section 44).
 */
class OrderCancelReasonRequest extends FormRequest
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
            'reason' => 'required|max:255',
            'user_type' => 'required|max:50',
            'reason.0' => 'required',
        ];
    }

    public function messages(): array
    {
        return ['reason.0.required' => translate('Default reason is required')];
    }
}
