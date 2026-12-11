<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\RideShare\Entities\RideRequest;
use Tests\Support\BuildsRideFixtures;
use Tests\Support\PinsSharedRideThresholds;
use Tests\Support\DrivesRideFlow;
use Tests\TestCase;

/**
 * The shared-ride work must not move the ordinary single-passenger ride at all.
 *
 * Extends the shared flow's harness so both run against identical fixtures -- a difference here is
 * a difference in the code, not in the setup.
 */
class NormalRideUnaffectedTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->pinSharedRideThresholds();
    }

    use BuildsRideFixtures;
    use PinsSharedRideThresholds;
    use DatabaseTransactions;
    use DrivesRideFlow;

    private function bookPrivate(User $customer, int $categoryId, string $polyline): array
    {
        $this->fakeProvider($polyline);

        $response = $this->actingAs($customer, 'api')->postJson(
            '/api/v1/rideshare/customer/ride/create',
            [
                'pickup_coordinates' => json_encode($this->pickup()),
                'destination_coordinates' => json_encode($this->destination()),
                'customer_coordinates' => json_encode($this->pickup()),
                'customer_request_coordinates' => json_encode($this->pickup()),
                'pickup_address' => 'Banani',
                'destination_address' => 'Dhanmondi',
                'estimated_distance' => 10.34,
                'estimated_time' => 20,
                'estimated_fare' => 492.24,
                'bid' => false,
                'type' => 'ride_request',
                'vehicle_category_id' => $categoryId,
                'zone_id' => $this->coveringZoneId(),
                'is_shareable' => false,
                'encoded_polyline' => $polyline,
            ],
            $this->rideApiHeadersJsonZone(),
        );

        return [$response->status(), (int) $response->json('content.id')];
    }

    public function test_an_ordinary_ride_runs_accept_to_start_unchanged(): void
    {
        $zoneId = $this->coveringZoneId();
        $driver = $this->driverOnDuty($zoneId);
        $categoryId = (int) ($driver->rider_vehicle?->category_id ?? $this->rideVehicleCategoryId());
        $route = $this->corridor($this->pickup(), $this->destination());
        $token = $this->driverToken($driver);

        [$status, $ride] = $this->bookPrivate(User::findOrFail($this->template()->customer_id), $categoryId, $route);

        $this->assertSame(200, $status);

        // The ordinary queue must still see it: no carrier exists, so nothing is held back.
        $this->assertNotNull(RideRequest::findOrFail($ride)->general_dispatch_at,
            'a private ride is never held for a carrier');
        $this->assertDatabaseHas('ride_request_drivers', ['ride_request_id' => $ride, 'driver_id' => $driver->id]);

        $offer = DB::table('ride_request_drivers')->where('ride_request_id', $ride)
            ->where('driver_id', $driver->id)->first();
        $this->assertNull($offer->shared_overlap_percent, 'a private ride carries no shared metrics');

        $this->assertSame(200, $this->accept($token, $ride));
        $this->assertSame(200, $this->startRide($token, $ride));
        $this->assertSame('ongoing', RideRequest::findOrFail($ride)->current_status);
        $this->assertNull(RideRequest::findOrFail($ride)->shared_ride_id);
    }

    public function test_the_private_payload_carries_no_shared_state(): void
    {
        $zoneId = $this->coveringZoneId();
        $driver = $this->driverOnDuty($zoneId);
        $categoryId = (int) ($driver->rider_vehicle?->category_id ?? $this->rideVehicleCategoryId());
        $token = $this->driverToken($driver);
        $customer = User::findOrFail($this->template()->customer_id);

        [, $ride] = $this->bookPrivate($customer, $categoryId, $this->corridor($this->pickup(), $this->destination()));
        $this->accept($token, $ride);

        $p = $this->actingAs($customer, 'api')
            ->getJson('/api/v1/rideshare/customer/ride/ride-resume-status', $this->rideApiHeadersJsonZone())
            ->assertOk()->json('content');

        $this->assertFalse($p['is_shared_ride']);
        $this->assertNull($p['shared_ride_status']);
        $this->assertNull($p['passengers'], 'the single-passenger flow must not grow a passengers list');
        $this->assertSame(1, $p['passenger_count']);
        $this->assertNotEmpty($p['encoded_polyline'], 'the customer still gets their own path');
    }

    public function test_a_driver_on_one_ordinary_ride_is_still_told_to_finish_it(): void
    {
        $zoneId = $this->coveringZoneId();
        $driver = $this->driverOnDuty($zoneId);
        $categoryId = (int) ($driver->rider_vehicle?->category_id ?? $this->rideVehicleCategoryId());
        $token = $this->driverToken($driver);

        [, $ride] = $this->bookPrivate(User::findOrFail($this->template()->customer_id), $categoryId,
            $this->corridor($this->pickup(), $this->destination()));
        $this->accept($token, $ride);
        $this->startRide($token, $ride);

        $response = $this->getJson(
            '/api/v1/rideshare/rider/ride/pending-ride-list?limit=10&offset=1&token='.$token,
            $this->rideApiHeadersJsonZone(),
        );

        $this->assertSame(403, $response->status(), 'unchanged for an ordinary ride in progress');
        $this->assertSame('incomplete_ride_403', $response->json('errors.0.code'));
    }

    public function test_the_rider_list_still_shows_every_ordinary_ride(): void
    {
        $zoneId = $this->coveringZoneId();
        $driver = $this->driverOnDuty($zoneId);
        $categoryId = (int) ($driver->rider_vehicle?->category_id ?? $this->rideVehicleCategoryId());
        $token = $this->driverToken($driver);
        $route = $this->corridor($this->pickup(), $this->destination());

        [, $first] = $this->bookPrivate(User::findOrFail($this->template()->customer_id), $categoryId, $route);
        $this->accept($token, $first);
        $this->startRide($token, $first);
        RideRequest::findOrFail($first)->forceFill(['current_status' => 'completed'])->save();

        [, $second] = $this->bookPrivate($this->anotherCustomer(), $categoryId, $route);
        $this->accept($token, $second);

        $ids = array_column($this->getJson(
            '/api/v1/rideshare/rider/ride/list?limit=50&offset=1&filter=all_time&token='.$token,
            $this->rideApiHeadersJsonZone(),
        )->assertOk()->json('content.data'), 'id');

        $this->assertContains($first, $ids, 'collapsing shared legs must not hide ordinary rides');
        $this->assertContains($second, $ids);
    }
}
