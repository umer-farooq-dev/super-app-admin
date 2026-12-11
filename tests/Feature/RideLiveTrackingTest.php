<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Modules\RideShare\Lib\LiveTrack\Events\RouteLookup;
use MatanYadaev\EloquentSpatial\Objects\Point;
use Modules\RideShare\Lib\LiveTrack\Support\Polyline;
use Modules\RideShare\Entities\RideRequest;
use Modules\RideShare\Events\DriverLocationUpdatedEvent;
use Modules\RideShare\Services\Ride\RideTrackingService;
use Tests\Support\BuildsRideFixtures;
use Tests\TestCase;

/**
 * The point of the phase: a trip's route is fetched once, and every position update after that is
 * arithmetic over the stored polyline.
 */
class RideLiveTrackingTest extends TestCase
{
    use BuildsRideFixtures, DatabaseTransactions;

    /** A 2 km straight run north, which the faked provider returns for this trip. */
    private const LINE = [[23.7800, 90.4152], [23.7980, 90.4152]];

    private function trip(): RideRequest
    {
        $trip = $this->ride(['current_status' => 'ongoing']);

        $trip->forceFill([
            'pickup_coordinates' => new Point(self::LINE[0][0], self::LINE[0][1]),
            'destination_coordinates' => new Point(self::LINE[1][0], self::LINE[1][1]),
            'stops' => null,
            'route_version' => 1,
            'tracking_state' => null,
            'tracked_distance' => null,
        ])->save();

        return $trip->refresh();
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

    private float $clock = 1000.0;

    /** Real pings arrive seconds apart; a test loop runs in microseconds, so it carries its own clock. */
    private function ping(RideRequest $trip, float $latitude, int $sequence, float $longitude = 90.4152, float $heading = 0.0): mixed
    {
        $this->clock += 4.0;

        return app(RideTrackingService::class)->ingest($trip->refresh(), [
            'latitude' => $latitude,
            'longitude' => $longitude,
            'speed_mps' => 10.0,
            'heading' => $heading,
            'accuracy_m' => 8,
            'sequence' => $sequence,
        ], receivedAt: $this->clock);
    }

    public function test_a_whole_trip_of_updates_costs_one_route_request(): void
    {
        $this->fakeProvider();
        $trip = $this->trip();

        $billed = 0;
        Event::listen(RouteLookup::class, function (RouteLookup $event) use (&$billed) {
            if ($event->billed()) {
                $billed++;
            }
        });

        $latitude = 23.7800;

        for ($i = 1; $i <= 30; $i++) {
            $latitude += 40.0 / 111320.0;
            $this->ping($trip, $latitude, $i);
        }

        $this->assertSame(1, $billed,
            '30 position updates. Before this phase each one was a billed Routes call.');
        Http::assertSentCount(1);
    }

    public function test_the_update_carries_what_the_apps_need_to_stop_polling(): void
    {
        $this->fakeProvider();
        $trip = $this->trip();

        $this->ping($trip, 23.7801, 1);
        $fix = $this->ping($trip, 23.7810, 2);

        $payload = $fix->toArray();

        foreach (['remaining_route_distance_m', 'validated_travelled_distance_m', 'eta_seconds', 'state', 'confidence'] as $key) {
            $this->assertArrayHasKey($key, $payload);
        }

        $this->assertGreaterThan(0, $payload['remaining_route_distance_m'],
            'arrival-time and coordinate-arrival are driven by remaining distance today. '
            .'Nothing may stop the poll until this value is live in both apps.');
    }

    public function test_the_position_update_is_broadcast_on_the_channel_that_never_had_an_event(): void
    {
        Event::fake([DriverLocationUpdatedEvent::class]);
        $this->fakeProvider();
        $trip = $this->trip();

        $this->ping($trip, 23.7810, 1);

        Event::assertDispatched(DriverLocationUpdatedEvent::class, function (DriverLocationUpdatedEvent $event) use ($trip) {
            $payload = $event->broadcastWith();

            $this->assertSame($trip->id, $payload['id']);
            $this->assertArrayHasKey('remaining_route_distance_m', $payload);
            $this->assertSame("driver-location-updated.{$trip->id}", $event->broadcastAs(),
                'the channel name is the one already registered and authorised in channels.php');

            return true;
        });
    }

    public function test_progress_survives_between_pings(): void
    {
        $this->fakeProvider();
        $trip = $this->trip();

        $latitude = 23.7800;

        for ($i = 1; $i <= 10; $i++) {
            $latitude += 40.0 / 111320.0;
            $this->ping($trip, $latitude, $i);
        }

        $trip->refresh();

        $this->assertIsArray($trip->tracking_state, 'the tracker holds no memory of its own');
        $this->assertSame(10, $trip->tracking_state['acceptedCount']);
        $this->assertEqualsWithDelta(360.0, (float) $trip->tracked_distance, 20.0,
            '9 intervals x 4 s x 10 m/s');
    }

    public function test_a_confirmed_detour_buys_exactly_one_new_route(): void
    {
        $this->fakeProvider();
        $trip = $this->trip();

        $latitude = 23.7800;

        for ($i = 1; $i <= 4; $i++) {
            $latitude += 40.0 / 111320.0;
            $this->ping($trip, $latitude, $i);
        }

        $travelled = (float) $trip->refresh()->tracked_distance;
        $longitude = 90.4152;

        for ($i = 5; $i <= 12; $i++) {
            $longitude += 40.0 / (111320.0 * cos(deg2rad(23.78)));
            $this->ping($trip, $latitude, $i, $longitude, 90.0);
        }

        $trip->refresh();

        $this->assertSame(2, (int) $trip->route_version, 'a confirmed deviation bumps the version once');
        $this->assertGreaterThanOrEqual($travelled, (float) $trip->tracked_distance,
            'the customer drove those metres; a new route does not un-drive them');
    }

    public function test_the_old_poll_is_still_available(): void
    {
        $this->assertNotNull(
            collect(app('router')->getRoutes()->getRoutes())
                ->first(fn ($route) => $route->uri() === 'api/v1/rideshare/customer/config/get-routes'),
            'removing the poll before both apps read the broadcast would leave trips unable to advance'
        );
    }

    public function test_both_passengers_of_a_shared_ride_get_the_position_update(): void
    {
        Event::fake([DriverLocationUpdatedEvent::class]);
        $this->fakeProvider();

        $carrier = $this->trip();
        $joined = $this->trip();

        $joined->forceFill([
            'shared_ride_id' => $carrier->id,
            'driver_id' => $carrier->driver_id,
            'current_status' => 'accepted',
        ])->save();
        $carrier->forceFill(['shared_ride_id' => $carrier->id])->save();

        $this->ping($carrier->refresh(), 23.7810, 1);

        $channels = [];

        Event::assertDispatched(DriverLocationUpdatedEvent::class, function (DriverLocationUpdatedEvent $event) use (&$channels) {
            $channels[] = $event->broadcastAs();

            return true;
        });

        $this->assertContains("driver-location-updated.{$carrier->id}", $channels);
        $this->assertContains("driver-location-updated.{$joined->id}", $channels,
            'the second passenger listens on their own ride id, so one dispatch leaves their marker frozen');
    }

    public function test_heading_to_pickup_with_a_failing_provider_asks_at_most_twice(): void
    {
        Http::fake(['routes.googleapis.com/*' => Http::response(['routes' => []], 500)]);

        $trip = $this->trip();
        $trip->forceFill([
            'current_status' => 'accepted',
            'encoded_polyline' => Polyline::encode(self::LINE),
            'route_version' => 1,
            'tracking_state' => null,
        ])->save();

        $latitude = 23.7000;

        for ($i = 1; $i <= 12; $i++) {
            $latitude += 0.002;
            $this->ping($trip->refresh(), $latitude, $i, 90.5000);
        }

        $this->assertLessThanOrEqual(2, count(Http::recorded()),
            'a failed approach route falls back to a straight line, and a failed reroute still starts the cooldown');

        $this->assertSame(1, (int) $trip->refresh()->route_version,
            'the approach has its own version 0; it never moves the trip route version');
    }

}
