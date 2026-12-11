<?php

namespace Modules\AI\app\Http\Requests\Admin\Product;

use App\CentralLogics\Helpers;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Http\Exceptions\HttpResponseException;

/**
 * Admin product form → the remaining variation fields.
 *
 * Unlike its eight siblings this endpoint answers `{"errors": [...]}` at **403**, not the joined
 * `message` at 422, so it overrides the dialect rather than inheriting it. That asymmetry is the
 * screen's own.
 */
class OtherVariationDataRequest extends ProductAutoFillPanelRequest
{
    public function rules(): array
    {
        return [
            'name' => 'required',
            'description' => 'required',
        ];
    }

    /**
     * A description that is only markup or whitespace is no description. The check lived in the
     * controller against a `$validator` the move to this request removed, so every call failed
     * with "Undefined variable"; it runs here now, as in VariationSetupRequest.
     */
    public function withValidator(Validator $validator): void
    {
        $this->descriptionEmptyValidation($this->input('description'), $validator);
    }

    protected function failedValidation(Validator $validator): void
    {
        throw new HttpResponseException(
            response()->json(['errors' => Helpers::error_processor($validator)], 403)
        );
    }
}
