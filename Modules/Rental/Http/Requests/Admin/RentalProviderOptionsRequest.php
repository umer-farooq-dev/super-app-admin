<?php

namespace Modules\Rental\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Modules\Rental\Http\Requests\Concerns\ValidatesProviderFlows;
use Modules\Rental\Support\RentalTripTypes;

/** A provider's own rental flow switches, from the admin or vendor panel. */
class RentalProviderOptionsRequest extends FormRequest
{
    use ValidatesProviderFlows;

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'driver.status' => 'nullable|boolean',
            'driver.types' => 'nullable|array',
            'driver.types.*' => [Rule::in(RentalTripTypes::DRIVER_TYPES)],
            'self.status' => 'nullable|boolean',
            'self.types' => 'nullable|array',
            'self.types.*' => [Rule::in(RentalTripTypes::SELF_TYPES)],
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(fn ($validator) => $this->validateProviderFlows($validator, $this->settings(), [
            RentalTripTypes::DRIVER => 'driver.types',
            RentalTripTypes::SELF => 'self.types',
        ]));
    }

    public function settings(): array
    {
        return [
            RentalTripTypes::DRIVER => ['status' => $this->boolean('driver.status'), 'types' => (array) $this->input('driver.types', [])],
            RentalTripTypes::SELF => ['status' => $this->boolean('self.status'), 'types' => (array) $this->input('self.types', [])],
        ];
    }
}
