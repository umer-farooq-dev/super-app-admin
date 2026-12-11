<?php

namespace App\Http\Requests\Admin;

use Illuminate\Validation\Rule;

class MedicineFormUpdateRequest extends OffcanvasFormRequest
{
    public function rules(): array
    {
        return [
            'name' => 'required|array',
            'name.0' => [
                'required',
                'string',
                'max:100',
                Rule::unique('medicine_forms', 'name')->ignore($this->route('id')),
            ],
            'name.*' => 'nullable|string|max:100',
            'lang' => 'required|array',
        ];
    }

    public function messages(): array
    {
        return [
            'name.0.required' => translate('messages.Default name is required'),
            'name.0.max' => translate('messages.Medicine form name may not be greater than 100 characters'),
            'name.*.max' => translate('messages.Medicine form name may not be greater than 100 characters'),
            'name.0.unique' => translate('messages.A medicine form with this name already exists'),
        ];
    }

    public function payload(): array
    {
        return [
            'name' => trim((string) $this->input('name.0')),
            'translations' => $this->input('name', []),
            'lang' => $this->input('lang', []),
        ];
    }
}
