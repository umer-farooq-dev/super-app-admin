<?php

namespace Modules\Rental\Http\Requests\Vendor\Vehicle;

use App\Http\Requests\BaseRequest;
use App\Support\Vendor\StoreContext;

class DriverListRequest extends BaseRequest
{
    public function rules(): array
    {
        return [
            'limit' => 'nullable|integer|min:1',
            'provider_id' => 'nullable|integer',
            'offset' => 'nullable|integer|min:1',
            'search' => 'nullable|string|max:255',
            // active (default: the assignment picker) | inactive | all (the driver management list)
            'status' => 'nullable|in:active,inactive,all',
        ];
    }

    public function filters(): array
    {
        return [
            'vendor_id' => StoreContext::vendor()?->id,
            // Optional: only the drivers who may drive for this provider -- the vendor's, in its
            // zone (decision #33) -- for the assign-driver picker.
            'provider_id' => $this->input('provider_id'),
            'search' => $this->input('search'),
            'status' => match ($this->input('status', 'active')) {
                'all' => null,
                'inactive' => 0,
                default => 1,
            },
        ];
    }
}
