<?php

namespace App\Http\Requests\Panel\Vendor\Item;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Serves both category exports (main list and sub-category list) — they take the same two
 * inputs, so one class covers both rather than two near-identical ones.
 *
 * Panel request — plain FormRequest, so a failed validation redirects back with the error bag
 * rather than emitting the API envelope. See
 * Documentation/architecture/panel-refactor-implementation.md §5 D2.
 */
class CategoryExportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * `type` was previously unvalidated and compared with `== 'csv'`, so anything that was not
     * the literal "csv" silently produced an xlsx. The templates send `type=excel` for the
     * spreadsheet link (`vendor-views/category/index.blade.php`), NOT `type=xlsx` — so `excel`
     * has to be accepted or the export link redirects back with a validation error. `xlsx` is
     * allowed too, for anyone who guesses it from the filename.
     *
     * @return array<string, ValidationRule|array|string>
     */
    public function rules(): array
    {
        return [
            'search' => 'nullable|string|max:255',
            'type' => 'nullable|in:csv,excel,xlsx',
        ];
    }

    public function filters(): array
    {
        return [
            'search' => $this->filled('search') ? trim((string) $this->input('search')) : null,
        ];
    }

    public function isCsv(): bool
    {
        return $this->input('type') === 'csv';
    }
}
