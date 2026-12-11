<?php

namespace App\Http\Requests\Panel\Admin\Conversation;

use App\Services\System\ValidationErrorService;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Validation\Rule;

/**
 * An admin's reply in a conversation with a customer or delivery man.
 *
 * A reply with pictures needs no text, so the text is required only when the request carries no `images` field at all (the
 * same `has()` test `ConversationController::store()` made before validating inline, doc section 127). The failure reply is
 * the legacy `{errors: [{code, message}]}` list at HTTP 200, which the chat screen reads.
 */
class ReplyRequest extends FormRequest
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
            'reply' => Rule::requiredIf(fn () => ! $this->has('images')),
        ];
    }

    protected function failedValidation(Validator $validator): void
    {
        throw new HttpResponseException(
            response()->json(['errors' => app(ValidationErrorService::class)->format($validator)])
        );
    }
}
