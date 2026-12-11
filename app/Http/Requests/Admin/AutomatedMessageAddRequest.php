<?php

namespace App\Http\Requests\Admin;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Adding an automated chat message.
 *
 * **`'message>*'` is a typo for `'message.*'` and is kept.** It names a field that is never posted,
 * so no length limit has ever applied on create — a 300-character message is accepted and the
 * varchar(255) column silently truncates it. `AutomatedMessageUpdateRequest` has the same rule
 * spelled correctly, so the same input is refused on edit. Both sides were probed before this moved
 * (doc section 44.2); making the rule real here would start rejecting input the screen accepts.
 */
class AutomatedMessageAddRequest extends FormRequest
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
            'message>*' => 'max:255',
            'message.0' => 'required',
        ];
    }

    public function messages(): array
    {
        return ['message.0.required' => translate('Default message is required')];
    }
}
