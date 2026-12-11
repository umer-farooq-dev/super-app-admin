<?php

namespace App\Http\Requests\Admin;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * The withdrawal-method form — serves both `store` and `update`.
 *
 * Shared rather than split into an Add/Update pair because the controller validated the two with
 * byte-identical rules. `id` carries no rule on update: the controller looks it up and refuses with
 * its own message when it is not found.
 *
 * `method_name` is **not** unique-checked. `store` goes through `updateOrCreate` keyed on the name,
 * so posting an existing name edits that method rather than creating a second one — which is the
 * behaviour, not an oversight, and a `unique` rule here would break it.
 */
class WithdrawalMethodFormRequest extends FormRequest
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
            'method_name' => 'required',
            'field_type' => 'required|array',
            'field_name' => 'required|array',
            'placeholder_text' => 'required|array',
        ];
    }
}
