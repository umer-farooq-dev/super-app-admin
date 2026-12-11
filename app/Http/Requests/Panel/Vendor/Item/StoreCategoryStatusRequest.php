<?php

namespace App\Http\Requests\Panel\Vendor\Item;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Panel request — plain FormRequest (§5 D2).
 *
 * `id` and `status` both arrived unvalidated; `status` is cast to `(int)` and written straight to a
 * boolean column, so anything other than 0 or 1 was silently coerced.
 */
class StoreCategoryStatusRequest extends FormRequest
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
            'id' => 'required|integer',
            'status' => 'required|in:0,1',
        ];
    }
}
