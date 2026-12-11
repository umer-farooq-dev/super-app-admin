<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Rental\Support\RentalTripTypes;
use Tests\Concerns\BuildsRentalFixtures;
use Tests\TestCase;

/**
 * Fixes from the QA test-case audit (14 Oct): the customer trip API carries who cancelled, why and
 * the fare's method; a cancel needs one of the active reasons; a self-driven trip takes no driver;
 * search sorts and filters on the price the card shows, hides providers closed at the pickup time
 * and takes several transmissions, a minimum rating and both cooling options.
 */
class RentalQaFixesTest extends TestCase
{
    use BuildsRentalFixtures;
    use DatabaseTransactions;

    private User $user;

    private string $vendorToken;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildRentalFixtures();

        $this->user = User::forceCreate([
            'f_name' => 'Qa', 'l_name' => 'Fix', 'phone' => '+88019'.random_int(10000000, 99999999),
            'email' => 'qa-fix-'.Str::random(6).'@example.com', 'password' => bcrypt('secret'), 'status' => 1,
        ]);

        $this->vendorToken = Str::random(40);
        DB::table('vendors')->where('id', DB::table('stores')->where('id', $this->storeId)->value('vendor_id'))
            ->update(['auth_token' => $this->vendorToken, 'status' => 1]);
    }

    protected function tearDown(): void
    {
        RentalTripTypes::forget();
        parent::tearDown();
    }

    private function customerHeaders(): array
    {
        return ['Authorization' => 'Bearer test', 'moduleId' => (string) $this->moduleId, 'zoneId' => json_encode([$this->zoneId]), 'Accept' => 'application/json'];
    }

    private function vendorHeaders(): array
    {
        return ['Authorization' => 'Bearer '.$this->vendorToken, 'vendorType' => 'owner', 'storeId' => (string) $this->storeId,
            'moduleId' => (string) $this->moduleId, 'Accept' => 'application/json'];
    }

    private function trip(string $drivenBy = 'driver', string $status = 'pending'): int
    {
        $id = DB::table('trips')->insertGetId([
            'provider_id' => $this->storeId, 'zone_id' => $this->zoneId, 'module_id' => $this->moduleId,
            'user_id' => $this->user->id, 'is_guest' => 0, 'trip_amount' => 100, 'tax_amount' => 0,
            'trip_status' => $status, 'payment_status' => 'unpaid', 'payment_method' => 'cash_payment',
            'trip_type' => 'hourly', 'driven_by' => $drivenBy, 'quantity' => 1,
            'schedule_at' => now(), 'created_at' => now(), 'updated_at' => now(),
            'user_info' => json_encode(['contact_person_name' => 'Qa', 'contact_person_number' => '1', 'contact_person_email' => 'qa@x.y']),
            'pickup_location' => json_encode(['location_name' => 'Provider garage', 'lat' => (string) $this->lat, 'lng' => (string) $this->lng]),
        ]);
        DB::table('trip_details')->insert(['trip_id' => $id, 'vehicle_id' => $this->vehicleId, 'quantity' => 1, 'price' => 100,
            'tax_status' => 'excluded', 'tax_percentage' => 0, 'vehicle_details' => json_encode(['name' => 'Test sedan']),
            'created_at' => now(), 'updated_at' => now()]);

        return $id;
    }

    private function reason(string $type, string $text, int $status = 1): void
    {
        DB::table('trip_cancel_reasons')->insert(['reason' => $text, 'user_type' => $type, 'status' => $status, 'created_at' => now(), 'updated_at' => now()]);
    }

    public function test_a_customer_cancel_needs_an_active_customer_reason_and_the_trip_shows_it(): void
    {
        $trip = $this->trip();
        $this->reason('customer', 'Change of plans');
        $this->reason('customer', 'Found another car', 0);
        $this->reason('provider', 'Vehicle is unavailable');
        $cancel = fn (array $body) => $this->actingAs($this->user, 'api')
            ->putJson('/api/v1/rental/user/trip/cancel-trip', $body + ['trip_id' => $trip], $this->customerHeaders());

        $cancel([])->assertStatus(422);
        $cancel(['cancellation_reason' => 'Found another car'])->assertStatus(422);
        $cancel(['cancellation_reason' => 'Vehicle is unavailable'])->assertStatus(422);
        $this->assertSame('pending', DB::table('trips')->where('id', $trip)->value('trip_status'));

        $cancel(['cancellation_reason' => 'Change of plans', 'cancellation_note' => 'Plans moved'])->assertOk();

        $this->actingAs($this->user, 'api')
            ->getJson('/api/v1/rental/user/trip/get-trip-details?trip_id='.$trip, $this->customerHeaders())
            ->assertOk()
            ->assertJsonPath('content.trip_status', 'canceled')
            ->assertJsonPath('content.canceled_by', 'customer')
            ->assertJsonPath('content.cancellation_reason', 'Change of plans')
            ->assertJsonPath('content.cancellation_note', 'Plans moved')
            ->assertJsonPath('content.payment_method', 'cash_payment');
        $this->assertSame('user', DB::table('trips')->where('id', $trip)->value('canceled_by'), 'stored as the column allows');
    }

    public function test_a_translated_reason_is_accepted(): void
    {
        $this->reason('customer', 'Change of plans');
        DB::table('translations')->insert(['translationable_type' => \Modules\Rental\Entities\TripCancelReason::class,
            'translationable_id' => DB::table('trip_cancel_reasons')->where('reason', 'Change of plans')->value('id'),
            'locale' => 'bn', 'key' => 'reason', 'value' => 'পরিকল্পনা বদল']);
        $trip = $this->trip();

        $this->actingAs($this->user, 'api')->putJson('/api/v1/rental/user/trip/cancel-trip',
            ['trip_id' => $trip, 'cancellation_reason' => 'পরিকল্পনা বদল'], $this->customerHeaders())->assertOk();
    }

    public function test_a_vendor_deny_needs_an_active_provider_reason(): void
    {
        $trip = $this->trip();
        $this->reason('provider', 'Vehicle is unavailable');
        $status = fn (string $query) => $this->getJson('/api/v1/rental/vendor/trip/status?trip_id='.$trip.'&trip_status=canceled'.$query, $this->vendorHeaders());

        $status('')->assertStatus(422);
        $status('&cancellation_reason=anything')->assertStatus(422);
        $this->assertSame('pending', DB::table('trips')->where('id', $trip)->value('trip_status'));

        $status('&cancellation_reason='.urlencode('Vehicle is unavailable'))->assertOk();
        $this->assertSame('canceled', DB::table('trips')->where('id', $trip)->value('trip_status'));
    }

    public function test_a_self_driven_trip_takes_no_driver(): void
    {
        $trip = $this->trip('self', 'confirmed');
        $row = DB::table('trip_vehicle_details')->insertGetId(['trip_id' => $trip, 'vehicle_id' => $this->vehicleId, 'created_at' => now(), 'updated_at' => now()]);
        $driver = DB::table('vehicle_drivers')->insertGetId(['provider_id' => $this->storeId, 'first_name' => 'Dan', 'created_at' => now(), 'updated_at' => now()]);

        $this->putJson('/api/v1/rental/vendor/trip/assign-driver', ['trip_id' => $trip, 'driver_ids' => json_encode([$row => $driver])], $this->vendorHeaders())
            ->assertStatus(403);

        $this->actingAsRentalAdmin()->post(route('admin.rental.trip.assign.driver'), ['trip_id' => $trip, 'driver_ids' => [$row => $driver]])
            ->assertRedirect();
        $this->assertNull(DB::table('trip_vehicle_details')->where('id', $row)->value('vehicle_driver_id'));

        $this->actingAsRentalAdmin()->get(route('admin.rental.trip.details', $trip))->assertOk()
            ->assertDontSee('data-target="#assignDriverModal"', false);
    }

    /** A second vehicle: dearer before discount, cheaper after it, manual, no AC, lower rated. */
    private function secondVehicle(): int
    {
        $row = (array) DB::table('vehicles')->where('id', $this->vehicleId)->first();
        unset($row['id']);
        $id = DB::table('vehicles')->insertGetId(array_merge($row, [
            'name' => 'Second car', 'slug' => 'second-car-'.Str::random(4),
            'driver_discount_type' => 'amount', 'driver_discount' => 10,
            'transmission_type' => 'manual', 'air_condition' => 0, 'avg_rating' => 3,
        ]));
        DB::table('vehicles')->where('id', $this->vehicleId)->update(['transmission_type' => 'automatic', 'air_condition' => 1, 'avg_rating' => 4.6]);
        DB::table('vehicle_prices')->insert(['vehicle_id' => $id, 'driven_by' => 'driver', 'trip_type' => 'hourly', 'price' => 25, 'status' => 1,
            'created_at' => now(), 'updated_at' => now()]);
        DB::table('vehicle_identities')->insert(['vehicle_id' => $id, 'provider_id' => $this->storeId, 'vin_number' => 'VINC'.Str::random(4),
            'license_plate_number' => 'PLC', 'created_at' => now(), 'updated_at' => now()]);

        return $id;
    }

    /**
     * Another customer's open trip that holds `$quantity` of `$this->vehicleId` right now --
     * nobody has manually assigned it specific units (`trip_vehicle_details` stays empty), which
     * is how almost every real booking looks, so availability must be counted from this alone.
     */
    private function competingTrip(int $quantity, string $status = 'pending'): void
    {
        $otherUser = DB::table('users')->insertGetId([
            'f_name' => 'Other', 'l_name' => 'Customer', 'phone' => '+88018'.random_int(10000000, 99999999),
            'email' => 'other-'.Str::random(6).'@example.com', 'password' => bcrypt('secret'),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $tripId = DB::table('trips')->insertGetId([
            'provider_id' => $this->storeId, 'zone_id' => $this->zoneId, 'module_id' => $this->moduleId,
            'user_id' => $otherUser, 'is_guest' => 0, 'trip_amount' => 100, 'tax_amount' => 0,
            'trip_status' => $status, 'payment_status' => 'unpaid', 'payment_method' => 'cash_payment',
            'trip_type' => 'hourly', 'driven_by' => 'driver', 'quantity' => $quantity,
            'schedule_at' => now()->subHour(), 'estimated_trip_end_time' => now()->addHour(),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('trip_details')->insert(['trip_id' => $tripId, 'vehicle_id' => $this->vehicleId, 'quantity' => $quantity, 'price' => 100,
            'tax_status' => 'excluded', 'tax_percentage' => 0, 'vehicle_details' => json_encode(['name' => 'Test sedan']),
            'created_at' => now(), 'updated_at' => now()]);
    }

    public function test_search_hides_a_fully_booked_vehicle_instead_of_offering_a_dead_end(): void
    {
        $this->competingTrip(2); // both of the fixture vehicle's units

        $this->assertSame([], $this->search([]), 'excluded: it can never be added to cart at this time');
    }

    /** The single-vehicle details page -- the one a customer opens to hit "Rent This Car" --
     * must report the same real availability as the search card, not the old static unit count. */
    public function test_vehicle_details_also_reports_a_fully_booked_vehicle_as_unavailable(): void
    {
        $this->competingTrip(2);

        $response = $this->getJson('/api/v1/rental/vehicle/get-vehicle-details/'.$this->vehicleId, $this->customerHeaders())->assertOk();

        $this->assertSame(0, $response->json('content.total_vehicle_count'));
        $this->assertArrayNotHasKey('is_booked', $response->json('content'), 'the boolean flag is gone -- clients read total_vehicle_count');
    }

    public function test_add_to_cart_is_refused_once_another_trip_holds_every_unit(): void
    {
        $this->competingTrip(2);

        $this->actingAs($this->user, 'api')->postJson('/api/v1/rental/user/cart/add-to-cart', [
            'vehicle_id' => $this->vehicleId, 'quantity' => 1, 'driven_by' => 'driver', 'rental_type' => 'hourly', 'duration' => 2,
            'pickup_location' => ['lat' => $this->lat, 'lng' => $this->lng],
            'pickup_time' => now()->addMinutes(5)->format('Y-m-d H:i:s'),
        ], $this->customerHeaders())->assertStatus(403);
    }

    private function search(array $query): array
    {
        $response = $this->getJson('/api/v1/rental/vehicle/search?'.http_build_query($query + [
            'driven_by' => 'driver', 'trip_type' => 'hourly', 'offset' => 1, 'limit' => 50,
        ]), $this->customerHeaders())->assertOk();

        // Only the fixture provider's vehicles, in the order the API returned them: the dev database
        // these tests run against has other providers' vehicles in the same zone, and search is not
        // scoped by module.
        $own = DB::table('vehicles')->where('provider_id', $this->storeId)->pluck('id')->all();

        return collect($response->json('content.data') ?? $response->json('content.vehicles') ?? [])
            ->pluck('id')
            ->filter(fn ($id) => in_array($id, $own))
            ->values()
            ->all();
    }

    public function test_search_sorts_and_filters_on_the_discounted_price(): void
    {
        // First: $20 − 10% = $18. Second: $25 (a fixed-amount discount is per trip, not per unit).
        $second = $this->secondVehicle();

        $this->assertSame([$this->vehicleId, $second], $this->search(['sortby_price' => 'asc']));
        $this->assertSame([$second, $this->vehicleId], $this->search(['sortby_price' => 'desc']));
        $this->assertSame([$this->vehicleId], $this->search(['min_price' => 16, 'max_price' => 19]));
        $this->assertSame([], $this->search(['min_price' => 14, 'max_price' => 15.5]));
        $this->assertSame([$second], $this->search(['min_price' => 24, 'max_price' => 25]));
    }

    /** With no price sort or explicit top_rated request, search still defaults to best-rated first. */
    public function test_search_defaults_to_best_rated_first(): void
    {
        $second = $this->secondVehicle(); // created after $this->vehicleId, but rated lower (3 vs 4.6)

        $this->assertSame([$this->vehicleId, $second], $this->search([]));
    }

    public function test_search_filters_transmission_rating_and_cooling(): void
    {
        $second = $this->secondVehicle();

        $this->assertEqualsCanonicalizing([$this->vehicleId, $second], $this->search(['transmission_type' => 'automatic,manual']));
        $this->assertEqualsCanonicalizing([$this->vehicleId, $second], $this->search(['transmission_type' => ['automatic', 'manual']]));
        $this->assertSame([$second], $this->search(['transmission_type' => 'manual']));
        $this->assertSame([$this->vehicleId], $this->search(['rating' => 4]));
        $this->assertSame([], $this->search(['rating' => 5]));
        $this->assertEqualsCanonicalizing([$this->vehicleId, $second], $this->search(['air_condition' => 1, 'no_air_condition' => 1]));
        $this->assertSame([$second], $this->search(['no_air_condition' => 1]));
    }

    /**
     * Two requests booking the vehicle's last unit at once: both read "available" before either
     * commits, so an unlocked check can oversell it (19 Nov live report -- two parallel
     * trip-booking calls both returned 201 and held the same single unit).
     *
     * A real second HTTP request can't be timed into that exact window on demand, so this proves
     * the same failure mode a different way: the test's own transaction (open since setUp(), per
     * `DatabaseTransactions`) fixes its REPEATABLE READ snapshot at `buildRentalFixtures()`'s first
     * query, before this method even runs. A competing trip then committed on a genuinely separate
     * connection -- the way a second request's own connection truly would -- is invisible to a plain
     * SELECT reusing that stale snapshot, exactly like two overlapping transactions that both opened
     * before either wrote. Only a locking (FOR UPDATE) read sees it, which is the fix under test.
     */
    public function test_two_overlapping_bookings_do_not_oversell_the_vehicles_last_unit(): void
    {
        $pickup = now()->addMinutes(5);
        $this->actingAs($this->user, 'api')->postJson('/api/v1/rental/user/cart/add-to-cart', [
            'vehicle_id' => $this->vehicleId, 'quantity' => 2, 'driven_by' => 'driver', 'rental_type' => 'hourly', 'duration' => 2,
            'pickup_location' => ['lat' => $this->lat, 'lng' => $this->lng],
            'pickup_time' => $pickup->format('Y-m-d H:i:s'),
        ], $this->customerHeaders())->assertOk();

        config(['database.connections.race_probe' => config('database.connections.mysql')]);
        DB::purge('race_probe');
        $otherUser = DB::connection('race_probe')->table('users')->insertGetId([
            'f_name' => 'Other', 'l_name' => 'Customer', 'phone' => '+88018'.random_int(10000000, 99999999),
            'email' => 'other-'.Str::random(6).'@example.com', 'password' => bcrypt('secret'),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $otherTripId = DB::connection('race_probe')->table('trips')->insertGetId([
            'provider_id' => $this->storeId, 'zone_id' => $this->zoneId, 'module_id' => $this->moduleId,
            'user_id' => $otherUser, 'is_guest' => 0, 'trip_amount' => 100, 'tax_amount' => 0,
            'trip_status' => 'pending', 'payment_status' => 'unpaid', 'payment_method' => 'cash_payment',
            'trip_type' => 'hourly', 'driven_by' => 'driver', 'quantity' => 1,
            'schedule_at' => now(), 'estimated_trip_end_time' => now()->addHours(5),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::connection('race_probe')->table('trip_details')->insert([
            'trip_id' => $otherTripId, 'vehicle_id' => $this->vehicleId, 'quantity' => 1, 'price' => 100,
            'tax_status' => 'excluded', 'tax_percentage' => 0, 'vehicle_details' => json_encode(['name' => 'Test sedan']),
            'created_at' => now(), 'updated_at' => now(),
        ]);

        try {
            $response = $this->actingAs($this->user, 'api')->postJson('/api/v1/rental/user/trip/trip-booking', [
                'trip_amount' => 1, 'trip_type' => 'hourly', 'driven_by' => 'driver', 'provider_id' => $this->storeId, 'scheduled' => 0,
                'contact_person_name' => 'Qa', 'contact_person_number' => '+8801700000009', 'contact_person_email' => 'qa@example.com',
            ], $this->customerHeaders());

            $response->assertStatus(403);
            $this->assertSame(0, DB::table('trips')->where('user_id', $this->user->id)->count(),
                'nothing booked: only 1 of the vehicle\'s 2 units was actually still free once the other connection\'s trip is counted');
        } finally {
            DB::purge('race_probe');
        }
    }

    private function ongoingTrip(string $start, string $end): int
    {
        $id = DB::table('trips')->insertGetId([
            'provider_id' => $this->storeId, 'zone_id' => $this->zoneId, 'module_id' => $this->moduleId,
            'user_id' => $this->user->id, 'is_guest' => 0, 'trip_amount' => 100, 'tax_amount' => 0,
            'trip_status' => 'ongoing', 'payment_status' => 'unpaid', 'payment_method' => 'cash_payment',
            'trip_type' => 'hourly', 'driven_by' => 'driver', 'quantity' => 2,
            'schedule_at' => now()->modify($start), 'estimated_trip_end_time' => now()->modify($end),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('trip_details')->insert(['trip_id' => $id, 'vehicle_id' => $this->vehicleId, 'quantity' => 2, 'price' => 100,
            'tax_status' => 'excluded', 'tax_percentage' => 0, 'vehicle_details' => json_encode(['name' => 'Test sedan']),
            'created_at' => now(), 'updated_at' => now()]);

        return $id;
    }

    private function addOneAt(string $pickup)
    {
        return $this->actingAs($this->user, 'api')->postJson('/api/v1/rental/user/cart/add-to-cart', [
            'vehicle_id' => $this->vehicleId, 'quantity' => 1, 'driven_by' => 'driver', 'rental_type' => 'hourly', 'duration' => 1,
            'pickup_location' => ['lat' => $this->lat, 'lng' => $this->lng],
            'pickup_time' => now()->modify($pickup)->format('Y-m-d H:i:s'),
        ], $this->customerHeaders());
    }

    /** 19 Nov live report: an ongoing trip past its estimated end freed its unit while the car was still out. */
    public function test_an_overdue_ongoing_trip_holds_its_units_until_it_is_completed(): void
    {
        $trip = $this->ongoingTrip('-2 hours', '-1 hour'); // both units, not returned

        $this->assertSame([], $this->search([]), 'not offered now');
        $this->addOneAt('+5 minutes')->assertStatus(403);
        $this->addOneAt('+1 day')->assertStatus(403, 'no return time is known, so no later slot either');

        DB::table('trips')->where('id', $trip)->update(['trip_status' => 'completed']);

        $this->addOneAt('+5 minutes')->assertOk();
    }

    public function test_an_ongoing_trip_on_time_still_frees_its_units_after_its_estimated_end(): void
    {
        $this->ongoingTrip('-1 hour', '+1 hour');

        $this->addOneAt('+5 minutes')->assertStatus(403);
        $this->addOneAt('+3 hours')->assertOk();
    }

    public function test_search_hides_a_provider_closed_at_the_pickup_time(): void
    {
        $this->assertSame([$this->vehicleId], $this->search([]));

        // Open 09:00–17:00 only. (A past day keeps the scheduled-trip filter out of it.)
        DB::table('store_schedule')->where('store_id', $this->storeId)->update(['opening_time' => '09:00:00', 'closing_time' => '17:00:00']);
        $at = fn (string $time) => now()->subDays(2)->setTimeFromTimeString($time)->format('Y-m-d H:i:s');

        $this->assertSame([$this->vehicleId], $this->search(['date' => $at('10:00')]));
        $this->assertSame([], $this->search(['date' => $at('20:00')]));
    }
}
