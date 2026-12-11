<?php

namespace App\Http\Requests\Panel\Vendor\Pos;

use App\Rules\EmailAddress;
use App\Rules\PhoneNumber;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * A customer created at the POS counter.
 *
 * No `failedValidation` override: this form posts normally and the screen reads the field-keyed
 * error bag, which is the panel's default dialect (section 5 D2) — the same thing the controller's
 * inline `$request->validate()` produced.
 */
class CustomerStoreRequest extends FormRequest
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
            'f_name' => 'required',
            'l_name' => 'required',
            'email' => EmailAddress::rules('required', 'users'),
            'phone' => PhoneNumber::rules('required', 'users'),
        ];
    }
}
