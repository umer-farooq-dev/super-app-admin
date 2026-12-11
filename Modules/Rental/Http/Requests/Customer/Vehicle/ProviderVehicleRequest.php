<?php

namespace Modules\Rental\Http\Requests\Customer\Vehicle;

use Modules\Rental\Services\Vehicle\VehicleService;

class ProviderVehicleRequest extends VehicleSearchRequest
{
    public function rules(): array
    {
        return parent::rules() + ['provider_id' => 'required'];
    }

    /** The store page and "More from this provider" list every option unless one is asked for. */
    protected function defaultDrivenBy(): ?string
    {
        return VehicleService::ANY;
    }
}
