<?php

namespace App\Http\Requests\Panel\Vendor\Report;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Shared by all seven store-earning endpoints — the page, the five ajax panels and the export.
 * They take the same filter inputs, so one class covers them.
 *
 * Panel request — plain FormRequest, so a failed validation redirects back with the error bag
 * rather than emitting the API envelope. See
 * Documentation/architecture/panel-refactor-implementation.md §5 D2.
 */
class StoreEarningReportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * `filter`, `type` and `export_type` were all previously unvalidated and read straight off the
     * query string. `ReportGeneratorTrait::resolveDateFilter()` only treats `custom` specially and
     * passes anything else through as a named range, so an unknown value reached the report
     * queries verbatim.
     *
     * @return array<string, ValidationRule|array|string>
     */
    public function rules(): array
    {
        return [
            'filter' => 'nullable|string|max:30',
            'from' => 'nullable|date',
            'to' => 'nullable|date',
            'type' => 'nullable|in:order,expense,subscription',
            'export_type' => 'nullable|in:excel,csv',
            'search' => 'nullable|string|max:255',
        ];
    }

    public function transactionType(): string
    {
        return $this->query('type', 'order');
    }

    public function isCsv(): bool
    {
        return $this->query('export_type', 'excel') === 'csv';
    }

    /** The page's filter chip counts an active, non-default range. */
    public function activeFilterCount(): int
    {
        $filter = $this->query('filter');

        return $filter && $filter !== 'all_time' ? 1 : 0;
    }
}
