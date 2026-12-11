<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Modules\RideShare\Lib\LiveTrack\Support\Polyline;
use MatanYadaev\EloquentSpatial\Objects\Point;
use Modules\RideShare\Entities\RideFare;
use Modules\RideShare\Entities\RideRequest;
use Modules\RideShare\Services\Ride\RideRequestService;
use Modules\RideShare\Services\Ride\SharedRideMatchService;
use Modules\RideShare\Services\RideShareSidebarCountService;
use Tests\Support\BuildsRideFixtures;
use Tests\TestCase;

/**
 * One shared ride is one row everywhere the admin counts rides.
 *
 * A shared ride is two `ride_requests` rows and the admin list shows only the carrier leg. The
 * sidebar badge, the status tallies above the table and the export all counted both legs, so every
 * shared ride added two to a number whose own table could only ever show one.
 */
class SharedRideAdminCountsTest extends TestCase
{
    use BuildsRideFixtures, DatabaseTransactions;

    private function corridor(float $from, float $to): string
    {
        $points = [];

        for ($i = 0; $i <= 20; $i++) {
            $points[] = [$from + ($to - $from) * $i / 20, 90.40];
        }

        return Polyline::encode($points);
    }

    private function sharedRide(): RideRequest
    {
        RideFare::query()
            ->where('zone_id', $this->rideFareZoneId())
            ->where('vehicle_category_id', $this->rideVehicleCategoryId())
            ->firstOrFail()
            ->forceFill([
                'is_active' => 1,
                'shared_base_fare_discount_percent' => 20,
                'shared_fare_per_km_discount_percent' => 20,
            ])->save();

        $carrier = $this->ride([
            'current_status' => ONGOING,
            'is_shareable' => 1,
            'ongoing_at' => now(),
            'encoded_polyline' => $this->corridor(23.75, 23.85),
            'pickup_coordinates' => new Point(23.75, 90.40),
            'destination_coordinates' => new Point(23.85, 90.40),
        ]);

        $joiner = $this->ride([
            'customer_id' => $this->anotherCustomer()->id,
            'current_status' => 'pending',
            'is_shareable' => 1,
            'driver_id' => null,
            'ongoing_at' => null,
            'encoded_polyline' => $this->corridor(23.78, 23.84),
            'pickup_coordinates' => new Point(23.78, 90.40),
            'destination_coordinates' => new Point(23.84, 90.40),
        ]);

        $this->assertTrue(app(SharedRideMatchService::class)->pair($carrier, $joiner));

        return $carrier->fresh();
    }

    /** The rows the admin ride list actually renders: the carrier leg, never the joining one. */
    private function listedRows(): int
    {
        return RideRequest::query()
            ->where(fn ($builder) => $builder->whereNull('shared_ride_id')->orWhereColumn('id', 'shared_ride_id'))
            ->count();
    }

    public function test_the_sidebar_badge_matches_the_list_it_links_to(): void
    {
        // Read under the module the rides belong to: the badge is cached per module and that is
        // the key the saved-model hook flushes.
        $moduleId = $this->rideModuleId();

        $before = RideShareSidebarCountService::get($moduleId)['count_all'];
        $listedBefore = $this->listedRows();

        $this->sharedRide();

        $after = RideShareSidebarCountService::get($moduleId)['count_all'];

        $this->assertSame(1, $this->listedRows() - $listedBefore,
            'two rides were booked and paired, and the list shows the pair as the one ride it is');
        $this->assertSame($this->listedRows() - $listedBefore, $after - $before,
            'the badge must move by exactly what the table beneath it gained');
    }

    public function test_the_status_tallies_count_a_shared_ride_once(): void
    {
        $ride = $this->sharedRide();

        $tallies = app(RideRequestService::class)->statusWiseTotalTripRecords([]);
        $counted = (int) $tallies->sum('total_records');

        $this->assertSame($this->listedRows(), $counted,
            'the numbers above the table must add up to the rows in it');

        $this->assertNotNull($ride->shared_with, 'the fixture must really be a shared ride');
    }
}
