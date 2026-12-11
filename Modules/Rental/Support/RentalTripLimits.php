<?php

namespace Modules\Rental\Support;

use App\Services\System\DistanceService;
use Modules\Rental\Services\RentalProviderSettingsService;

/**
 * A provider's central duration & distance control (D8): when it is on, the cart and the booking
 * refuse a trip outside it. Hourly, day-wise and monthly trips are measured in hours against the
 * duration limits; one-way and round-way trips in distance against the distance limits.
 *
 * A trip whose length isn't known yet (a vehicle added before the dates are picked) passes; the
 * check runs again on every cart update and at booking.
 */
final class RentalTripLimits
{
    public static function violation(mixed $providerId, TripMeasure $measure): ?string
    {
        $limits = app(RentalProviderSettingsService::class)->tripLimitsFor($providerId);

        return self::check($limits, $measure);
    }

    /** @param array{status: int, min_duration: ?float, max_duration: ?float, min_distance: ?float, max_distance: ?float} $limits */
    public static function check(array $limits, TripMeasure $measure): ?string
    {
        if (! $limits['status']) {
            return null;
        }

        if (in_array($measure->type, RentalTripTypes::TIME_TYPES, true)) {
            return self::outside($measure->hours, $limits['min_duration'], $limits['max_duration'])
                ? self::message('messages.This provider rents for', $limits['min_duration'], $limits['max_duration'], translate('messages.hours'))
                : null;
        }

        // The limits are entered and stored in the platform's distance unit, the trip in km: compare
        // like with like, or 40 km would be checked as 40 mi against a 20–30 mi limit (QA DB-VP-018).
        $distances = app(DistanceService::class);

        return self::outside($distances->convert($measure->km), $limits['min_distance'], $limits['max_distance'])
            ? self::message('messages.This provider takes trips of', $limits['min_distance'], $limits['max_distance'], $distances->unitLabel())
            : null;
    }

    private static function outside(float $value, ?float $min, ?float $max): bool
    {
        if ($value <= 0) {
            return false;
        }

        return ($min !== null && $value < $min) || ($max !== null && $value > $max);
    }

    private static function message(string $lead, ?float $min, ?float $max, string $unit): string
    {
        $number = fn (?float $value) => rtrim(rtrim(number_format((float) $value, 2, '.', ''), '0'), '.');

        $range = match (true) {
            $min !== null && $max !== null => $number($min).' '.translate('messages.to').' '.$number($max),
            $min !== null => translate('messages.at least').' '.$number($min),
            default => translate('messages.at most').' '.$number($max),
        };

        return translate($lead).' '.$range.' '.$unit;
    }
}
