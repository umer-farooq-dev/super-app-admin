<?php

namespace App\Traits\Api;

use App\Support\ApiEnvelope;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Http\Exceptions\HttpResponseException;

trait ApiValidationEnvelopeTrait
{
    protected function failedValidation(Validator $validator): void
    {
        if (! $this->is('api/*')) {
            parent::failedValidation($validator);

            return;
        }

        $payload = ApiEnvelope::make(
            config('response.unprocessable_entity_422'),
            null,
            ApiEnvelope::errorList($validator->errors()->getMessages()),
        );
        $payload['message'] = $validator->errors()->first() ?: $payload['message'];

        throw new HttpResponseException(response()->json($payload, 422));
    }
}
