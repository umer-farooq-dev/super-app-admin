<?php

namespace Modules\Rental\Http\Requests\Vendor\Store;

use App\Http\Requests\BaseRequest;
use Illuminate\Validation\Rule;
use Modules\Rental\Http\Requests\Concerns\ValidatesProviderFlows;
use Modules\Rental\Support\RentalTripTypes;

class RentalConfigUpdateRequest extends BaseRequest
{
    use ValidatesProviderFlows;

    public function rules(): array
    {
        return [
            'driver_driven_status' => 'required|boolean',
            'driver_driven_types' => 'nullable|array',
            'driver_driven_types.*' => [Rule::in(RentalTripTypes::DRIVER_TYPES)],
            'self_driven_status' => 'required|boolean',
            'self_driven_types' => 'nullable|array',
            'self_driven_types.*' => [Rule::in(RentalTripTypes::SELF_TYPES)],
            'trip_limits' => 'nullable|array',
            'trip_limits.status' => 'nullable|boolean',
            'trip_limits.min_duration' => 'nullable|required_if:trip_limits.status,1|numeric|min:0',
            'trip_limits.max_duration' => 'nullable|required_if:trip_limits.status,1|numeric|gt:trip_limits.min_duration',
            'trip_limits.min_distance' => 'nullable|required_if:trip_limits.status,1|numeric|min:0',
            'trip_limits.max_distance' => 'nullable|required_if:trip_limits.status,1|numeric|gt:trip_limits.min_distance',
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(fn ($validator) => $this->validateProviderFlows($validator, $this->settings(), [
            RentalTripTypes::DRIVER => 'driver_driven_types',
            RentalTripTypes::SELF => 'self_driven_types',
        ], rejectDisallowed: true));
    }

    public function settings(): array
    {
        return [
            RentalTripTypes::DRIVER => ['status' => $this->boolean('driver_driven_status'), 'types' => (array) $this->input('driver_driven_types', [])],
            RentalTripTypes::SELF => ['status' => $this->boolean('self_driven_status'), 'types' => (array) $this->input('self_driven_types', [])],
        ];
    }
}
