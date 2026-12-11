<?php

namespace App\Http\Requests\Admin;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Changing a token's webhook url.
 *
 * `nullable` on purpose: the screen clears the url by posting it empty, and the service turns that
 * into null. Not merged with ErpApiTokenStoreRequest, where the url is required.
 */
class ErpApiTokenWebhookRequest extends FormRequest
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
            'webhook_url' => 'nullable|url|max:500',
        ];
    }
}
