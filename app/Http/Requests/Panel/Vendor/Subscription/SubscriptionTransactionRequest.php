<?php

namespace App\Http\Requests\Panel\Vendor\Subscription;

use App\CentralLogics\Helpers;
use Carbon\Carbon;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Shared by the subscription transaction list and its export — same filter inputs.
 *
 * Panel request — plain FormRequest (§5 D2). None of these were validated before.
 */
class SubscriptionTransactionRequest extends FormRequest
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
            'filter' => 'nullable|string|max:30',
            'plan_type' => 'nullable|string|max:30',
            'start_date' => 'nullable|date',
            'end_date' => 'nullable|date',
            'search' => 'nullable|string|max:255',
            'export_type' => 'nullable|in:excel,csv',
        ];
    }

    /**
     * `start_date`/`end_date` default to today, as they always have — the query only reads them
     * when `filter` is `custom`.
     *
     * @return array{store_id:mixed,filter:?string,plan_type:?string,from:string,to:string,search:?string}
     */
    public function filters(): array
    {
        return [
            'store_id' => Helpers::get_store_id(),
            'filter' => $this->input('filter'),
            'plan_type' => $this->input('plan_type'),
            'from' => $this->input('start_date') ?? Carbon::now()->format('Y-m-d'),
            'to' => $this->input('end_date') ?? Carbon::now()->format('Y-m-d'),
            'search' => $this->input('search'),
        ];
    }
}
