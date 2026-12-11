<?php

namespace App\Http\Requests\Admin;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Editing an automated chat message.
 *
 * Two things here are deliberate and were proved by probe, not read (doc section 44.2):
 *
 * 1. `message.*` is spelled correctly, unlike the add request's `message>*`, so a long message is
 *    refused on edit and accepted on create. The asymmetry is HEAD's.
 * 2. Because `message.0` carries an explicit rule, Laravel drops the wildcard rule for index 0 —
 *    so the **default** locale is never length-checked and only `message.1` upward is. Writing
 *    `message.*` and `message.0` as two separate keys is what produces that, so they stay separate.
 *
 * `message_id` carries no rule: the service `findOrFail`s it, so a bad id answers 404.
 */
class AutomatedMessageUpdateRequest extends FormRequest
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
            'message.*' => 'max:255',
            'message.0' => 'required',
        ];
    }

    public function messages(): array
    {
        return ['message.0.required' => translate('Default message is required')];
    }
}
