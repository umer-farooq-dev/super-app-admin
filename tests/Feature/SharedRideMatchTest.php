<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Modules\RideShare\Lib\LiveTrack\Support\Polyline;
use MatanYadaev\EloquentSpatial\Objects\Point;
use Modules\RideShare\Entities\RideRequest;
use Modules\RideShare\Entities\RideSharedPairing;
use Modules\RideShare\Services\Ride\SharedRideMatchService;
use App\Models\Admin;
use App\Models\DeliveryMan;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Modules\RideShare\Entities\RideFare;
use Modules\RideShare\Entities\RideRequestDriver;
use Modules\RideShare\Events\RideSharedWithAnotherCustomer;
use Modules\RideShare\Events\SharedRideBecamePrivate;
use Modules\RideShare\Events\RideStatusChanged;
use Modules\RideShare\Events\SharedRideOfferedEvent;
use Modules\RideShare\Http\Resources\Ride\RideContractResource;
use Modules\RideShare\Http\Resources\Ride\RideRiderResource;
use Modules\RideShare\Services\Ride\RideRequestDriverService;
use Modules\RideShare\Support\BusinessConfigCache;
use Tests\Support\BuildsRideFixtures;
use Tests\Support\PinsSharedRideThresholds;
use Tests\TestCase;

class SharedRideMatchTest extends TestCase
{
    use PinsSharedRideThresholds;
    use BuildsRideFixtures, DatabaseTransactions;

    private function setting(string $key, mixed $value): void
    {
        DB::table('data_settings')->updateOrInsert(
            ['key' => $key, 'type' => RIDE_SHARE_BUSINESS_SETTINGS],
            ['value' => (string) $value, 'created_at' => now(), 'updated_at' => now()],
        );

        BusinessConfigCache::flush();
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->pinSharedRideThresholds();
    }

    protected function tearDown(): void
    {
        BusinessConfigCache::flush();

        parent::tearDown();
    }

    private function corridor(float $fromLat = 23.75, float $toLat = 23.85, float $lng = 90.40): string
    {
        $points = [];

        for ($i = 0; $i <= 20; $i++) {
            $points[] = [$fromLat + ($toLat - $fromLat) * $i / 20, $lng];
        }

        return Polyline::encode($points);
    }

    private function matcher(): SharedRideMatchService
    {
        return app(SharedRideMatchService::class);
    }

    private function enableSharingForFixtures(array $overrides = []): RideFare
    {
        $fare = RideFare::query()
            ->where('zone_id', $this->rideFareZoneId())
            ->where('vehicle_category_id', $this->rideVehicleCategoryId())
            ->firstOrFail();

        $fare->forceFill($overrides + array_filter([
            'is_active' => 1,
            'shared_base_fare_discount_percent' => $fare->shared_base_fare_discount_percent ?? 20,
            'shared_fare_per_km_discount_percent' => $fare->shared_fare_per_km_discount_percent ?? 20,
        ], fn ($value) => $value !== null))->save();

        return $fare;
    }

    private function runningTrip(array $overrides = []): RideRequest
    {
        $this->enableSharingForFixtures();

        return $this->ride($overrides + [
            'current_status' => 'ongoing',
            'is_shareable' => 1,
            'ongoing_at' => now(),
            'encoded_polyline' => $this->corridor(),
            'pickup_coordinates' => new Point(23.75, 90.40),
            'destination_coordinates' => new Point(23.85, 90.40),
        ]);
    }

    private function waitingRequest(array $overrides = []): RideRequest
    {
        $this->enableSharingForFixtures();

        return $this->ride($overrides + [
            'current_status' => 'pending',
            'is_shareable' => 1,
            'driver_id' => null,
            'ongoing_at' => null,
            'encoded_polyline' => $this->corridor(23.78, 23.84),
            'pickup_coordinates' => new Point(23.78, 90.40),
            'destination_coordinates' => new Point(23.84, 90.40),
        ]);
    }

    public function test_a_request_along_the_same_corridor_is_offered(): void
    {
        $running = $this->runningTrip();
        $waiting = $this->waitingRequest();

        $candidates = $this->matcher()->candidatesFor($running);

        $this->assertCount(1, $candidates);
        $this->assertSame($waiting->id, $candidates->first()['ride_request_id']);
        $this->assertGreaterThanOrEqual(60, $candidates->first()['overlap_percent']);
    }

    public function test_a_request_going_the_other_way_is_not_offered(): void
    {
        $running = $this->runningTrip();

        $this->waitingRequest([
            'encoded_polyline' => $this->corridor(23.78, 23.84, 90.55),
            'pickup_coordinates' => new Point(23.78, 90.55),
        ]);

        $this->assertCount(0, $this->matcher()->candidatesFor($running),
            'a route 15 km east shares no corridor and its pickup is far off route');
    }

    public function test_a_pickup_beyond_the_detour_limit_is_not_offered(): void
    {
        $running = $this->runningTrip();

        $this->waitingRequest(['pickup_coordinates' => new Point(23.78, 90.47)]);

        $this->assertCount(0, $this->matcher()->candidatesFor($running),
            'the pickup is ~7 km off the route, well past the configured detour');
    }

    public function test_a_driver_already_carrying_a_pair_takes_nobody_else(): void
    {
        $running = $this->runningTrip();
        $this->waitingRequest();

        $running->forceFill(['shared_ride_id' => $running->id])->save();

        $this->assertCount(0, $this->matcher()->candidatesFor($running->fresh()));
    }

    public function test_matching_has_no_time_window(): void
    {
        $running = $this->runningTrip();
        $this->waitingRequest();

        $running->forceFill(['ongoing_at' => now()->subMinutes(120)])->save();

        $this->assertCount(1, $this->matcher()->candidatesFor($running->fresh()),
            'a ride two hours in can still take a second passenger');
    }

    public function test_a_passenger_booking_well_into_the_trip_still_reaches_the_driver(): void
    {
        $running = $this->runningTrip();
        $joining = $this->waitingRequest();

        $running->forceFill(['ongoing_at' => now()->subMinutes(20)])->save();

        $offers = $this->matcher()->offerToCarriers($joining->fresh());

        $this->assertCount(1, $offers,
            'twenty minutes into a trip is the normal case for a second booking, not an expired one');
        $this->assertSame($running->driver_id, $offers->first()['driver_id']);
    }

    public function test_the_carrier_is_notified_not_just_socketed(): void
    {
        Event::fake([SharedRideOfferedEvent::class, \Modules\RideShare\Events\RideDispatchNotified::class]);

        $running = $this->runningTrip();
        $joining = $this->waitingRequest();

        $this->matcher()->offerToCarriers($joining->fresh());

        Event::assertDispatched(\Modules\RideShare\Events\RideDispatchNotified::class,
            fn ($event) => $event->messageKey === 'driver_new_shared_ride_request');
    }

    public function test_the_driver_message_for_a_shared_offer_exists(): void
    {
        $this->assertDatabaseHas('notification_messages', [
            'module_type' => 'ride-share',
            'key' => 'driver_new_shared_ride_request',
            'status' => 1,
        ]);
    }

    public function test_pairing_redraws_the_route_through_the_new_pickup(): void
    {
        $running = $this->runningTrip();
        $joining = $this->waitingRequest();
        $this->driverLocation(latitude: 23.76, longitude: 90.40);

        $before = $running->fresh();

        \Illuminate\Support\Facades\Http::fake([
            '*' => \Illuminate\Support\Facades\Http::response([
                'routes' => [[
                    'distanceMeters' => 9000,
                    'duration' => '900s',
                    'staticDuration' => '900s',
                    'polyline' => ['encodedPolyline' => $this->corridor(23.70, 23.90)],
                ]],
            ], 200),
        ]);

        $this->assertTrue($this->matcher()->pair($running, $joining));

        $after = $running->fresh();

        $this->assertSame((int) $before->route_version + 1, (int) $after->route_version,
            'the apps drop their cached shape on a version bump, so a redraw must bump it');
        $this->assertNotSame($before->encoded_polyline, $after->encoded_polyline,
            'the stored line still being the original means the detour to the second pickup is invisible');
    }

    public function test_a_provider_failure_keeps_the_old_route(): void
    {
        $running = $this->runningTrip();
        $joining = $this->waitingRequest();
        $this->driverLocation(latitude: 23.76, longitude: 90.40);

        $before = $running->fresh();

        \Illuminate\Support\Facades\Http::fake(['*' => \Illuminate\Support\Facades\Http::response([], 500)]);

        $this->matcher()->pair($running, $joining);

        $after = $running->fresh();

        $this->assertSame($before->encoded_polyline, $after->encoded_polyline,
            'a stale line beats no line');
        $this->assertSame((int) $before->route_version, (int) $after->route_version);
    }

    public function test_both_legs_carry_the_same_shared_reference(): void
    {
        $running = $this->runningTrip();
        $joining = $this->waitingRequest(['customer_id' => $this->anotherCustomer()->id]);

        $this->matcher()->pair($running, $joining);

        $carrierId = $running->id;

        $this->assertSame($carrierId, (int) $running->fresh()->shared_ride_id);
        $this->assertSame($carrierId, (int) $joining->fresh()->shared_ride_id,
            'both legs read as one trip, while each id stays unique per row');
        $this->assertNotSame($running->id, $joining->id,
            'id is the unique per-leg key');
    }

    public function test_unsharing_drops_the_shared_reference(): void
    {
        $running = $this->runningTrip();
        $joining = $this->waitingRequest(['customer_id' => $this->anotherCustomer()->id]);
        $this->matcher()->pair($running, $joining);

        $this->matcher()->handleCancellation($joining->fresh());

        $this->assertNull($joining->fresh()->shared_ride_id,
            'a cancelled leg is not part of a shared trip any more');
    }

    public function test_the_payload_carries_both_customers_on_one_ride(): void
    {
        $running = $this->runningTrip();
        $joining = $this->waitingRequest(['customer_id' => $this->anotherCustomer()->id]);
        $this->matcher()->pair($running, $joining);

        $payload = RideContractResource::make(
            \Modules\RideShare\Entities\RideRequest::findOrFail($running->id)
        )->resolve();

        $this->assertCount(2, $payload['passengers'],
            'a shared ride is one ride with two customers, so both legs must be in the payload');
        $this->assertTrue($payload['passengers'][0]['is_carrier'], 'carrier is listed first');
        $this->assertSame($joining->id, $payload['passengers'][1]['ride_request_id']);
        $this->assertNotNull($payload['passengers'][1]['customer'], 'the second customer must be named');
    }

    public function test_an_ordinary_ride_has_no_passengers_block(): void
    {
        $payload = RideContractResource::make(
            \Modules\RideShare\Entities\RideRequest::findOrFail($this->ride()->id)
        )->resolve();

        $this->assertNull($payload['passengers'], 'the single-passenger flow must not move');
    }

    public function test_a_driver_on_the_approach_leg_is_not_yet_a_carrier(): void
    {
        $running = $this->runningTrip();
        $this->waitingRequest();

        $running->forceFill([
            'current_status' => 'accepted',
            'ongoing_at' => null,
            'accepted_at' => now()->subMinutes(3),
        ])->save();

        $this->assertFalse($this->matcher()->canCarryAnother($running->fresh()),
            'the first passenger must be aboard before the system looks for a second');
        $this->assertCount(0, $this->matcher()->candidatesFor($running->fresh()));
    }

    public function test_a_carrier_still_on_the_approach_leg_is_not_offered(): void
    {
        $running = $this->runningTrip();
        $this->waitingRequest();

        $running->forceFill([
            'current_status' => 'accepted',
            'ongoing_at' => null,
            'accepted_at' => now()->subMinutes(200),
        ])->save();

        $this->assertCount(0, $this->matcher()->candidatesFor($running->fresh()),
            'the first passenger must be aboard before a second is offered');
    }

    public function test_pairing_links_both_rows_and_moves_the_driver_across(): void
    {
        $running = $this->runningTrip();
        $waiting = $this->waitingRequest();

        $this->assertTrue($this->matcher()->pair($running, $waiting));

        $running->refresh();
        $waiting->refresh();

        $this->assertSame($running->id, $running->shared_ride_id);
        $this->assertSame($running->id, $waiting->shared_ride_id);
        $this->assertSame($running->driver_id, $waiting->driver_id);
        $this->assertTrue($running->is_shared);
        $this->assertSame($waiting->id, $running->sharedWith?->id);
        $this->assertSame($running->id, $waiting->sharedWith?->id);
    }

    public function test_the_admin_detail_shows_both_customers(): void
    {
        $running = $this->runningTrip();
        $waiting = $this->waitingRequest(['customer_id' => $this->anotherCustomer()->id]);
        $this->matcher()->pair($running, $waiting);

        $admin = Admin::find(1);
        $this->assertNotNull($admin, 'admin id 1 must exist');

        $this->actingAs($admin, 'admin')->withSession([
            'current_module' => DB::table('modules')
                ->where('module_type', 'ride-share')->orderBy('id')->value('id'),
            'login_remember_token' => $admin->login_remember_token,
        ])
            ->get(route('admin.ride-share.ride.show', $running->id))
            ->assertStatus(200)
            ->assertSee(translate('Shared ride'), false)
            ->assertSee(translate('Customer B'), false)
            ->assertSee((string) $waiting->id, false);
    }

    public function test_the_customer_payload_carries_the_shared_tag(): void
    {
        $running = $this->runningTrip();
        $waiting = $this->waitingRequest();
        $this->matcher()->pair($running, $waiting);

        $this->actingAs(User::find($running->customer_id), 'api')
            ->getJson('/api/v1/rideshare/customer/ride/details/'.$running->id, $this->rideApiHeadersJsonZone())
            ->assertStatus(200)
            ->assertJsonPath('content.is_shared_ride', true);
    }

    public function test_the_rider_payload_carries_the_other_leg(): void
    {
        $running = $this->runningTrip();
        $waiting = $this->waitingRequest(['customer_id' => $this->anotherCustomer()->id]);
        $this->matcher()->pair($running, $waiting);

        $payload = RideRiderResource::make(
            $running->fresh()->load('customer', 'sharedRides.customer')
        )->toArray(request());

        $this->assertCount(2, $payload['passengers'], 'the rider carries two passengers and needs both legs');
        $this->assertSame($waiting->id, $payload['passengers'][1]['ride_request_id']);
        $this->assertNotNull($payload['passengers'][1]['customer'], 'the second passenger must be named');
        $this->assertTrue($payload['is_shared_ride']);
        $this->assertArrayNotHasKey('shared_with', $payload,
            'the other leg is served from passengers[], and a second shape of the same data drifts');
    }

    public function test_an_ordinary_ride_has_no_other_leg(): void
    {
        $payload = RideRiderResource::make(
            $this->ride()->load('customer')
        )->toArray(request());

        $this->assertNull($payload['passengers']);
        $this->assertNull($payload['shared_ride']);
        $this->assertFalse($payload['is_shared_ride']);
    }

    public function test_an_offer_is_recorded_and_the_driver_can_accept_it(): void
    {
        $running = $this->runningTrip();
        $waiting = $this->waitingRequest();
        $token = $this->driverToken(DeliveryMan::withoutGlobalScopes()->findOrFail($running->driver_id));

        $this->assertSame(
            $waiting->id,
            $this->matcher()->offerTo($running)->first()['ride_request_id'],
        );

        $this->assertDatabaseHas('ride_request_drivers', [
            'ride_request_id' => $waiting->id,
            'driver_id' => $running->driver_id,
            'state' => RideRequestDriver::OFFERED,
        ]);

        $this->postJson('/api/v1/rideshare/rider/ride/accept-shared-ride', [
            'token' => $token,
            'ride_request_id' => $waiting->id,
        ])->assertStatus(200);

        $this->assertSame($running->id, $waiting->fresh()->shared_ride_id);
        $this->assertSame($running->id, $running->fresh()->shared_ride_id);

        $this->assertDatabaseHas('ride_request_drivers', [
            'ride_request_id' => $waiting->id,
            'driver_id' => $running->driver_id,
            'state' => RideRequestDriver::ACCEPTED,
        ]);
    }

    public function test_a_zone_with_no_shared_pricing_shares_nothing(): void
    {
        $running = $this->runningTrip();
        $this->waitingRequest();

        $this->enableSharingForFixtures([
            'shared_base_fare_discount_percent' => null,
            'shared_fare_per_km_discount_percent' => null,
        ]);

        $this->assertCount(0, $this->matcher()->candidatesFor($running->fresh()),
            'the Shared Ride Fare Setup screen is what enables a zone and vehicle category; '
            .'without it the matcher would pair rides the admin never priced');
    }

    public function test_a_vehicle_switched_off_in_the_fare_setup_shares_nothing(): void
    {
        $running = $this->runningTrip();
        $this->waitingRequest();

        $this->enableSharingForFixtures(['is_active' => 0]);

        $this->assertCount(0, $this->matcher()->candidatesFor($running->fresh()),
            'unticking the vehicle in the zone must stop it sharing, not just stop it being quoted');
    }

    /**
     * The journey-stretch limits are fixed constants now, not admin settings.
     *
     * `shared_ride_max_additional_distance` and `_minutes` are off the shared-rides form, and a row
     * left behind in `data_settings` must not go on gating matching with nothing on screen able to
     * change it. The limits themselves still run, at 5 km and 10 minutes.
     */
    public function test_a_stale_journey_stretch_setting_no_longer_refuses_a_match(): void
    {
        $running = $this->runningTrip();
        $this->waitingRequest();

        $this->setting('shared_ride_max_additional_distance', 0.01);
        $this->setting('shared_ride_max_additional_minutes', 0.01);

        $this->assertCount(1, $this->matcher()->candidatesFor($running->fresh()),
            'the keys are off the form, so a row left behind in data_settings must not keep gating matching');
    }

    public function test_candidates_are_ranked_by_added_time_then_overlap(): void
    {
        $running = $this->runningTrip();
        $near = $this->waitingRequest(['pickup_coordinates' => new Point(23.76, 90.40)]);
        $far = $this->waitingRequest([
            'pickup_coordinates' => new Point(23.79, 90.4055),
            'encoded_polyline' => $this->corridor(23.79, 23.83),
        ]);

        $candidates = $this->matcher()->candidatesFor($running);

        $this->assertGreaterThanOrEqual(2, $candidates->count());
        $this->assertLessThanOrEqual(
            $candidates->last()['additional_minutes'],
            $candidates->first()['additional_minutes'],
            'spec: lowest additional travel time first, then highest overlap',
        );
    }

    /**
     * There is no second fare floor any more.
     *
     * `shared_ride_minimum_fare` sat outside the rate card and silently overrode the shared
     * percentages an admin had just set. The rate card is the one place a floor belongs, so a
     * stale row must not reach back into the quote.
     */
    public function test_the_discount_is_not_floored_by_a_stale_minimum_fare(): void
    {
        $this->enableSharingForFixtures([
            'shared_base_fare_discount_percent' => 90,
            'shared_fare_per_km_discount_percent' => 90,
        ]);

        $this->setting('shared_ride_minimum_fare', 300);

        $trip = $this->ride(['estimated_fare' => 500, 'is_shareable' => 1]);
        $quoted = (float) ($this->matcher()->sharedEstimate($trip)['estimated_fare'] ?? 0);

        $this->assertLessThan(300.0, $quoted,
            'the 90% the admin set is what the passenger is quoted, not a floor from a removed setting');
    }

    public function test_when_a_waiting_passenger_cancels_the_other_can_match_again(): void
    {
        $running = $this->runningTrip();
        $joining = $this->waitingRequest();
        $this->matcher()->pair($running, $joining);

        $this->assertNotNull($running->fresh()->shared_ride_id);

        $joining->forceFill(['current_status' => 'cancelled'])->save();
        $this->matcher()->handleCancellation($joining->fresh());

        $this->assertNull($running->fresh()->shared_ride_id,
            'B never got in, so A goes back in the pool');
        $this->assertTrue((bool) $running->fresh()->is_shareable);
    }

    public function test_a_passenger_already_riding_keeps_the_shared_fare_when_the_other_cancels(): void
    {
        $running = $this->runningTrip();
        $joining = $this->waitingRequest();
        $this->matcher()->pair($running, $joining);

        $joining->forceFill(['current_status' => 'ongoing', 'ongoing_at' => now()])->save();
        $running->forceFill(['current_status' => 'cancelled'])->save();

        $this->matcher()->handleCancellation($running->fresh());

        $this->assertNotNull($joining->fresh()->shared_ride_id,
            'spec: B is already riding, keeps the shared fare and continues independently');
    }

    public function test_cancelling_an_ordinary_ride_does_nothing_shared(): void
    {
        $trip = $this->ride(['current_status' => 'cancelled']);

        $this->assertNull($this->matcher()->handleCancellation($trip));
    }

    public function test_a_customer_who_did_not_opt_in_is_never_matched(): void
    {
        $running = $this->runningTrip();
        $this->waitingRequest(['is_shareable' => 0]);

        $this->assertCount(0, $this->matcher()->candidatesFor($running),
            'a customer who did not agree to share must not be paired into someone elses ride');
    }

    public function test_a_driver_whose_own_passenger_did_not_opt_in_is_offered_nobody(): void
    {
        $running = $this->runningTrip();
        $running->forceFill(['is_shareable' => 0])->save();
        $this->waitingRequest();

        $this->assertCount(0, $this->matcher()->candidatesFor($running->fresh()),
            'the first passenger has to agree too');
    }

    public function test_pairing_tells_both_customers(): void
    {
        Event::fake([RideSharedWithAnotherCustomer::class]);

        $running = $this->runningTrip();
        $waiting = $this->waitingRequest();

        $this->matcher()->pair($running, $waiting);

        Event::assertDispatched(
            RideSharedWithAnotherCustomer::class,
            fn ($event) => $event->running->id === $running->id && $event->joining->id === $waiting->id,
        );
    }

    public function test_the_quoted_fare_is_locked_when_a_passenger_joins(): void
    {
        $fare = RideFare::whereNotNull('vehicle_category_id')->orderBy('id')->firstOrFail();
        $fare->forceFill([
            'shared_base_fare_discount_percent' => 50,
            'shared_fare_per_km_discount_percent' => 50,
        ])->save();

        $running = $this->runningTrip([
            'zone_id' => $fare->zone_id, 'vehicle_category_id' => $fare->vehicle_category_id, 'estimated_fare' => 400,
        ]);
        $waiting = $this->waitingRequest([
            'zone_id' => $fare->zone_id, 'vehicle_category_id' => $fare->vehicle_category_id, 'estimated_fare' => 200,
        ]);

        $this->matcher()->pair($running, $waiting);

        $this->assertSame(400.0, (float) $running->fresh()->estimated_fare,
            'spec case 3: A was quoted a shared fare at booking and it must not move because B joined');
        $this->assertSame(200.0, (float) $waiting->fresh()->estimated_fare);
    }

    public function test_a_shareable_booking_is_quoted_the_shared_fare_up_front(): void
    {
        $fare = RideFare::whereNotNull('vehicle_category_id')->orderBy('id')->firstOrFail();
        $fare->forceFill([
            'is_active' => 1,
            'base_fare' => 100, 'base_fare_per_km' => 100,
            'shared_base_fare_discount_percent' => 50,
            'shared_fare_per_km_discount_percent' => 50,
        ])->save();

        $matcher = $this->matcher();
        $trip = $this->ride([
            'zone_id' => $fare->zone_id,
            'vehicle_category_id' => $fare->vehicle_category_id,
            'estimated_fare' => 500,
            'is_shareable' => 1,
        ]);

        $this->assertSame(250.0, (float) ($matcher->sharedEstimate($trip)['estimated_fare'] ?? 0),
            'a 50% discount on both rates halves the quote the customer sees before booking');
    }

    public function test_an_unmatched_shared_ride_reverts_to_the_regular_fare(): void
    {
        Event::fake([SharedRideBecamePrivate::class]);

        $fare = RideFare::whereNotNull('vehicle_category_id')->orderBy('id')->firstOrFail();
        $fare->forceFill([
            'base_fare' => 100, 'base_fare_per_km' => 100,
            'shared_base_fare_discount_percent' => 50,
            'shared_fare_per_km_discount_percent' => 50,
        ])->save();

        $trip = $this->runningTrip([
            'zone_id' => $fare->zone_id,
            'vehicle_category_id' => $fare->vehicle_category_id,
            'estimated_fare' => 250,
            'regular_estimated_fare' => 500,
        ]);
        $trip->forceFill(['ongoing_at' => now()->subMinutes(120)])->save();

        $this->matcher()->revertToPrivate($trip->fresh());

        $reverted = $trip->fresh();

        $this->assertFalse((bool) $reverted->is_shareable, 'it is a private ride now');
        $this->assertSame(500.0, (float) $reverted->estimated_fare,
            'spec: no B after pickup means A pays the regular fare');

        Event::assertDispatched(
            SharedRideBecamePrivate::class,
            fn ($event) => $event->trip->id === $trip->id,
        );
    }

    public function test_a_shared_trip_is_charged_at_the_shared_rates(): void
    {
        $fare = RideFare::whereNotNull('vehicle_category_id')->orderBy('id')->firstOrFail();
        $fare->forceFill([
            'base_fare' => 100, 'base_fare_per_km' => 20,
            'shared_base_fare_discount_percent' => 25,
            'shared_fare_per_km_discount_percent' => 50,
            'shared_idle_fee_per_min' => 3,
        ])->save();

        $shared = $fare->sharedRateView();

        $this->assertSame(75.0, (float) $shared->base_fare, '25% off a 100 base fare');
        $this->assertSame(10.0, (float) $shared->base_fare_per_km, '50% off a 20 per-unit rate');
        $this->assertSame(3.0, (float) $shared->idle_fee_per_min, 'the shared idle fee replaces the regular one');
        $this->assertSame(100.0, (float) $fare->fresh()->base_fare, 'the stored regular fare must not move');
    }

    public function test_an_unshared_trip_keeps_the_regular_rates(): void
    {
        $fare = RideFare::whereNotNull('vehicle_category_id')->orderBy('id')->firstOrFail();
        $fare->forceFill(['shared_base_fare_discount_percent' => 0, 'shared_fare_per_km_discount_percent' => 0])->save();

        $shared = $fare->sharedRateView();

        $this->assertSame((float) $fare->base_fare, (float) $shared->base_fare,
            'a zero discount must leave the fare exactly where it was');
    }

    public function test_both_notification_messages_exist(): void
    {
        foreach ([
            'customer_ride_shared_with_another_customer',
            'customer_ride_joined_a_shared_ride',
        ] as $key) {
            $this->assertDatabaseHas('notification_messages', [
                'module_type' => 'ride-share',
                'key' => $key,
                'status' => 1,
            ]);
        }
    }

    public function test_declining_takes_that_ride_out_of_the_running(): void
    {
        $running = $this->runningTrip();
        $declined = $this->waitingRequest();
        $token = $this->driverToken(DeliveryMan::withoutGlobalScopes()->findOrFail($running->driver_id));

        $this->assertSame(
            $declined->id,
            $this->matcher()->offerTo($running)->first()['ride_request_id'],
        );

        $this->postJson('/api/v1/rideshare/rider/ride/decline-shared-ride', [
            'token' => $token,
            'ride_request_id' => $declined->id,
        ])->assertStatus(200);

        $this->assertDatabaseHas('ride_request_drivers', [
            'ride_request_id' => $declined->id,
            'driver_id' => $running->driver_id,
            'state' => RideRequestDriver::REJECTED,
        ]);

        $this->assertCount(0, $this->matcher()->candidatesFor($running->fresh()),
            'a declined ride must not come back on the next poll');
    }

    public function test_after_a_decline_the_next_compatible_ride_is_offered(): void
    {
        $running = $this->runningTrip();
        $declined = $this->waitingRequest();
        $replacement = $this->waitingRequest();

        $this->matcher()->offerTo($running);

        $this->assertTrue($this->matcher()->decline($running, $declined));

        $candidates = $this->matcher()->candidatesFor($running->fresh());

        $this->assertCount(1, $candidates, 'the search carries on after a decline');
        $this->assertSame($replacement->id, $candidates->first()['ride_request_id']);
    }

    public function test_a_declined_ride_is_not_resurrected_by_the_next_offer_call(): void
    {
        $running = $this->runningTrip();
        $declined = $this->waitingRequest();

        $this->matcher()->offerTo($running);
        $this->matcher()->decline($running, $declined);
        $this->matcher()->offerTo($running->fresh());

        $this->assertDatabaseHas('ride_request_drivers', [
            'ride_request_id' => $declined->id,
            'driver_id' => $running->driver_id,
            'state' => RideRequestDriver::REJECTED,
        ]);

        $this->assertDatabaseMissing('ride_request_drivers', [
            'ride_request_id' => $declined->id,
            'driver_id' => $running->driver_id,
            'state' => RideRequestDriver::OFFERED,
        ]);
    }

    public function test_a_declined_ride_cannot_then_be_accepted(): void
    {
        $running = $this->runningTrip();
        $declined = $this->waitingRequest();
        $token = $this->driverToken(DeliveryMan::withoutGlobalScopes()->findOrFail($running->driver_id));

        $this->matcher()->offerTo($running);
        $this->matcher()->decline($running, $declined);

        $this->postJson('/api/v1/rideshare/rider/ride/accept-shared-ride', [
            'token' => $token,
            'ride_request_id' => $declined->id,
        ])->assertStatus(403);

        $this->assertNull($declined->fresh()->shared_ride_id);
    }

    public function test_declining_without_an_offer_is_refused(): void
    {
        $running = $this->runningTrip();
        $waiting = $this->waitingRequest();
        $token = $this->driverToken(DeliveryMan::withoutGlobalScopes()->findOrFail($running->driver_id));

        $this->postJson('/api/v1/rideshare/rider/ride/decline-shared-ride', [
            'token' => $token,
            'ride_request_id' => $waiting->id,
        ])->assertStatus(403);
    }

    public function test_accepting_without_an_offer_is_refused(): void
    {
        $running = $this->runningTrip();
        $waiting = $this->waitingRequest();
        $token = $this->driverToken(DeliveryMan::withoutGlobalScopes()->findOrFail($running->driver_id));

        $this->postJson('/api/v1/rideshare/rider/ride/accept-shared-ride', [
            'token' => $token,
            'ride_request_id' => $waiting->id,
        ])->assertStatus(403);

        $this->assertNull($waiting->fresh()->shared_ride_id,
            'a driver must not pair a trip they were never offered');
    }

    public function test_an_offer_that_no_longer_matches_is_refused_at_accept(): void
    {
        $running = $this->runningTrip();
        $waiting = $this->waitingRequest();
        $token = $this->driverToken(DeliveryMan::withoutGlobalScopes()->findOrFail($running->driver_id));

        $this->matcher()->offerTo($running);

        $running->forceFill(['ongoing_at' => now()->subMinutes(120)])->save();

        $this->postJson('/api/v1/rideshare/rider/ride/accept-shared-ride', [
            'token' => $token,
            'ride_request_id' => $waiting->id,
        ])->assertStatus(403);

        $this->assertNull($waiting->fresh()->shared_ride_id,
            'the gates are re-checked at accept, not trusted from when the offer was made');
    }

    public function test_a_trip_cannot_be_paired_twice(): void
    {
        $running = $this->runningTrip();
        $first = $this->waitingRequest();
        $second = $this->waitingRequest();

        $this->assertTrue($this->matcher()->pair($running, $first));
        $this->assertFalse($this->matcher()->pair($running->fresh(), $second),
            'two is the ceiling the dispatch filter already enforces');
    }

    public function test_the_stop_sequence_orders_the_second_pickup_before_both_drop_offs(): void
    {
        $running = $this->runningTrip();
        $joining = $this->waitingRequest();

        $this->assertTrue($this->matcher()->pair($running, $joining));

        $stops = $this->matcher()->stopSequence($running->fresh());

        $this->assertCount(3, $stops, 'A is already aboard, so only B pickup and the two drop-offs remain');
        $this->assertSame(['pickup', 'destination', 'destination'], array_column($stops, 'type'));
        $this->assertSame($joining->id, $stops[0]['ride_request_id']);
        $this->assertSame([1, 2, 3], array_column($stops, 'sequence'));
    }

    public function test_a_private_trip_sequences_only_its_own_drop_off(): void
    {
        $running = $this->runningTrip();

        $stops = $this->matcher()->stopSequence($running);

        $this->assertCount(1, $stops);
        $this->assertSame('destination', $stops[0]['type']);
        $this->assertSame($running->id, $stops[0]['ride_request_id']);
    }

    public function test_a_completed_leg_drops_out_of_the_sequence(): void
    {
        $running = $this->runningTrip();
        $joining = $this->waitingRequest();

        $this->assertTrue($this->matcher()->pair($running, $joining));

        $joining->forceFill(['current_status' => COMPLETED, 'ongoing_at' => now()])->save();

        $stops = $this->matcher()->stopSequence($running->fresh());

        $this->assertCount(1, $stops);
        $this->assertSame($running->id, $stops[0]['ride_request_id']);
    }

    public function test_the_match_metrics_are_kept_for_the_admin(): void
    {
        $running = $this->runningTrip();
        $joining = $this->waitingRequest();

        $this->matcher()->offerTo($running);
        $this->assertTrue($this->matcher()->accept($running, $joining->fresh()));

        $metrics = $this->matcher()->matchMetrics($running->fresh());

        $this->assertNotNull($metrics);
        $this->assertGreaterThanOrEqual(60, $metrics->shared_overlap_percent);
        $this->assertNotNull($metrics->shared_additional_minutes);
        $this->assertSame('accepted', $metrics->state);
    }

    public function test_a_matching_trip_reports_its_status_and_passenger_count(): void
    {
        $running = $this->runningTrip();

        $this->assertSame('matching', $running->shared_ride_status);
        $this->assertSame(1, $running->passenger_count);

        $joining = $this->waitingRequest();
        $this->assertTrue($this->matcher()->pair($running, $joining));

        $running = $running->fresh();

        $this->assertSame('shared', $running->shared_ride_status);
        $this->assertSame(2, $running->passenger_count);
    }

    private function adminSession(): array
    {
        $moduleId = DB::table('modules')->where('module_type', 'ride-share')->orderBy('id')->value('id');
        $admin = Admin::find(1);

        return [$admin, [
            'current_module' => $moduleId,
            'login_remember_token' => $admin?->login_remember_token,
        ]];
    }

    public function test_the_admin_trip_list_marks_and_filters_shared_rides(): void
    {
        $running = $this->runningTrip();
        $joining = $this->waitingRequest();

        $this->matcher()->offerTo($running);
        $this->assertTrue($this->matcher()->accept($running, $joining->fresh()));

        [$admin, $session] = $this->adminSession();
        $this->assertNotNull($admin, 'admin id 1 must exist');

        $this->actingAs($admin, 'admin')->withSession($session)
            ->get(route('admin.ride-share.ride.index', ['type' => 'all', 'shared' => 'shared']))
            ->assertOk()
            ->assertSee((string) $running->id)
            ->assertSee('Shared Ride', false)
            ->assertSee('Shared rides only', false);

        $this->actingAs($admin, 'admin')->withSession($session)
            ->get(route('admin.ride-share.ride.index', ['type' => 'all', 'shared' => 'private']))
            ->assertOk()
            ->assertDontSee((string) $running->id);
    }

    public function test_the_admin_trip_list_shows_a_shared_ride_as_one_row(): void
    {
        $running = $this->runningTrip();
        $joining = $this->waitingRequest(['customer_id' => $this->anotherCustomer()->id]);

        $this->matcher()->offerTo($running);
        $this->assertTrue($this->matcher()->accept($running, $joining->fresh()));

        [$admin, $session] = $this->adminSession();

        $html = $this->actingAs($admin, 'admin')->withSession($session)
            ->get(route('admin.ride-share.ride.index', ['type' => 'all']))
            ->assertOk()
            ->getContent();

        $carrierLink = route('admin.ride-share.ride.show', $running->id);
        $joiningLink = route('admin.ride-share.ride.show', $joining->id);

        $this->assertStringContainsString('href="'.$carrierLink.'"', $html,
            'the carrier leg is the one row the pair gets');
        $this->assertStringNotContainsString('href="'.$joiningLink.'"', $html,
            'the joining leg has no row of its own, so neither its id cell nor its view button is drawn');

        $this->assertStringContainsString('2 Customer', $html,
            'the customer cell collapses both passengers behind one link');
        $this->assertStringContainsString((string) $joining->customer->email, $html,
            'the hover card names the second passenger');
    }

    public function test_the_admin_trip_list_adds_both_legs_up(): void
    {
        $running = $this->runningTrip();
        $joining = $this->waitingRequest(['customer_id' => $this->anotherCustomer()->id]);

        $this->matcher()->offerTo($running);
        $this->assertTrue($this->matcher()->accept($running, $joining->fresh()));

        $running->forceFill([
            'actual_fare' => 100, 'coupon_amount' => 5, 'delay_fee' => 1, 'idle_fee' => 2,
            'cancellation_fee' => 0, 'vat_tax' => 3, 'admin_commission' => 10,
            'paid_fare' => 100, 'payment_status' => PAID,
        ])->save();

        $joining->forceFill([
            'actual_fare' => 60, 'coupon_amount' => 2, 'delay_fee' => 0, 'idle_fee' => 1,
            'cancellation_fee' => 0, 'vat_tax' => 2, 'admin_commission' => 6,
            'paid_fare' => 0, 'payment_status' => UNPAID,
        ])->save();

        $row = RideRequest::with('sharedRides')->findOrFail($running->id);

        $this->assertSame(160.0, $row->sharedSum('actual_fare'), 'ride cost is the pair, not one leg');
        $this->assertSame(7.0, $row->sharedSum('coupon_amount'));
        $this->assertSame(3.0, $row->sharedSum('idle_fee'));
        $this->assertSame(5.0, $row->sharedSum('vat_tax'));
        $this->assertSame(16.0, $row->sharedSum('admin_commission'));
        $this->assertSame(100.0, $row->sharedSum('paid_fare'));
        $this->assertSame('partially_paid', $row->combined_payment_status,
            'one leg settled and one not is neither paid nor unpaid');
    }

    public function test_an_ordinary_ride_is_untouched_by_the_leg_totals(): void
    {
        $ride = $this->ride();
        $ride->forceFill(['actual_fare' => 42, 'payment_status' => UNPAID])->save();

        $fresh = RideRequest::findOrFail($ride->id);

        $this->assertSame(42.0, $fresh->sharedSum('actual_fare'), 'a single ride sums to itself');
        $this->assertSame(UNPAID, $fresh->combined_payment_status);
    }

    public function test_the_ledger_records_a_pairing_and_how_it_ended(): void
    {
        $running = $this->runningTrip();
        $joining = $this->waitingRequest(['customer_id' => $this->anotherCustomer()->id]);

        $this->matcher()->offerTo($running);
        $this->assertTrue($this->matcher()->accept($running, $joining->fresh()));

        $row = RideSharedPairing::forRide($running->id)->firstOrFail();

        $this->assertSame($running->id, (int) $row->carrier_ride_request_id);
        $this->assertSame($joining->id, (int) $row->joined_ride_request_id);
        $this->assertNull($row->ended_at, 'a live pairing is open');
        $this->assertGreaterThan(0, $row->overlap_percent, 'the score is kept with the pairing');

        $joining->fresh()->forceFill(['current_status' => CANCELLED, 'ongoing_at' => null])->save();
        $this->matcher()->handleCancellation($joining->fresh());

        $closed = $row->fresh();

        $this->assertNotNull($closed->ended_at);
        $this->assertSame('cancelled', $closed->ended_reason);
        $this->assertSame($joining->id, (int) $closed->ended_by_ride_request_id);
        $this->assertFalse($closed->ended_passenger_aboard, 'they called it off before boarding');
        $this->assertSame($joining->id, $closed->partnerOf($running->id));
    }

    public function test_the_ledger_keeps_both_pairings_when_a_ride_shares_twice(): void
    {
        $a = $this->runningTrip();
        $b = $this->waitingRequest(['customer_id' => $this->anotherCustomer()->id]);

        $this->matcher()->offerTo($a);
        $this->assertTrue($this->matcher()->accept($a, $b->fresh()));

        // A calls it off, B carries on alone
        $a->fresh()->forceFill(['current_status' => CANCELLED])->save();
        $this->matcher()->handleCancellation($a->fresh());

        // A settles up, which is what releases B from the pairing
        $a->fresh()->forceFill(['payment_status' => PAID])->save();
        $this->matcher()->settleTypeOnEnd($a->fresh());

        // B boards, which is what lets it look for a passenger of its own
        $b->fresh()->forceFill(['current_status' => ONGOING, 'ongoing_at' => now()])->save();

        // C joins B, so B is now the carrier of a second pairing
        $c = $this->waitingRequest(['customer_id' => $this->anotherCustomer()->id]);
        $c->fresh()->forceFill(['encoded_polyline' => $b->fresh()->encoded_polyline])->save();
        $this->matcher()->offerToCarriers($c->fresh());
        $this->assertTrue($this->matcher()->accept($b->fresh(), $c->fresh()));

        $history = RideSharedPairing::forRide($b->id)->get();

        $this->assertCount(2, $history, 'both pairings survive, which shared_ride_id cannot show');
        $this->assertSame($a->id, (int) $history[0]->carrier_ride_request_id);
        $this->assertSame('cancelled', $history[0]->ended_reason);
        $this->assertSame($b->id, (int) $history[1]->carrier_ride_request_id);
        $this->assertNull($history[1]->ended_at, 'the second pairing is still running');
    }

    public function test_an_ordinary_ride_writes_nothing_to_the_ledger(): void
    {
        $ride = $this->ride();

        $this->assertSame(0, RideSharedPairing::forRide($ride->id)->count());
    }

    public function test_a_partner_who_never_boarded_leaves_the_survivor_on_the_regular_fare(): void
    {
        [$a, $b] = $this->pairFor(quoted: 219.35, regular: 363.72);

        $a->fresh()->forceFill(['current_status' => CANCELLED, 'ongoing_at' => null])->save();
        $this->matcher()->handleCancellation($a->fresh());

        $this->assertNotNull($b->fresh()->regular_estimated_fare,
            'nothing was shared, so the quote is still revertible');

        $b->fresh()->forceFill(['current_status' => ONGOING, 'ongoing_at' => now()->subMinutes(120)])->save();
        $this->matcher()->revertToPrivate($b->fresh());

        $this->assertSame(363.72, (float) $b->fresh()->estimated_fare,
            'case 1: riding alone the whole way is charged at the regular fare');
    }

    public function test_a_partner_who_boarded_leaves_the_survivor_on_the_shared_fare(): void
    {
        [$a, $b] = $this->pairFor(quoted: 219.35, regular: 363.72);

        $b->fresh()->forceFill(['current_status' => ONGOING, 'ongoing_at' => now()->subMinutes(8)])->save();
        $a->fresh()->forceFill(['current_status' => CANCELLED, 'ongoing_at' => now()->subMinutes(5)])->save();
        $this->matcher()->handleCancellation($a->fresh());

        $this->assertNull($b->fresh()->regular_estimated_fare,
            'the ride was genuinely shared, so the discount is locked in');

        $this->matcher()->revertToPrivate($b->fresh());

        $this->assertSame(219.35, (float) $b->fresh()->estimated_fare,
            'case 2: the passenger left behind keeps the price they were quoted');
    }

    private function pairFor(float $quoted, float $regular): array
    {
        $a = $this->runningTrip();
        $b = $this->waitingRequest(['customer_id' => $this->anotherCustomer()->id]);

        $this->matcher()->offerTo($a);
        $this->assertTrue($this->matcher()->accept($a, $b->fresh()));

        $b->fresh()->forceFill([
            'estimated_fare' => $quoted,
            'regular_estimated_fare' => $regular,
            'actual_fare' => $quoted,
            'ongoing_at' => null,
            'current_status' => ACCEPTED,
        ])->save();

        return [$a, $b];
    }

    public function test_a_cancelled_passenger_is_driven_off_the_route(): void
    {
        // Without a fake both rebuilds reach the real provider and fail, so neither writes a line
        // and the assertion below ends up comparing the seeded polyline with itself.
        //
        // The answer is keyed on how many intermediate waypoints the request carries rather than on
        // call order: pairing and cancellation are not the only two route requests this test makes,
        // so a fixed sequence runs out and both rebuilds get the same line.
        Http::fake(function ($request) {
            $intermediates = count($request->data()['intermediates'] ?? []);

            return Http::response(['routes' => [[
                'distanceMeters' => 6000 + $intermediates * 3000,
                'duration' => '600s',
                'staticDuration' => '600s',
                'polyline' => ['encodedPolyline' => $this->corridor(23.70, 23.88 + $intermediates * 0.03)],
            ]]]);
        });

        $running = $this->runningTrip();
        $joining = $this->waitingRequest(['customer_id' => $this->anotherCustomer()->id]);

        $this->matcher()->offerTo($running);
        $this->assertTrue($this->matcher()->accept($running, $joining->fresh()));

        $merged = $running->fresh();
        $mergedLine = (string) $merged->encoded_polyline;
        $mergedVersion = (int) $merged->route_version;

        $joining->fresh()->forceFill(['current_status' => CANCELLED])->save();
        $this->matcher()->handleCancellation($joining->fresh());

        $after = $running->fresh();

        $this->assertNotSame($mergedLine, (string) $after->encoded_polyline,
            'the line still detoured through the stops of the passenger who called off');
        $this->assertGreaterThan($mergedVersion, (int) $after->route_version,
            'without a new version both apps keep drawing the cached merged line');

        $stops = $this->matcher()->stopSequence($after);

        $this->assertNotContains(
            $joining->id,
            array_map(fn (array $stop) => (int) $stop['ride_request_id'], $stops),
            'a cancelled leg has no stops left to drive to',
        );
    }

    public function test_the_rider_payload_bills_each_passenger_separately(): void
    {
        $running = $this->runningTrip();
        $joining = $this->waitingRequest(['customer_id' => $this->anotherCustomer()->id]);

        $this->matcher()->offerTo($running);
        $this->assertTrue($this->matcher()->accept($running, $joining->fresh()));

        $running->forceFill(['payment_method' => 'cash', 'payment_status' => UNPAID, 'actual_fare' => 100])->save();
        $joining->forceFill(['payment_method' => 'cash', 'payment_status' => UNPAID, 'actual_fare' => 60])->save();

        $payload = RideRiderResource::make(
            RideRequest::with(['sharedRides', 'customer'])->findOrFail($running->id)
        )->resolve();

        $methods = $payload['shared_ride']['payment_methods'];

        $this->assertCount(2, $methods,
            'two passengers both paying cash is two collections, not one');
        $this->assertEqualsCanonicalizing(
            [$running->id, $joining->id],
            array_map(fn ($entry) => (int) $entry['ride_request_id'], $methods),
            'each entry names the leg it belongs to',
        );

        foreach ($methods as $entry) {
            $this->assertSame('cash', $entry['payment_method']);
            $this->assertGreaterThan(0, $entry['due_amount'], 'an unpaid leg still owes its fare');
        }
    }

    public function test_the_admin_trip_detail_tabs_and_totals_both_passengers(): void
    {
        $running = $this->runningTrip();
        $joining = $this->waitingRequest(['customer_id' => $this->anotherCustomer()->id]);

        $this->matcher()->offerTo($running);
        $this->assertTrue($this->matcher()->accept($running, $joining->fresh()));

        $running->forceFill(['actual_fare' => 100, 'vat_tax' => 5, 'paid_fare' => 100, 'actual_distance' => 4])->save();
        $joining->forceFill(['actual_fare' => 60, 'vat_tax' => 3, 'paid_fare' => 60, 'actual_distance' => 2])->save();

        [$admin, $session] = $this->adminSession();

        $html = $this->actingAs($admin, 'admin')->withSession($session)
            ->get(route('admin.ride-share.ride.show', $running->id))
            ->assertOk()
            ->assertSee('Overview', false)
            ->assertSee('Customer A', false)
            ->assertSee('Customer B', false)
            ->getContent();

        $this->assertStringContainsString('passenger='.$joining->id, $html,
            'the joining passenger gets a tab of their own, as a link the server answers');
        $this->assertStringContainsString((string) $joining->customer->email, $html,
            'both passengers are listed in the customer card');

        $pane = $this->actingAs($admin, 'admin')->withSession($session)
            ->get(route('admin.ride-share.ride.show', $running->id).'?passenger='.$joining->id)
            ->assertOk()
            ->getContent();

        $this->assertStringNotContainsString('data-toggle="tab"', $pane,
            'the passenger tabs are links the server answers, not a client-side switcher');
        $this->assertStringContainsString(translate('Ride setup'), $pane,
            'a passenger tab keeps the ride setup panel');
        $this->assertStringNotContainsString((string) $running->customer->email, $pane,
            'a passenger tab shows only its own passenger');

        $carrier = RideRequest::with(['sharedRides.proDiscount'])->findOrFail($running->id);

        $this->assertSame(160.0, $carrier->fareFigures($carrier->legs())['ride_fare'],
            'the overview fare is the pair');
        $this->assertSame(8.0, $carrier->fareFigures($carrier->legs())['vat_tax']);
        $this->assertSame(100.0, $carrier->fareFigures()['ride_fare'],
            'a single passenger tab shows only that leg');
    }

    public function test_the_admin_detail_shows_the_shared_history_after_the_pairing_ends(): void
    {
        $running = $this->runningTrip();
        $joining = $this->waitingRequest(['customer_id' => $this->anotherCustomer()->id]);

        $this->matcher()->offerTo($running);
        $this->assertTrue($this->matcher()->accept($running, $joining->fresh()));

        $joining->fresh()->forceFill(['current_status' => ONGOING, 'ongoing_at' => now()->subMinutes(8)])->save();
        $joining->fresh()->forceFill(['current_status' => CANCELLED, 'actual_fare' => 0])->save();
        $this->matcher()->handleCancellation($joining->fresh());

        [$admin, $session] = $this->adminSession();

        $html = $this->actingAs($admin, 'admin')->withSession($session)
            ->get(route('admin.ride-share.ride.show', $running->id))
            ->assertOk()
            ->assertSee(translate('Shared history'), false)
            ->assertSee(translate('Riding alone now'), false)
            ->getContent();

        $this->assertStringContainsString('#'.$joining->id, $html,
            'the partner it shared with is still named after the pairing broke');
        $this->assertStringContainsString(translate('was aboard'), $html,
            'and how the pairing ended, which is what the fare rule turns on');
    }

    public function test_the_admin_trip_detail_shows_the_match_metrics(): void
    {
        $running = $this->runningTrip();
        $joining = $this->waitingRequest();

        $this->matcher()->offerTo($running);
        $this->assertTrue($this->matcher()->accept($running, $joining->fresh()));

        [$admin, $session] = $this->adminSession();

        $this->actingAs($admin, 'admin')->withSession($session)
            ->get(route('admin.ride-share.ride.show', $running->id))
            ->assertOk()
            ->assertSee('Match details', false)
            ->assertSee('Route overlap', false)
            ->assertSee('Additional travel time', false)
            ->assertDontSee('Rider decision', false);
    }

    public function test_completing_one_passenger_leaves_the_other_running(): void
    {
        $running = $this->runningTrip();
        $joining = $this->waitingRequest();

        $this->assertTrue($this->matcher()->pair($running, $joining));

        $joining->forceFill(['current_status' => COMPLETED, 'completed_at' => now()])->save();

        $this->assertSame(ONGOING, $running->fresh()->current_status);
        $this->assertSame($running->id, $running->fresh()->shared_ride_id);
        $this->assertNotNull($joining->fresh()->completed_at);
        $this->assertNull($running->fresh()->completed_at);
    }

    public function test_pairing_assigns_the_joined_leg_so_the_seat_cap_can_see_it(): void
    {
        $running = $this->runningTrip();
        $joining = $this->waitingRequest();

        $this->assertTrue($this->matcher()->pair($running, $joining));

        $joined = $joining->fresh();

        $this->assertSame(ACCEPTED, $joined->current_status,
            'a pending leg would let ordinary dispatch offer this driver a third passenger');
        $this->assertNotNull($joined->accepted_at);
        $this->assertSame($running->driver_id, $joined->driver_id);
    }

    public function test_a_cancelled_leg_does_not_stay_in_the_shared_group(): void
    {
        $running = $this->runningTrip();
        $joining = $this->waitingRequest();

        $this->assertTrue($this->matcher()->pair($running, $joining));

        $joining->forceFill(['current_status' => CANCELLED])->save();
        $this->matcher()->handleCancellation($joining->fresh());

        $this->assertNull($joining->fresh()->shared_ride_id,
            'a stale row keeps turning up as shared_with and inflates passenger_count');
        $this->assertNull($running->fresh()->shared_ride_id);
        $this->assertSame(1, $running->fresh()->passenger_count);
    }

    public function test_a_third_passenger_never_joins_through_a_stale_group_key(): void
    {
        $running = $this->runningTrip();
        $first = $this->waitingRequest();

        $this->assertTrue($this->matcher()->pair($running, $first));

        $first->forceFill(['current_status' => CANCELLED])->save();
        $this->matcher()->handleCancellation($first->fresh());

        $second = $this->waitingRequest();
        $this->assertTrue($this->matcher()->pair($running->fresh(), $second));

        $carrier = $running->fresh();

        $this->assertSame(2, $carrier->passenger_count);
        $this->assertSame($second->id, $carrier->shared_with?->id,
            'shared_with must be the live partner, never the cancelled one');
    }

    public function test_the_carrier_cancelling_leaves_the_other_leg_usable(): void
    {
        $running = $this->runningTrip();
        $joining = $this->waitingRequest();

        $this->assertTrue($this->matcher()->pair($running, $joining));

        $running->forceFill(['current_status' => CANCELLED])->save();
        $this->matcher()->handleCancellation($running->fresh());

        $this->assertSame($running->id, (int) $joining->fresh()->shared_ride_id,
            'case 4: the pair holds until the cancelled leg has settled its fare');

        $running->fresh()->forceFill(['payment_status' => PAID])->save();
        $this->matcher()->settleTypeOnEnd($running->fresh());

        $stranded = $joining->fresh();

        $this->assertNull($stranded->shared_ride_id);
        $this->assertSame(ACCEPTED, $stranded->current_status);
        $this->assertNotNull($stranded->driver_id, 'the driver can still collect them as a solo ride');
    }

    public function test_a_ride_running_the_other_way_down_the_same_road_is_offered(): void
    {
        $running = $this->runningTrip();

        $this->waitingRequest([
            'encoded_polyline' => $this->corridor(23.84, 23.78),
            'pickup_coordinates' => new Point(23.84, 90.40),
            'destination_coordinates' => new Point(23.78, 90.40),
        ]);

        $this->assertCount(1, $this->matcher()->candidatesFor($running),
            'direction is no longer a gate: matching is governed only by the shared ride settings');
    }

    public function test_a_candidate_for_a_different_vehicle_category_is_not_offered(): void
    {
        $running = $this->runningTrip();

        $other = RideFare::query()
            ->where('zone_id', $running->zone_id)
            ->where('vehicle_category_id', '!=', $running->vehicle_category_id)
            ->whereNotNull('vehicle_category_id')
            ->first();

        if ($other === null) {
            $this->markTestSkipped('this zone prices only one vehicle category');
        }

        $other->forceFill([
            'is_active' => 1,
            'shared_base_fare_discount_percent' => 20,
            'shared_fare_per_km_discount_percent' => 20,
        ])->save();

        $this->waitingRequest(['vehicle_category_id' => $other->vehicle_category_id]);

        $this->assertCount(0, $this->matcher()->candidatesFor($running),
            'a bike request must not be paired onto a car trip');
    }

    public function test_the_stop_sequence_puts_a_leg_in_stage_order_even_when_the_route_disagrees(): void
    {
        $running = $this->runningTrip();
        $joining = $this->waitingRequest([
            'pickup_coordinates' => new Point(23.83, 90.40),
            'destination_coordinates' => new Point(23.79, 90.40),
            'encoded_polyline' => $this->corridor(23.83, 23.79),
        ]);

        $joining->forceFill(['shared_ride_id' => $running->id, 'driver_id' => $running->driver_id])->save();
        $running->forceFill(['shared_ride_id' => $running->id])->save();

        $stops = $this->matcher()->stopSequence($running->fresh());

        $joiningStops = array_values(array_filter($stops, fn ($stop) => $stop['ride_request_id'] === $joining->id));

        $this->assertSame(['pickup', 'destination'], array_column($joiningStops, 'type'),
            'the drop-off sits earlier along the route than the pickup, so the order has to be corrected');
    }

    public function test_an_ordinary_dispatch_does_not_blank_a_stored_match_score(): void
    {
        $running = $this->runningTrip();
        $joining = $this->waitingRequest();

        $this->matcher()->offerTo($running);

        $stored = RideRequestDriver::query()
            ->where('ride_request_id', $joining->id)
            ->where('driver_id', $running->driver_id)
            ->firstOrFail();

        $this->assertNotNull($stored->shared_overlap_percent);

        app(RideRequestDriverService::class)->recordOffers([
            ['ride_request_id' => $joining->id, 'driver_id' => $running->driver_id],
        ]);

        $this->assertNotNull($stored->fresh()->shared_overlap_percent,
            'a re-dispatch must not wipe the metrics the admin screen reads');
    }

    public function test_a_floored_shared_quote_reverts_to_the_fare_that_was_booked(): void
    {
        Event::fake([SharedRideBecamePrivate::class]);

        $trip = $this->runningTrip([
            'estimated_fare' => 300,
            'regular_estimated_fare' => 500,
        ]);
        $trip->forceFill(['ongoing_at' => now()->subMinutes(120)])->save();

        $this->matcher()->revertToPrivate($trip->fresh());

        $this->assertSame(500.0, (float) $trip->fresh()->estimated_fare,
            'inverting the discount ratio would have produced 3000 for a quote clamped by the minimum fare');
    }

    public function test_a_pickup_time_in_the_future_keeps_the_window_open(): void
    {
        $running = $this->runningTrip();
        $this->waitingRequest();

        $running->forceFill(['ongoing_at' => now()->addHours(3)])->save();

        $this->assertCount(1, $this->matcher()->candidatesFor($running->fresh()),
            'a leg that has not started cannot have outrun its pickup wait, whatever the clock says');

        $running->forceFill(['ongoing_at' => now()->addSeconds(20)])->save();

        $this->assertCount(1, $this->matcher()->candidatesFor($running->fresh()),
            'a few seconds of clock skew must not close matching');
    }

    public function test_taking_a_second_passenger_does_not_restart_the_driving_clock(): void
    {
        $this->freezeTime();

        $running = $this->runningTrip();
        $joining = $this->waitingRequest();

        $track = app(\Modules\RideShare\Services\User\TimeTrackService::class)
            ->stampRideStarted($running->driver_id);
        $track->forceFill([
            'last_ride_started_at' => now()->subMinutes(40),
            'last_ride_completed_at' => now()->subMinutes(90),
            'total_idle' => 0,
        ])->save();

        $this->assertTrue($this->matcher()->pair($running, $joining));

        $after = $track->fresh();

        $this->assertSame(0, (int) $after->total_idle,
            'the driver has been driving for 40 minutes, not idle for 90');
        $this->assertSame(
            now()->subMinutes(40)->format('Y-m-d H:i'),
            \Carbon\Carbon::parse($after->last_ride_started_at)->format('Y-m-d H:i'),
            'resetting this to now() loses every minute the carrier leg has already been driven',
        );
    }

    public function test_finishing_one_leg_does_not_stop_the_clock_while_the_other_rides(): void
    {
        $running = $this->runningTrip();
        $joining = $this->waitingRequest();

        $this->assertTrue($this->matcher()->pair($running, $joining));

        $joining->fresh()->forceFill(['current_status' => ONGOING, 'ongoing_at' => now()])->save();

        $track = app(\Modules\RideShare\Services\User\TimeTrackService::class)
            ->stampRideStarted($running->driver_id);
        $track->forceFill(['last_ride_completed_at' => null])->save();

        $joining->fresh()->forceFill(['current_status' => COMPLETED, 'completed_at' => now()])->save();

        $this->assertNull($track->fresh()->last_ride_completed_at,
            'the driver is still carrying the other passenger, so the ride is not over');
    }

    public function test_the_estimate_carries_the_shared_quote_beside_the_regular_one(): void
    {
        $fare = RideFare::whereNotNull('vehicle_category_id')->orderBy('id')->firstOrFail();
        $fare->forceFill([
            'is_active' => 1,
            'base_fare' => 100,
            'base_fare_per_km' => 100,
            'shared_base_fare_discount_percent' => 50,
            'shared_fare_per_km_discount_percent' => 50,
        ])->save();

        $quote = $this->matcher()->sharedQuoteFor($fare->fresh(), 500.0, 1.0);

        $this->assertSame(250.0, $quote['shared_fare'],
            'the app needs both numbers on one object to render a saving');
        $this->assertSame(250.0, $quote['shared_discount_amount']);
    }

    public function test_a_category_with_no_shared_discount_reports_no_shared_quote(): void
    {
        $fare = RideFare::whereNotNull('vehicle_category_id')->orderBy('id')->firstOrFail();
        $fare->forceFill([
            'is_active' => 1,
            'shared_base_fare_discount_percent' => null,
            'shared_fare_per_km_discount_percent' => null,
        ])->save();

        $quote = $this->matcher()->sharedQuoteFor($fare->fresh(), 500.0, 1.0);

        $this->assertNull($quote['shared_fare'], 'null tells the app there is nothing to offer here');
        $this->assertNull($quote['shared_discount_amount']);
    }

    public function test_the_shared_quote_is_the_rate_card_discount_and_nothing_else(): void
    {
        $this->setting('shared_ride_minimum_fare', 300);

        $fare = RideFare::whereNotNull('vehicle_category_id')->orderBy('id')->firstOrFail();
        $fare->forceFill([
            'is_active' => 1,
            'base_fare' => 100,
            'base_fare_per_km' => 100,
            'shared_base_fare_discount_percent' => 90,
            'shared_fare_per_km_discount_percent' => 90,
        ])->save();

        $quote = $this->matcher()->sharedQuoteFor($fare->fresh(), 500.0, 1.0);

        $this->assertSame(50.0, $quote['shared_fare'],
            'the rate card alone decides the quote; the removed floor must not put it back to 300');
        $this->assertSame(450.0, $quote['shared_discount_amount']);
    }

    public function test_a_new_shareable_ride_is_pushed_to_a_matching_carrier(): void
    {
        Event::fake([SharedRideOfferedEvent::class]);

        $carrier = $this->runningTrip();
        $joining = $this->waitingRequest();

        $offers = $this->matcher()->offerToCarriers($joining);

        $this->assertCount(1, $offers, 'the driver already carrying a shareable passenger is the carrier');
        $this->assertSame($carrier->driver_id, $offers->first()['driver_id']);

        Event::assertDispatched(SharedRideOfferedEvent::class, function (SharedRideOfferedEvent $event) use ($carrier, $joining) {
            $this->assertSame($carrier->driver_id, $event->driverId);
            $this->assertSame("shared-ride-offer.{$carrier->driver_id}", $event->broadcastAs());

            $payload = $event->broadcastWith();

            $this->assertSame($joining->id, $payload['ride_request_id']);
            $this->assertArrayHasKey('overlap_percent', $payload);
            $this->assertArrayHasKey('additional_minutes', $payload);
            $this->assertArrayHasKey('payment_method', $payload);
            $this->assertSame($carrier->id, $payload['carrier_ride_request_id']);

            return true;
        });
    }

    public function test_the_pushed_offer_is_recorded_so_accept_still_works(): void
    {
        Event::fake([SharedRideOfferedEvent::class]);

        $carrier = $this->runningTrip();
        $joining = $this->waitingRequest();

        $this->matcher()->offerToCarriers($joining);

        $this->assertTrue($this->matcher()->accept($carrier, $joining->fresh()),
            'a socket-pushed offer must be as acceptable as a polled one');

        $stored = RideRequestDriver::query()
            ->where('ride_request_id', $joining->id)
            ->where('driver_id', $carrier->driver_id)
            ->firstOrFail();

        $this->assertNotNull($stored->shared_overlap_percent);
    }

    public function test_a_driver_who_declined_is_not_pushed_the_same_ride_again(): void
    {
        Event::fake([SharedRideOfferedEvent::class]);

        $carrier = $this->runningTrip();
        $joining = $this->waitingRequest();

        $this->matcher()->offerTo($carrier);
        $this->assertTrue($this->matcher()->decline($carrier, $joining->fresh()));

        $this->assertCount(0, $this->matcher()->offerToCarriers($joining->fresh()));
    }

    public function test_a_ride_nobody_can_carry_pushes_nothing(): void
    {
        Event::fake([SharedRideOfferedEvent::class]);

        $joining = $this->waitingRequest();

        $this->assertCount(0, $this->matcher()->offerToCarriers($joining));

        Event::assertNotDispatched(SharedRideOfferedEvent::class);
    }

    public function test_a_partner_cancellation_tells_the_remaining_passenger_and_the_driver(): void
    {
        Event::fake([RideStatusChanged::class]);

        $running = $this->runningTrip();
        $joining = $this->waitingRequest();

        $this->assertTrue($this->matcher()->pair($running, $joining));

        // this passenger boarded before calling it off, so the ride really was shared
        $joining->fresh()->forceFill(['current_status' => CANCELLED, 'ongoing_at' => now()->subMinutes(5)])->save();
        $this->matcher()->handleCancellation($joining->fresh());

        $keys = [];

        Event::assertDispatched(RideStatusChanged::class, function (RideStatusChanged $event) use (&$keys) {
            $keys[] = $event->messageKey.($event->toDriver ? ':driver' : ':customer');

            return true;
        });

        $this->assertContains('customer_shared_ride_partner_cancelled:customer', $keys,
            'the fare is held, so the passenger is told it is unchanged');
        $this->assertContains('driver_shared_ride_partner_cancelled:driver', $keys,
            'the driver has to know before setting off, the route just changed');
    }

    public function test_a_partner_who_never_boarded_warns_that_the_fare_may_revert(): void
    {
        Event::fake([RideStatusChanged::class]);

        $running = $this->runningTrip();
        $joining = $this->waitingRequest();

        $this->assertTrue($this->matcher()->pair($running, $joining));

        $joining->fresh()->forceFill(['current_status' => CANCELLED, 'ongoing_at' => null])->save();
        $this->matcher()->handleCancellation($joining->fresh());

        $keys = [];

        Event::assertDispatched(RideStatusChanged::class, function (RideStatusChanged $event) use (&$keys) {
            $keys[] = $event->messageKey;

            return true;
        });

        $this->assertContains('customer_shared_ride_partner_left_before_sharing', $keys,
            'promising an unchanged fare here would be untrue: it reverts if nobody else joins');
        $this->assertNotContains('customer_shared_ride_partner_cancelled', $keys);
    }

    public function test_every_shared_ride_message_the_apps_route_on_is_seeded(): void
    {
        $keys = [
            'customer_ride_shared_with_another_customer',
            'customer_ride_joined_a_shared_ride',
            'customer_shared_ride_became_private',
            'customer_shared_ride_partner_cancelled',
            'customer_shared_ride_partner_left_before_sharing',
            'driver_shared_ride_partner_cancelled',
            'customer_shared_ride_partner_picked_up',
            'customer_shared_ride_partner_dropped_off',
        ];

        foreach ($keys as $key) {
            $push = getNotification($key);

            $this->assertSame(1, (int) $push['status'], $key.' is not enabled');
            $this->assertSame($key, $push['action'],
                'the apps route every ride notification on data.action, so it must equal the key');
        }
    }

    public function test_each_stop_carries_its_remaining_distance_and_eta(): void
    {
        $running = $this->runningTrip();
        $joining = $this->waitingRequest();

        $this->assertTrue($this->matcher()->pair($running, $joining));

        $carrier = $running->fresh();
        $stops = $this->matcher()->stopSequence($carrier);
        $route = \Modules\RideShare\Lib\LiveTrack\Support\Polyline::decode($carrier->encoded_polyline);

        $annotated = $this->matcher()->annotateStops($stops, $route, 600.0);

        $this->assertCount(count($stops), $annotated);

        foreach ($annotated as $stop) {
            $this->assertArrayHasKey('distance_from_driver', $stop);
            $this->assertArrayHasKey('distance_from_driver_text', $stop);
            $this->assertArrayHasKey('eta_seconds', $stop);
        }

        $kilometres = array_column($annotated, 'distance_from_driver_km');
        $etas = array_column($annotated, 'eta_seconds');

        $sortedKm = $kilometres;
        sort($sortedKm);

        $this->assertSame($sortedKm, $kilometres,
            'the sequence is ordered along the route, so distance must not go backwards');
        $this->assertLessThanOrEqual(600, max($etas),
            'no stop can be further out than the whole route takes');
    }

    public function test_an_empty_route_annotates_without_dividing_by_zero(): void
    {
        $running = $this->runningTrip();
        $stops = $this->matcher()->stopSequence($running);

        $annotated = $this->matcher()->annotateStops($stops, [], 600.0);

        $this->assertSame(0, $annotated[0]['eta_seconds']);
        $this->assertSame(0.0, $annotated[0]['distance_from_driver_km']);
    }

    public function test_booking_treats_the_posted_fare_as_the_regular_one(): void
    {
        $fare = RideFare::whereNotNull('vehicle_category_id')->orderBy('id')->firstOrFail();
        $fare->forceFill([
            'is_active' => 1,
            'base_fare' => 100,
            'base_fare_per_km' => 100,
            'shared_base_fare_discount_percent' => 50,
            'shared_fare_per_km_discount_percent' => 50,
        ])->save();

        $trip = $this->ride([
            'zone_id' => $fare->zone_id,
            'vehicle_category_id' => $fare->vehicle_category_id,
            'estimated_fare' => 500,
            'is_shareable' => 1,
        ]);

        $quoted = $this->matcher()->sharedEstimate($trip)['estimated_fare'] ?? null;

        $this->assertSame(250.0, $quoted,
            'create multiplies whatever the client posted, so the client MUST post the regular fare. '
            .'Posting shared_fare back here would discount 500 -> 250 -> 125.');

        $trip->forceFill(['estimated_fare' => $quoted])->save();

        $this->assertSame(125.0, $this->matcher()->sharedEstimate($trip->fresh())['estimated_fare'] ?? null,
            'this is the double discount the contract exists to prevent, asserted so nobody calls it a bug in the maths');
    }

    public function test_the_shared_quote_prices_the_real_distance_not_one_kilometre(): void
    {
        $fare = RideFare::whereNotNull('vehicle_category_id')->orderBy('id')->firstOrFail();
        $fare->forceFill([
            'is_active' => 1,
            'base_fare' => 50,
            'base_fare_per_km' => 20,
            'shared_base_fare_discount_percent' => null,
            'shared_fare_per_km_discount_percent' => 50,
        ])->save();

        $units = app(\App\Services\System\DistanceService::class)->chargeable(10.0);
        $regular = 50 + 20 * $units;
        $trueShared = 50 + 10 * $units;

        $quote = $this->matcher()->sharedQuoteFor($fare->fresh(), (float) $regular, 10.0);

        $this->assertEqualsWithDelta($trueShared, $quote['shared_fare'], 0.01,
            'a ratio of the bare base fee and the per-km rate prices every ride as if it were 1 km; '
            .'on this ride that quoted 214.29 against a real shared fare of 150');
    }

    public function test_the_quote_matches_settlement_at_any_distance(): void
    {
        $fare = RideFare::whereNotNull('vehicle_category_id')->orderBy('id')->firstOrFail();
        $fare->forceFill([
            'is_active' => 1,
            'base_fare' => 50,
            'base_fare_per_km' => 20,
            'shared_base_fare_discount_percent' => 30,
            'shared_fare_per_km_discount_percent' => 60,
        ])->save();

        $fare = $fare->fresh();
        $shared = $fare->sharedRateView();
        $distances = app(\App\Services\System\DistanceService::class);

        foreach ([1.0, 5.0, 12.5, 40.0] as $km) {
            $units = $distances->chargeable($km);
            $regular = (float) $fare->base_fare + (float) $fare->base_fare_per_km * $units;
            $settled = (float) $shared->base_fare + (float) $shared->base_fare_per_km * $units;

            $quote = $this->matcher()->sharedQuoteFor($fare, $regular, $km);

            $this->assertEqualsWithDelta($settled, $quote['shared_fare'], 0.01,
                "the quote and the bill must agree at {$km} km");
        }
    }

    public function test_a_passenger_the_driver_has_already_driven_past_is_not_offered(): void
    {
        $running = $this->runningTrip();

        $this->driverLocation(
            DeliveryMan::withoutGlobalScopes()->findOrFail($running->driver_id),
            23.83,
            90.40,
        );

        $this->waitingRequest([
            'pickup_coordinates' => new Point(23.7650, 90.40),
            'destination_coordinates' => new Point(23.84, 90.40),
            'encoded_polyline' => $this->corridor(23.7650, 23.84),
        ]);

        $this->assertCount(0, $this->matcher()->candidatesFor($running->fresh()),
            'that pickup sits on the stretch already driven, so against the full polyline it scored '
            .'nought detour while really costing a turn around');
    }

    public function test_a_passenger_still_ahead_of_the_driver_is_offered(): void
    {
        $running = $this->runningTrip();

        $this->driverLocation(
            DeliveryMan::withoutGlobalScopes()->findOrFail($running->driver_id),
            23.7600,
            90.40,
        );

        $this->waitingRequest();

        $this->assertCount(1, $this->matcher()->candidatesFor($running->fresh()),
            'slicing the route must not refuse the ordinary case');
    }

    public function test_the_detour_is_counted_in_both_directions(): void
    {
        $running = $this->runningTrip();

        $this->driverLocation(
            DeliveryMan::withoutGlobalScopes()->findOrFail($running->driver_id),
            23.7500,
            90.40,
        );

        $this->waitingRequest([
            'pickup_coordinates' => new Point(23.78, 90.4130),
            'destination_coordinates' => new Point(23.85, 90.40),
            'encoded_polyline' => $this->corridor(),
        ]);

        $candidate = $this->matcher()->candidatesFor($running->fresh())->first();

        $this->assertNotNull($candidate, 'the pickup is inside the detour limit, so it must still match');
        $this->assertGreaterThan(0.5, $candidate['detour_km'], 'the fixture needs a detour worth doubling');
        $this->assertEqualsWithDelta($candidate['detour_km'] * 2, $candidate['additional_km'], 0.05,
            'the candidate rides the same corridor, so the only extra distance is leaving the road and rejoining it');
    }

    private function pairedWaitingAtPickup(int $arrivedSecondsAgo): array
    {
        Event::fake();
        Http::fake();
        $this->setting('shared_ride_max_pickup_wait_minutes', 1);

        $running = $this->runningTrip();
        $joining = $this->waitingRequest();
        $this->assertTrue($this->matcher()->pair($running, $joining));

        $joining->fresh()->forceFill(['driver_arrives_at' => now()->subSeconds($arrivedSecondsAgo)])->save();

        return [$running, $joining];
    }

    public function test_a_second_passenger_who_keeps_the_driver_waiting_is_cancelled(): void
    {
        [$running, $joining] = $this->pairedWaitingAtPickup(61);

        $this->assertSame(1, $this->matcher()->cancelOverduePickups());

        $joining = $joining->fresh();
        $this->assertSame(CANCELLED, $joining->current_status);
        $this->assertSame('system', $joining->cancelled_by, 'a system cancel charges nobody a fee');
        $this->assertSame('Waited too long at pickup', $joining->ride_cancellation_reason);
        $this->assertNull($joining->shared_ride_id);

        $running = $running->fresh();
        $this->assertSame(ONGOING, $running->current_status);
        $this->assertNull($running->shared_ride_id);
        $this->assertTrue($this->matcher()->canCarryAnother($running), 'A can take a new passenger');
    }

    public function test_a_second_passenger_still_inside_the_wait_is_left_alone(): void
    {
        [, $joining] = $this->pairedWaitingAtPickup(40);

        $this->assertSame(0, $this->matcher()->cancelOverduePickups());
        $this->assertSame(ACCEPTED, $joining->fresh()->current_status);
        $this->assertNotNull($joining->fresh()->shared_ride_id);
    }

    public function test_after_any_cancel_the_freed_carrier_is_offered_waiting_requests(): void
    {
        Event::fake();
        Http::fake();

        $running = $this->runningTrip();
        $joining = $this->waitingRequest();
        $this->matcher()->pair($running, $joining);
        $next = $this->waitingRequest();

        $joining->fresh()->forceFill(['current_status' => CANCELLED, 'cancelled_by' => 'customer'])->save();
        $this->matcher()->handleCancellation($joining->fresh());

        $this->assertDatabaseHas('ride_request_drivers', [
            'ride_request_id' => $next->id,
            'driver_id' => $running->driver_id,
            'state' => RideRequestDriver::OFFERED,
        ]);
    }
}
