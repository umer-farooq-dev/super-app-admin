<?php

namespace App\Http\Requests\Panel\Vendor\Subscription;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Panel request — plain FormRequest (§5 D2). The rules are the controller's old inline set,
 * unchanged, so the same three messages come back in the same shape.
 */
class PackageBuyRequest extends FormRequest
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
            'package_id' => 'required',
            'store_id' => 'required',
            'payment_gateway' => 'required',
        ];
    }
}
