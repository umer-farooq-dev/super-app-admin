<?php

namespace Modules\Rental\Support;

use App\Services\System\DistanceService;
use Modules\Rental\Entities\Vehicle;

/**
 * The one rental fare formula. The cart, booking, vendor and admin trip edits and vehicle search
 * all price through here; before the flow split the same formula was copied into four places that
 * had already drifted apart (the cart charged a 10-hour day-wise trip nothing, booking charged it a
 * day).
 *
 *   hourly      hourly rate  × hours
 *   day_wise    daily rate   × days    (whole days, at least one)
 *   monthly     monthly rate × months  (a month is 30 days)
 *   one_way     $/distance   × chargeable distance
 *   round_way   $/distance   × chargeable distance + stay charge × stay days
 *
 * Everything returned is per vehicle and BEFORE discount — the shape the trip tables store. The
 * discount is the flow's own (driver or self) and is applied by the caller exactly as it always
 * was, so totals, coupons and tax downstream are untouched.
 */
class RentalPriceCalculator
{
    /**
     * @return array{fare: float, stay_charge: float, stay_days: int, unit_price: float, base: float}
     */
    public static function base(Vehicle $vehicle, string $drivenBy, TripMeasure $measure): array
    {
        $type = $measure->type;

        // Trips booked before the flow split: price from the legacy single rate, which the
        // vehicle keeps (written through on every save) for exactly this case.
        if ($type === RentalTripTypes::LEGACY_DISTANCE_WISE) {
            return self::legacyDistance((float) $vehicle->distance_price, $measure);
        }

        $unitPrice = $vehicle->priceFor($drivenBy, $type);

        return self::compose($unitPrice, $measure, (float) $vehicle->round_way_stay_charge);
    }

    /**
     * Prices from the vehicle JSON frozen on a trip line at booking time, for edits to trips that
     * predate the flow split: a legacy trip must not change price because the vehicle did.
     */
    public static function baseFromSnapshot(array $snapshot, TripMeasure $measure, string $drivenBy = RentalTripTypes::DRIVER): array
    {
        foreach ((array) ($snapshot['prices'] ?? []) as $row) {
            if (($row['driven_by'] ?? null) === $drivenBy && ($row['trip_type'] ?? null) === $measure->type) {
                return self::compose((float) ($row['price'] ?? 0), $measure, (float) ($snapshot['round_way_stay_charge'] ?? 0));
            }
        }

        return match ($measure->type) {
            RentalTripTypes::HOURLY => self::compose((float) ($snapshot['hourly_price'] ?? 0), $measure, 0),
            RentalTripTypes::DAY_WISE => self::compose((float) ($snapshot['day_wise_price'] ?? 0), $measure, 0),
            default => self::legacyDistance((float) ($snapshot['distance_price'] ?? 0), $measure),
        };
    }

    /** [type, value] of the discount for one flow. */
    public static function discount(Vehicle|array $vehicle, string $drivenBy): array
    {
        $type = data_get($vehicle, "{$drivenBy}_discount_type");
        $value = data_get($vehicle, "{$drivenBy}_discount");

        // Snapshots taken before the flow split only carry the single legacy pair.
        if ($type === null && $value === null) {
            $type = data_get($vehicle, 'discount_type');
            $value = data_get($vehicle, 'discount_price');
        }

        return [in_array($type, ['percent', 'amount'], true) ? $type : 'percent', (float) $value];
    }

    /** Discount on one vehicle's base, never more than the base itself. */
    public static function discountAmount(float $base, string $discountType, float $discount): float
    {
        if ($base <= 0 || $discount <= 0) {
            return 0.0;
        }

        $amount = $discountType === 'percent' ? ($base * $discount) / 100 : $discount;

        return min($amount, $base);
    }

    /** Net price for `quantity` vehicles — what the cart shows on a line. */
    public static function lineTotal(Vehicle $vehicle, string $drivenBy, TripMeasure $measure, int $quantity): float
    {
        $base = self::base($vehicle, $drivenBy, $measure)['base'];
        [$discountType, $discount] = self::discount($vehicle, $drivenBy);

        return ($base - self::discountAmount($base, $discountType, $discount)) * max(1, $quantity);
    }

    private static function compose(float $unitPrice, TripMeasure $measure, float $stayRate): array
    {
        $fare = match ($measure->type) {
            RentalTripTypes::ONE_WAY, RentalTripTypes::ROUND_WAY => $unitPrice * self::chargeable($measure->km),
            default => $unitPrice * $measure->units,
        };

        $stayDays = $measure->stayDays();
        $stayCharge = $measure->type === RentalTripTypes::ROUND_WAY ? $stayRate * $stayDays : 0.0;

        return [
            'fare' => $fare,
            'stay_charge' => $stayCharge,
            'stay_days' => $stayDays,
            'unit_price' => $unitPrice,
            'base' => $fare + $stayCharge,
        ];
    }

    private static function legacyDistance(float $rate, TripMeasure $measure): array
    {
        $fare = $rate * self::chargeable($measure->km);

        return ['fare' => $fare, 'stay_charge' => 0.0, 'stay_days' => 0, 'unit_price' => $rate, 'base' => $fare];
    }

    /** Measured kilometres into the unit the rate is quoted in (DistanceService D1). */
    private static function chargeable(float $km): float
    {
        return app(DistanceService::class)->chargeable($km);
    }
}
