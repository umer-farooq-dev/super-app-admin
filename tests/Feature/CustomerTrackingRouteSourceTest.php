<?php

namespace Tests\Feature;

use App\Models\DeliveryMan;
use App\Services\System\DistanceService;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Http;
use Modules\RideShare\Lib\LiveTrack\Support\Polyline;
use Modules\RideShare\Lib\LiveTrack\Tracking\RouteGeometry;
use MatanYadaev\EloquentSpatial\Objects\Point;
use Modules\RideShare\Entities\RideRequest;
use Modules\RideShare\Entities\RiderVehicleCategory;
use Modules\RideShare\Services\Ride\RideTrackingService;
use Modules\RideShare\Support\VehicleCategoryType;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsRideFixtures;
use Tests\TestCase;

class CustomerTrackingRouteSourceTest extends TestCase
{
    use BuildsRideFixtures, DatabaseTransactions;

    private const A = [23.7800, 90.4152];

    private const B = [23.7980, 90.4152];

    /**
     * The step block is not decoration. Segment durations come from it, so a response without one
     * produces a geometry that knows the distance left and nothing about the time — which is why
     * `routeFromGeometry()` refuses to answer from it.
     */
    private function fakeProvider(): void
    {
        Http::fake(['routes.googleapis.com/*' => Http::response(['routes' => [[
            'distanceMeters' => 2002,
            'duration' => '300s',
            'staticDuration' => '300s',
            'polyline' => ['encodedPolyline' => Polyline::encode([self::A, self::B])],
            'legs' => [[
                'steps' => [[
                    'distanceMeters' => 2002,
                    'staticDuration' => '300s',
                    'polyline' => ['encodedPolyline' => Polyline::encode([self::A, self::B])],
                ]],
            ]],
        ]]])]);
    }

    private function runningRide(string $status): array
    {
        $ride = $this->ride(['current_status' => $status]);

        $ride->forceFill([
            'pickup_coordinates' => new Point(self::A[0], self::A[1]),
            'destination_coordinates' => new Point(self::B[0], self::B[1]),
            'encoded_polyline' => Polyline::encode([self::A, self::B]),
            'stops' => null,
            'ongoing_at' => $status === 'ongoing' ? now() : null,
        ])->save();

        $ride = $ride->refresh();

        $driver = DeliveryMan::withoutGlobalScopes()->findOrFail($ride->driver_id);
        $this->driverLocation($driver, self::A[0], self::A[1]);

        return [$ride, User::findOrFail($ride->customer_id)];
    }

    private function ask(RideRequest $ride, User $customer): array
    {
        $this->fakeProvider();

        $response = $this->actingAs($customer, 'api')->postJson(
            '/api/v1/rideshare/customer/config/get-routes',
            ['ride_request_id' => $ride->id],
            $this->rideApiHeadersJsonZone(),
        );

        return [
            'status' => $response->getStatusCode(),
            'body' => $response->json('content') ?? $response->json(),
            'calls' => count(Http::recorded()),
        ];
    }

    public function test_an_ongoing_ride_is_answered_from_the_geometry_the_driver_already_paid_for(): void
    {
        [$ride, $customer] = $this->runningRide('ongoing');

        $this->fakeProvider();
        app(RideTrackingService::class)->ingest($ride, [
            'latitude' => self::A[0],
            'longitude' => self::A[1],
            'speed_mps' => 5.0,
        ], receivedAt: 1000.0);

        Http::fake();

        $result = $this->ask($ride->refresh(), $customer);

        $this->assertSame(200, $result['status']);
        $this->assertTrue($result['body'][0]['from_geometry'] ?? false,
            'the server holds a step-detailed route and a matched progress along it; asking the '
            .'provider again buys what it already has, from a worse origin');
        $this->assertSame(0, $result['calls'], 'a tracking poll must not bill a route request');
    }

    /**
     * The customer app paints the driven stretch differently from the remaining one, so it wants the
     * whole line and cuts it on the device. That only works if the response says where to cut:
     * `progress_m` is the map-matched distance along this route version, which is a better cut point
     * than a nearest-point search against a raw GPS fix.
     */
    public function test_the_customer_gets_the_whole_line_plus_where_to_cut_it(): void
    {
        [$ride, $customer] = $this->runningRide('ongoing');

        $this->fakeProvider();

        $midway = [(self::A[0] + self::B[0]) / 2, self::A[1]];

        app(RideTrackingService::class)->ingest($ride, [
            'latitude' => $midway[0],
            'longitude' => $midway[1],
            'speed_mps' => 8.0,
        ], receivedAt: 1000.0);

        Http::fake();

        $entry = $this->ask($ride->refresh(), $customer)['body'][0];
        $drawn = Polyline::decode($entry['encoded_polyline']);

        $this->assertTrue($entry['from_geometry']);
        $this->assertEqualsWithDelta($midway[0], $drawn[0][0], 0.001,
            'the server sends what is left of the line, starting where the driver is');
        $this->assertEqualsWithDelta(self::B[0], $drawn[count($drawn) - 1][0], 0.001,
            'and ends at the destination');

        $this->assertGreaterThan(0, $entry['progress_m'],
            'without this the app has nothing to place the driver against but a raw fix');

        $total = RouteGeometry::fromPoints($drawn)->totalLengthM;

        $this->assertEqualsWithDelta(
            $total,
            (float) $entry['distance'] * 1000,
            $total * 0.02,
            'the line that was sent must be as long as the remaining distance reported beside it',
        );
    }

    public function test_the_response_carries_the_driver_position_and_the_route_version(): void
    {
        [$ride, $customer] = $this->runningRide('ongoing');

        $this->fakeProvider();
        app(RideTrackingService::class)->ingest($ride, [
            'latitude' => self::A[0],
            'longitude' => self::A[1],
            'speed_mps' => 5.0,
            'heading' => 275.0,
        ], receivedAt: 1000.0);

        Http::fake();
        $riding = $this->ask($ride->refresh(), $customer)['body'][0];

        $this->assertSame(1, $riding['route_version'],
            'the app caches the line it drew and needs to know from the response which version it holds');
        $this->assertEqualsWithDelta(self::A[0], (float) $riding['driver_latitude'], 0.0001);
        $this->assertEqualsWithDelta(self::A[1], (float) $riding['driver_longitude'], 0.0001);
        $this->assertEqualsWithDelta(275.0, (float) $riding['driver_heading'], 0.1,
            'the marker cannot be rotated from two coordinates, so the heading travels with them');

        [$waiting, $other] = $this->runningRide('accepted');
        $approach = $this->ask($waiting, $other)['body'][0];

        $this->assertArrayHasKey('route_version', $approach,
            'both phases carry it, or the app has to branch on which one it is in');
        $this->assertNotNull($approach['driver_latitude']);
        $this->assertArrayHasKey('driver_heading', $approach,
            'null until the first accepted ping, but the key is always there');
        $this->assertNull($approach['driver_heading']);
    }

    /**
     * The socket's ETA is null when the geometry has no step durations — the tracker says so
     * honestly. This response is the app's documented ETA *fallback*, so answering "0.00 min" next
     * to a kilometre of remaining distance is worse than not answering: the app prints it.
     */
    /**
     * `distance` used to go through `DistanceService::convert()` on this branch only, so on a miles
     * install it meant kilometres before pickup and miles once the ride started. `distance_text` is
     * the one field that carries the install's unit.
     */
    public function test_distance_is_kilometres_in_both_phases(): void
    {
        [$waiting, $other] = $this->runningRide('accepted');
        $approach = $this->ask($waiting, $other)['body'][0];

        [$ride, $customer] = $this->runningRide('ongoing');
        $this->fakeProvider();
        app(RideTrackingService::class)->ingest($ride, [
            'latitude' => self::A[0],
            'longitude' => self::A[1],
            'speed_mps' => 5.0,
        ], receivedAt: 1000.0);
        Http::fake();
        $riding = $this->ask($ride->refresh(), $customer)['body'][0];

        foreach ([$approach, $riding] as $entry) {
            $kilometres = (float) $entry['distance'];
            $formatted = (float) app(DistanceService::class)->convert($kilometres, 2);

            $this->assertEqualsWithDelta($formatted, (float) strtok($entry['distance_text'], ' '), 0.02,
                'distance_text is distance put through the install unit, so the two must agree '
                .'— they did not, because only one branch converted');
        }
    }

    public function test_a_geometry_with_no_step_durations_falls_back_rather_than_claiming_zero(): void
    {
        [$ride, $customer] = $this->runningRide('ongoing');

        Http::fake(['routes.googleapis.com/*' => Http::response(['routes' => [[
            'distanceMeters' => 2002,
            'duration' => '300s',
            'staticDuration' => '300s',
            'polyline' => ['encodedPolyline' => Polyline::encode([self::A, self::B])],
        ]]])]);

        app(RideTrackingService::class)->ingest($ride, [
            'latitude' => self::A[0],
            'longitude' => self::A[1],
            'speed_mps' => 5.0,
        ], receivedAt: 1000.0);

        $result = $this->ask($ride->refresh(), $customer);

        $this->assertSame(200, $result['status']);
        $this->assertGreaterThan(0, $result['body'][0]['duration_sec'],
            'whatever answers, it must not report zero seconds with distance still to run');
    }

    /**
     * At the exact end of the route there is no segment left ahead, and the slice used to decide
     * that meant "nothing usable" and hand back the whole line — so the customer's map redrew the
     * entire journey at the moment the car arrived.
     */
    public function test_arriving_does_not_redraw_the_whole_journey(): void
    {
        $geometry = RouteGeometry::fromPoints([
            [23.7800, 90.4152], [23.7900, 90.4152], [23.7980, 90.4152],
        ]);

        $atDestination = $geometry->pointsFrom($geometry->totalLengthM);

        $this->assertLessThan(count($geometry->points), count($atDestination),
            'the remaining route at the destination cannot be longer than one leg of it');
        $this->assertEqualsWithDelta(23.7980, $atDestination[0][0], 0.0001,
            'and it has to start at the destination, not back at the pickup');

        $midway = $geometry->pointsFrom($geometry->totalLengthM / 2);

        $this->assertEqualsWithDelta(23.7890, $midway[0][0], 0.001,
            'the ordinary case still slices from where the driver is');
    }

    /**
     * One entry, for the vehicle actually carrying the ride — the same thing the rider endpoint
     * does. The provider's TWO_WHEELER/DRIVE pair exists so the fare screen can compare categories;
     * by the time anyone is tracking, the category is settled.
     *
     * The shape also has to be the same in both phases: a two-element list before pickup and a
     * single object once the ride started would break an app that indexes into it.
     */
    public function test_both_phases_answer_with_one_entry_for_the_rides_own_mode(): void
    {
        [$pending, $customer] = $this->runningRide('accepted');
        $beforePickup = $this->ask($pending, $customer)['body'];

        [$ride, $riding] = $this->runningRide('ongoing');

        $this->fakeProvider();
        app(RideTrackingService::class)->ingest($ride, [
            'latitude' => self::A[0],
            'longitude' => self::A[1],
            'speed_mps' => 5.0,
        ], receivedAt: 1000.0);

        Http::fake();
        $whileRiding = $this->ask($ride->refresh(), $riding)['body'];

        $this->assertCount(1, $beforePickup);
        $this->assertCount(1, $whileRiding, 'the shape has to hold for the whole trip');

        foreach ([$beforePickup, $whileRiding] as $payload) {
            foreach (['distance', 'distance_text', 'duration', 'duration_sec',
                'duration_in_traffic_sec', 'status', 'drive_mode', 'encoded_polyline'] as $key) {
                $this->assertArrayHasKey($key, $payload[0], $key.' is read by the app');
            }
        }
    }

    public static function vehicleModes(): array
    {
        return [
            'a car ride' => ['car', 'DRIVE'],
            'a bike ride' => ['motor_bike', 'TWO_WHEELER'],
        ];
    }

    /**
     * The provider answers with the pair in a fixed order, TWO_WHEELER then DRIVE, so picking "the
     * first one" looks right for every bike ride and quotes a car ride a motorbike duration. Both
     * modes are exercised here for exactly that reason.
     */
    #[DataProvider('vehicleModes')]
    public function test_the_single_entry_is_the_mode_of_the_vehicle_carrying_the_ride(
        string $rawType,
        string $expected,
    ): void {
        $category = RiderVehicleCategory::withoutGlobalScopes()
            ->get()
            ->first(fn ($row) => $row->getRawOriginal('type') === $rawType);

        $this->assertNotNull($category, 'the seeded data needs a '.$rawType.' category');

        [$ride, $customer] = $this->runningRide('accepted');
        $ride->forceFill(['vehicle_category_id' => $category->id])->save();

        $payload = $this->ask($ride->refresh(), $customer)['body'];

        $this->assertCount(1, $payload);
        $this->assertSame($expected, $payload[0]['drive_mode'],
            'a car ride must not be quoted a motorbike route, or the other way round');
    }

    public function test_a_finished_ride_has_no_route_left(): void
    {
        [$ride, $customer] = $this->runningRide('ongoing');
        $ride->forceFill(['current_status' => 'completed'])->save();

        $result = $this->ask($ride->refresh(), $customer);

        $this->assertSame(404, $result['status']);
        $this->assertSame(0, $result['calls']);
    }
}
