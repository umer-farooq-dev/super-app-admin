<?php

namespace App\Http\Requests\Admin\Store;

use App\CentralLogics\Helpers;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

/**
 * The admin store screens' validation dialect.
 *
 * These forms post over AJAX and read `errors[].code` / `errors[].message`, so a failure is
 * `{"errors": [...]}` at **HTTP 200** -- not 422. `Helpers::error_processor()` walks
 * `$validator->errors()->getMessages()`, which means the order of the array `rules()` returns is
 * the order the page shows them in; keep rule order when editing a subclass.
 */
abstract class AdminStorePanelRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function failedValidation(Validator $validator): void
    {
        throw new HttpResponseException(
            response()->json(['errors' => Helpers::error_processor($validator)])
        );
    }
}
