<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Http;
use Modules\RideShare\Lib\LiveTrack\Providers\GoogleRouteProvider;
use Modules\RideShare\Lib\LiveTrack\Routing\RouteQuery;
use Modules\RideShare\Lib\LiveTrack\Support\Polyline;
use Modules\RideShare\Lib\LiveTrack\Tracking\GpsSample;
use Modules\RideShare\Lib\LiveTrack\Tracking\RouteGeometry;
use Modules\RideShare\Lib\LiveTrack\Tracking\TrackerState;
use Modules\RideShare\Lib\LiveTrack\Tracking\TrackingState;
use Modules\RideShare\Lib\LiveTrack\Tracking\TripTracker;
use Tests\TestCase;

class LiveTrackPackageTest extends TestCase
{
    private const NORTH = [[23.7800, 90.4152], [23.7980, 90.4152]];

    private const STEP = [['distance_meters' => 2002, 'duration_seconds' => 300]];

    private function tracker(): TripTracker
    {
        return app(TripTracker::class);
    }

    private function geometry(): RouteGeometry
    {
        return RouteGeometry::fromPoints(self::NORTH, self::STEP);
    }

    private function sample(float $latitude, float $at, array $overrides = []): GpsSample
    {
        return GpsSample::fromArray(array_merge([
            'latitude' => $latitude, 'longitude' => 90.4152, 'speed_mps' => 10.0,
            'heading' => 0, 'accuracy_m' => 8, 'received_at' => $at,
        ], $overrides));
    }

    /** Drives north at 10 m/s and returns the state after $count samples. */
    private function drive(int $count, float $interval = 4.0): TrackerState
    {
        $tracker = $this->tracker();
        $geometry = $this->geometry();
        $state = new TrackerState;
        $latitude = 23.7800;
        $clock = 1000.0;

        for ($i = 1; $i <= $count; $i++) {
            $clock += $interval;
            $latitude += ($interval * 10.0) / 111320.0;
            $state = $tracker->advance($geometry, $state, $this->sample($latitude, $clock, ['sequence' => $i]))->state;
        }

        return $state;
    }

    public function test_the_polyline_codec_matches_googles_published_example(): void
    {
        $encoded = '_p~iF~ps|U_ulLnnqC_mqNvxq`@';

        $decoded = Polyline::decode($encoded);
        $expected = [[38.5, -120.2], [40.7, -120.95], [43.252, -126.453]];

        $this->assertCount(3, $decoded, 'this is the worked example in Google\'s Encoded Polyline spec');

        foreach ($expected as $index => $point) {
            $this->assertEqualsWithDelta($point[0], $decoded[$index][0], 1e-9);
            $this->assertEqualsWithDelta($point[1], $decoded[$index][1], 1e-9);
        }

        $this->assertSame($encoded, Polyline::encode(Polyline::decode($encoded)));
    }

    public function test_projection_discards_lateral_noise(): void
    {
        $geometry = $this->geometry();
        $tracker = $this->tracker();
        $state = new TrackerState;

        $onLine = $tracker->advance($geometry, $state, $this->sample(23.78225, 1000.0, ['sequence' => 1]));

        $offLine = $tracker->advance($geometry, $state, $this->sample(23.78225, 1000.0, [
            'longitude' => 90.41549, 'sequence' => 1,
        ]));

        $this->assertEqualsWithDelta(
            $geometry->totalLengthM - $onLine->remainingRouteDistanceM,
            $geometry->totalLengthM - $offLine->remainingRouteDistanceM,
            1.0,
            'a point 30 m to the side of the route is at the same distance along it. '
            .'This is why projected progress beats summing raw GPS: the noise perpendicular to '
            .'travel never reaches the distance.'
        );
    }

    public function test_distance_accumulates_only_what_was_actually_travelled(): void
    {
        $state = $this->drive(20);

        $this->assertSame(20, $state->acceptedCount);
        $this->assertSame(0, $state->rejectedCount);

        // 20 samples give 19 intervals; the first only establishes a baseline.
        $this->assertEqualsWithDelta(760.0, $state->validatedTravelledM, 5.0,
            '19 intervals x 4 s x 10 m/s = 760 m');
    }

    public function test_a_parked_vehicle_gains_no_distance(): void
    {
        $tracker = $this->tracker();
        $geometry = $this->geometry();
        $state = new TrackerState;
        $clock = 1000.0;

        // Same spot, jittering within GPS noise.
        for ($i = 1; $i <= 15; $i++) {
            $clock += 4.0;
            $state = $tracker->advance($geometry, $state, $this->sample(
                23.7810 + (($i % 2) ? 0.00006 : -0.00006),
                $clock,
                ['speed_mps' => 0.3, 'sequence' => $i]
            ))->state;
        }

        $this->assertLessThan(15.0, $state->validatedTravelledM,
            'GPS noise runs along the route as well as across it, so projection alone does not stop '
            .'a parked car accruing distance. Nothing may be billed while the state is stationary.');
    }

    public function test_a_long_stop_becomes_stationary_and_accrues_waiting_time(): void
    {
        $tracker = $this->tracker();
        $geometry = $this->geometry();
        $state = new TrackerState;
        $clock = 1000.0;
        $seen = [];

        for ($i = 1; $i <= 12; $i++) {
            $clock += 4.0;
            $fix = $tracker->advance($geometry, $state, $this->sample(23.7810, $clock, [
                'speed_mps' => 0.2, 'sequence' => $i,
            ]));
            $state = $fix->state;
            $seen[] = $fix->trackingState;
        }

        $this->assertSame(TrackingState::SlowTraffic, $seen[1], 'a brief halt is not yet a stop');
        $this->assertSame(TrackingState::Stationary, $seen[11], 'past the 20 s rule it is');
        $this->assertGreaterThan(20.0, $state->stoppedSeconds);
    }

    public function test_a_confirmed_detour_asks_for_a_reroute_and_a_small_wobble_does_not(): void
    {
        $tracker = $this->tracker();
        $geometry = $this->geometry();
        $state = $this->drive(4);
        $latitude = 23.7800 + (4 * 40.0) / 111320.0;
        $longitude = 90.4152;
        $clock = 1016.0;
        $confirmedAt = null;

        $offsets = [];

        for ($i = 5; $i <= 12; $i++) {
            $clock += 4.0;
            $longitude += 40.0 / (111320.0 * cos(deg2rad(23.78)));
            $fix = $tracker->advance($geometry, $state, $this->sample($latitude, $clock, [
                'longitude' => $longitude, 'heading' => 90, 'sequence' => $i,
            ]));
            $state = $fix->state;
            $offsets[$i] = ($i - 4) * 40.0;

            if ($fix->offRouteConfirmed && $confirmedAt === null) {
                $confirmedAt = $i;
            }
        }

        $this->assertSame(11, $confirmedAt,
            'the policy is 100 m over 5 consecutive moving samples, raised from 60 m over 3 after a '
            .'1.82 km ride rerouted three times on GPS drift. Drifting 40 m a sample, the offset first '
            .'passes 100 m at i=7 (120 m), so the fifth such sample is i=11.');

        $this->assertGreaterThan(config('livetrack.off_route.min_distance_m'), $offsets[$confirmedAt],
            'a reroute must never be confirmed while the driver is still inside the corridor');
    }

    public function test_a_detour_still_confirms_when_the_receiver_flicks_back_onto_the_line(): void
    {
        $tracker = $this->tracker();
        $geometry = $this->geometry();
        $state = $this->drive(4);
        $latitude = 23.7800 + (4 * 40.0) / 111320.0;
        $metrePerDegree = 111320.0 * cos(deg2rad(23.78));
        $clock = 1016.0;
        $confirmedAt = null;
        $peak = 0;

        for ($i = 5; $i <= 25; $i++) {
            $clock += 4.0;
            $latitude += 40.0 / 111320.0;
            $offsetM = ($i - 4) % 3 === 0 ? 90.0 : 150.0;

            $fix = $tracker->advance($geometry, $state, $this->sample($latitude, $clock, [
                'longitude' => 90.4152 + $offsetM / $metrePerDegree, 'heading' => 0, 'sequence' => $i,
            ]));

            if (! $fix->accepted) {
                continue;
            }

            $state = $fix->state;
            $peak = max($peak, $state->consecutiveOffRoute);

            if ($fix->offRouteConfirmed && $confirmedAt === null) {
                $confirmedAt = $i;
            }
        }

        $this->assertNotNull($confirmedAt,
            'two fixes outside the corridor for every one inside is a driver who has left the route. '
            .'Resetting the run to zero on that one inside capped the counter at two, so this driver '
            .'was never given a replacement line and kept navigating against one they were 150 m from.');

        $this->assertGreaterThanOrEqual(config('livetrack.off_route.consecutive_samples'), $peak,
            'the count has to reach the policy, not be confirmed by some other route');
    }

    public function test_a_wobble_across_the_corridor_edge_never_confirms(): void
    {
        $tracker = $this->tracker();
        $geometry = $this->geometry();
        $state = $this->drive(4);
        $latitude = 23.7800 + (4 * 40.0) / 111320.0;
        $metrePerDegree = 111320.0 * cos(deg2rad(23.78));
        $clock = 1016.0;

        for ($i = 5; $i <= 24; $i++) {
            $clock += 4.0;
            $latitude += 40.0 / 111320.0;
            $offsetM = $i % 2 === 0 ? 115.0 : 60.0;

            $fix = $tracker->advance($geometry, $state, $this->sample($latitude, $clock, [
                'longitude' => 90.4152 + $offsetM / $metrePerDegree, 'heading' => 0, 'sequence' => $i,
            ]));
            $state = $fix->state;

            $this->assertFalse($fix->offRouteConfirmed,
                'one fix out, one fix in, straddling the threshold: the decay has to cancel the '
                .'growth exactly, or noise at the edge of the corridor buys a route every few samples');
            $this->assertLessThan(config('livetrack.off_route.consecutive_samples'), $state->consecutiveOffRoute);
        }
    }

    public function test_the_broadcast_position_is_steadier_than_the_raw_match(): void
    {
        $tracker = $this->tracker();
        $geometry = $this->geometry();
        $state = new TrackerState;
        $latitude = 23.7800;
        $metrePerDegree = 111320.0 * cos(deg2rad(23.78));
        $clock = 1000.0;
        $rawSteps = [];
        $smoothedSteps = [];
        $previousRaw = null;
        $previousSmoothed = null;
        $fix = null;

        foreach ([6.0, -7.0, 5.0, -8.0, 7.0, -6.0, 8.0, -5.0, 6.0, -7.0, 5.0, -8.0] as $noiseM) {
            $clock += 4.0;
            $latitude += 40.0 / 111320.0;

            $fix = $tracker->advance($geometry, $state, $this->sample($latitude + $noiseM / 111320.0, $clock, [
                'longitude' => 90.4152 + $noiseM / $metrePerDegree,
            ]));
            $state = $fix->state;

            if ($previousRaw !== null) {
                $rawSteps[] = abs(abs($state->rawProgressM - $previousRaw) - 40.0);
                $smoothedSteps[] = abs(abs($state->smoothedProgressM - $previousSmoothed) - 40.0);
            }

            $previousRaw = $state->rawProgressM;
            $previousSmoothed = $state->smoothedProgressM;
        }

        $this->assertNotNull($fix->smoothedPoint,
            'the socket draws this point, so it has to be on every accepted fix');

        $this->assertLessThan(
            array_sum($rawSteps) / count($rawSteps),
            array_sum($smoothedSteps) / count($smoothedSteps),
            'the smoothing weight was applied, stored and then never read by anything: the broadcast '
            .'sent the raw match, so the config did nothing and the marker carried the full jitter. '
            .'Lateral error the projection already removes; it is the along-track half that makes a '
            .'marker stutter. Measured on a real 4 km Dhaka line with 8 m of noise: 5.9 m of '
            .'step-to-step error became 3.2 m.'
        );
    }

    public function test_prediction_follows_the_route_then_freezes(): void
    {
        $tracker = $this->tracker();
        $geometry = $this->geometry();
        $state = $this->drive(6);

        $atFix = $tracker->predict($geometry, $state, 0.0);
        $ahead = $tracker->predict($geometry, $state, 4.0);
        $beyondCap = $tracker->predict($geometry, $state, 15.0);

        $this->assertGreaterThan($atFix[0], $ahead[0], 'prediction runs forward along the line');
        $this->assertSame(90.4152, round($ahead[1], 4), 'and stays on it rather than drifting off');
        $this->assertEquals($atFix, $beyondCap,
            'past the 8 s cap the marker freezes instead of inventing a position');
    }

    public function test_eta_counts_down_without_asking_the_provider(): void
    {
        Http::fake();

        $tracker = $this->tracker();
        $geometry = $this->geometry();
        $state = new TrackerState;
        $latitude = 23.7800;
        $clock = 1000.0;
        $first = null;
        $last = null;

        for ($i = 1; $i <= 15; $i++) {
            $clock += 4.0;
            $latitude += 40.0 / 111320.0;
            $fix = $tracker->advance($geometry, $state, $this->sample($latitude, $clock, ['sequence' => $i]));
            $state = $fix->state;
            $first ??= $fix->etaSeconds;
            $last = $fix->etaSeconds;
        }

        $this->assertNotNull($first);
        $this->assertLessThan($first, $last, 'the estimate must shrink as the trip proceeds');
        Http::assertNothingSent();
    }

    public function test_the_first_estimate_carries_the_providers_traffic_figure(): void
    {
        $geometry = $this->geometry();
        $seed = 1850 / 1287;

        $fix = $this->tracker()->advance(
            $geometry,
            new TrackerState(rateEwma: $seed),
            $this->sample(23.7801, 1004.0, ['sequence' => 1]),
        );

        $this->assertEqualsWithDelta(
            $geometry->baselineRemainingS($fix->state->rawProgressM) * $seed,
            $fix->etaSeconds,
            1.0,
            'the baseline is built from staticDuration, so with no seed the very first estimate of '
            .'every trip assumes an empty road. On a measured Dhaka corridor that is 1.44x optimistic '
            .'before anything has gone wrong.'
        );
    }

    public function test_a_driver_beating_the_plan_brings_the_estimate_down(): void
    {
        $geometry = $this->geometry();
        $state = $this->drive(15);
        $fix = $this->tracker()->advance(
            $geometry,
            $state,
            $this->sample(23.7800 + (16 * 40.0) / 111320.0, 1064.0, ['sequence' => 16]),
        );

        $this->assertLessThan(1.0, $fix->state->rateEwma);
        $this->assertLessThan(
            $geometry->baselineRemainingS($fix->state->rawProgressM),
            $fix->etaSeconds,
            'the old correction was (baselineElapsed + stoppedSeconds) / baselineElapsed, a quotient '
            .'that cannot fall below 1.0, so an estimate could never come down however fast the '
            .'driver went -- and the 0.5 floor in config was unreachable'
        );
    }

    public function test_a_crawl_raises_the_estimate_without_a_full_stop(): void
    {
        $tracker = $this->tracker();
        $geometry = $this->geometry();
        $state = $this->drive(5);
        $latitude = 23.7800 + (5 * 40.0) / 111320.0;
        $clock = 1020.0;
        $sequence = 5;
        $fix = null;

        for ($i = 1; $i <= 300; $i++) {
            $clock += 4.0;
            $latitude += 5.56 / 111320.0;
            $fix = $tracker->advance($geometry, $state, $this->sample($latitude, $clock, [
                'speed_mps' => 1.39, 'sequence' => ++$sequence,
            ]));
            $state = $fix->state;
        }

        $this->assertSame(0.0, $state->stoppedSeconds,
            'a vehicle at 5 km/h is moving, so nothing reaches the stopped timer -- which is why the '
            .'old correction read 1.0 through a jam and showed a 42 minute leg as 10 minutes');

        $this->assertGreaterThan(2.0, $state->rateEwma);
        $this->assertGreaterThan(
            $geometry->baselineRemainingS($state->rawProgressM) * 2.0,
            $fix->etaSeconds
        );
    }

    public function test_a_second_stop_does_not_recharge_the_first(): void
    {
        $tracker = $this->tracker();
        $geometry = $this->geometry();
        $state = $this->drive(10);
        $latitude = 23.7800 + (10 * 40.0) / 111320.0;
        $clock = 1040.0;
        $sequence = 10;
        $fix = null;

        foreach ([30, 0, 30] as $index => $stopSeconds) {
            if ($stopSeconds === 0) {
                for ($i = 0; $i < 5; $i++) {
                    $clock += 4.0;
                    $latitude += 40.0 / 111320.0;
                    $fix = $tracker->advance($geometry, $state, $this->sample($latitude, $clock, ['sequence' => ++$sequence]));
                    $state = $fix->state;
                }

                continue;
            }

            for ($i = 0; $i < $stopSeconds / 4; $i++) {
                $clock += 4.0;
                $fix = $tracker->advance($geometry, $state, $this->sample($latitude, $clock, [
                    'speed_mps' => 0.2, 'sequence' => ++$sequence,
                ]));
                $state = $fix->state;
            }
        }

        $this->assertSame(TrackingState::Stationary, $fix->trackingState);
        $this->assertGreaterThan($state->stationarySeconds, $state->stoppedSeconds,
            'the fixture has to have stopped twice for this test to mean anything');

        $correction = max(0.5, min(5.0, $state->rateEwma));

        $this->assertEqualsWithDelta(
            $geometry->baselineRemainingS($state->rawProgressM) * $correction,
            $fix->etaSeconds,
            1.0,
            'a stop adds nothing to the time still to drive: the clock already moves eta_at forward '
            .'one second per second, and adding the stop on top moved it two.'
        );
    }

    public function test_the_provider_asks_google_for_only_the_fields_it_reads(): void
    {
        Http::fake([
            '*' => Http::response(['routes' => [[
                'distanceMeters' => 8432,
                'duration' => '1260s',
                'staticDuration' => '1100s',
                'polyline' => ['encodedPolyline' => '_p~iF~ps|U_ulLnnqC'],
            ]]]),
        ]);

        $provider = new GoogleRouteProvider([
            'api_key' => 'test-key',
            'routes_url' => 'https://routes.googleapis.com/directions/v2:computeRoutes',
            'routing_preference' => 'TRAFFIC_AWARE',
            'language' => 'en-US',
        ]);

        $result = $provider->fetch(new RouteQuery([23.78, 90.41], [23.80, 90.42]));

        $this->assertTrue($result->ok());
        $this->assertSame(8432, $result->distanceMeters);
        $this->assertSame(1260, $result->durationSeconds);
        $this->assertSame(1100, $result->staticDurationSeconds);

        Http::assertSent(function ($request) {
            $mask = $request->header('X-Goog-FieldMask')[0] ?? '';

            $this->assertStringNotContainsString('*', $mask,
                'a wildcard field mask bills the most expensive SKU the API offers');
            $this->assertStringNotContainsString('legs.steps', $mask,
                'step detail is the expensive half and is only asked for when tracking needs it');

            return true;
        });
    }

    public function test_a_tracking_query_additionally_asks_for_step_durations(): void
    {
        Http::fake(['*' => Http::response(['routes' => [['distanceMeters' => 1, 'duration' => '1s']]])]);

        (new GoogleRouteProvider([
            'api_key' => 'k', 'routes_url' => 'https://example.test',
            'routing_preference' => 'TRAFFIC_AWARE', 'language' => 'en-US',
        ]))->fetch((new RouteQuery([23.78, 90.41], [23.80, 90.42]))->forTracking());

        Http::assertSent(fn ($request) => str_contains($request->header('X-Goog-FieldMask')[0] ?? '', 'legs.steps.staticDuration'));
    }

    public function test_a_wobble_inside_the_corridor_never_asks_for_a_reroute(): void
    {
        $tracker = $this->tracker();
        $geometry = $this->geometry();
        $state = $this->drive(4);
        $latitude = 23.7800 + (4 * 40.0) / 111320.0;
        $clock = 1016.0;

        for ($i = 5; $i <= 20; $i++) {
            $clock += 4.0;
            $offsetM = $i % 2 === 0 ? 70.0 : -70.0;
            $fix = $tracker->advance($geometry, $state, $this->sample($latitude, $clock, [
                'longitude' => 90.4152 + $offsetM / (111320.0 * cos(deg2rad(23.78))),
                'heading' => 0,
                'sequence' => $i,
            ]));
            $state = $fix->state;

            $this->assertFalse($fix->offRouteConfirmed,
                'a 70 m wobble is a flyover or an urban canyon. Each reroute buys a new geometry and '
                .'voids every cached navigation answer for the trip, so noise must not trigger one.');
        }
    }
}
