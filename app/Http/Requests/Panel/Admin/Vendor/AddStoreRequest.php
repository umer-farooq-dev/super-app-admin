<?php

namespace App\Http\Requests\Panel\Admin\Vendor;

use App\Http\Requests\Admin\Vendor\AdminStoreAddRequest;
use App\Services\System\ValidationErrorService;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

/**
 * A store added to an existing vendor from the admin's vendor page, where the business type is chosen on the form.
 *
 * The rules and messages are `AdminStoreAddRequest`'s (the helper class the admin's own add-store form also uses). The vendor
 * comes from the URL, not the form, so it is merged into the input before validating, exactly as the controller did inline.
 * The failure reply is the legacy `{errors: [{code, message}]}` list at HTTP 200 (doc section 128).
 */
class AddStoreRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['vendor_id' => $this->route('id')]);
    }

    /**
     * @return array<string, ValidationRule|array|string>
     */
    public function rules(): array
    {
        return AdminStoreAddRequest::rules(moduleChosenOnForm: true);
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return AdminStoreAddRequest::messages();
    }

    protected function failedValidation(Validator $validator): void
    {
        throw new HttpResponseException(
            response()->json(['errors' => app(ValidationErrorService::class)->format($validator)])
        );
    }
}
