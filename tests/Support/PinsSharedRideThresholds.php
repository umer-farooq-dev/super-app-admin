<?php

namespace Tests\Support;

use Illuminate\Support\Facades\DB;
use Modules\RideShare\Support\BusinessConfigCache;

/**
 * Pins the matching thresholds the shared-ride suites measure against.
 *
 * Without this they inherit whatever an operator last saved on
 * business-settings/ride-fare/shared-rides -- a tight `max_additional_minutes` there fails two
 * dozen tests that are not about configuration at all, and a green run proves only that today's
 * settings happen to be permissive.
 */
trait PinsSharedRideThresholds
{
    protected const PINNED_THRESHOLDS = [
        'shared_ride_min_route_overlap_percent' => 60,
        'shared_ride_max_additional_pickup_distance' => 2,
        'shared_ride_max_pickup_wait_minutes' => 30,
    ];

    protected function pinSharedRideThresholds(array $overrides = []): void
    {
        foreach ($overrides + static::PINNED_THRESHOLDS as $key => $value) {
            DB::table('data_settings')->updateOrInsert(
                ['key' => $key, 'type' => RIDE_SHARE_BUSINESS_SETTINGS],
                ['value' => (string) $value, 'created_at' => now(), 'updated_at' => now()],
            );
        }

        BusinessConfigCache::flush();
    }
}
