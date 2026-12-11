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

/**
 * On a running ride the driver and the customer must be looking at the same line.
 */
class BothSidesSameRouteTest extends TestCase
{
    use BuildsRideFixtures, DatabaseTransactions;

    private const PICKUP = [23.7800, 90.4152];

    private const DESTINATION = [23.8200, 90.4152];

    private function ongoingRide(): array
    {
        $ride = $this->ride(['current_status' => 'ongoing']);

        $ride->forceFill([
            'pickup_coordinates' => new Point(self::PICKUP[0], self::PICKUP[1]),
            'destination_coordinates' => new Point(self::DESTINATION[0], self::DESTINATION[1]),
            'encoded_polyline' => Polyline::encode([self::PICKUP, self::DESTINATION]),
            'stops' => null,
            'ongoing_at' => now(),
        ])->save();

        $ride = $ride->refresh();
        $driver = DeliveryMan::withoutGlobalScopes()->findOrFail($ride->driver_id);
        $this->driverLocation($driver, self::PICKUP[0], self::PICKUP[1]);

        return [$ride, $driver, User::findOrFail($ride->customer_id)];
    }

    /**
     * Each provider answer is a different line, which is what TRAFFIC_AWARE routing does when the
     * same query is asked twice a few seconds apart.
     */
    private function fakeDriftingProvider(): void
    {
        $shapes = [
            [self::PICKUP, [23.7900, 90.4152], self::DESTINATION],
            [self::PICKUP, [23.7900, 90.4210], self::DESTINATION],
            [self::PICKUP, [23.7900, 90.4090], self::DESTINATION],
        ];
        $call = 0;

        Http::fake(['routes.googleapis.com/*' => function () use ($shapes, &$call) {
            $shape = $shapes[$call++ % count($shapes)];

            return Http::response(['routes' => [[
                'distanceMeters' => 4448,
                'duration' => '600s',
                'staticDuration' => '600s',
                'polyline' => ['encodedPolyline' => Polyline::encode($shape)],
            ]]]);
        }]);
    }

    private function driverRoute(RideRequest $ride, DeliveryMan $driver): array
    {
        return (array) $this->postJson(
            '/api/v1/rideshare/rider/ride/get-routes',
            ['ride_request_id' => $ride->id, 'token' => $this->driverToken($driver)],
            $this->rideApiHeadersJsonZone(),
        )->json('content.0');
    }

    private function customerRoute(RideRequest $ride, User $customer): array
    {
        return (array) $this->actingAs($customer, 'api')->postJson(
            '/api/v1/rideshare/customer/config/get-routes',
            ['ride_request_id' => $ride->id],
            $this->rideApiHeadersJsonZone(),
        )->json('content.0');
    }

    public function test_both_sides_get_the_same_line_when_the_provider_answers(): void
    {
        [$ride, $driver, $customer] = $this->ongoingRide();

        // No geometry stored yet, so both fall through to the provider — which is where they used to
        // ask under different cache scopes and get two different traffic-aware answers.
        $this->fakeDriftingProvider();

        $forDriver = $this->driverRoute($ride, $driver);
        $forCustomer = $this->customerRoute($ride, $customer);

        $this->assertNotEmpty($forDriver['encoded_polyline'] ?? null);
        $this->assertSame($forDriver['encoded_polyline'], $forCustomer['encoded_polyline'],
            'the two endpoints asked the provider under different scopes, so each bought its own '
            .'TRAFFIC_AWARE answer and the two apps drew different lines for one ride');
    }

    public function test_the_second_side_does_not_pay_for_the_route_again(): void
    {
        [$ride, $driver, $customer] = $this->ongoingRide();
        $this->fakeDriftingProvider();

        $this->driverRoute($ride, $driver);
        $before = count(Http::recorded());

        $this->customerRoute($ride, $customer);

        $this->assertSame($before, count(Http::recorded()),
            'one line for one ride means one purchase, not one per audience');
    }

    private function fakeStepRoute(array $shape): void
    {
        Http::fake(['routes.googleapis.com/*' => Http::response(['routes' => [[
            'distanceMeters' => 4448,
            'duration' => '600s',
            'staticDuration' => '600s',
            'polyline' => ['encodedPolyline' => Polyline::encode($shape)],
            'legs' => [['steps' => [[
                'distanceMeters' => 4448,
                'staticDuration' => '600s',
                'polyline' => ['encodedPolyline' => Polyline::encode($shape)],
            ]]]],
        ]]])]);
    }

    private function ping(RideRequest $ride, array $at, float $clock): mixed
    {
        return app(RideTrackingService::class)->ingest($ride->refresh(), [
            'latitude' => $at[0],
            'longitude' => $at[1],
            'speed_mps' => 9.0,
        ], receivedAt: $clock);
    }

    /**
     * Walk off the line rather than jump off it: a 2.5 km step between two pings five seconds apart
     * is 500 m/s, which the tracker rejects as implausible — so the samples never counted as
     * off-route and nothing ever rerouted. The fixture was the thing under test, not the code.
     */
    private function driftOffRoute(RideRequest $ride, float $from = 1000.0): float
    {
        $clock = $from;
        $longitude = self::PICKUP[1];
        $started = (int) $ride->refresh()->route_version;

        // Stop at the first bump. Keep drifting and it reroutes again, so a hard-coded expected
        // version is a hostage to how many pings the loop happens to send.
        for ($i = 0; $i < 30; $i++) {
            $clock += 10.0;
            $longitude += 0.0004;

            $this->ping($ride, [23.7850 + $i * 0.0002, $longitude], $clock);

            if ((int) $ride->refresh()->route_version > $started) {
                break;
            }
        }

        return $clock;
    }

    public function test_neither_endpoint_buys_a_route_while_the_geometry_holds(): void
    {
        [$ride, $driver, $customer] = $this->ongoingRide();

        $this->fakeStepRoute([self::PICKUP, self::DESTINATION]);
        $this->ping($ride, [23.7850, 90.4152], 1000.0);

        $paidSoFar = count(Http::recorded());

        for ($poll = 0; $poll < 5; $poll++) {
            $this->driverRoute($ride->refresh(), $driver);
            $this->customerRoute($ride->refresh(), $customer);
        }

        $this->assertSame($paidSoFar, count(Http::recorded()),
            'ten polls across both apps must not reach the provider once: the driver position comes '
            .'from user_last_locations and the line comes from the geometry already bought');
    }

    public function test_both_endpoints_report_the_same_route_version_and_follow_a_reroute(): void
    {
        [$ride, $driver, $customer] = $this->ongoingRide();

        $this->fakeStepRoute([self::PICKUP, self::DESTINATION]);
        $this->ping($ride, [23.7850, 90.4152], 1000.0);

        $this->assertSame(1, (int) $this->driverRoute($ride->refresh(), $driver)['route_version'],
            'the driver side learned this only from ride/track, so an app polling get-routes alone '
            .'could not tell which line it was holding');
        $this->assertSame(1, (int) $this->customerRoute($ride->refresh(), $customer)['route_version']);

        $this->driftOffRoute($ride);

        $ride = $ride->refresh();

        $this->assertSame(2, (int) $ride->route_version, 'a confirmed deviation bumps it once');
        $this->assertSame(2, (int) $this->driverRoute($ride, $driver)['route_version']);
        $this->assertSame(2, (int) $this->customerRoute($ride, $customer)['route_version'],
            'both apps have to be told to drop the line they drew, at the same time');
    }

    public function test_a_reroute_is_not_served_the_previous_versions_cached_route(): void
    {
        [$ride, $driver, $customer] = $this->ongoingRide();

        $this->fakeStepRoute([self::PICKUP, self::DESTINATION]);
        $this->ping($ride, [23.7850, 90.4152], 1000.0);

        $first = $this->driverRoute($ride->refresh(), $driver)['encoded_polyline'];

        // A different line for the replacement, so a stale cache hit would be visible.
        $this->fakeStepRoute([self::PICKUP, [23.7900, 90.4400], self::DESTINATION]);

        $this->driftOffRoute($ride);

        $ride = $ride->refresh();

        $this->assertSame(2, (int) $ride->route_version);
        $this->assertNotSame($first, $this->driverRoute($ride, $driver)['encoded_polyline'],
            'the scope carries the version, so v2 must not be answered from what v1 cached');
    }

    /**
     * `ride/track` is where the driver app learns the version moved.
     *
     * The reroute itself is driven through the service here, not over HTTP: `TrackRequest` strips
     * `received_at` on purpose so a device cannot stretch the elapsed seconds between pings, which
     * means every ping in a test is stamped with the real clock and therefore looks implausibly
     * fast. Nothing accumulates, and nothing reroutes. The contract worth pinning is the one the
     * app depends on — that `track` never reports a version behind the trip's own.
     */
    public function test_track_never_reports_a_version_behind_the_trip(): void
    {
        [$ride, $driver, $customer] = $this->ongoingRide();

        $this->fakeStepRoute([self::PICKUP, self::DESTINATION]);
        $this->ping($ride, [23.7850, 90.4152], 1000.0);

        $this->driftOffRoute($ride);

        $stored = (int) $ride->refresh()->route_version;

        $this->assertSame(2, $stored, 'the drift has to have bought a replacement first');

        $body = $this->postJson('/api/v1/rideshare/rider/ride/track', [
            'ride_request_id' => $ride->id,
            'token' => $this->driverToken($driver),
            'latitude' => 23.7860,
            'longitude' => 90.4152,
            'speed_mps' => 9.0,
        ], $this->rideApiHeadersJsonZone())->json('content');

        $this->assertSame($stored, (int) $body['route_version'],
            'an app told v1 while the server has moved to v2 keeps drawing a retired line');
    }

    /**
     * The wrinkle on the bump itself: the replacement geometry rejects the sample that caused the
     * reroute, so that one fix comes back `accepted: false` — with the new version already on it.
     * An app that skips rejected fixes wholesale would miss the bump.
     */
    public function test_the_rerouting_ping_is_rejected_but_still_carries_the_new_version(): void
    {
        [$ride, $driver, $customer] = $this->ongoingRide();

        $this->fakeStepRoute([self::PICKUP, self::DESTINATION]);
        $this->ping($ride, [23.7850, 90.4152], 1000.0);

        $clock = 1000.0;
        $longitude = self::PICKUP[1];
        $atTheBump = null;

        for ($i = 0; $i < 30; $i++) {
            $clock += 10.0;
            $longitude += 0.0004;

            $fix = $this->ping($ride, [23.7850 + $i * 0.0002, $longitude], $clock);

            if ((int) $ride->refresh()->route_version > 1) {
                $atTheBump = $fix;
                break;
            }
        }

        $this->assertNotNull($atTheBump, 'the drift has to reach a confirmed deviation');
        $this->assertSame(2, (int) $ride->refresh()->route_version);
        $this->assertFalse($atTheBump->accepted,
            'recorded so the apps are told: read route_version even on a rejected fix');
    }

    public function test_the_geometry_answer_agrees_too_once_a_ping_has_landed(): void
    {
        [$ride, $driver, $customer] = $this->ongoingRide();

        Http::fake(['routes.googleapis.com/*' => Http::response(['routes' => [[
            'distanceMeters' => 4448,
            'duration' => '600s',
            'staticDuration' => '600s',
            'polyline' => ['encodedPolyline' => Polyline::encode([self::PICKUP, self::DESTINATION])],
            'legs' => [['steps' => [[
                'distanceMeters' => 4448,
                'staticDuration' => '600s',
                'polyline' => ['encodedPolyline' => Polyline::encode([self::PICKUP, self::DESTINATION])],
            ]]]],
        ]]])]);

        app(RideTrackingService::class)->ingest($ride, [
            'latitude' => 23.7900,
            'longitude' => 90.4152,
            'speed_mps' => 8.0,
        ], receivedAt: 1000.0);

        $ride = $ride->refresh();
        $forDriver = $this->driverRoute($ride, $driver);
        $forCustomer = $this->customerRoute($ride, $customer);

        $this->assertTrue($forDriver['from_geometry'] ?? false);
        $this->assertTrue($forCustomer['from_geometry'] ?? false);

        // The customer asks for the whole line and trims on the device; the driver takes the slice.
        // Both must describe the same road, so the driver's line is the tail of the customer's.
        $whole = Polyline::decode($forCustomer['encoded_polyline']);
        $tail = Polyline::decode($forDriver['encoded_polyline']);

        $this->assertEqualsWithDelta(
            end($whole)[0],
            end($tail)[0],
            0.0001,
            'both must end at the destination',
        );
        $this->assertLessThanOrEqual(count($whole), count($tail),
            'the slice cannot be longer than the line it came from');
        $this->assertEqualsWithDelta(
            (float) $forCustomer['progress_m'],
            (float) ($forDriver['progress_m'] ?? $forCustomer['progress_m']),
            1.0,
            'and both must agree on how far along the driver is',
        );
    }
}
