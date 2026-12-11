<?php

namespace Modules\Rental\Http\Requests\Vendor\Vehicle;

use App\Http\Requests\BaseRequest;
use App\Traits\Api\ApiRequestContextTrait;

class TaxonomyListRequest extends BaseRequest
{
    use ApiRequestContextTrait;

    public function rules(): array
    {
        return [
            'limit' => 'nullable|integer|min:1',
            'offset' => 'nullable|integer|min:1',
            // 1: only those the store's vehicles use (the vehicle list filter); the add form lists all active ones.
            'with_vehicles' => 'nullable|boolean',
        ];
    }

    /** Active ones only, each with `vehicle_count` (this store's vehicles in it). */
    public function filters(): array
    {
        return [
            'active' => true,
            'vendor_provider_id' => $this->vendorStoreId($this),
            'with_vehicles' => $this->boolean('with_vehicles'),
        ];
    }
}
