<?php

namespace App\Http\Requests\Panel\Vendor\Store;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/** Panel request — plain FormRequest (§5 D2). */
class StockSetupRequest extends FormRequest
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
            'show_low_stock_count' => 'nullable|in:1',
            'minimum_stock_for_warning' => 'nullable|integer|min:0|max:999999999',
        ];
    }

    public function messages(): array
    {
        return [
            'minimum_stock_for_warning.integer' => translate('messages.Minimum stock for warning must be an integer'),
        ];
    }

    /** The checkbox is either present or absent; the stored column is 1 or 0. */
    public function payload(): array
    {
        return [
            'show_low_stock_count' => $this->has('show_low_stock_count') ? 1 : 0,
            'minimum_stock_for_warning' => (int) ($this->input('minimum_stock_for_warning') ?? 0),
        ];
    }
}
