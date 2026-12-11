<?php

namespace App\Http\Requests\Panel\Vendor\Item;

use App\CentralLogics\Helpers;
use App\Services\Item\VariationService;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

/**
 * Generating the food module's variation structure from the product form.
 *
 * Three of the rules are not expressible as validation rules because each names the option it is
 * complaining about — min above max, an option with no values, a max above the number of values. So
 * they stay where they belong, in VariationService, and are reported here through an `after`
 * callback. The result is memoised so the controller does not pay for the work twice.
 *
 * The failure reply is the legacy list dialect at HTTP 200, because the form's JS reads
 * `data.errors[i].message`. See section 5 D2.
 */
class FoodVariationGenerateRequest extends FormRequest
{
    private ?array $result = null;

    public function authorize(): bool
    {
        return true;
    }

    /**
     * **Deliberately empty.** The old controller built a validator with `'options' => 'required'`
     * and then never ran it -- it only ever reached into its message bag to report the three rules
     * below. So a request with no `options` fell straight through to the success reply and generated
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

    /** @return array{variations: array, error: string|null} */
    public function result(): array
    {
        return $this->result ??= app(VariationService::class)->foodVariations((array) $this->input('options', []));
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            if ($error = $this->result()['error']) {
                // Under `name`, which is the key the form's JS looks for.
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
