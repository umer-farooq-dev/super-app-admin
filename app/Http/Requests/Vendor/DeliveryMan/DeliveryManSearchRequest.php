<?php

namespace App\Http\Requests\Vendor\DeliveryMan;

use App\Http\Requests\BaseRequest;
use App\Support\Vendor\StoreContext;

class DeliveryManSearchRequest extends BaseRequest
{
    public function rules(): array
    {
        return [
            'search' => 'required',
        ];
    }

    public function filters(): array
    {
        return [
            'search' => $this->input('search'),
            'vendor_id' => StoreContext::vendor()?->id,
        ];
    }
}
