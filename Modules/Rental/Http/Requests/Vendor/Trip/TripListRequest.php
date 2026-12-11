<?php

namespace Modules\Rental\Http\Requests\Vendor\Trip;

use App\Http\Requests\BaseRequest;
use App\Traits\Api\ApiRequestContextTrait;
use Illuminate\Validation\Rule;
use Modules\Rental\Support\RentalTripTypes;

class TripListRequest extends BaseRequest
{
    use ApiRequestContextTrait;

    public function rules(): array
    {
        return [
            'limit' => 'nullable|integer|min:1',
            'offset' => 'nullable|integer|min:1',
            // The Trip History tabs: by rental option and by trip type.
            'driven_by' => ['nullable', Rule::in(RentalTripTypes::FLOWS)],
            'trip_type' => ['nullable', Rule::in(RentalTripTypes::STORED_TYPES)],
        ];
    }

    public function filters(string $tripStatus): array
    {
        return [
            'provider_id' => $this->vendorStoreId($this),
            'trip_status' => $tripStatus,
            'driven_by' => $this->input('driven_by'),
            'trip_type' => $this->input('trip_type'),
        ];
    }
}
