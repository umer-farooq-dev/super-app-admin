<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Modules\RideShare\Lib\LiveTrack\Support\Polyline;
use MatanYadaev\EloquentSpatial\Objects\Point;
use Modules\RideShare\Entities\RideRequest;
use Tests\Support\BuildsRideFixtures;
use Tests\TestCase;

/**
 * The HTTP surface of live tracking. The tracker itself is covered by RideLiveTrackingTest and the
 * package tests; what is pinned here is the endpoint's contract -- who may call it, when, and the
 * shape the driver app reads back.
 */
class RideTrackEndpointTest extends TestCase
{
    use BuildsRideFixtures, DatabaseTransactions;

    private const LINE = [[23.7800, 90.4152], [23.7980, 90.4152]];

    private const PATH = '/api/v1/rideshare/rider/ride/track';

    private function trip(): RideRequest
    {
        $trip = $this->ride(['current_status' => 'ongoing']);

        $trip->forceFill([
            'pickup_coordinates' => new Point(self::LINE[0][0], self::LINE[0][1]),
            'destination_coordinates' => new Point(self::LINE[1][0], self::LINE[1][1]),
            'stops' => null,
            'current_status' => ONGOING,
            'route_version' => 1,
            'tracking_state' => null,
        ])->save();

        return $trip->refresh();
    }

    private function driverToken(RideRequest $trip): string
    {
        $token = DB::table('delivery_men')->where('id', $trip->driver_id)->value('auth_token') ?: 'track-probe-token';

        DB::table('delivery_men')->where('id', $trip->driver_id)
            ->update(['auth_token' => $token, 'is_delivery' => 1]);

        return $token;
    }

    private function otherDriverToken(RideRequest $trip): ?string
    {
        return DB::table('delivery_men')
            ->where('id', '!=', $trip->driver_id)
            ->whereNotNull('auth_token')
            ->value('auth_token');
    }

    private function fakeProvider(): void
    {
        Http::fake(['routes.googleapis.com/*' => Http::response(['routes' => [[
            'distanceMeters' => 2002,
            'duration' => '300s',
            'staticDuration' => '300s',
            'polyline' => ['encodedPolyline' => Polyline::encode(self::LINE)],
            'legs' => [['steps' => [[
                'distanceMeters' => 2002,
                'staticDuration' => '300s',
                'polyline' => ['encodedPolyline' => Polyline::encode(self::LINE)],
            ]]]],
        ]]])]);
    }

    private function ping(RideRequest $trip, string $token, array $overrides = []): \Illuminate\Testing\TestResponse
    {
        return $this->postJson(self::PATH.'?token='.$token, array_merge([
            'ride_request_id' => $trip->id,
            'latitude' => self::LINE[0][0],
            'longitude' => self::LINE[0][1],
            'speed_mps' => 10.0,
            'heading' => 0.0,
            'accuracy_m' => 8,
            'sequence' => 1,
        ], $overrides));
    }

    public function test_the_assigned_driver_gets_a_fix_back(): void
    {
        $this->fakeProvider();
        $trip = $this->trip();

        $response = $this->ping($trip, $this->driverToken($trip))->assertStatus(200);

        $content = $response->json('content');

        foreach ([
            'route_version', 'eta_at',
            'accepted', 'rejection_reason', 'matched_point', 'smoothed_point', 'progress_m',
            'route_bearing_deg', 'expected_route_distance_m',
            'validated_travelled_distance_m', 'remaining_route_distance_m', 'speed_mps',
            'eta_seconds', 'confidence', 'state', 'off_route_confirmed', 'u_turn_confirmed',
        ] as $key) {
            $this->assertArrayHasKey($key, $content, "the app reads {$key} off every fix");
        }
    }

    /**
     * The version the driver app needs to know its cached polyline is still the right one.
     *
     * It only moves on a confirmed deviation, so a steady ping stream answers the same number --
     * that is the point: the app compares, it does not re-read on every fix.
     */
    public function test_the_fix_carries_the_route_version(): void
    {
        $this->fakeProvider();
        $trip = $this->trip();

        $response = $this->ping($trip, $this->driverToken($trip))->assertStatus(200);

        $this->assertSame(
            (int) $trip->route_version,
            $response->json('content.route_version'),
            'the response must report the version the ride is actually on',
        );
    }

    public function test_a_driver_cannot_track_a_ride_that_is_not_theirs(): void
    {
        $this->fakeProvider();
        $trip = $this->trip();
        $token = $this->otherDriverToken($trip);

        $this->assertNotNull($token, 'need a second driver to attempt the call');

        $this->ping($trip, $token)->assertStatus(404);
    }

    public function test_a_ride_that_is_not_running_is_not_tracked(): void
    {
        $this->fakeProvider();
        $trip = $this->trip();
        $token = $this->driverToken($trip);

        $trip->forceFill(['current_status' => COMPLETED])->save();

        $this->ping($trip, $token)
            ->assertStatus(403)
            ->assertJsonPath('errors.0.code', 'ride_not_trackable');
    }

    /**
     * A sentinel bearing is not a validation failure. Platforms report "no bearing" as -1, and the
     * sample object folds anything outside 0..360 to null -- rejecting the ping instead would drop
     * a position the tracker could otherwise use.
     */
    public function test_a_sentinel_heading_is_accepted_not_rejected(): void
    {
        $this->fakeProvider();
        $trip = $this->trip();

        $this->ping($trip, $this->driverToken($trip), ['heading' => -1])->assertStatus(200);
    }

    public function test_a_bad_coordinate_is_a_validation_error(): void
    {
        $this->fakeProvider();
        $trip = $this->trip();

        $this->ping($trip, $this->driverToken($trip), ['latitude' => 120])->assertStatus(422);
    }
}
