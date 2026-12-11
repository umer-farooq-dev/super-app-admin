<?php

namespace App\Http\Requests\Panel\Vendor\Item;

use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Same form as the add screen; the edit screen does not require a category, so it overrides
 * `rules()` and inherits the payload shaping.
 */
class AddonUpdateRequest extends AddonStoreRequest
{
    /**
     * Matches the old controller: the edit form does not send `category_id` as required, and
     * `name` is validated as a string rather than an array.
     *
     * @return array<string, ValidationRule|array|string>
     */
    public function rules(): array
    {
        return [
            'name' => 'required|max:191',
            'name.0' => 'required',
            'price' => 'required|numeric|between:0,999999999999.99',
        ];
    }

}
