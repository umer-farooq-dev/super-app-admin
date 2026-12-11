<?php

namespace App\Http\Requests\Panel\Vendor\Store;

use App\CentralLogics\Helpers;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

/**
 * Adding an opening-hours row.
 *
 * Answers in the legacy list dialect at HTTP 200, because the schedule widget's JS reads
 * `data.errors` as a list — and because the overlap check in the controller answers in that same
 * shape, so a validation failure and an overlap have to look alike. See §5 D2.
 */
class AddScheduleRequest extends FormRequest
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
            'start_time' => 'required|date_format:H:i',
            'end_time' => 'required|date_format:H:i|after:start_time',
        ];
    }

    public function messages(): array
    {
        return [
            'end_time.after' => translate('messages.End time must be after the start time'),
        ];
    }

    public function payload(): array
    {
        return [
            'store_id' => Helpers::get_store_id(),
            'day' => $this->input('day'),
            'opening_time' => $this->input('start_time'),
            'closing_time' => $this->input('end_time'),
        ];
    }

    protected function failedValidation(Validator $validator): void
    {
        throw new HttpResponseException(
            response()->json(['errors' => Helpers::error_processor($validator)])
        );
    }
}
