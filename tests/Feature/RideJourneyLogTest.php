<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Modules\RideShare\Lib\LiveTrack\Support\Polyline;
use Modules\RideShare\Lib\LiveTrack\Events\RouteLookup;
use Modules\RideShare\Listeners\RecordMapUsage;
use Modules\RideShare\Services\Ride\RideRequestService;
use Modules\RideShare\Services\Ride\RideTrackingService;
use Modules\RideShare\Support\RideJourneyLog;
use Tests\Support\BuildsRideFixtures;
use Tests\TestCase;

class RideJourneyLogTest extends TestCase
{
    use BuildsRideFixtures, DatabaseTransactions;

    private array $captured = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->captured = [];

        Log::shouldReceive('channel')->andReturnSelf();
        Log::shouldReceive('info')->andReturnUsing(function (string $message, array $context = []) {
            $this->captured[] = ['message' => $message, 'context' => $context];
        });
    }

    private function messages(): array
    {
        return array_column($this->captured, 'message');
    }

    private function contextFor(string $message): array
    {
        foreach ($this->captured as $entry) {
            if ($entry['message'] === $message) {
                return $entry['context'];
            }
        }

        return [];
    }

    public function test_a_normal_ride_is_logged_with_its_identity_and_kind(): void
    {
        $ride = $this->ride(['current_status' => 'ongoing', 'is_shareable' => 0]);

        RideJourneyLog::step('status.ongoing', $ride);

        $context = $this->contextFor('status.ongoing');

        $this->assertSame($ride->id, $context['ride_request_id']);
        $this->assertSame('normal', $context['kind']);
        $this->assertSame($ride->driver_id, $context['driver_id']);
        $this->assertArrayHasKey('estimated_fare', $context);
        $this->assertArrayHasKey('at', $context);
    }

    public function test_a_shareable_ride_that_never_matched_is_labelled_apart_from_a_shared_one(): void
    {
        $waiting = $this->ride(['current_status' => 'ongoing', 'is_shareable' => 1]);
        $waiting->forceFill(['shared_ride_id' => null])->save();

        RideJourneyLog::step('status.ongoing', $waiting->fresh());
        $this->assertSame('shareable_unmatched', $this->contextFor('status.ongoing')['kind']);

        $this->captured = [];

        $waiting->forceFill(['shared_ride_id' => $waiting->id])->save();

        RideJourneyLog::step('status.ongoing', $waiting->fresh());
        $this->assertSame('shared', $this->contextFor('status.ongoing')['kind'],
            'a tester reading the log must be able to tell the three kinds apart without joining tables');
    }

    public function test_every_map_call_is_attributed_to_a_ride_and_says_whether_it_was_billed(): void
    {
        $ride = $this->ride(['current_status' => 'ongoing']);

        app(RecordMapUsage::class)->handle(new RouteLookup(
            provider: 'google',
            scope: RideJourneyLog::scopeFor($ride, 'rider_navigation'),
            travelMode: 'DRIVE',
            withSteps: false,
            fromCache: false,
        ));

        $this->assertContains('route_lookup', $this->messages());
        $this->assertContains('map.route_lookup', $this->messages(),
            'the journey log is what a tester follows, so a map call has to appear there too');

        $context = $this->contextFor('map.route_lookup');

        $this->assertSame((string) $ride->id, $context['ride_request_id']);
        $this->assertSame('rider_navigation', $context['purpose']);
        $this->assertTrue($context['billed']);
        $this->assertTrue($context['map_call']);
    }

    public function test_a_cached_map_call_is_logged_as_not_billed(): void
    {
        $ride = $this->ride(['current_status' => 'ongoing']);

        app(RecordMapUsage::class)->handle(new RouteLookup(
            provider: 'google',
            scope: RideJourneyLog::scopeFor($ride, 'customer_tracking'),
            travelMode: 'DRIVE',
            withSteps: false,
            fromCache: true,
        ));

        $this->assertFalse($this->contextFor('map.route_lookup')['billed'],
            'a cache hit and a paid call are indistinguishable without this flag');
    }

    public function test_an_estimate_map_call_has_no_ride_yet_and_says_so(): void
    {
        app(RecordMapUsage::class)->handle(new RouteLookup(
            provider: 'google',
            scope: 'estimate',
            travelMode: 'DRIVE',
            withSteps: false,
            fromCache: false,
        ));

        $context = $this->contextFor('map.route_lookup');

        $this->assertSame('estimate', $context['purpose']);
        $this->assertNull($context['ride_request_id'],
            'fare search happens before a ride exists, so the scope carries the purpose alone');
    }

    public function test_the_scope_carries_the_route_version_so_a_reroute_is_visible(): void
    {
        $ride = $this->ride(['current_status' => 'ongoing']);
        $ride->forceFill(['route_version' => 3])->save();

        $this->assertSame(
            'rider_navigation:ride:'.$ride->id.':v3',
            RideJourneyLog::scopeFor($ride->fresh(), 'rider_navigation'),
        );
    }

    /**
     * The tracking geometry is the only call bought `with_steps`, so it is the most expensive one a
     * ride makes — and its scope used to read `trip:24:v1`, which the ride-id pattern does not
     * match. A field log of one 10.34 km ride showed 8 of its 19 billed calls attributed to no ride
     * at all.
     */
    public function test_the_tracking_geometry_is_attributed_to_its_ride(): void
    {
        $ride = $this->ride(['current_status' => 'ongoing']);

        Http::fake(['routes.googleapis.com/*' => Http::response(['routes' => [[
            'distanceMeters' => 2002,
            'duration' => '300s',
            'staticDuration' => '300s',
            'polyline' => ['encodedPolyline' => Polyline::encode([[23.78, 90.41], [23.79, 90.41]])],
        ]]])]);

        app(RideTrackingService::class)->geometry($ride);

        $context = $this->contextFor('map.route_lookup');

        $this->assertSame((string) $ride->id, $context['ride_request_id'],
            'a cost report that cannot see this call undercounts the ride by its largest item');
        $this->assertSame('tracking', $context['purpose']);
        $this->assertTrue($context['with_steps'], 'this is the expensive kind of call');
    }

    public function test_the_pickup_transition_is_logged(): void
    {
        $ride = $this->ride(['current_status' => 'accepted']);

        app(RideRequestService::class)->startRide($ride);

        $this->assertContains('status.ongoing', $this->messages(),
            'startRide() writes ONGOING through updateTrip(), outside updateRideStatus(), so the single '
            .'most important transition was invisible — and that made a cost audit unreadable');

        $this->assertSame($ride->id, $this->contextFor('status.ongoing')['ride_request_id']);
    }
}
