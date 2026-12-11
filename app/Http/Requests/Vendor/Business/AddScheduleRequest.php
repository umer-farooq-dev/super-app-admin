<?php

namespace App\Http\Requests\Vendor\Business;

use App\Services\System\ValidationErrorService;
use App\Support\ApiEnvelope;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

/**
 * One opening-hours slot, from the vendor app (Business\ConfigController::addSchedule).
 *
 * The rules are the controller's originals, moved verbatim. The failure reply is the same 422
 * envelope the controller built: `translate()`d `{code, message}` errors from ValidationErrorService,
 * not BaseRequest's untranslated list with a rewritten top-level message.
 */
class AddScheduleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'day' => 'required|integer|between:0,6',
            'opening_time' => 'required|date_format:H:i:s',
            'closing_time' => 'required|date_format:H:i:s|after:opening_time',
        ];
    }

    protected function failedValidation(Validator $validator): void
    {
        $config = config('response.unprocessable_entity_422');

        throw new HttpResponseException(response()->json(
            ApiEnvelope::make($config, null, app(ValidationErrorService::class)->format($validator)),
            $config['http_response_code'] ?? 200,
            [],
            JSON_PRESERVE_ZERO_FRACTION
        ));
    }
}
