<?php

namespace App\Http\Requests\Panel\Vendor\Report;

use App\Support\Vendor\StoreContext;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Shared by the expense report page and its export — they read the same filter inputs.
 *
 * Panel request — plain FormRequest, so a failure redirects back with the error bag rather than
 * emitting the API envelope (§5 D2).
 */
class ExpenseReportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * None of these were validated before; `filter` in particular went straight into
     * `Expense::applyDateFilter()`, which passes an unrecognised value through as "no range".
     *
     * @return array<string, ValidationRule|array|string>
     */
    public function rules(): array
    {
        return [
            'store_id' => 'nullable|integer',
            'filter' => 'nullable|string|max:30',
            'from' => 'nullable|date',
            'to' => 'nullable|date',
            'search' => 'nullable|string|max:255',
            'type' => 'nullable|in:excel,csv',
            'tab' => 'nullable|in:order,rental,service',
        ];
    }

    /**
     * `from`/`to` only count when the range is `custom`; for a named range they are ignored, which
     * is what `applyDateFilter` expects.
     *
     * @return array{store_id:mixed,filter:string,from:?string,to:?string,search:?string}
     */
    public function filters(): array
    {
        $filter = $this->query('filter', 'all_time');
        $custom = $filter === 'custom';

        return [
            // The selected store, or at the Business level the vendor's stores (multi-store plan).
            'store_id' => StoreContext::reportStoreIds($this->input('store_id')),
            'filter' => $filter,
            'from' => $custom ? ($this->input('from') ?? null) : null,
            'to' => $custom ? ($this->input('to') ?? null) : null,
            'search' => $this->input('search') ?? null,
        ];
    }
}
