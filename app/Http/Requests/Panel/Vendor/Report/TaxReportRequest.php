<?php

namespace App\Http\Requests\Panel\Vendor\Report;

use Carbon\Carbon;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * The store's VAT/tax report — screen and export share this request.
 *
 * Panel request — plain FormRequest, so a failed validation redirects back with the error bag
 * rather than emitting the API envelope. See
 * Documentation/architecture/panel-refactor-implementation.md §5 D2.
 */
class TaxReportRequest extends FormRequest
{
    private const DATE_FORMAT = 'm/d/Y';

    public function authorize(): bool
    {
        return true;
    }

    /**
     * `dates` arrives from the range picker as "m/d/Y - m/d/Y". It was previously unvalidated and
     * fed straight into `explode(' - ')` + `Carbon::createFromFormat()`, so a malformed value
     * threw an unhandled InvalidFormatException. The regex keeps the shape; the default below
     * keeps the old "last 7 days" behaviour when nothing is sent.
     *
     * @return array<string, ValidationRule|array|string>
     */
    public function rules(): array
    {
        return [
            'store_id' => 'nullable|integer',
            'dates' => ['nullable', 'string', 'regex:#^\d{2}/\d{2}/\d{4}\s-\s\d{2}/\d{2}/\d{4}$#'],
            'search' => 'nullable|string|max:255',
            'export_type' => 'nullable|in:excel,csv',
            'tab' => 'nullable|in:order,rental,service',
        ];
    }

    public function messages(): array
    {
        return [
            'dates.regex' => translate('messages.Invalid date range'),
        ];
    }

    public function dateRange(): string
    {
        return $this->input('dates')
            ?: now()->subDays(6)->format(self::DATE_FORMAT).' - '.now()->format(self::DATE_FORMAT);
    }

    public function filters(): array
    {
        [$from, $to] = explode(' - ', $this->dateRange());

        return [
            'search' => $this->input('search'),
            'start_date' => Carbon::createFromFormat(self::DATE_FORMAT, trim($from))->startOfDay(),
            'end_date' => Carbon::createFromFormat(self::DATE_FORMAT, trim($to))->endOfDay(),
        ];
    }

    public function isCsv(): bool
    {
        return $this->input('export_type') === 'csv';
    }
}
