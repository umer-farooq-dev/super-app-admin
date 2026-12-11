<?php

namespace App\Http\Requests\Panel\Admin\Promotion;

use App\Services\System\ValidationErrorService;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

/**
 * The store the "Select Item" picker of the BOGO Add Store drawer is asking about.
 *
 * Validation is the first thing `BogoOfferController::getStoreItems()` does (doc section 132). The failure reply is the legacy
 * `{errors: [{code, message}]}` list at HTTP 403.
 */
class BogoStoreItemsRequest extends FormRequest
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
        return ['store_id' => 'required|integer'];
    }

    protected function failedValidation(Validator $validator): void
    {
        throw new HttpResponseException(
            response()->json(['errors' => app(ValidationErrorService::class)->format($validator)], 403)
        );
    }
}
