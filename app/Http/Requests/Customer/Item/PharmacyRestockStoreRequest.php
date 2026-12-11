<?php

namespace App\Http\Requests\Customer\Item;

use App\Http\Requests\BaseRequest;

class PharmacyRestockStoreRequest extends BaseRequest
{
    public function rules(): array
    {
        return [
            'item_id' => 'required|integer',
            'store_id' => 'required|integer',
        ];
    }
}
