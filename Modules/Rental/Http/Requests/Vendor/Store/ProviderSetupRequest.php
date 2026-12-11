<?php

namespace Modules\Rental\Http\Requests\Vendor\Store;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Modules\Rental\Http\Requests\Concerns\ValidatesProviderFlows;
use Modules\Rental\Support\RentalTripTypes;

/**
 * The vendor panel's Provider Setup form (Figma 28792:15994), saved in one go: general setup,
 * both rental flows, the central duration & distance limits and the meta data.
 */
class ProviderSetupRequest extends FormRequest
{
    use ValidatesProviderFlows;

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'schedule_order' => 'nullable|boolean',
            'gst_status' => 'nullable|boolean',
            'gst' => 'required_if:gst_status,1|nullable|string|max:191',
            ...self::pickupTimeRules('minimum_delivery_time', 'maximum_delivery_time', 'delivery_time_type'),
            'pickup_zones' => 'nullable|array',
            'pickup_zones.*' => 'integer',

            'driver.status' => 'nullable|boolean',
            'driver.types' => 'nullable|array',
            'driver.types.*' => [Rule::in(RentalTripTypes::DRIVER_TYPES)],
            'self.status' => 'nullable|boolean',
            'self.types' => 'nullable|array',
            'self.types.*' => [Rule::in(RentalTripTypes::SELF_TYPES)],

            'trip_limits.status' => 'nullable|boolean',
            'trip_limits.min_duration' => 'nullable|required_if:trip_limits.status,1|numeric|min:0',
            'trip_limits.max_duration' => 'nullable|required_if:trip_limits.status,1|numeric|gt:trip_limits.min_duration',
            'trip_limits.min_distance' => 'nullable|required_if:trip_limits.status,1|numeric|min:0',
            'trip_limits.max_distance' => 'nullable|required_if:trip_limits.status,1|numeric|gt:trip_limits.min_distance',

            'meta_title' => 'nullable|string|max:255',
            'meta_description' => 'nullable|string',
            'meta_image' => 'nullable|image|max:2048',
        ];
    }

    public function messages(): array
    {
        return [
            ...self::pickupTimeMessages('minimum_delivery_time', 'maximum_delivery_time'),
            'gst.required_if' => translate('GST can not be empty'),
            'trip_limits.max_duration.gt' => translate('messages.Maximum rental duration must be greater than the minimum'),
            'trip_limits.max_distance.gt' => translate('messages.Maximum rental distance must be greater than the minimum'),
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(fn ($validator) => $this->validateProviderFlows($validator, $this->rentalOptions(), [
            RentalTripTypes::DRIVER => 'driver.types',
            RentalTripTypes::SELF => 'self.types',
        ]));
    }

    public function rentalOptions(): array
    {
        return [
            RentalTripTypes::DRIVER => ['status' => $this->boolean('driver.status'), 'types' => (array) $this->input('driver.types', [])],
            RentalTripTypes::SELF => ['status' => $this->boolean('self.status'), 'types' => (array) $this->input('self.types', [])],
        ];
    }
}
