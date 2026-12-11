<?php

namespace App\Http\Requests\Panel\Admin\System;

use App\Services\System\ValidationErrorService;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

/**
 * The zip an admin uploads to install an add-on.
 *
 * Same rule and same failure reply as `AddonController::upload()` had inline (doc section 127): the FIRST message only, as
 * `{status: 'error', message}` at HTTP 200, which the upload dialog shows. The size limit is in MB in `ADDON_MAX_FILE_SIZE`.
 */
class AddonUploadRequest extends FormRequest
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
            'file_upload' => 'required|mimes:zip|max:'.(ADDON_MAX_FILE_SIZE * 1024),
        ];
    }

    protected function failedValidation(Validator $validator): void
    {
        $error = app(ValidationErrorService::class)->format($validator);

        throw new HttpResponseException(
            response()->json(['status' => 'error', 'message' => $error[0]['message']])
        );
    }
}
