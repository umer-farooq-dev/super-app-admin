<?php

namespace Modules\Rental\Http\Resources\Concerns;

use Modules\Rental\Entities\Vehicle;
use Modules\Rental\Support\RentalPriceCalculator;
use Modules\Rental\Support\RentalTripTypes;

/**
 * The per-flow price block shared by the customer and vendor vehicle payloads.
 *
 *   pricing.driver / pricing.self: {status, discount_type, discount, trip_discount, types:
 *   [{trip_type, price, discounted_price, status}]}, plus `start_from` — the lowest discounted rate
 *   on offer — and `start_from_driven_by`, the flow it comes from.
 *
 * A percent discount comes off every unit, so it lowers `discounted_price`. A fixed-amount
 * discount is taken once per trip (RentalPriceCalculator::lineTotal), so the per-unit
 * `discounted_price` stays the full rate and the amount is sent as `trip_discount` ("Save $X").
 * Search filters, sorts and its price range on the same figure (VehicleService::discountedPriceSql).
 *
 * Customers see only types on at every level (platform, provider, vehicle); vendors see every row
 * they have saved, switched off or not, so their forms can show it. Needs `prices` loaded; with it
 * missing the block is left out rather than lazy-loaded.
 */
trait PresentsVehiclePrices
{
    protected function pricingBlock(Vehicle $vehicle, bool $offeredOnly): array
    {
        if (! $vehicle->relationLoaded('prices')) {
            return [];
        }

        $flows = [];
        $startFrom = null;
        $startFromOriginal = null;
        $startFromFlow = null;

        foreach (RentalTripTypes::FLOWS as $flow) {
            [$discountType, $discount] = RentalPriceCalculator::discount($vehicle, $flow);
            $types = [];

            foreach (RentalTripTypes::typesFor($flow) as $type) {
                $row = $vehicle->priceRow($flow, $type);
                // The provider level is checked when its settings are loaded; it is never lazy-loaded.
                $offered = $vehicle->relationLoaded('provider') && $vehicle->provider?->relationLoaded('storeConfig')
                    ? RentalTripTypes::offered($vehicle, $flow, $type)
                    : RentalTripTypes::platformAllows($flow, $type) && RentalTripTypes::vehicleAllows($vehicle, $flow, $type);

                if ($offeredOnly && ! $offered) {
                    continue;
                }

                $price = (float) ($row?->price ?? 0);
                $discounted = $discountType === 'amount'
                    ? $price
                    : $price - RentalPriceCalculator::discountAmount($price, $discountType, $discount);
                $types[] = [
                    'trip_type' => $type,
                    'price' => $price,
                    'discounted_price' => round($discounted, 8),
                    'status' => (int) ($row?->status ?? 0),
                ];

                // A customer's "start from" counts only what they can book now.
                $countsTowardsStart = $offered && (! $offeredOnly || $flow !== RentalTripTypes::SELF || RentalTripTypes::selfDrivenBookable());
                if ($countsTowardsStart && ($startFrom === null || $discounted < $startFrom)) {
                    $startFrom = $discounted;
                    $startFromOriginal = $price;
                    $startFromFlow = $flow;
                }
            }

            $flows[$flow] = [
                'status' => (int) $vehicle->{"{$flow}_driven_status"},
                'bookable' => $flow === RentalTripTypes::SELF ? RentalTripTypes::selfDrivenBookable() : true,
                'discount_type' => $discountType,
                'discount' => $discount,
                // Taken off the trip total once (fixed-amount discounts only; 0 for percent).
                'trip_discount' => $discountType === 'amount' ? max(0.0, $discount) : 0.0,
                'types' => $types,
            ];
        }

        return [
            'driver_driven_status' => (int) $vehicle->driver_driven_status,
            'self_driven_status' => (int) $vehicle->self_driven_status,
            'round_way_stay_charge' => (float) $vehicle->round_way_stay_charge,
            // Set up per vehicle and shown to customers; no fare includes them yet.
            'other_charges' => [
                'customer_bears_fuel_cost' => (int) $vehicle->customer_bears_fuel_cost,
                'customer_bears_toll_cost' => (int) $vehicle->customer_bears_toll_cost,
                'security_deposit_status' => (int) $vehicle->security_deposit_status,
                'security_deposit' => (float) $vehicle->security_deposit,
                'extra_time_charge_status' => (int) $vehicle->extra_time_charge_status,
                'extra_time_charge_unit' => $vehicle->extra_time_charge_unit ?? 'minute',
                'driver_extra_time_charge' => (float) $vehicle->driver_extra_time_charge,
                'self_extra_time_charge' => (float) $vehicle->self_extra_time_charge,
            ],
            'pricing' => $flows,
            'start_from' => $startFrom,
            'start_from_original' => $startFromOriginal,
            'start_from_driven_by' => $startFromFlow,
        ];
    }
}
