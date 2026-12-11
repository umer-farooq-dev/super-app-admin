<?php

namespace App\Http\Requests\Pharmacy;

use App\Traits\Api\ApiValidationEnvelopeTrait;
use Illuminate\Foundation\Http\FormRequest;

class PharmacyStoreItemStockRequest extends FormRequest
{
    use ApiValidationEnvelopeTrait;

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'stock' => 'nullable|integer|min:0|max:99999999',
            'variation_stock' => 'nullable|array',
            'variation_stock.*' => 'integer|min:0|max:99999999',
        ];
    }
}
