<?php

namespace Modules\Rental\Services;

use App\Services\System\DistanceService;
use Illuminate\Support\Facades\DB;

/**
 * Keeps rental numbers true when the platform distance unit changes (QA Admin Issues row 28).
 *
 * Rental rates and trip limits are typed in the platform unit. Switching mi -> km without converting
 * left "50 per mile" reading as "50 per km", so the same vehicle charged about 1.6x too much.
 *
 *   rate per distance   mi -> km: divide by 1.609344     km -> mi: multiply
 *   distance limits     mi -> km: multiply by 1.609344   km -> mi: divide
 *
 * Existing trips keep the unit they were booked in: trips saved before they recorded one are
 * stamped with the old unit first, or they would be relabelled and stop adding up.
 */
class RentalDistanceUnitConverter
{
    private const UNITS = ['km', 'mi'];

    public function convert(string $from, string $to): bool
    {
        if ($from === $to || ! in_array($from, self::UNITS, true) || ! in_array($to, self::UNITS, true)) {
            return false;
        }

        // How many new-unit distances one old-unit distance is: 1 mi = 1.609344 km.
        $distanceFactor = ($from === 'mi' ? DistanceService::KM_PER_MI : 1) / ($to === 'mi' ? DistanceService::KM_PER_MI : 1);
        $rateFactor = 1 / $distanceFactor;

        DB::transaction(function () use ($from, $distanceFactor, $rateFactor) {
            DB::update(
                "UPDATE trips SET charges_snapshot = JSON_SET(COALESCE(charges_snapshot, JSON_OBJECT()), '$.distance_unit', ?)
                 WHERE JSON_EXTRACT(charges_snapshot, '$.distance_unit') IS NULL",
                [$from]
            );

            DB::update('UPDATE vehicle_prices SET price = ROUND(price * ?, 4) WHERE trip_type IN (?, ?)', [$rateFactor, 'one_way', 'round_way']);
            DB::update('UPDATE vehicles SET distance_price = ROUND(distance_price * ?, 4)', [$rateFactor]);
            DB::update(
                'UPDATE store_configs SET rental_min_distance = ROUND(rental_min_distance * ?, 2), rental_max_distance = ROUND(rental_max_distance * ?, 2)',
                [$distanceFactor, $distanceFactor]
            );
        });

        return true;
    }
}
