<?php

namespace Tests\Feature;

use App\Models\DeliveryMan;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Modules\RideShare\Lib\LiveTrack\Support\Polyline;
use MatanYadaev\EloquentSpatial\Objects\Point;
use Modules\RideShare\Entities\RideRequest;
use Modules\RideShare\Services\Ride\RideTrackingService;
use Tests\Support\BuildsRideFixtures;
use Tests\TestCase;

class RiderLocationSyncTest extends TestCase
{
    use BuildsRideFixtures, DatabaseTransactions;

    private const LINE = [[23.7800, 90.4152], [23.7980, 90.4152]];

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

    private function storedLocation(int|string $driverId): ?object
    {
        return DB::table('user_last_locations')
            ->where('user_id', $driverId)
            ->where('type', 'rider')
            ->first();
    }

    public function test_the_five_second_ride_ping_moves_the_location_get_routes_reads(): void
    {
        $this->fakeProvider();
        $trip = $this->trip();

        $this->driverLocation(
            DeliveryMan::withoutGlobalScopes()->findOrFail($trip->driver_id),
            self::LINE[0][0],
            self::LINE[0][1],
        );

        app(RideTrackingService::class)->ingest($trip, [
            'latitude' => 23.7900,
            'longitude' => 90.4152,
            'speed_mps' => 10.0,
            'heading' => 0.0,
            'accuracy_m' => 8,
            'sequence' => 1,
        ]);

        $stored = $this->storedLocation($trip->driver_id);

        $this->assertNotNull($stored);
        $this->assertEqualsWithDelta(23.7900, (float) $stored->latitude, 0.0001,
            'ride/track is the freshest fix during a ride, so get-routes must not keep the old origin');
        $this->assertSame((int) $trip->zone_id, (int) $stored->zone_id);
    }

    public function test_the_ride_ping_updates_the_one_row_instead_of_adding_another(): void
    {
        $this->fakeProvider();
        $trip = $this->trip();

        $this->driverLocation(
            DeliveryMan::withoutGlobalScopes()->findOrFail($trip->driver_id),
            self::LINE[0][0],
            self::LINE[0][1],
        );

        foreach ([23.7850, 23.7900, 23.7950] as $index => $latitude) {
            app(RideTrackingService::class)->ingest($trip->refresh(), [
                'latitude' => $latitude,
                'longitude' => 90.4152,
                'speed_mps' => 10.0,
                'heading' => 0.0,
                'accuracy_m' => 8,
                'sequence' => $index + 1,
            ]);
        }

        $rows = DB::table('user_last_locations')
            ->where('user_id', $trip->driver_id)
            ->where('type', 'rider')
            ->count();

        $this->assertSame(1, $rows, 'a unique index covers (user_id, type), so this must upsert');
        $this->assertEqualsWithDelta(23.7950, (float) $this->storedLocation($trip->driver_id)->latitude, 0.0001);
    }

    public function test_the_ten_second_ping_records_a_location_even_without_a_zone_id(): void
    {
        $trip = $this->trip();
        $driver = DeliveryMan::withoutGlobalScopes()->findOrFail($trip->driver_id);

        DB::table('user_last_locations')->where('user_id', $driver->id)->where('type', 'rider')->delete();

        $response = $this->postJson('/api/v1/delivery-man/record-location-data', [
            'token' => $this->driverToken($driver),
            'latitude' => 23.7860,
            'longitude' => 90.4152,
            'location' => 'somewhere',
        ], $this->rideApiHeadersJsonZone());

        $this->assertSame(201, $response->getStatusCode());

        $stored = $this->storedLocation($driver->id);

        $this->assertNotNull($stored,
            'skipping the write when zone_id is absent froze the get-routes origin while still answering 201');
        $this->assertEqualsWithDelta(23.7860, (float) $stored->latitude, 0.0001);
    }

    public function test_a_later_ping_without_a_zone_id_keeps_the_zone_it_already_had(): void
    {
        $trip = $this->trip();
        $driver = DeliveryMan::withoutGlobalScopes()->findOrFail($trip->driver_id);

        $this->driverLocation($driver, self::LINE[0][0], self::LINE[0][1]);
        $zoneBefore = $this->storedLocation($driver->id)->zone_id;

        $this->assertNotNull($zoneBefore, 'the fixture seeds a zone so the test can prove it survives');

        $this->postJson('/api/v1/delivery-man/record-location-data', [
            'token' => $this->driverToken($driver),
            'latitude' => 23.7870,
            'longitude' => 90.4152,
        ], $this->rideApiHeadersJsonZone())->assertStatus(201);

        $stored = $this->storedLocation($driver->id);

        $this->assertSame((int) $zoneBefore, (int) $stored->zone_id,
            'a ping with no zone must not blank the zone the driver-search queries filter on');
        $this->assertEqualsWithDelta(23.7870, (float) $stored->latitude, 0.0001);
    }

    public function test_a_ping_with_no_coordinates_is_ignored_rather_than_stored_as_zero(): void
    {
        $trip = $this->trip();
        $driver = DeliveryMan::withoutGlobalScopes()->findOrFail($trip->driver_id);

        $this->driverLocation($driver, self::LINE[0][0], self::LINE[0][1]);

        $this->postJson('/api/v1/delivery-man/record-location-data', [
            'token' => $this->driverToken($driver),
            'location' => 'no coordinates at all',
        ], $this->rideApiHeadersJsonZone())->assertStatus(201);

        $this->assertEqualsWithDelta(self::LINE[0][0], (float) $this->storedLocation($driver->id)->latitude, 0.0001,
            'writing a null or zero here would teleport every driver to the Gulf of Guinea');
    }
}
