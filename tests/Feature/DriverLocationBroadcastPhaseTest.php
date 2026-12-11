<?php

namespace Tests\Feature;

use App\Models\DeliveryMan;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Modules\RideShare\Lib\LiveTrack\Support\Geo;
use Modules\RideShare\Lib\LiveTrack\Support\Polyline;
use MatanYadaev\EloquentSpatial\Objects\Point;
use Modules\RideShare\Entities\RideRequest;
use Modules\RideShare\Events\DriverLocationUpdatedEvent;
use Modules\RideShare\Services\Ride\RideTrackingService;
use Modules\RideShare\Services\Ride\SharedRideMatchService;
use Tests\Support\BuildsRideFixtures;
use Tests\TestCase;

class DriverLocationBroadcastPhaseTest extends TestCase
{
    use BuildsRideFixtures, DatabaseTransactions;

    private const PICKUP = [23.7800, 90.4152];

    private const DESTINATION = [23.8200, 90.4152];

    private const DRIVER_FAR_OFF = [23.7700, 90.4000];

    private function rideAt(string $status): RideRequest
    {
        $ride = $this->ride(['current_status' => $status]);

        $ride->forceFill([
            'pickup_coordinates' => new Point(self::PICKUP[0], self::PICKUP[1]),
            'destination_coordinates' => new Point(self::DESTINATION[0], self::DESTINATION[1]),
            'encoded_polyline' => Polyline::encode([self::PICKUP, self::DESTINATION]),
            'stops' => null,
            'ongoing_at' => $status === 'ongoing' ? now() : null,
        ])->save();

        return $ride->refresh();
    }

    private function broadcastFor(RideRequest $ride, array $at): array
    {
        $this->driverLocation(
            DeliveryMan::withoutGlobalScopes()->findOrFail($ride->driver_id),
            $at[0],
            $at[1],
        );

        Http::fake(['routes.googleapis.com/*' => function ($request) {
            $from = [$request['origin']['location']['latLng']['latitude'], $request['origin']['location']['latLng']['longitude']];
            $to = [$request['destination']['location']['latLng']['latitude'], $request['destination']['location']['latLng']['longitude']];
            $line = Polyline::encode([$from, $to]);
            $metres = (int) round(Geo::distance($from, $to));

            return Http::response(['routes' => [[
                'distanceMeters' => $metres,
                'duration' => '600s',
                'staticDuration' => '600s',
                'polyline' => ['encodedPolyline' => $line],
                'legs' => [['steps' => [[
                    'distanceMeters' => $metres,
                    'staticDuration' => '600s',
                    'polyline' => ['encodedPolyline' => $line],
                ]]]],
            ]]]);
        }]);

        Event::fake([DriverLocationUpdatedEvent::class]);

        app(RideTrackingService::class)->ingest($ride, [
            'latitude' => $at[0],
            'longitude' => $at[1],
            'speed_mps' => 8.0,
        ], receivedAt: 1000.0);

        return collect(Event::dispatched(DriverLocationUpdatedEvent::class))
            ->map(fn (array $pair) => $pair[0])
            ->all();
    }

    public function test_on_the_approach_the_marker_is_the_drivers_real_position(): void
    {
        $ride = $this->rideAt('accepted');

        $payload = $this->broadcastFor($ride, self::DRIVER_FAR_OFF)[0]->broadcastWith();

        $this->assertSame('to_pickup', $payload['phase']);
        $this->assertEqualsWithDelta(self::DRIVER_FAR_OFF[0], $payload['latitude'], 0.0001,
            'the approach route starts at the driver, so the matched point is the driver, not the pickup');
        $this->assertEqualsWithDelta(self::DRIVER_FAR_OFF[1], $payload['longitude'], 0.0001);
    }

    public function test_on_the_approach_the_figures_belong_to_the_approach(): void
    {
        $ride = $this->rideAt('accepted');

        $payload = $this->broadcastFor($ride, self::DRIVER_FAR_OFF)[0]->broadcastWith();

        $this->assertEqualsWithDelta(Geo::distance(self::DRIVER_FAR_OFF, self::PICKUP), $payload['remaining_route_distance_m'], 5.0,
            'the distance to the pickup, not the length of the trip the customer has not started');
        $this->assertEqualsWithDelta(600, $payload['eta_seconds'], 5);
        $this->assertNotNull($payload['eta_at']);
    }

    public function test_once_the_ride_starts_the_matched_point_is_the_position_again(): void
    {
        $ride = $this->rideAt('ongoing');

        $payload = $this->broadcastFor($ride, self::PICKUP)[0]->broadcastWith();

        $this->assertSame('on_trip', $payload['phase']);
        $this->assertEqualsWithDelta($payload['matched_latitude'], $payload['latitude'], 0.0001,
            'on the trip the position comes off the route, not the raw fix: it is the smoothed '
            .'progress projected back onto the line, which on the first accepted fix is the match '
            .'itself and afterwards trails it by a few metres');
        $this->assertNotNull($payload['heading'],
            'the marker cannot be rotated from a coordinate pair, and on the trip the heading is '
            .'the matched road bearing rather than the phone compass, which swings at low speed');
        $this->assertNotNull($payload['progress_m'],
            'how far along this route version the driver is, so the app cuts the drawn line at the '
            .'same place the server did');
        $this->assertSame(
            now()->addSeconds((int) $payload['eta_seconds'])->toIso8601String(),
            $payload['eta_at'],
            'the arrival clock the screen prints, in the business timezone, so the app does not have '
            .'to add seconds to its own clock and drift from the server'
        );
        $this->assertNotNull($payload['remaining_route_distance_m']);
        $this->assertGreaterThan(0, $payload['remaining_route_distance_m']);
    }

    public function test_each_leg_of_a_shared_ride_is_told_its_own_phase(): void
    {
        $carrier = $this->rideAt('ongoing');
        $joining = $this->rideAt('accepted');

        $joining->forceFill(['driver_id' => $carrier->driver_id, 'is_shareable' => 1])->save();
        $carrier->forceFill(['is_shareable' => 1])->save();

        app(SharedRideMatchService::class);
        $carrier->forceFill(['shared_ride_id' => $carrier->id])->save();
        $joining->forceFill(['shared_ride_id' => $carrier->id])->save();

        $events = $this->broadcastFor($carrier->refresh(), self::PICKUP);

        $phases = [];

        foreach ($events as $event) {
            $phases[$event->tripId] = $event->broadcastWith()['phase'];
        }

        $this->assertSame('on_trip', $phases[$carrier->id]);
        $this->assertSame('to_pickup', $phases[$joining->id],
            'one passenger can be aboard while the other is still being driven to; sending the '
            .'carrier\'s phase would tell a waiting passenger the car is already on its trip');
    }
}
