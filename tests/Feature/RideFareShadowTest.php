<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Modules\RideShare\Entities\RideRequest;
use Modules\RideShare\Services\Ride\RideTrackingService;
use Tests\Support\BuildsRideFixtures;
use Tests\TestCase;

/**
 * Shadow mode charges nothing. It exists so the pricing decision in 8c is made on a measured
 * distribution of fare movements rather than on a claim about accuracy.
 */
class RideFareShadowTest extends TestCase
{
    use BuildsRideFixtures, DatabaseTransactions;

    private function trip(array $overrides = []): RideRequest
    {
        $trip = $this->ride();

        $trip->forceFill(array_merge([
            'current_status' => COMPLETED,
            'ongoing_at' => now()->subMinutes(30),
            'completed_at' => now(),
            'actual_distance' => 10.0,
            'tracked_distance' => 10400.0,
            'tracking_state' => ['acceptedCount' => 420, 'stoppedSeconds' => 120.0],
        ], $overrides))->save();

        return $trip->refresh();
    }

    public function test_it_reports_both_distances_without_touching_the_fare(): void
    {
        $trip = $this->trip();
        $paidBefore = $trip->paid_fare;

        $shadow = app(RideTrackingService::class)->shadow($trip);

        $this->assertSame(10.0, $shadow['planned_km']);
        $this->assertSame(10.4, $shadow['validated_km']);
        $this->assertSame(0.4, $shadow['delta_km']);
        $this->assertSame(4.0, $shadow['delta_percent']);

        $this->assertSame($paidBefore, $trip->refresh()->paid_fare,
            'shadow mode shows neither number to a customer and changes no fare');
    }

    public function test_coverage_is_counted_against_moving_time_not_elapsed_time(): void
    {
        // 30 minutes elapsed, 2 of them stopped at pickup; 420 accepted pings at 4 s.
        $withWait = app(RideTrackingService::class)->coverage($this->trip());

        $this->assertNotNull($withWait);
        $this->assertGreaterThan(0.9, $withWait,
            'counting expected samples over elapsed time would drop a good trip below half, because '
            .'many apps send nothing while stationary');
    }

    public function test_the_basis_follows_coverage(): void
    {
        $service = app(RideTrackingService::class);

        $this->assertSame('validated', $service->shadow($this->trip())['basis']);

        $this->assertSame('blended', $service->shadow($this->trip([
            'tracking_state' => ['acceptedCount' => 250, 'stoppedSeconds' => 120.0],
        ]))['basis']);

        $this->assertSame('expected_route', $service->shadow($this->trip([
            'tracking_state' => ['acceptedCount' => 80, 'stoppedSeconds' => 120.0],
        ]))['basis'], 'a trip this thinly covered must be billed from the plan and flagged');
    }

    public function test_a_trip_with_no_tracking_is_simply_absent(): void
    {
        $this->assertNull(
            app(RideTrackingService::class)->shadow($this->trip(['tracked_distance' => null])),
            'no GPS means no comparison, not a zero that would drag the median'
        );
    }

    public function test_the_report_runs_and_charges_nothing(): void
    {
        $this->trip();

        $this->artisan('rideshare:fare-shadow', ['--limit' => 50])->assertSuccessful();
    }
}
