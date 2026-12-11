<?php

namespace App\Http\Requests\Panel\Admin\Promotion;

use App\Services\Promotion\BogoOfferValidation;
use App\Services\System\ValidationErrorService;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

/**
 * The admin's "create a BOGO offer" form.
 *
 * Validation is the first thing `BogoOfferController::add()` does, so this can be a plain FormRequest (doc section 132). The rules and
 * messages are the ones the edit form shares, so they stay in `BogoOfferValidation` and are read from there. The failure reply is the
 * legacy `{errors: [{code, message}]}` list at HTTP 403 that the screen's JavaScript reads.
 */
class BogoOfferRequest extends FormRequest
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
        return app(BogoOfferValidation::class)->rules();
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return app(BogoOfferValidation::class)->messages();
    }

    protected function failedValidation(Validator $validator): void
    {
        throw new HttpResponseException(
            response()->json(['errors' => app(ValidationErrorService::class)->format($validator)], 403)
        );
    }
}
