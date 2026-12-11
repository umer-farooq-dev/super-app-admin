<?php

namespace App\Http\Requests\Panel\Vendor\Item;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * The category picker's select2 lookup. `q` is the typed term; `all` asks for an extra
 * "All" option at the end of the list.
 *
 * Panel request — plain FormRequest, so a failed validation redirects back with the error bag
 * rather than emitting the API envelope. See
 * Documentation/architecture/panel-refactor-implementation.md §5 D2.
 */
class CategoryNameListRequest extends FormRequest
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
            'q' => 'nullable|string|max:255',
            'all' => 'nullable',
        ];
    }

    public function filters(): array
    {
        return [
            'search' => (string) $this->input('q', ''),
        ];
    }

    public function wantsAllOption(): bool
    {
        return $this->has('all');
    }
}
