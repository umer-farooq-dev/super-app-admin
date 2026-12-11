<?php

namespace App\Http\Requests\Panel\Vendor\Item;

use App\CentralLogics\Helpers;
use App\Services\Item\VariationService;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

/**
 * Generating the generic modules' `choice_options` and priced `variations`.
 *
 * Same arrangement as FoodVariationGenerateRequest: the one declarative rule is here, and the rule
 * that needs to look inside the submitted values -- an attribute whose first option is empty --
 * comes from VariationService through an `after` callback.
 */
class VariationGenerateRequest extends FormRequest
{
    private ?array $result = null;

    public function authorize(): bool
    {
        return true;
    }

    /**
     * **Deliberately empty.** The old controller built a validator with `'choice' => 'required'`
     * and then never ran it -- it only ever reached into its message bag to report the three rules
     * below. So a request with no `choice` fell straight through to the success reply and generated
     * an empty list, and adding the rule here would be new behaviour rather than a refactor.
     *
     * Recorded as a finding in doc section 30.3 instead; enforcing it is the owner's call.
     *
     * @return array<string, ValidationRule|array|string>
     */
    public function rules(): array
    {
        return [];
    }

    /** @return array{choice_options: array, variations: array, error: string|null} */
    public function result(): array
    {
        return $this->result ??= app(VariationService::class)->choiceVariations($this->all());
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            if ($error = $this->result()['error']) {
                $validator->errors()->add('name', $error);
            }
        });
    }

    protected function failedValidation(Validator $validator): void
    {
        throw new HttpResponseException(
            response()->json(['errors' => Helpers::error_processor($validator)])
        );
    }
}
