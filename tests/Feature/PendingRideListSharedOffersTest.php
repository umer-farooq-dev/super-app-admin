<?php

namespace Tests\Feature;

use App\Models\DeliveryMan;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\RideShare\Lib\LiveTrack\Support\Polyline;
use MatanYadaev\EloquentSpatial\Objects\Point;
use Modules\RideShare\Entities\RideFare;
use Modules\RideShare\Entities\RideRequest;
use Modules\RideShare\Entities\RideRequestDriver;
use Modules\RideShare\Support\BusinessConfigCache;
use Tests\Support\BuildsRideFixtures;
use Tests\Support\PinsSharedRideThresholds;
use Tests\TestCase;

class PendingRideListSharedOffersTest extends TestCase
{
    use BuildsRideFixtures;
    use PinsSharedRideThresholds;
    use DatabaseTransactions;

    private const URI = '/api/v1/rideshare/rider/ride/pending-ride-list';

    protected function setUp(): void
    {
        parent::setUp();

        $this->pinSharedRideThresholds();
    }

    protected function tearDown(): void
    {
        BusinessConfigCache::flush();

        parent::tearDown();
    }

    private function putDriverOnDuty(): void
    {
        $driver = $this->rideDriver();

        DB::table('delivery_men')->where('id', $driver->id)->update(['status' => 1, 'is_ride' => 1]);
        DB::table('rider_details')->where('user_id', $driver->id)
            ->update(['is_online' => 1, 'availability_status' => 'available']);
    }

    private function corridor(float $from = 23.75, float $to = 23.85, float $lng = 90.40): string
    {
        $points = [];

        for ($i = 0; $i <= 20; $i++) {
            $points[] = [$from + ($to - $from) * $i / 20, $lng];
        }

        return Polyline::encode($points);
    }

    private function enableSharing(): void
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
    }

    private function carrierOnTheRoad(): RideRequest
    {
        $this->enableSharing();
        $this->putDriverOnDuty();

        $carrier = $this->ride([
            'current_status' => 'ongoing',
            'is_shareable' => 1,
            'ongoing_at' => now()->subMinutes(12),
            'encoded_polyline' => $this->corridor(),
            'pickup_coordinates' => new Point(23.75, 90.40),
            'destination_coordinates' => new Point(23.85, 90.40),
        ]);

        $this->driverLocation(latitude: 23.76, longitude: 90.40);

        return $carrier;
    }

    private function waitingPassenger(): RideRequest
    {
        return $this->ride([
            'current_status' => 'pending',
            'is_shareable' => 1,
            'driver_id' => null,
            'ongoing_at' => null,
            'encoded_polyline' => $this->corridor(23.78, 23.84),
            'pickup_coordinates' => new Point(23.78, 90.40),
            'destination_coordinates' => new Point(23.84, 90.40),
        ]);
    }

    private function fetch(RideRequest $carrier)
    {
        return $this->getJson(
            self::URI.'?token='.$this->driverToken(DeliveryMan::withoutGlobalScopes()->findOrFail($carrier->driver_id)),
            $this->rideApiHeadersJsonZone(),
        );
    }

    public function test_a_carrier_mid_trip_is_offered_the_matching_passenger(): void
    {
        $carrier = $this->carrierOnTheRoad();
        $joining = $this->waitingPassenger();

        $response = $this->fetch($carrier)->assertOk();

        $this->assertSame([$joining->id], array_column($response->json('content.data'), 'id'),
            'the driver carrying someone must still be shown a compatible second passenger');
        $this->assertSame($carrier->id, $response->json('content.data.0.shared_offer_for_ride_id'),
            'the app accepts this through accept-shared-ride, not trip-action, so it must be marked');
    }

    public function test_the_offer_is_recorded_so_the_driver_can_accept_it(): void
    {
        $carrier = $this->carrierOnTheRoad();
        $joining = $this->waitingPassenger();

        $this->fetch($carrier)->assertOk();

        $this->assertDatabaseHas('ride_request_drivers', [
            'ride_request_id' => $joining->id,
            'driver_id' => $carrier->driver_id,
            'state' => RideRequestDriver::OFFERED,
        ]);
    }

    public function test_a_carrier_with_one_seat_left_is_never_told_to_finish_first(): void
    {
        $carrier = $this->carrierOnTheRoad();

        $this->fetch($carrier)->assertOk();
    }

    public function test_the_refusal_returns_once_both_seats_are_taken(): void
    {
        $carrier = $this->carrierOnTheRoad();
        $joining = $this->waitingPassenger();

        $this->assertTrue(app(\Modules\RideShare\Services\Ride\SharedRideMatchService::class)
            ->pair($carrier->fresh(), $joining->fresh()));

        // Both aboard: nothing is `accepted` any more, so the short-circuit at the top of the
        // endpoint no longer applies and the carrier check is what decides.
        $joining->fresh()->forceFill(['current_status' => 'ongoing', 'ongoing_at' => now()])->save();

        $this->assertNull(app(\Modules\RideShare\Services\Ride\SharedRideMatchService::class)
            ->carrierFor($carrier->driver_id),
            'a paired ride has no seat left, so the driver is not a carrier any more');

        $this->assertSame(403, $this->fetch($carrier)->status(),
            'a full car is finishing its ride like any other');
    }

    public function test_a_driver_on_an_ordinary_ride_is_still_told_to_finish_first(): void
    {
        $carrier = $this->carrierOnTheRoad();
        $carrier->forceFill(['is_shareable' => 0])->save();

        $this->assertSame(403, $this->fetch($carrier)->status(),
            'the refusal is unchanged for a driver who is not carrying a shared ride');
    }

    public function test_accepting_a_shared_offer_through_trip_action_pairs_it(): void
    {
        $carrier = $this->carrierOnTheRoad();
        $joining = $this->waitingPassenger();

        $this->fetch($carrier)->assertOk();

        $token = $this->driverToken(DeliveryMan::withoutGlobalScopes()->findOrFail($carrier->driver_id));

        $this->postJson('/api/v1/rideshare/rider/ride/trip-action', [
            'token' => $token,
            'ride_request_id' => $joining->id,
            'action' => 'accepted',
        ], $this->rideApiHeadersJsonZone())->assertOk();

        $this->assertSame($carrier->id, (int) $joining->fresh()->shared_ride_id,
            'accepting a shared offer on the ordinary endpoint must pair, not open a second trip');
        $this->assertSame($carrier->id, (int) $carrier->fresh()->shared_ride_id);
        $this->assertSame($carrier->id, (int) $joining->fresh()->shared_ride_id);
    }

    public function test_an_ordinary_pending_ride_carries_no_shared_marker(): void
    {
        $this->enableSharing();
        $this->putDriverOnDuty();
        $this->driverLocation(latitude: 23.76, longitude: 90.40);
        $this->waitingPassenger();

        $driver = $this->rideDriver();

        $response = $this->getJson(
            self::URI.'?token='.$this->driverToken($driver),
            $this->rideApiHeadersJsonZone(),
        )->assertOk();

        foreach ($response->json('content.data') ?? [] as $row) {
            $this->assertArrayNotHasKey('shared_offer_for_ride_id', $row,
                'a free driver is seeing ordinary requests, which go through trip-action');
        }
    }
}
