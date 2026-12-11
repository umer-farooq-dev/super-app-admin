<?php

namespace Modules\Rental\Support;

use App\Services\System\DistanceService;
use Illuminate\Support\Collection;
use Modules\Rental\Entities\Vehicle;
use Modules\Rental\Services\RentalProviderSettingsService;

/**
 * What a trip may cost beyond its fare, as the customer sees it before booking (plan step 1):
 * the security deposit (self-driven only, per vehicle: × quantity, paid online at booking), the
 * extra-time rate for late returns, whether fuel and toll are on the customer, and the provider's
 * trip limits.
 */
final class RentalTripCharges
{
    /** @return array{security_deposit: float, extra_time_charge: float, extra_time_unit: string, customer_bears_fuel_cost: int, customer_bears_toll_cost: int} */
    public static function forVehicle(Vehicle $vehicle, string $drivenBy): array
    {
        $self = $drivenBy === RentalTripTypes::SELF;

        return [
            'security_deposit' => $self && $vehicle->security_deposit_status ? round((float) $vehicle->security_deposit, 2) : 0.0,
            'extra_time_charge' => $vehicle->extra_time_charge_status ? round((float) $vehicle->{"{$drivenBy}_extra_time_charge"}, 2) : 0.0,
            'extra_time_unit' => $vehicle->extra_time_charge_unit ?: 'minute',
            'customer_bears_fuel_cost' => (int) $vehicle->customer_bears_fuel_cost,
            'customer_bears_toll_cost' => (int) $vehicle->customer_bears_toll_cost,
        ];
    }

    /**
     * The cart's charges block: one row per line, the deposit due at booking, and the provider's
     * limits with the reason this trip falls outside them, if it does.
     */
    public static function forCart(Collection $lines, string $drivenBy, TripMeasure $measure): array
    {
        $rows = $lines->filter(fn ($line) => $line->vehicle)->map(fn ($line) => [
            'cart_id' => $line->id,
            'vehicle_id' => $line->vehicle_id,
            'quantity' => max(1, (int) $line->quantity),
        ] + self::forVehicle($line->vehicle, $drivenBy))->values();

        $providerId = $lines->first()?->provider_id;
        $limits = $providerId ? app(RentalProviderSettingsService::class)->tripLimitsFor($providerId) : null;

        return [
            'driven_by' => $drivenBy,
            // Per vehicle: the line's deposit × its quantity (C-D14).
            'security_deposit' => round((float) $rows->sum(fn ($row) => $row['security_deposit'] * $row['quantity']), 2),
            'lines' => $rows->all(),
            'trip_limits' => $limits,
            'trip_limits_message' => $limits ? RentalTripLimits::check($limits, $measure) : null,
        ];
    }

    /**
     * The terms stored on the trip at booking (`trips.charges_snapshot`): settlement charges what
     * the customer agreed to, not what the vehicle says on the day it comes back.
     */
    public static function snapshot(Collection $lines, string $drivenBy): array
    {
        return [
            'driven_by' => $drivenBy,
            'distance_unit' => app(DistanceService::class)->unit(),
            'lines' => $lines->filter(fn ($line) => $line->vehicle)->map(fn ($line) => [
                'vehicle_id' => $line->vehicle_id,
                'quantity' => (int) $line->quantity,
            ] + self::forVehicle($line->vehicle, $drivenBy))->values()->all(),
        ];
    }
}
