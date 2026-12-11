<?php

namespace App\Http\Requests\Panel\Vendor\Item;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Panel request — plain FormRequest (§5 D2).
 *
 * `priority` had **no validation at all** on this endpoint, while the add and edit forms restrict it
 * to `in:0,1,2` (`App\Http\Requests\StoreCategoryUpdateRequest`). That mismatch was reachable:
 * `resources/views/file-exports/store-category-export.blade.php` maps the value with a `match` that
 * has no `default` arm, so one request setting a priority of 3 made the whole category export throw
 * "Unhandled match case 3" from then on. Same rule as the form now, so the two cannot disagree.
 */
class StoreCategoryPriorityRequest extends FormRequest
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
            'priority' => 'nullable|integer|in:0,1,2',
        ];
    }
}
