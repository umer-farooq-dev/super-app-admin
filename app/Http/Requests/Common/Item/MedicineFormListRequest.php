<?php

namespace App\Http\Requests\Common\Item;

use App\Http\Requests\BaseRequest;

class MedicineFormListRequest extends BaseRequest
{
    public function rules(): array
    {
        return [
            'search' => 'nullable|string|max:100',
            'limit' => 'nullable|integer|min:1|max:100',
            'offset' => 'nullable|integer|min:1',
        ];
    }

    public function filters(): array
    {
        return [
            'search' => $this->input('search'),
        ];
    }
}
