<?php

namespace Modules\AI\app\Http\Requests\Admin\Product;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Modules\AI\app\Traits\ConversationTrait;

/**
 * The product AI assistant's panel dialect: every message joined into one `message` string.
 *
 * `ConversationTrait::inputValidationErrors()` is the screen's own formatter, so it is used here
 * rather than reproduced -- the JS shows `message` and nothing else.
 *
 * **Not the `Vendor\Product\*` requests**: those are the vendor app's and their rules differ --
 * `GeneralAndPriceDataRequest` requires `module_type` and drops this screen's `max:255` on the
 * name along with its three custom messages. Sharing one would change whichever surface lost.
 */
abstract class ProductAutoFillPanelRequest extends FormRequest
{
    use ConversationTrait;

    public function authorize(): bool
    {
        return true;
    }

    protected function failedValidation(Validator $validator): void
    {
        throw new HttpResponseException(
            response()->json($this->inputValidationErrors($validator->errors()->toArray()), 422)
        );
    }
}
