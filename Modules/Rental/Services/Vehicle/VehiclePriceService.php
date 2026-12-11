<?php

namespace Modules\Rental\Services\Vehicle;

use App\Services\BaseService;
use Modules\Rental\Entities\Vehicle;
use Modules\Rental\Entities\VehiclePrice;
use Modules\Rental\Support\RentalTripTypes;

/**
 * Saves a vehicle's rates and keeps the pre-split columns in step with them.
 *
 * `hourly_price`, `day_wise_price`, `distance_price`, the `trip_*` flags and `discount_type` /
 * `discount_price` stay on `vehicles` for one release, mirroring the driver-driven hourly, day-wise
 * and one-way rates and the driver discount, so app builds released before the flow split keep
 * reading true prices. They are written here and nowhere else.
 */
class VehiclePriceService extends BaseService
{
    /** @param array $pricing VehiclePricingInput::fromRequest() */
    public function sync(Vehicle $vehicle, array $pricing): void
    {
        foreach ($pricing['flows'] as $flow => $status) {
            $vehicle->{"{$flow}_driven_status"} = $status;
        }
        foreach ($pricing['discounts'] as $flow => [$type, $value]) {
            $vehicle->{"{$flow}_discount_type"} = $type;
            $vehicle->{"{$flow}_discount"} = $value;
        }
        if ($pricing['round_way_stay_charge'] !== null) {
            $vehicle->round_way_stay_charge = $pricing['round_way_stay_charge'];
        }
        if (array_key_exists('bag_capacity', $pricing) && ($pricing['bag_capacity'] !== null || ! $pricing['legacy'])) {
            $vehicle->bag_capacity = $pricing['bag_capacity'];
        }
        foreach ($pricing['charges'] ?? [] as $column => $value) {
            $vehicle->{$column} = $value;
        }

        foreach ($pricing['rows'] as $row) {
            VehiclePrice::updateOrCreate(
                ['vehicle_id' => $vehicle->id, 'driven_by' => $row['driven_by'], 'trip_type' => $row['trip_type']],
                ['price' => $row['price'], 'status' => $row['status']]
            );
        }

        $vehicle->unsetRelation('prices');
        $this->writeThrough($vehicle);
        $vehicle->save();
    }

    private function writeThrough(Vehicle $vehicle): void
    {
        $vehicle->load('prices');
        $mirror = [
            RentalTripTypes::HOURLY => ['trip_hourly', 'hourly_price'],
            RentalTripTypes::DAY_WISE => ['trip_day_wise', 'day_wise_price'],
            RentalTripTypes::ONE_WAY => ['trip_distance', 'distance_price'],
        ];

        foreach ($mirror as $type => [$flag, $column]) {
            $row = $vehicle->priceRow(RentalTripTypes::DRIVER, $type);
            $on = $vehicle->driver_driven_status && $row?->status;
            $vehicle->{$flag} = (int) $on;
            $vehicle->{$column} = $on ? (float) $row->price : 0;
        }

        $vehicle->discount_type = $vehicle->driver_discount_type;
        $vehicle->discount_price = $vehicle->driver_discount;
    }
}
