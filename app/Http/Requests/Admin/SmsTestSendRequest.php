<?php

namespace App\Http\Requests\Admin;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * The phone number a test SMS goes to.
 *
 * The regex is the original's and it is deliberately strict: a leading `+` and 6 to 15 digits, so a
 * local-format number is refused with "Enter the phone number with its country code" rather than
 * handed to a gateway that would reject it.
 */
class SmsTestSendRequest extends FormRequest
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
            'phone' => ['required', 'regex:/^\+[0-9]{6,15}$/'],
        ];
    }

    public function messages(): array
    {
        return [
            'phone.required' => translate('Enter the phone number to send the test SMS to.'),
            'phone.regex' => translate('Enter the phone number with its country code.'),
        ];
    }
}
