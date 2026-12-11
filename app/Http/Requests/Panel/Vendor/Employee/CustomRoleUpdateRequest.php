<?php

namespace App\Http\Requests\Panel\Vendor\Employee;

use App\CentralLogics\Helpers;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;

/**
 * Same form as the add screen; only the unique rule and one message differ, so it extends the
 * store request rather than repeating the payload shaping.
 *
 * The extra message is not an oversight being carried over blindly: the add screen has never
 * defined `name.unique`, so a duplicate there shows Laravel's own wording while the edit screen
 * shows the translated one. Both are preserved exactly (R2).
 */
class CustomRoleUpdateRequest extends CustomRoleStoreRequest
{
    /**
     * @return array<string, ValidationRule|array|string>
     */
    public function rules(): array
    {
        // Only the unique rule differs; the rest -- including the `modules` whitelist -- stays in
        // one place so the two screens cannot accept different things.
        return array_replace(parent::rules(), [
            'name' => [
                'required',
                Rule::unique('employee_roles')->where(fn ($query) => $query
                    ->where('vendor_id', Helpers::get_vendor_id())
                    ->where('id', '<>', $this->route('id'))),
            ],
        ]);
    }

    public function messages(): array
    {
        return parent::messages() + [
            'name.unique' => translate('messages.Role name already taken!'),
        ];
    }
}
