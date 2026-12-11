<?php

namespace App\Http\Requests\Panel\Vendor\Business;

use App\CentralLogics\Helpers;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

/**
 * One opening-hours slot on the business schedule.
 *
 * The rules and the one custom message are the controller's originals, moved verbatim. The failure
 * reply is the legacy list dialect at HTTP 200, because the business-settings JS reads
 * `data.errors[i].message` and ignores the status (section 5 D2) -- a 422 would surface as nothing
 * at all on that screen.
 */
class ScheduleSlotRequest extends FormRequest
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
            'day' => 'required|integer|between:0,6',
            'start_time' => 'required|date_format:H:i',
            'end_time' => 'required|date_format:H:i|after:start_time',
        ];
    }

    public function messages(): array
    {
        return ['end_time.after' => translate('messages.End time must be after the start time')];
    }

    protected function failedValidation(Validator $validator): void
    {
        throw new HttpResponseException(
            response()->json(['errors' => Helpers::error_processor($validator)])
        );
    }
}
