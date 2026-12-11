<?php

namespace Tests\Feature;

use App\Models\DeliveryMan;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Http;
use Modules\RideShare\Lib\LiveTrack\Support\Polyline;
use MatanYadaev\EloquentSpatial\Objects\Point;
use Modules\RideShare\Entities\RideRequest;
use Modules\RideShare\Services\Ride\RideTrackingService;
use Tests\Support\BuildsRideFixtures;
use Tests\TestCase;

class RiderGetRoutesPerRideTest extends TestCase
{
    use BuildsRideFixtures, DatabaseTransactions;

    private const A = [23.7800, 90.4152];

    private const B = [23.7980, 90.4152];

    private const C = [23.8200, 90.4400];

    private const D = [23.8400, 90.4600];

    private function fakeProvider(): void
    {
        Http::fake(['routes.googleapis.com/*' => Http::response(['routes' => [[
            'distanceMeters' => 2002,
            'duration' => '300s',
            'staticDuration' => '300s',
            'polyline' => ['encodedPolyline' => Polyline::encode([self::A, self::B])],
        ]]])]);
    }

    private function rideBetween(array $from, array $to, string $status): RideRequest
    {
        $ride = $this->ride(['current_status' => $status]);

        $ride->forceFill([
            'pickup_coordinates' => new Point($from[0], $from[1]),
            'destination_coordinates' => new Point($to[0], $to[1]),
            'encoded_polyline' => Polyline::encode([$from, $to]),
            'stops' => null,
            'ongoing_at' => $status === 'ongoing' || $status === 'completed' ? now() : null,
            'completed_at' => $status === 'completed' ? now() : null,
        ])->save();

        return $ride->refresh();
    }

    private function askForRoutes(RideRequest $ride, DeliveryMan $driver): array
    {
        Http::fake(['routes.googleapis.com/*' => Http::response(['routes' => [[
            'distanceMeters' => 2002,
            'duration' => '300s',
            'staticDuration' => '300s',
            'polyline' => ['encodedPolyline' => Polyline::encode([self::A, self::B])],
        ]]])]);

        $response = $this->postJson(
            '/api/v1/rideshare/rider/ride/get-routes',
            ['ride_request_id' => $ride->id, 'token' => $this->driverToken($driver)],
            $this->rideApiHeadersJsonZone(),
        );

        $asked = [];

        foreach (Http::recorded() as [$request]) {
            $body = $request->data();
            $asked[] = [
                'origin' => $body['origin']['location']['latLng'] ?? null,
                'destination' => $body['destination']['location']['latLng'] ?? null,
            ];
        }

        return ['status' => $response->getStatusCode(), 'asked' => $asked, 'body' => $response->json()];
    }

    public function test_a_second_ride_is_not_routed_to_the_finished_ride_destination(): void
    {
        $first = $this->rideBetween(self::A, self::B, 'ongoing');
        $driver = DeliveryMan::withoutGlobalScopes()->findOrFail($first->driver_id);

        $this->driverLocation($driver, self::A[0], self::A[1]);

        $firstCall = $this->askForRoutes($first, $driver);

        $this->assertSame(200, $firstCall['status'], 'the first ride must answer before the second means anything');
        $this->assertNotEmpty($firstCall['asked'], 'the provider was never asked, so nothing is being proven');

        $first->forceFill(['current_status' => 'completed', 'completed_at' => now()])->save();

        $second = $this->rideBetween(self::C, self::D, 'accepted');
        $second->forceFill(['driver_id' => $driver->id])->save();

        $this->driverLocation($driver, self::B[0], self::B[1]);

        $secondCall = $this->askForRoutes($second->refresh(), $driver);

        $this->assertSame(200, $secondCall['status']);
        $this->assertNotEmpty($secondCall['asked'],
            'a cache hit here is the bug: the second ride must reach the provider with its own coordinates');

        $target = end($secondCall['asked'])['destination'];

        $this->assertNotNull($target);
        $this->assertEqualsWithDelta(self::C[0], $target['latitude'], 0.0001,
            'the second ride has been accepted but not boarded, so it routes to its own pickup');
        $this->assertEqualsWithDelta(self::C[1], $target['longitude'], 0.0001);
        $this->assertNotEqualsWithDelta(self::B[0], $target['latitude'], 0.0001,
            'and never to the destination of the ride that already finished');
    }

    public function test_the_route_answer_belongs_to_the_ride_that_was_asked_for(): void
    {
        $first = $this->rideBetween(self::A, self::B, 'ongoing');
        $driver = DeliveryMan::withoutGlobalScopes()->findOrFail($first->driver_id);
        $this->driverLocation($driver, self::A[0], self::A[1]);

        $this->askForRoutes($first, $driver);
        $first->forceFill(['current_status' => 'completed', 'completed_at' => now()])->save();

        $second = $this->rideBetween(self::C, self::D, 'accepted');
        $second->forceFill(['driver_id' => $driver->id])->save();
        $this->driverLocation($driver, self::C[0], self::C[1]);

        $body = $this->askForRoutes($second->refresh(), $driver)['body'];

        $stops = $body['content'][0]['stops'] ?? [];

        $this->assertNotEmpty($stops, 'the sequence is what tells the driver where to go next');

        foreach ($stops as $stop) {
            $this->assertSame($second->id, $stop['ride_request_id'],
                'a stop from the finished ride must never appear in the next ride answer');
        }
    }

    public function test_a_finished_ride_does_not_answer_with_a_route(): void
    {
        $ride = $this->rideBetween(self::A, self::B, 'completed');
        $driver = DeliveryMan::withoutGlobalScopes()->findOrFail($ride->driver_id);
        $this->driverLocation($driver, self::B[0], self::B[1]);

        $call = $this->askForRoutes($ride, $driver);

        $this->assertSame(404, $call['status'],
            'answering a completed ride keeps the driver app showing the finished path');
        $this->assertSame('ride_over_404', $call['body']['errors'][0]['code'] ?? null);
    }

    public function test_a_cancelled_ride_does_not_answer_with_a_route(): void
    {
        $ride = $this->rideBetween(self::A, self::B, 'cancelled');
        $driver = DeliveryMan::withoutGlobalScopes()->findOrFail($ride->driver_id);
        $this->driverLocation($driver, self::A[0], self::A[1]);

        $this->assertSame(404, $this->askForRoutes($ride, $driver)['status']);
    }

    public function test_a_customer_cannot_read_another_customers_route(): void
    {
        $ride = $this->rideBetween(self::A, self::B, 'ongoing');
        $driver = DeliveryMan::withoutGlobalScopes()->findOrFail($ride->driver_id);
        $this->driverLocation($driver, self::A[0], self::A[1]);

        $stranger = User::query()->where('id', '!=', $ride->customer_id)->orderBy('id')->firstOrFail();

        $response = $this->actingAs($stranger, 'api')->postJson(
            '/api/v1/rideshare/customer/config/get-routes',
            ['ride_request_id' => $ride->id],
            $this->rideApiHeadersJsonZone(),
        );

        $this->assertSame(404, $response->getStatusCode(),
            'this endpoint hands back the driver live location, so it must be scoped to the owner');
    }

    public function test_the_customer_route_call_also_refuses_a_finished_ride(): void
    {
        $ride = $this->rideBetween(self::A, self::B, 'completed');
        $driver = DeliveryMan::withoutGlobalScopes()->findOrFail($ride->driver_id);
        $this->driverLocation($driver, self::B[0], self::B[1]);

        $owner = User::query()->findOrFail($ride->customer_id);

        $response = $this->actingAs($owner, 'api')->postJson(
            '/api/v1/rideshare/customer/config/get-routes',
            ['ride_request_id' => $ride->id],
            $this->rideApiHeadersJsonZone(),
        );

        $this->assertSame(404, $response->getStatusCode());
        $this->assertSame('ride_over_404', $response->json('errors.0.code'));
    }

    private function trackedOngoingRide(): array
    {
        $ride = $this->rideBetween(self::A, self::B, 'ongoing');
        $driver = DeliveryMan::withoutGlobalScopes()->findOrFail($ride->driver_id);

        $ride->forceFill(['route_version' => 1, 'tracking_state' => null, 'stops' => null])->save();
        $this->driverLocation($driver, self::A[0], self::A[1]);

        Http::fake(['routes.googleapis.com/*' => Http::response(['routes' => [[
            'distanceMeters' => 2002,
            'duration' => '300s',
            'staticDuration' => '300s',
            'polyline' => ['encodedPolyline' => Polyline::encode([self::A, self::B])],
            'legs' => [['steps' => [[
                'distanceMeters' => 2002,
                'staticDuration' => '300s',
                'polyline' => ['encodedPolyline' => Polyline::encode([self::A, self::B])],
            ]]]],
        ]]])]);

        app(RideTrackingService::class)->ingest($ride->refresh(), [
            'latitude' => 23.7850,
            'longitude' => 90.4152,
            'speed_mps' => 10.0,
            'heading' => 0.0,
            'accuracy_m' => 8,
            'sequence' => 1,
        ], receivedAt: 1000.0);

        return [$ride->refresh(), $driver];
    }

    public function test_a_running_ride_answers_navigation_without_paying_the_provider(): void
    {
        [$ride, $driver] = $this->trackedOngoingRide();

        Http::fake(['routes.googleapis.com/*' => Http::response(['routes' => []], 500)]);

        $response = $this->postJson(
            '/api/v1/rideshare/rider/ride/get-routes',
            ['ride_request_id' => $ride->id, 'token' => $this->driverToken($driver)],
            $this->rideApiHeadersJsonZone(),
        );

        $response->assertOk();

        Http::assertNothingSent();

        $route = $response->json('content.0');

        $this->assertTrue($route['from_geometry'], 'the geometry this trip already paid for is the source');
        $this->assertGreaterThan(0, $route['duration_sec']);
        $this->assertNotEmpty($route['encoded_polyline']);
        $this->assertNotEmpty($route['stops']);
        $this->assertNotNull($route['next_stop']);
    }

    public function test_the_remaining_distance_shrinks_as_the_driver_advances(): void
    {
        [$ride, $driver] = $this->trackedOngoingRide();

        $first = app(RideTrackingService::class)->routeFromGeometry($ride->refresh());

        app(RideTrackingService::class)->ingest($ride->refresh(), [
            'latitude' => 23.7950,
            'longitude' => 90.4152,
            'speed_mps' => 10.0,
            'heading' => 0.0,
            'accuracy_m' => 8,
            'sequence' => 2,
        ], receivedAt: 1200.0);

        $second = app(RideTrackingService::class)->routeFromGeometry($ride->refresh());

        $this->assertLessThan($first['distance'], $second['distance'],
            'the matched progress is what makes this answer better than a fresh route from a raw GPS point');
    }

    public function test_a_ride_with_no_ping_yet_still_falls_back_to_the_provider(): void
    {
        $ride = $this->rideBetween(self::A, self::B, 'accepted');
        $driver = DeliveryMan::withoutGlobalScopes()->findOrFail($ride->driver_id);
        $this->driverLocation($driver, self::A[0], self::A[1]);

        $this->assertNull(app(RideTrackingService::class)->routeFromGeometry($ride),
            'before the first ping there is no matched progress to answer from');

        $call = $this->askForRoutes($ride, $driver);

        $this->assertSame(200, $call['status']);
        $this->assertNotEmpty($call['asked'], 'the fallback has to still reach the provider');
    }
}
