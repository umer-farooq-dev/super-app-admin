<?php

namespace Modules\AI\app\Http\Requests\Admin\Product;

use Illuminate\Contracts\Validation\Validator;

/** Admin product form → generate the variation setup. */
class VariationSetupRequest extends ProductAutoFillPanelRequest
{
    public function rules(): array
    {
        return [
            'name' => 'required|string|max:255',
            'description' => 'required',
        ];
    }

    public function messages(): array
    {
        return [
            'name.required' => translate('Please provide a default name so the AI can generate data.'),
            'name.max' => translate('The product name is too long.') . ' ' . translate('Character limit') . ': 255',
            'description.required' => translate('Please provide a default description so the AI can generate data.'),
        ];
    }

    /** A description that is only markup or whitespace is no description. */
    public function withValidator(Validator $validator): void
    {
        $this->descriptionEmptyValidation($this->input('description'), $validator);
    }
}
