<?php

namespace Tests\Unit;

use Modules\RideShare\Lib\LiveTrack\Support\Geo;
use Modules\RideShare\Lib\LiveTrack\Support\Polyline;
use Modules\RideShare\Lib\LiveTrack\Tracking\GpsSample;
use Modules\RideShare\Lib\LiveTrack\Tracking\RouteGeometry;
use Modules\RideShare\Lib\LiveTrack\Tracking\TrackerState;
use Modules\RideShare\Lib\LiveTrack\Tracking\TrackingState;
use Modules\RideShare\Lib\LiveTrack\Tracking\TripTracker;
use PHPUnit\Framework\TestCase;

/** The engine, on its own: no framework, no database, no network. */
class TrackingEngineTest extends TestCase
{
    private array $config;

    protected function setUp(): void
    {
        $this->config = require __DIR__.'/../../Modules/RideShare/Config/livetrack.php';
    }

    private function tracker(array $overrides = []): TripTracker
    {
        return new TripTracker(array_replace_recursive($this->config, $overrides));
    }

    private function straightRoute(): RouteGeometry
    {
        return RouteGeometry::fromPoints(
            [[23.7800, 90.4152], [23.7980, 90.4152]],
            [['distance_meters' => 2002, 'duration_seconds' => 300]]
        );
    }

    private function sample(float $latitude, float $at, array $overrides = []): GpsSample
    {
        return GpsSample::fromArray(array_merge([
            'latitude' => $latitude, 'longitude' => 90.4152, 'speed_mps' => 10.0,
            'heading' => 0, 'accuracy_m' => 8, 'received_at' => $at,
        ], $overrides));
    }

    private function drive(TripTracker $tracker, RouteGeometry $geometry, int $count, float $from = 23.7800): TrackerState
    {
        $state = new TrackerState;
        $latitude = $from;
        $clock = 1000.0;

        for ($i = 1; $i <= $count; $i++) {
            $clock += 4.0;
            $latitude += 40.0 / 111320.0;
            $state = $tracker->advance($geometry, $state, $this->sample($latitude, $clock, ['sequence' => $i]))->state;
        }

        return $state;
    }

    public function test_the_polyline_codec_round_trips_googles_example(): void
    {
        $encoded = '_p~iF~ps|U_ulLnnqC_mqNvxq`@';
        $decoded = Polyline::decode($encoded);

        $this->assertCount(3, $decoded);
        $this->assertEqualsWithDelta(38.5, $decoded[0][0], 1e-9);
        $this->assertEqualsWithDelta(-126.453, $decoded[2][1], 1e-9);
        $this->assertSame($encoded, Polyline::encode($decoded));
    }

    public function test_an_empty_or_broken_polyline_yields_no_route(): void
    {
        $this->assertSame([], Polyline::decode(null));
        $this->assertSame([], Polyline::decode(''));
        $this->assertTrue(RouteGeometry::fromEncoded(null)->isEmpty());
        $this->assertTrue(RouteGeometry::fromPoints([[23.78, 90.41]])->isEmpty(),
            'one point is not a route; nothing may divide by its length');
    }

    public function test_bearing_difference_wraps_the_short_way(): void
    {
        $this->assertEqualsWithDelta(20.0, Geo::bearingDifference(350.0, 10.0), 1e-9,
            '350 and 10 degrees are 20 apart, not 340');
        $this->assertEqualsWithDelta(180.0, Geo::bearingDifference(0.0, 180.0), 1e-9);
    }

    public function test_step_duration_is_shared_across_the_segments_it_covers(): void
    {
        $geometry = $this->straightRoute();

        $this->assertEqualsWithDelta(300.0, $geometry->baselineRemainingS(0.0), 1.0);
        $this->assertEqualsWithDelta(0.0, $geometry->baselineRemainingS($geometry->totalLengthM), 1.0);
        $this->assertEqualsWithDelta(
            $geometry->baselineRemainingS(0.0),
            $geometry->baselineRemainingS(0.0) + $geometry->baselineElapsedS(0.0),
            1.0,
            'elapsed plus remaining is the whole route, at any point along it'
        );
    }

    public function test_a_u_turn_counts_its_distance_once_confirmed(): void
    {
        $tracker = $this->tracker(['u_turn' => ['sustain_seconds' => 0.0]]);
        $geometry = $this->straightRoute();
        $state = $this->drive($tracker, $geometry, 6);

        $before = $state->validatedTravelledM;
        $latitude = 23.7800 + (6 * 40.0) / 111320.0;
        $clock = 1024.0;

        // Turn round and drive back down the line.
        for ($i = 7; $i <= 9; $i++) {
            $clock += 4.0;
            $latitude -= 40.0 / 111320.0;
            $state = $tracker->advance($geometry, $state, $this->sample($latitude, $clock, [
                'heading' => 180, 'sequence' => $i,
            ]))->state;
        }

        $this->assertGreaterThan($before, $state->validatedTravelledM,
            'distance driven backwards is still distance driven, once the U-turn is confirmed');
    }

    public function test_reverse_travel_without_a_confirmed_u_turn_is_not_counted(): void
    {
        $tracker = $this->tracker();
        $geometry = $this->straightRoute();
        $state = $this->drive($tracker, $geometry, 6);

        $before = $state->validatedTravelledM;
        $latitude = 23.7800 + (6 * 40.0) / 111320.0 - 40.0 / 111320.0;

        // Drifting backwards with no heading reversal is noise, not a U-turn.
        $state = $tracker->advance($geometry, $state, $this->sample($latitude, 1028.0, ['sequence' => 7]))->state;

        $this->assertSame($before, $state->validatedTravelledM);
    }

    public function test_a_reroute_carries_the_distance_already_driven(): void
    {
        $tracker = $this->tracker();
        $geometry = $this->straightRoute();
        $state = $this->drive($tracker, $geometry, 10);

        $travelled = $state->validatedTravelledM;
        $this->assertGreaterThan(0.0, $travelled);

        $rerouted = $state->rerouted(routeVersion: 2, at: 2000.0);

        $this->assertSame(2, $rerouted->routeVersion);
        $this->assertSame($travelled, $rerouted->validatedTravelledM,
            'the customer drove those metres; a new route does not un-drive them');
        $this->assertNull($rerouted->rawProgressM, 'progress restarts against the new polyline');
        $this->assertSame([], $rerouted->hypotheses, 'and the old hypotheses describe a route that is gone');
    }

    public function test_the_search_window_widens_after_a_run_of_misses(): void
    {
        $tracker = $this->tracker();
        $geometry = $this->straightRoute();
        $state = $this->drive($tracker, $geometry, 5);

        // A tunnel: nothing acceptable arrives, then the vehicle reappears far ahead.
        $missed = $state->with(['consecutiveMisses' => 4]);

        $reacquired = $tracker->advance($geometry, $missed, $this->sample(23.7950, 1400.0, ['sequence' => 99]));

        $this->assertTrue($reacquired->accepted,
            'holding the previous segment must be bounded, or a tunnel freezes progress for the rest '
            .'of the trip');
        $this->assertGreaterThan(1000.0, $geometry->totalLengthM - $reacquired->remainingRouteDistanceM);
    }

    public function test_the_billing_basis_follows_coverage(): void
    {
        $tracker = $this->tracker();
        $geometry = $this->straightRoute();
        $state = $this->drive($tracker, $geometry, 20);

        $good = $tracker->billableDistanceM($geometry, $state, 0.9);
        $partial = $tracker->billableDistanceM($geometry, $state, 0.6);
        $poor = $tracker->billableDistanceM($geometry, $state, 0.2);

        $this->assertSame('validated', $good['basis']);
        $this->assertSame($state->validatedTravelledM, $good['distance_m']);

        $this->assertSame('blended', $partial['basis']);
        $this->assertGreaterThanOrEqual($state->validatedTravelledM, $partial['distance_m']);
        $this->assertLessThanOrEqual($geometry->totalLengthM, $partial['distance_m']);

        $this->assertSame('expected_route', $poor['basis']);
        $this->assertTrue($poor['review'], 'a trip billed from the plan rather than the drive needs a human');
    }

    public function test_hypotheses_are_carried_and_separate_over_samples(): void
    {
        $tracker = $this->tracker();
        $geometry = RouteGeometry::fromPoints([
            [23.7800, 90.4152], [23.7850, 90.4152], [23.7900, 90.4152], [23.7950, 90.4152],
        ]);

        $state = new TrackerState;
        $latitude = 23.7800;
        $clock = 1000.0;

        for ($i = 1; $i <= 8; $i++) {
            $clock += 4.0;
            $latitude += 40.0 / 111320.0;
            $state = $tracker->advance($geometry, $state, $this->sample($latitude, $clock, [
                'longitude' => 90.41544, 'accuracy_m' => 25, 'sequence' => $i,
            ]))->state;
        }

        $this->assertGreaterThan(1, count($state->hypotheses),
            'a flyover and the road beneath it are both inside GPS error, so one sample cannot '
            .'separate them. Keeping several alive is what does.');

        $costs = array_column($state->hypotheses, 'cost');
        sort($costs);

        $this->assertLessThan($costs[1], $costs[0],
            'and the one consistent with where the vehicle actually went must win');
    }

    public function test_the_state_survives_a_round_trip_through_storage(): void
    {
        $tracker = $this->tracker();
        $geometry = $this->straightRoute();
        $state = $this->drive($tracker, $geometry, 8);

        $restored = TrackerState::fromArray(json_decode(json_encode($state->toArray()), true));

        $this->assertSame($state->validatedTravelledM, $restored->validatedTravelledM);
        $this->assertSame($state->rawProgressM, $restored->rawProgressM);
        $this->assertSame($state->acceptedCount, $restored->acceptedCount);
        $this->assertEquals($state->hypotheses, $restored->hypotheses,
            'the host decides where this lives, so it has to survive being serialised');
    }

    public function test_no_sample_is_ever_trusted_to_move_money_on_its_own(): void
    {
        $tracker = $this->tracker();
        $geometry = $this->straightRoute();
        $state = $this->drive($tracker, $geometry, 5);
        $before = $state->validatedTravelledM;

        foreach ([
            ['accuracy_m' => 90, 'label' => 'poor accuracy'],
            ['latitude' => 23.9500, 'label' => 'impossible jump'],
        ] as $case) {
            $label = $case['label'];
            unset($case['label']);

            $fix = $tracker->advance($geometry, $state, $this->sample(23.7820, 1024.0, $case + ['sequence' => 6]));

            $this->assertFalse($fix->accepted, $label.' must be rejected');
            $this->assertSame($before, $fix->validatedTravelledM, $label.' must not move the fare');
        }
    }

    public function test_a_stationary_vehicle_is_reported_as_stopped_and_bills_nothing(): void
    {
        $tracker = $this->tracker();
        $geometry = $this->straightRoute();
        $state = new TrackerState;
        $clock = 1000.0;
        $last = null;

        for ($i = 1; $i <= 12; $i++) {
            $clock += 4.0;
            $last = $tracker->advance($geometry, $state, $this->sample(
                23.7810 + (($i % 2) ? 0.00006 : -0.00006),
                $clock,
                ['speed_mps' => 0.3, 'sequence' => $i]
            ));
            $state = $last->state;
        }

        $this->assertSame(TrackingState::Stationary, $last->trackingState);
        $this->assertLessThan(15.0, $state->validatedTravelledM);
        $this->assertGreaterThan(20.0, $state->stoppedSeconds);
    }

    public function test_a_vehicle_parked_on_one_coordinate_is_still_seen_standing_still(): void
    {
        $tracker = $this->tracker();
        $geometry = $this->straightRoute();
        $state = new TrackerState;
        $clock = 1000.0;
        $last = null;

        // The same coordinate every time, and no `sequence` -- a client whose receiver repeats its
        // last fix while the vehicle is stopped. This used to be rejected as a duplicate, so the
        // stopped timer never ran and the ETA stayed at its last moving value for the whole jam.
        for ($i = 1; $i <= 12; $i++) {
            $clock += 4.0;
            $last = $tracker->advance($geometry, $state, $this->sample(23.7810, $clock, ['speed_mps' => 0.0]));
            $state = $last->state;
        }

        $this->assertTrue($last->accepted, 'a later reading of the same point is not a replay');
        $this->assertSame(TrackingState::Stationary, $last->trackingState);
        $this->assertGreaterThan(20.0, $state->stoppedSeconds);
    }

    public function test_the_same_reading_replayed_on_the_same_clock_is_still_dropped(): void
    {
        $tracker = $this->tracker();
        $geometry = $this->straightRoute();

        $first = $tracker->advance($geometry, new TrackerState, $this->sample(23.7810, 1000.0, ['speed_mps' => 0.0]));
        $replay = $tracker->advance($geometry, $first->state, $this->sample(23.7810, 1000.0, ['speed_mps' => 0.0]));

        $this->assertFalse($replay->accepted);
        $this->assertSame('duplicate', $replay->rejectionReason);
    }
}
