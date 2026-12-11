<?php

namespace App\Http\Requests\Panel\Vendor\Report;

use App\CentralLogics\Helpers;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Shared by the payout report page and its export.
 *
 * Panel request — plain FormRequest (§5 D2).
 */
class DisbursementReportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * `status` and `payment_method_id` both default to the string `all`, which the query reads as
     * "no filter", so they are validated as free-form rather than against a status list — a
     * stricter rule would reject the very default the screen sends.
     *
     * @return array<string, ValidationRule|array|string>
     */
    public function rules(): array
    {
        return [
            'filter' => 'nullable|string|max:30',
            'from' => 'nullable|date',
            'to' => 'nullable|date',
            'search' => 'nullable|string|max:255',
            'status' => 'nullable|string|max:30',
            'payment_method_id' => 'nullable|string|max:30',
        ];
    }

    /**
     * @return array{vendor_id:mixed,filter:string,from:?string,to:?string,search:?string,status:string,payment_method_id:string}
     */
    public function filters(): array
    {
        $filter = $this->query('filter', 'all_time');
        $custom = $filter === 'custom';

        return [
            // Payouts are the vendor's, one for all their stores (multi-store plan, decision #17).
            'vendor_id' => Helpers::get_vendor_id(),
            'filter' => $filter,
            'from' => $custom ? ($this->input('from') ?? null) : null,
            'to' => $custom ? ($this->input('to') ?? null) : null,
            'search' => $this->input('search') ?? null,
            'status' => $this->query('status', 'all'),
            'payment_method_id' => $this->query('payment_method_id', 'all'),
        ];
    }
}
