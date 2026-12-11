<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Http;
use Modules\RideShare\Lib\LiveTrack\Support\Polyline;
use MatanYadaev\EloquentSpatial\Objects\Point;
use Modules\RideShare\Entities\RideRequest;
use Modules\RideShare\Lib\LiveTrack\Tracking\TrackerState;
use Modules\RideShare\Lib\LiveTrack\Tracking\TripTracker;
use Modules\RideShare\Services\Ride\RideTrackingService;
use Tests\Support\BuildsRideFixtures;
use Tests\TestCase;

/**
 * Reproduces the field pattern from ride 24 on 2026-10-03: a driver whose fixes never come back onto
 * the route, so the deviation is confirmed again inside every cooldown window and the tracker buys a
 * replacement route as fast as the cooldown permits — 8 geometries in 30 minutes.
 */
class FutileRerouteTest extends TestCase
{
    use BuildsRideFixtures, DatabaseTransactions;

    private const PICKUP = [23.7800, 90.4152];

    private const DESTINATION = [23.8200, 90.4152];

    /** A lane parallel to the route, far enough off it to clear min_distance_m on every sample. */
    private const OFF_ROUTE_LANE_LNG = 90.4400;

    private function runningRide(): RideRequest
    {
        $ride = $this->ride(['current_status' => 'ongoing']);

        $ride->forceFill([
            'pickup_coordinates' => new Point(self::PICKUP[0], self::PICKUP[1]),
            'destination_coordinates' => new Point(self::DESTINATION[0], self::DESTINATION[1]),
            'encoded_polyline' => Polyline::encode([self::PICKUP, self::DESTINATION]),
            'stops' => null,
            'ongoing_at' => now(),
            'route_version' => 1,
            'tracking_state' => null,
        ])->save();

        return $ride->refresh();
    }

    private function fakeProvider(): void
    {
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
    }

    /**
     * The provider always answers with the same line, so the driver stays off it — exactly the field
     * case, where a fresh route changed nothing because the route was never the problem.
     */
    private function driveOffRouteFor(RideRequest $ride, int $minutes): int
    {
        $tracking = app(RideTrackingService::class);
        $clock = 1000.0;
        $latitude = self::PICKUP[0];

        for ($elapsed = 0; $elapsed < $minutes * 60; $elapsed += 5) {
            $clock += 5.0;
            // Moving, or the tracker reads it as stopped and never reroutes at all.
            $latitude += 0.0004;

            $tracking->ingest($ride->refresh(), [
                'latitude' => $latitude,
                'longitude' => self::OFF_ROUTE_LANE_LNG,
                'speed_mps' => 9.0,
            ], receivedAt: $clock);
        }

        return (int) $ride->refresh()->route_version;
    }

    public function test_a_route_that_keeps_failing_is_bought_again_once_per_cooldown(): void
    {
        $ride = $this->runningRide();
        $this->fakeProvider();

        $version = $this->driveOffRouteFor($ride, 30);

        $this->assertGreaterThan(5, $version, 'there is no per-ride cap on off-line reroutes');
        $this->assertLessThanOrEqual(61, $version, 'the 30s cooldown allows at most one reroute per 30s of pings');
    }

    /**
     * The cooldown is measured against the clock the tracker stamps on a ping, so the reroute has to
     * be stamped from the same one. It was taking `microtime(true)` instead, which is the same value
     * in production and a different scale anywhere a sample carries its own arrival time — and a
     * mismatch there silently disables every reroute after the first.
     */
    public function test_the_reroute_is_stamped_from_the_same_clock_the_cooldown_uses(): void
    {
        $ride = $this->runningRide();
        $this->fakeProvider();

        $this->driveOffRouteFor($ride, 10);

        $state = $ride->refresh()->tracking_state;

        $this->assertLessThan(1_000_000.0, (float) $state['lastRerouteAt'],
            'a wall-clock epoch here means the cooldown is comparing two different clocks');
        $this->assertGreaterThan(1, (int) $ride->route_version,
            'and the symptom of that mismatch is that nothing ever reroutes again');
    }

    /**
     * Tested on the decision itself rather than through a long synthetic drive: steering a fixture
     * precisely enough to leave and rejoin a route, without running off its end or teleporting back
     * to its start, ends up testing the fixture rather than the rule.
     */
    public function test_a_deviation_that_cleared_is_treated_as_a_real_detour(): void
    {
        $tracker = app(TripTracker::class);

        $afterARealDetour = (new TrackerState(routeVersion: 3))
            ->with(['futileReroutes' => 1, 'clearedSinceReroute' => true, 'lastRerouteAt' => 100.0]);

        $this->assertSame(0, $tracker->rerouteState($afterARealDetour, 4, 500.0)->futileReroutes,
            'a driver who rejoined the route and left it again later is detouring, not stuck — and '
            .'a long trip with several genuine detours must not stop rerouting halfway');
    }

    public function test_a_deviation_that_never_cleared_counts_against_the_limit(): void
    {
        $tracker = app(TripTracker::class);

        $neverMatched = (new TrackerState(routeVersion: 3))
            ->with(['futileReroutes' => 1, 'clearedSinceReroute' => false, 'lastRerouteAt' => 100.0]);

        $carried = $tracker->rerouteState($neverMatched, 4, 500.0);

        $this->assertSame(2, $carried->futileReroutes,
            'not one fix matched the route bought last time, so that route was never the problem');
        $this->assertFalse($carried->clearedSinceReroute,
            'and the new one starts unproven — it has to earn a reset');
        $this->assertSame(500.0, $carried->lastRerouteAt);
    }
}
