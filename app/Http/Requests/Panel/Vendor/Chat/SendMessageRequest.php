<?php

namespace App\Http\Requests\Panel\Vendor\Chat;

use App\CentralLogics\Helpers;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

/**
 * Sending a chat reply.
 *
 * `reply` is required **only when no images are attached** — an image-only message is valid, which
 * is why the old controller ran its validator inside the `else` branch of the image check rather
 * than at the top. `sometimes` plus `required_without` says the same thing declaratively.
 *
 * The failure reply is the legacy list dialect at HTTP 200, because the chat pane's JS reads
 * `data.errors[i].message`. See §5 D2.
 */
class SendMessageRequest extends FormRequest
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
            'reply' => 'required_without:images',
        ];
    }

    /**
     * `required_without` has its own wording ("… is required when images is not present"), and the
     * old inline rule was a plain `required`. The vendor sees this text in a toast, so it is pinned
     * to the message they saw before.
     */
    public function messages(): array
    {
        return [
            'reply.required_without' => trans('validation.required', ['attribute' => 'reply']),
        ];
    }

    protected function failedValidation(Validator $validator): void
    {
        throw new HttpResponseException(
            response()->json(['errors' => Helpers::error_processor($validator)])
        );
    }
}
