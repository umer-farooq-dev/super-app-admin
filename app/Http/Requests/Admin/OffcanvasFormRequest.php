<?php

namespace App\Http\Requests\Admin;

use App\CentralLogics\Helpers;
use App\Http\Middleware\AjaxActionResponse;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

abstract class OffcanvasFormRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function failedValidation(Validator $validator): void
    {
        if (! $this->ajax() || $this->hasHeader(AjaxActionResponse::HEADER)) {
            parent::failedValidation($validator);

            return;
        }

        throw new HttpResponseException(
            response()->json(['errors' => Helpers::error_processor($validator)]),
        );
    }
}
