<?php

namespace App\Http\Requests\Panel\Vendor\Item;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Panel request — plain FormRequest, so a failed validation redirects back with the error bag
 * rather than emitting the API envelope. See
 * Documentation/architecture/panel-refactor-implementation.md §5 D2.
 */
class ReviewExportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * `export_type` is this screen's name for the format (the category exports call the same
     * thing `type`). The template sends `excel` or `csv`; the old controller compared both
     * literally and returned NOTHING when neither matched, so the rule keeps those two values
     * and `nullable` is handled explicitly in the controller.
     *
     * @return array<string, ValidationRule|array|string>
     */
    public function rules(): array
    {
        return [
            'search' => 'nullable|string|max:255',
            'export_type' => 'nullable|in:excel,csv',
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
        return $this->input('export_type') === 'csv';
    }
}
