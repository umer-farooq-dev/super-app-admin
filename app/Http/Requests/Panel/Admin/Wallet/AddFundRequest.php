<?php

namespace App\Http\Requests\Panel\Admin\Wallet;

use App\Library\AjaxResponse;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

/**
 * The admin's "add fund to a customer's wallet" form.
 *
 * The rules and the failure reply are the ones `CustomerWalletController::add_fund()` used to build inline (doc section 127):
 * the ajax reply with the messages grouped by field, at HTTP 422.
 */
class AddFundRequest extends FormRequest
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
            'customer_id' => 'required|exists:users,id',
            'amount' => 'required|numeric|min:.01',
            'reference' => 'nullable|string|max:191',
        ];
    }

    protected function failedValidation(Validator $validator): void
    {
        throw new HttpResponseException(
            AjaxResponse::invalid($validator->errors()->messages())->toResponse($this)
        );
    }
}
