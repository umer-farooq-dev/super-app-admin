<?php

namespace Tests\Feature;

use App\Models\DeliveryMan;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Http;
use Modules\RideShare\Lib\LiveTrack\Support\Polyline;
use MatanYadaev\EloquentSpatial\Objects\Point;
use Modules\RideShare\Services\Zone\ZoneService;
use Modules\RideShare\Entities\RideRequest;
use Modules\RideShare\Entities\RideRequestDriver;
use Tests\Support\BuildsRideFixtures;
use Tests\TestCase;

/**
 * A shareable ride is still an ordinary ride looking for a driver. If it only ever went to drivers
 * already carrying someone, a passenger who opted into sharing when no shared trip was running
 * would wait for a driver that never comes — and the unmatched-fare revert could not save them
 * either, because that only sweeps rides already `ongoing`.
 */
class ShareableRideReachesDriversTest extends TestCase
{
    use BuildsRideFixtures, DatabaseTransactions;

    private ?RideRequest $template = null;

    /**
     * One template for the whole test. `BuildsRideFixtures::ride()` creates a ride **already
     * assigned to the fixture driver**, so calling it per booking leaves that driver holding a trip
     * and quietly removes them from the next dispatch — which looks exactly like a dispatch bug.
     */
    private function template(): RideRequest
    {
        return $this->template ??= $this->ride(['current_status' => 'completed']);
    }

    private function ridePickup(): array
    {
        $ride = $this->template();

        return [$ride->pickup_coordinates->latitude, $ride->pickup_coordinates->longitude];
    }

    /**
     * The zone the *coordinates* fall in, which is not the fixture ride's `zone_id`.
     *
     * `BuildsRideFixtures` builds a ride in the fare zone (3) at coordinates that resolve to zone 1,
     * and `create` dispatches against the zone it resolves from the pickup — so a driver registered
     * in the fixture's zone is never found. Worth knowing for any test that goes through the real
     * coverage lookup.
     */
    private function coveringZoneId(array $pickup): int
    {
        return (int) app(ZoneService::class)
            ->findActiveAt(new Point($pickup[0], $pickup[1]))
            ->id;
    }

    private function fakeProvider(): void
    {
        Http::fake(['routes.googleapis.com/*' => Http::response(['routes' => [[
            'distanceMeters' => 10340,
            'duration' => '1200s',
            'staticDuration' => '1200s',
            'polyline' => ['encodedPolyline' => Polyline::encode([[23.8513, 90.4085], [23.8373, 90.3757]])],
        ]]])]);
    }

    /**
     * The seeded driver sits in a different zone from the seeded ride, and dispatch filters by zone,
     * so this has to be said explicitly or the test measures the fixture instead of the code.
     */
    private function idleDriverNearPickup(array $pickup, int $zoneId): DeliveryMan
    {
        $driver = $this->rideDriver();

        // Every gate nearestAvailableDrivers() actually applies, said once and explicitly, so a
        // failure here means the dispatch logic changed rather than that the seed drifted.
        $driver->forceFill([
            'zone_id' => $zoneId,
            'status' => 1,
            'is_ride' => 1,
            // recordOffers() only writes a row for a driver with a push token, so without one the
            // ride never appears in their pending list either.
            'fcm_token' => $driver->fcm_token ?: 'fixture-token',
        ])->save();

        $driver->rider_vehicle?->forceFill(['is_active' => 1])->save();

        $this->driverLocation($driver, $pickup[0], $pickup[1])
            ->forceFill(['zone_id' => $zoneId])
            ->save();

        $driver->riderDetails?->forceFill([
            'is_online' => 1,
            'availability_status' => 'available',
            'ride_count' => 0,
        ])->save();

        return $driver->fresh();
    }

    private function book(bool $shareable, DeliveryMan $driver, ?User $as = null): array
    {
        $template = $this->template();

        $pickup = [$template->pickup_coordinates->latitude, $template->pickup_coordinates->longitude];
        $destination = [$template->destination_coordinates->latitude, $template->destination_coordinates->longitude];
        // A customer may hold only one open ride, so the two bookings in the comparison below
        // have to come from different people or the second is refused.
        $customer = $as ?? User::findOrFail($template->customer_id);

        $this->fakeProvider();

        $response = $this->actingAs($customer, 'api')->postJson(
            '/api/v1/rideshare/customer/ride/create',
            [
                // Positional, not {lat,lng}: App\Rules\CoordinatePair requires array_keys === [0,1].
                'pickup_coordinates' => json_encode($pickup),
                'destination_coordinates' => json_encode($destination),
                'customer_coordinates' => json_encode($pickup),
                'customer_request_coordinates' => json_encode($pickup),
                'pickup_address' => 'Banani',
                'destination_address' => 'Dhanmondi',
                'estimated_distance' => 10.34,
                'estimated_time' => 20,
                'estimated_fare' => 492.24,
                'bid' => false,
                'type' => 'ride_request',
                'vehicle_category_id' => $driver->rider_vehicle?->category_id ?? $template->vehicle_category_id,
                'zone_id' => $template->zone_id,
                'is_shareable' => $shareable,
                'encoded_polyline' => Polyline::encode([$pickup, $destination]),
            ],
            $this->rideApiHeadersJsonZone(),
        );

        return [$response->getStatusCode(), $response->json('content.id')];
    }

    public function test_a_shareable_ride_is_offered_to_an_idle_driver_like_any_other(): void
    {
        $pickup = $this->ridePickup();
        $driver = $this->idleDriverNearPickup($pickup, $this->coveringZoneId($pickup));

        [$status, $shareableId] = $this->book(shareable: true, driver: $driver);

        $this->assertSame(200, $status, 'the booking itself has to succeed first');
        $this->assertNotNull($shareableId);

        $offered = RideRequestDriver::query()
            ->where('ride_request_id', $shareableId)
            ->where('driver_id', $driver->id)
            ->exists();

        $this->assertTrue($offered,
            'a shareable ride that is only ever shown to drivers already carrying someone would '
            .'never reach a driver when no shared trip is running');
    }

    /**
     * Any ride already running shareable in this zone would be a legitimate carrier, and the
     * booking would then be held for it rather than broadcast — so the comparison below has to
     * stand the carriers down or it measures whatever the dev database happens to be mid-trip on.
     */
    private function standDownLiveCarriers(): void
    {
        RideRequest::query()
            ->where('current_status', 'ongoing')
            ->where('is_shareable', 1)
            ->whereNull('shared_ride_id')
            ->update(['is_shareable' => 0]);
    }

    public function test_it_reaches_the_same_drivers_a_private_ride_does(): void
    {
        $this->standDownLiveCarriers();

        $pickup = $this->ridePickup();
        $driver = $this->idleDriverNearPickup($pickup, $this->coveringZoneId($pickup));

        [$privateStatus, $privateId] = $this->book(shareable: false, driver: $driver);
        [$shareableStatus, $shareableId] = $this->book(
            shareable: true,
            driver: $driver,
            as: $this->anotherCustomer(),
        );

        $this->assertSame(200, $privateStatus);
        $this->assertSame(200, $shareableStatus);

        $audience = fn ($id) => RideRequestDriver::query()
            ->where('ride_request_id', $id)
            ->pluck('driver_id')
            ->sort()
            ->values()
            ->all();

        $this->assertNotEmpty($audience($privateId), 'the private control must reach someone');
        $this->assertSame($audience($privateId), $audience($shareableId),
            'with no carrier running, a shareable booking is dispatched exactly like a private one');
    }

    /**
     * The one case where `is_shareable` does change dispatch: a passenger on a carrier's route is
     * held for that carrier instead of being broadcast, so the two do not race. `dispatchHeldRides()`
     * releases it to the ordinary queue if the carrier lets the head start lapse.
     */
    public function test_a_booking_that_matches_a_carrier_is_held_for_it(): void
    {
        $this->standDownLiveCarriers();

        $pickup = $this->ridePickup();
        $driver = $this->idleDriverNearPickup($pickup, $this->coveringZoneId($pickup));

        [$status, $shareableId] = $this->book(shareable: true, driver: $driver);

        $this->assertSame(200, $status);
        $this->assertNotNull(RideRequest::findOrFail($shareableId)->general_dispatch_at,
            'with no carrier to hold it for, the booking goes straight to the ordinary queue');
    }

    /**
     * Guards the gate, not the bug.
     *
     * One line of this query filtered on a `status` column `rider_vehicles` does not have, so MySQL
     * resolved it against the correlated `delivery_men` row instead. That line is now `ofStatus(1)`
     * — but the behaviour never depended on it: the category branch already filters on `is_active`,
     * and a ride request always carries a category. This test went green against both versions,
     * which is how that was established rather than assumed.
     */
    public function test_a_driver_with_a_deactivated_vehicle_is_not_offered_the_ride(): void
    {
        $pickup = $this->ridePickup();
        $driver = $this->idleDriverNearPickup($pickup, $this->coveringZoneId($pickup));

        $driver->rider_vehicle->forceFill(['is_active' => 0])->save();

        [$status, $rideId] = $this->book(shareable: true, driver: $driver);

        $this->assertSame(200, $status);
        $this->assertFalse(
            RideRequestDriver::query()
                ->where('ride_request_id', $rideId)
                ->where('driver_id', $driver->id)
                ->exists(),
            'an inactive vehicle must take its driver out of dispatch',
        );
    }

    public function test_the_driver_sees_it_in_the_pending_list(): void
    {
        $pickup = $this->ridePickup();
        $driver = $this->idleDriverNearPickup($pickup, $this->coveringZoneId($pickup));

        [, $shareableId] = $this->book(shareable: true, driver: $driver);

        $listed = $this->getJson(
            '/api/v1/rideshare/rider/ride/pending-ride-list?token='.$this->driverToken($driver),
            $this->rideApiHeadersJsonZone(),
        );

        $listed->assertStatus(200);

        $ids = collect($listed->json('content.data') ?? [])->pluck('id')->all();

        $this->assertContains($shareableId, $ids,
            'the push can be missed; the pending list is what the driver app falls back on');
    }
}
