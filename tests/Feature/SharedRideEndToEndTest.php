<?php

namespace Tests\Feature;

use App\Models\DeliveryMan;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Modules\RideShare\Lib\LiveTrack\Support\Polyline;
use MatanYadaev\EloquentSpatial\Objects\Point;
use Modules\RideShare\Entities\RideFare;
use Modules\RideShare\Entities\RideRequest;
use Modules\RideShare\Services\Ride\SharedRideMatchService;
use Modules\RideShare\Services\Zone\ZoneService;
use Tests\Support\BuildsRideFixtures;
use Tests\Support\PinsSharedRideThresholds;
use Tests\Support\DrivesRideFlow;
use Tests\TestCase;

/**
 * The whole shared ride, driven through the real endpoints the two apps call.
 *
 * Every earlier shared-ride test exercises the matcher directly. This one books both rides over
 * HTTP, accepts them as the driver, and reads back what each party is served -- which is the only
 * way the gaps between booking, dispatch, acceptance and payload show up at all.
 */
class SharedRideEndToEndTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->pinSharedRideThresholds();
    }

    use BuildsRideFixtures;
    use PinsSharedRideThresholds;
    use DrivesRideFlow;
    use DatabaseTransactions;

    public function test_two_customers_on_one_route_become_one_shared_ride(): void
    {
        $zoneId = $this->coveringZoneId();
        $driver = $this->driverOnDuty($zoneId);
        $categoryId = (int) ($driver->rider_vehicle?->category_id ?? $this->rideVehicleCategoryId());
        $this->enableSharedPricing($zoneId, $categoryId);

        $route = $this->corridor($this->pickup(), $this->destination());
        $token = $this->driverToken($driver);

        // --- customer A books and the driver takes it
        [$statusA, $rideA] = $this->book(User::findOrFail($this->template()->customer_id), $categoryId, $route);
        $this->assertSame(200, $statusA, 'the first booking must succeed');
        $this->assertSame(200, $this->accept($token, $rideA), 'the driver must be able to take ride A');
        $this->assertSame($driver->id, (int) RideRequest::findOrFail($rideA)->driver_id);
        $this->assertSame(200, $this->startRide($token, $rideA), 'the first passenger must get aboard');

        // --- customer B books the same corridor once A is aboard
        [$statusB, $rideB] = $this->book($this->anotherCustomer(), $categoryId, $route);
        $this->assertSame(200, $statusB, 'the second booking must succeed');

        $this->assertDatabaseHas('ride_request_drivers', [
            'ride_request_id' => $rideB,
            'driver_id' => $driver->id,
        ]);

        $offer = DB::table('ride_request_drivers')
            ->where('ride_request_id', $rideB)->where('driver_id', $driver->id)->first();

        $this->assertNotNull($offer->shared_overlap_percent,
            'the shared metrics are what prove this reached the driver as a shared offer');

        // --- the driver takes B through the ordinary endpoint
        $this->assertSame(200, $this->accept($token, $rideB));

        $a = RideRequest::findOrFail($rideA);
        $b = RideRequest::findOrFail($rideB);

        $this->assertSame($rideA, (int) $a->shared_ride_id, 'both legs link to the carrier');
        $this->assertSame($rideA, (int) $b->shared_ride_id);
        $this->assertSame($a->id, (int) $a->shared_ride_id, 'the carrier is the shared reference');
        $this->assertSame($driver->id, (int) $b->driver_id, 'one rider carries both');
    }

    protected function startRide(string $token, int $rideId): int
    {
        return $this->postJson('/api/v1/rideshare/rider/ride/match-otp', [
            'token' => $token,
            'ride_request_id' => $rideId,
            'otp' => (string) RideRequest::findOrFail($rideId)->otp,
        ], $this->rideApiHeadersJsonZone())->status();
    }

    /**
     * The flow as the owner specified it: A is already aboard and moving when B books, and the
     * driver carries both at once. The earlier tests pair during the approach leg, which skips the
     * two gates that only bite once the first ride has actually started.
     */
    public function test_a_second_passenger_joins_a_ride_already_under_way(): void
    {
        $zoneId = $this->coveringZoneId();
        $driver = $this->driverOnDuty($zoneId);
        $categoryId = (int) ($driver->rider_vehicle?->category_id ?? $this->rideVehicleCategoryId());
        $this->enableSharedPricing($zoneId, $categoryId);

        $route = $this->corridor($this->pickup(), $this->destination());
        $token = $this->driverToken($driver);

        [, $rideA] = $this->book(User::findOrFail($this->template()->customer_id), $categoryId, $route);
        $this->accept($token, $rideA);
        $this->assertSame(200, $this->startRide($token, $rideA), 'the first passenger must get aboard');
        $this->assertSame('ongoing', RideRequest::findOrFail($rideA)->current_status);

        $versionBefore = (int) RideRequest::findOrFail($rideA)->route_version;

        [, $rideB] = $this->book($this->anotherCustomer(), $categoryId, $route);

        $offer = DB::table('ride_request_drivers')
            ->where('ride_request_id', $rideB)->where('driver_id', $driver->id)->first();

        $this->assertNotNull($offer, 'the rider already carrying A must be offered B');
        $this->assertNotNull($offer->shared_overlap_percent, 'and offered them as a shared ride');

        $this->assertSame(200, $this->accept($token, $rideB));
        $this->assertSame($rideA, (int) RideRequest::findOrFail($rideB)->shared_ride_id);

        // The second passenger gets an OTP gate like the first, rather than only update-status.
        $this->assertSame(200, $this->startRide($token, $rideB),
            'picking the joining passenger up must not be refused as a new ride');
        $this->assertSame('ongoing', RideRequest::findOrFail($rideB)->current_status);

        $this->assertGreaterThan($versionBefore, (int) RideRequest::findOrFail($rideA)->route_version,
            'the carrier route is redrawn through the second pickup, so the apps must refetch it');

        $row = collect($this->getJson(
            '/api/v1/rideshare/rider/ride/list?limit=50&offset=1&filter=all_time&token='.$token,
            $this->rideApiHeadersJsonZone(),
        )->json('content.data'))->firstWhere('id', $rideA);

        $this->assertCount(2, $row['passengers'], 'the rider manages both passengers on one ride');
        $this->assertCount(2, collect($row['passengers'])->filter(fn ($p) => ! empty($p['encoded_polyline'])),
            'the rider draws each customer own path, which needs a polyline per passenger');
    }

    public function test_the_rider_sees_one_ride_not_two(): void
    {
        $zoneId = $this->coveringZoneId();
        $driver = $this->driverOnDuty($zoneId);
        $categoryId = (int) ($driver->rider_vehicle?->category_id ?? $this->rideVehicleCategoryId());
        $this->enableSharedPricing($zoneId, $categoryId);

        $route = $this->corridor($this->pickup(), $this->destination());
        $token = $this->driverToken($driver);

        [, $rideA] = $this->book(User::findOrFail($this->template()->customer_id), $categoryId, $route);
        $this->accept($token, $rideA);
        $this->startRide($token, $rideA);
        [, $rideB] = $this->book($this->anotherCustomer(), $categoryId, $route);
        $this->accept($token, $rideB);

        $this->assertSame($rideA, (int) RideRequest::findOrFail($rideB)->shared_ride_id,
            'the pairing has to have happened for this to mean anything');

        $rows = $this->getJson(
            '/api/v1/rideshare/rider/ride/list?limit=50&offset=1&filter=all_time&token='.$token,
            $this->rideApiHeadersJsonZone(),
        )->assertOk()->json('content.data');

        $ids = array_column($rows, 'id');

        $this->assertContains($rideA, $ids, 'the carrier leg is the one row the shared ride gets');
        $this->assertNotContains($rideB, $ids, 'the joined leg must not appear as a second ride');

        $shared = collect($rows)->firstWhere('id', $rideA);

        $this->assertCount(2, $shared['passengers'], 'both customers travel on that one row');
    }

    /** The three things the apps need once a second passenger is aboard. */
    public function test_both_passengers_are_identifiable_and_routable(): void
    {
        $zoneId = $this->coveringZoneId();
        $driver = $this->driverOnDuty($zoneId);
        $categoryId = (int) ($driver->rider_vehicle?->category_id ?? $this->rideVehicleCategoryId());
        $this->enableSharedPricing($zoneId, $categoryId);

        $route = $this->corridor($this->pickup(), $this->destination());
        $token = $this->driverToken($driver);
        $customerA = User::findOrFail($this->template()->customer_id);

        Event::fake([\Modules\RideShare\Events\RideSharedWithAnotherCustomer::class]);

        [, $rideA] = $this->book($customerA, $categoryId, $route);
        $this->accept($token, $rideA);
        $this->startRide($token, $rideA);
        [, $rideB] = $this->book($this->anotherCustomer(), $categoryId, $route);
        $this->accept($token, $rideB);

        $this->assertSame($rideA, (int) RideRequest::findOrFail($rideB)->shared_ride_id);

        // The first passenger is told someone joined their ride.
        Event::assertDispatched(\Modules\RideShare\Events\RideSharedWithAnotherCustomer::class);

        // details/{id} and ride-resume-status both name the other passenger and their pickup.
        foreach (['/api/v1/rideshare/customer/ride/details/'.$rideA,
            '/api/v1/rideshare/customer/ride/ride-resume-status'] as $uri) {
            $pax = $this->actingAs($customerA, 'api')->getJson($uri, $this->rideApiHeadersJsonZone())
                ->assertOk()->json('content.passengers');

            $other = collect($pax)->firstWhere('is_carrier', false);

            $this->assertNotNull($other, $uri.' must list the joining passenger');
            $this->assertNotEmpty($other['customer']['f_name'], $uri.' must name them');
            $this->assertNotEmpty($other['pickup_address'], $uri.' must give their pickup address');
        }

        // get-routes carries every pickup and destination, so the map can mark both passengers.
        $stops = $this->actingAs($customerA, 'api')->postJson(
            '/api/v1/rideshare/customer/config/get-routes',
            ['ride_request_id' => $rideA],
            $this->rideApiHeadersJsonZone(),
        )->assertOk()->json('content.0.stops');

        $this->assertNotEmpty($stops, 'a shared ride must expose its stop sequence to the map');
        $this->assertCount(2, collect($stops)->pluck('ride_request_id')->unique(),
            'both legs must appear among the stops');
    }

    /** The driver works both passengers, so the joining leg must mirror the first. */
    public function test_the_rider_details_mirror_both_passengers(): void
    {
        $zoneId = $this->coveringZoneId();
        $driver = $this->driverOnDuty($zoneId);
        $categoryId = (int) ($driver->rider_vehicle?->category_id ?? $this->rideVehicleCategoryId());
        $this->enableSharedPricing($zoneId, $categoryId);

        $route = $this->corridor($this->pickup(), $this->destination());
        $token = $this->driverToken($driver);

        [, $rideA] = $this->book(User::findOrFail($this->template()->customer_id), $categoryId, $route);
        $this->accept($token, $rideA);
        $this->startRide($token, $rideA);
        [, $rideB] = $this->book($this->anotherCustomer(), $categoryId, $route);
        $this->accept($token, $rideB);

        $this->assertSame($rideA, (int) RideRequest::findOrFail($rideB)->shared_ride_id);

        $pax = $this->getJson(
            '/api/v1/rideshare/rider/ride/details/'.$rideA.'?token='.$token,
            $this->rideApiHeadersJsonZone(),
        )->assertOk()->json('content.passengers');

        $this->assertCount(2, $pax);

        foreach ($pax as $leg) {
            foreach ([
                'ride_request_id', 'current_status', 'otp', 'customer',
                'pickup_address', 'destination_address', 'encoded_polyline',
                'estimated_fare', 'actual_fare', 'paid_fare', 'payment_status', 'payment_method',
                'estimated_distance', 'estimated_time',
                'ride_cancellation_reason', 'cancelled_by', 'accepted_at', 'ongoing_at',
            ] as $key) {
                $this->assertArrayHasKey($key, $leg, "the driver needs {$key} for every passenger");
            }

            $this->assertNotEmpty($leg['otp'], 'each passenger is verified at their own pickup');
            $this->assertNotNull($leg['customer'], 'each passenger must be named');
        }

        // The customer payload stays lean: no other passenger's OTP or phone.
        $customerPax = $this->actingAs(User::findOrFail($this->template()->customer_id), 'api')
            ->getJson('/api/v1/rideshare/customer/ride/ride-resume-status', $this->rideApiHeadersJsonZone())
            ->json('content.passengers');

        $this->assertArrayNotHasKey('otp', $customerPax[1],
            'a customer must not be handed the other passenger OTP');
    }

    /** Next-step data while carrying two: which stop is next, how far and how long. */
    public function test_track_reports_the_next_stop_on_a_shared_ride(): void
    {
        $zoneId = $this->coveringZoneId();
        $driver = $this->driverOnDuty($zoneId);
        $categoryId = (int) ($driver->rider_vehicle?->category_id ?? $this->rideVehicleCategoryId());
        $this->enableSharedPricing($zoneId, $categoryId);

        $route = $this->corridor($this->pickup(), $this->destination());
        $token = $this->driverToken($driver);

        [, $rideA] = $this->book(User::findOrFail($this->template()->customer_id), $categoryId, $route);
        $this->accept($token, $rideA);
        $this->startRide($token, $rideA);
        [, $rideB] = $this->book($this->anotherCustomer(), $categoryId, $route);
        $this->accept($token, $rideB);

        $this->assertSame($rideA, (int) RideRequest::findOrFail($rideB)->shared_ride_id);

        $body = $this->postJson('/api/v1/rideshare/rider/ride/track', [
            'token' => $token,
            'ride_request_id' => $rideA,
            'latitude' => $this->pickup()[0],
            'longitude' => $this->pickup()[1],
        ], $this->rideApiHeadersJsonZone())->assertOk()->json('content');

        $this->assertNotEmpty($body['stops'], 'a shared ride must say what the next stop is');
        $this->assertNotNull($body['next_stop']);

        foreach (['distance_from_driver', 'distance_from_driver_text', 'eta_seconds', 'ride_request_id', 'type'] as $key) {
            $this->assertArrayHasKey($key, $body['next_stop'], "next_stop needs {$key}");
        }
    }

    public function test_get_routes_carries_both_pickups_after_both_are_aboard(): void
    {
        $zoneId = $this->coveringZoneId();
        $driver = $this->driverOnDuty($zoneId);
        $categoryId = (int) ($driver->rider_vehicle?->category_id ?? $this->rideVehicleCategoryId());
        $this->enableSharedPricing($zoneId, $categoryId);

        $route = $this->corridor($this->pickup(), $this->destination());
        $token = $this->driverToken($driver);

        $customerA = User::findOrFail($this->template()->customer_id);
        $customerB = $this->anotherCustomer();

        [, $rideA] = $this->book($customerA, $categoryId, $route);
        $this->accept($token, $rideA);
        $this->startRide($token, $rideA);
        [, $rideB] = $this->book($customerB, $categoryId, $route);
        $this->accept($token, $rideB);

        $this->startRide($token, $rideB);

        $carrier = RideRequest::with('sharedRides')->findOrFail($rideA);

        $this->assertTrue(
            $carrier->legs()->every(fn ($leg) => $leg->ongoing_at !== null),
            'both passengers aboard is the case where the pickups used to disappear',
        );

        foreach ([[$customerA, $rideA, 'A'], [$customerB, $rideB, 'B']] as [$customer, $rideId, $label]) {
            $stops = $this->actingAs($customer, 'api')
                ->postJson(
                    '/api/v1/rideshare/customer/config/get-routes',
                    ['ride_request_id' => $rideId],
                    $this->rideApiHeadersJsonZone(),
                )
                ->assertOk()
                ->json('content.0.stops');

            $pickups = collect($stops)->where('type', 'pickup');

            $this->assertCount(2, $pickups, "customer {$label} must see both pickups");
            $this->assertEqualsCanonicalizing(
                [$rideA, $rideB],
                $pickups->pluck('ride_request_id')->map(fn ($id) => (int) $id)->all(),
            );
            $this->assertTrue($pickups->every(fn ($stop) => $stop['reached'] === true),
                'a pickup already served is flagged, not dropped');
        }
    }

    public function test_a_customer_cancelling_releases_the_other_passenger(): void
    {
        $zoneId = $this->coveringZoneId();
        $driver = $this->driverOnDuty($zoneId);
        $categoryId = (int) ($driver->rider_vehicle?->category_id ?? $this->rideVehicleCategoryId());
        $this->enableSharedPricing($zoneId, $categoryId);

        $route = $this->corridor($this->pickup(), $this->destination());
        $token = $this->driverToken($driver);

        $customerA = User::findOrFail($this->template()->customer_id);
        $customerB = $this->anotherCustomer();

        [, $rideA] = $this->book($customerA, $categoryId, $route);
        $this->accept($token, $rideA);
        $this->startRide($token, $rideA);
        [, $rideB] = $this->book($customerB, $categoryId, $route);
        $this->accept($token, $rideB);

        $this->assertSame($rideA, (int) RideRequest::findOrFail($rideB)->shared_ride_id,
            'the pair has to exist before the cancellation means anything');

        $this->actingAs($customerA, 'api')->putJson(
            '/api/v1/rideshare/customer/ride/update-status/'.$rideA,
            ['status' => 'cancelled', 'cancel_reason' => 'changed my mind'],
            $this->rideApiHeadersJsonZone(),
        )->assertOk();

        $this->assertSame($rideA, (int) RideRequest::findOrFail($rideB)->shared_ride_id,
            'case 4: the pair holds until the cancelled leg has settled its fare');
        $this->assertSame('customer', RideRequest::findOrFail($rideA)->cancelled_by,
            'without this the leg never reaches the driver list and the fee cannot be collected');

        $open = $this->getJson('/api/v1/rideshare/rider/ride/all-ride-list?token='.$token,
            $this->rideApiHeadersJsonZone())->assertOk()->json('content');

        $listed = collect($open)->keyBy('id');

        $this->assertTrue($listed->has($rideA), 'the driver must still see the cancelled leg to settle it');
        $this->assertTrue($listed->has($rideB), 'and the ride they are still driving');
        $this->assertContains(
            $rideA,
            array_map(fn ($leg) => (int) $leg['ride_request_id'], $listed[$rideB]['passengers'] ?? []),
            'the cancelled leg still owes its fare, so it stays on the ride the driver is settling',
        );

        RideRequest::whereKey($rideA)->update(['payment_status' => PAID]);
        app(SharedRideMatchService::class)->settleTypeOnEnd(RideRequest::findOrFail($rideA));

        $a = RideRequest::findOrFail($rideA);
        $b = RideRequest::findOrFail($rideB);

        $this->assertNull($b->passengers,
            'once the cancelled leg has paid there is nothing left to collect, so it drops off');

        $this->assertNull($a->shared_ride_id, 'the cancelled leg leaves the pairing once it has paid');
        $this->assertNull($b->shared_ride_id, 'and so does the passenger left behind');
        $this->assertSame($driver->id, (int) $b->driver_id, 'the remaining passenger keeps their driver');

        $this->assertFalse(
            app(SharedRideMatchService::class)->canCarryAnother($b->fresh()),
            'the passenger left behind has not boarded yet, so nobody is looked for',
        );

        $this->startRide($token, $rideB);

        $this->assertTrue(
            app(SharedRideMatchService::class)->canCarryAnother($b->fresh()),
            'once they are aboard the car has a free seat again',
        );
    }

    public function test_a_driver_cannot_open_a_second_unpaired_leg(): void
    {
        $zoneId = $this->coveringZoneId();
        $driver = $this->driverOnDuty($zoneId);
        $categoryId = (int) ($driver->rider_vehicle?->category_id ?? $this->rideVehicleCategoryId());
        $this->enableSharedPricing($zoneId, $categoryId);

        $token = $this->driverToken($driver);
        $customerA = User::findOrFail($this->template()->customer_id);
        $customerB = $this->anotherCustomer();

        [, $rideA] = $this->book($customerA, $categoryId, $this->corridor($this->pickup(), $this->destination()));
        $this->accept($token, $rideA);

        // a booking the driver was never offered as a shared candidate: accepting it would be a
        // second journey in one car, and would leave them with two unpaired legs
        [, $rideB] = $this->book($customerB, $categoryId, $this->corridor($this->destination(), $this->pickup()));

        $this->postJson('/api/v1/rideshare/rider/ride/trip-action',
            ['token' => $token, 'ride_request_id' => $rideB, 'action' => 'accepted'],
            $this->rideApiHeadersJsonZone(),
        )->assertStatus(403)->assertJsonPath('errors.0.code', 'shared_ride_no_match_403');

        $this->assertNull(RideRequest::findOrFail($rideB)->driver_id,
            'the refused ride keeps no driver');
        $this->assertSame(
            1,
            RideRequest::where('driver_id', $driver->id)->whereIn('current_status', [ACCEPTED, ONGOING])->count(),
            'the driver is left with exactly the one leg they already had',
        );
    }

    public function test_each_customer_is_served_the_shared_state(): void
    {
        $zoneId = $this->coveringZoneId();
        $driver = $this->driverOnDuty($zoneId);
        $categoryId = (int) ($driver->rider_vehicle?->category_id ?? $this->rideVehicleCategoryId());
        $this->enableSharedPricing($zoneId, $categoryId);

        $route = $this->corridor($this->pickup(), $this->destination());
        $token = $this->driverToken($driver);

        $customerA = User::findOrFail($this->template()->customer_id);
        $customerB = $this->anotherCustomer();

        [, $rideA] = $this->book($customerA, $categoryId, $route);
        $this->accept($token, $rideA);
        $this->startRide($token, $rideA);
        [, $rideB] = $this->book($customerB, $categoryId, $route);
        $this->accept($token, $rideB);

        $this->assertSame($rideA, (int) RideRequest::findOrFail($rideB)->shared_ride_id,
            'the pairing has to have happened for the payload assertions to mean anything');

        foreach ([[$customerA, 'A'], [$customerB, 'B']] as [$customer, $label]) {
            $payload = $this->actingAs($customer, 'api')
                ->getJson('/api/v1/rideshare/customer/ride/ride-resume-status', $this->rideApiHeadersJsonZone())
                ->assertOk()
                ->json('content');

            $this->assertTrue($payload['is_shared_ride'], "customer {$label} must be told the ride is shared");
            $this->assertSame('shared', $payload['shared_ride_status']);
            $this->assertSame(2, $payload['passenger_count']);
            $this->assertCount(2, $payload['passengers'], "customer {$label} must see both passengers");
            $this->assertSame(
                $rideA,
                (int) $payload['passengers'][0]['ride_request_id'],
                "customer {$label} must see the carrier leg first",
            );
        }
    }
}
