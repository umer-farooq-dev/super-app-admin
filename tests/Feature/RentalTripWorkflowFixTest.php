<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\Vendor;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Rental\Entities\Trips;
use Modules\Rental\Services\Trip\TripService;
use Modules\Rental\Support\RentalTripTypes;
use Tests\Concerns\BuildsRentalFixtures;
use Tests\TestCase;

/**
 * Trip workflow fixes from the 14 Oct QA audit: status order (AP-057/061, VP-011/014), vehicle
 * assignment rules (AP-058, VP-013), panel cancel reasons and unit release (AP-064, VP-012),
 * paid → unpaid (AP-057), invoice (AP-062), fuel / toll row (AP-047), details cosmetics
 * (AP-046/049/050), "Rent type" (AP-067) and a temporarily closed provider (VP-015).
 */
class RentalTripWorkflowFixTest extends TestCase
{
    use BuildsRentalFixtures;
    use DatabaseTransactions;

    private User $user;

    private Vendor $vendor;

    private string $vendorToken;

    /** @var list<int> the fixture vehicle's units: A, B and a third, C */
    private array $units;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildRentalFixtures();

        DB::table('vehicle_identities')->insert([
            'vehicle_id' => $this->vehicleId, 'provider_id' => $this->storeId, 'vin_number' => 'VINC'.Str::random(4),
            'license_plate_number' => 'PLC', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->units = DB::table('vehicle_identities')->where('vehicle_id', $this->vehicleId)->orderBy('id')->pluck('id')->map(fn ($id) => (int) $id)->all();

        $this->user = User::forceCreate([
            'f_name' => 'Flow', 'l_name' => 'Fix', 'phone' => '+88017'.random_int(10000000, 99999999),
            'email' => 'flow-fix-'.Str::random(6).'@example.com', 'password' => bcrypt('secret'), 'status' => 1,
        ]);

        $this->vendor = Vendor::findOrFail(DB::table('stores')->where('id', $this->storeId)->value('vendor_id'));
        $this->vendorToken = Str::random(40);
        $this->vendor->forceFill(['login_remember_token' => Str::random(20), 'auth_token' => $this->vendorToken, 'status' => 1])->save();

        if (! DB::table('admins')->where('role_id', 1)->exists()) {
            \App\Models\Admin::forceCreate(['f_name' => 'Super', 'l_name' => 'Admin', 'email' => 'flow-'.Str::random(6).'@example.com',
                'password' => bcrypt('secret'), 'role_id' => 1]);
        }

        foreach ([['admin', 'Admin reason'], ['admin', 'Old admin reason', 0], ['provider', 'Provider reason'], ['customer', 'Customer reason']] as $row) {
            DB::table('trip_cancel_reasons')->insert(['reason' => $row[1], 'user_type' => $row[0], 'status' => $row[2] ?? 1, 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    protected function tearDown(): void
    {
        RentalTripTypes::forget();
        parent::tearDown();
    }

    private function vendorHeaders(): array
    {
        return ['Authorization' => 'Bearer '.$this->vendorToken, 'vendorType' => 'owner', 'storeId' => (string) $this->storeId,
            'moduleId' => (string) $this->moduleId, 'Accept' => 'application/json'];
    }

    private function asVendor(): self
    {
        return $this->actingAs($this->vendor, 'vendor')->withSession([
            'login_remember_token' => $this->vendor->login_remember_token,
            'vendor_store_id' => $this->storeId,
        ]);
    }

    /** A trip of the fixture vehicle, `$quantity` units, 10:00–12:00 tomorrow unless given. */
    private function trip(string $status = 'pending', int $quantity = 2, array $attributes = []): Trips
    {
        $start = $attributes['schedule_at'] ?? now()->addDay()->setTime(10, 0);
        $id = DB::table('trips')->insertGetId(array_merge([
            'provider_id' => $this->storeId, 'zone_id' => $this->zoneId, 'module_id' => $this->moduleId,
            'user_id' => $this->user->id, 'is_guest' => 0, 'trip_amount' => 100 * $quantity, 'tax_amount' => 0,
            'trip_status' => $status, 'payment_status' => 'unpaid', 'payment_method' => 'cash_payment',
            'trip_type' => 'hourly', 'driven_by' => 'driver', 'quantity' => $quantity, 'estimated_hours' => 2,
            'schedule_at' => $start, 'estimated_trip_end_time' => $start->copy()->addHours(2),
            'created_at' => now(), 'updated_at' => now(),
            'user_info' => json_encode(['contact_person_name' => 'Flow', 'contact_person_number' => '1', 'contact_person_email' => 'f@x.y']),
            'pickup_location' => json_encode(['location_name' => 'Garage', 'lat' => (string) $this->lat, 'lng' => (string) $this->lng]),
        ], array_diff_key($attributes, ['schedule_at' => 1])));
        DB::table('trip_details')->insert(['trip_id' => $id, 'vehicle_id' => $this->vehicleId, 'quantity' => $quantity,
            'price' => 100 * $quantity, 'calculated_price' => 100 * $quantity, 'original_price' => 100,
            'rental_type' => 'hourly', 'driven_by' => 'driver', 'tax_status' => 'excluded', 'tax_percentage' => 0,
            'vehicle_details' => json_encode(['name' => 'Test sedan', 'hourly_price' => 100]), 'created_at' => now(), 'updated_at' => now()]);

        return Trips::findOrFail($id);
    }

    private function detailId(Trips $trip): int
    {
        return (int) DB::table('trip_details')->where('trip_id', $trip->id)->value('id');
    }

    private function putUnits(Trips $trip, array $units): void
    {
        foreach ($units as $unit) {
            DB::table('trip_vehicle_details')->insert(['trip_id' => $trip->id, 'vehicle_id' => $this->vehicleId,
                'trip_details_id' => $this->detailId($trip), 'vehicle_identity_id' => $unit,
                'estimated_trip_end_time' => $trip->estimated_trip_end_time, 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    private function tripStatus(Trips $trip): string
    {
        return (string) DB::table('trips')->where('id', $trip->id)->value('trip_status');
    }

    // 1. Status order

    public function test_a_trip_moves_only_to_its_next_status(): void
    {
        $service = app(TripService::class);
        $pending = $this->trip('pending');

        $this->assertSame(['confirmed', 'canceled'], $service->nextStatuses($pending));
        foreach (['ongoing', 'completed'] as $skip) {
            $this->assertSame('trip_status', $service->statusChangeBlocked($pending, $skip)['code'] ?? null, "pending → {$skip}");
        }

        $confirmed = $this->trip('confirmed');
        $this->assertSame(['ongoing', 'canceled'], $service->nextStatuses($confirmed));
        $this->assertNotNull($service->statusChangeBlocked($confirmed, 'pending'));
        $this->assertNotNull($service->statusChangeBlocked($confirmed, 'completed'));

        $ongoing = $this->trip('ongoing');
        $this->assertSame(['completed', 'canceled'], $service->nextStatuses($ongoing));
        $this->assertNotNull($service->statusChangeBlocked($ongoing, 'confirmed'));

        $selfOngoing = $this->trip('ongoing', 1, ['driven_by' => 'self']);
        $this->assertSame(['completed'], $service->nextStatuses($selfOngoing));

        foreach (['canceled', 'completed'] as $closed) {
            $trip = $this->trip($closed);
            $this->assertSame([], $service->nextStatuses($trip));
            $this->assertNotNull($service->statusChangeBlocked($trip, $closed), "{$closed} → {$closed} is refused too");
        }
    }

    public function test_panels_and_vendor_api_refuse_steps_out_of_order(): void
    {
        $pending = $this->trip('pending');
        $this->actingAsRentalAdmin()->get(route('admin.rental.trip.status', ['id' => $pending->id, 'status' => 'ongoing']))->assertRedirect();
        $this->assertSame('pending', $this->tripStatus($pending));

        $ongoing = $this->trip('ongoing');
        $this->putUnits($ongoing, [$this->units[0], $this->units[1]]);
        $this->asVendor()->get(route('vendor.trip.status', ['id' => $ongoing->id, 'status' => 'pending']))->assertRedirect();
        $this->assertSame('ongoing', $this->tripStatus($ongoing));
        $this->assertSame(2, DB::table('trip_vehicle_details')->where('trip_id', $ongoing->id)->count(), 'units kept');

        $this->getJson('/api/v1/rental/vendor/trip/status?trip_id='.$ongoing->id.'&trip_status=confirmed', $this->vendorHeaders())
            ->assertForbidden();
        $this->assertSame('ongoing', $this->tripStatus($ongoing));

        // Re-cancelling keeps who canceled and why.
        $canceled = $this->trip('canceled', 2, ['canceled_by' => 'user', 'cancellation_reason' => 'Customer reason']);
        $this->actingAsRentalAdmin()->post(route('admin.rental.trip.status', ['id' => $canceled->id, 'status' => 'canceled']), ['cancellation_reason' => 'Admin reason'])->assertRedirect();
        $this->assertSame(['user', 'Customer reason'], [$canceled->fresh()->canceled_by, $canceled->fresh()->cancellation_reason]);
    }

    public function test_starting_a_trip_needs_every_booked_unit(): void
    {
        $trip = $this->trip('confirmed');
        $this->putUnits($trip, [$this->units[0]]);

        $this->actingAsRentalAdmin()->get(route('admin.rental.trip.status', ['id' => $trip->id, 'status' => 'ongoing']))->assertRedirect();
        $this->assertSame('confirmed', $this->tripStatus($trip));
        $this->getJson('/api/v1/rental/vendor/trip/status?trip_id='.$trip->id.'&trip_status=ongoing', $this->vendorHeaders())
            ->assertForbidden()->assertJsonPath('errors.0.code', 'vehicle');

        $this->putUnits($trip, [$this->units[1]]);
        $this->actingAsRentalAdmin()->get(route('admin.rental.trip.status', ['id' => $trip->id, 'status' => 'ongoing']))->assertRedirect();
        $this->assertSame('ongoing', $this->tripStatus($trip));
    }

    // 2. Vehicle assignment

    public function test_admin_assignment_needs_a_confirmed_trip_and_the_booked_quantity(): void
    {
        $assign = fn (Trips $trip, array $units) => $this->actingAsRentalAdmin()->post(route('admin.rental.trip.assign.vehicle'), [
            'trip_id' => $trip->id, 'vehicle_id' => $this->vehicleId, 'details_id' => $this->detailId($trip), 'vehicle_identity_ids' => $units,
        ])->assertRedirect();

        $pending = $this->trip('pending');
        $assign($pending, [$this->units[0], $this->units[1]]);
        $this->assertSame(0, DB::table('trip_vehicle_details')->where('trip_id', $pending->id)->count(), 'not on a pending trip');

        $trip = $this->trip('confirmed');
        $assign($trip, [$this->units[0]]);
        $this->assertSame(0, DB::table('trip_vehicle_details')->where('trip_id', $trip->id)->count(), 'fewer than the quantity');

        $otherVehicle = DB::table('vehicles')->insertGetId(['name' => 'Other', 'provider_id' => $this->storeId, 'zone_id' => $this->zoneId, 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $foreignUnit = DB::table('vehicle_identities')->insertGetId(['vehicle_id' => $otherVehicle, 'provider_id' => $this->storeId,
            'vin_number' => 'VINX', 'license_plate_number' => 'PLX', 'created_at' => now(), 'updated_at' => now()]);
        $assign($trip, [$this->units[0], $foreignUnit]);
        $this->assertSame(0, DB::table('trip_vehicle_details')->where('trip_id', $trip->id)->count(), 'a unit of another vehicle');

        $assign($trip, [$this->units[0], $this->units[1]]);
        $this->assertEqualsCanonicalizing([$this->units[0], $this->units[1]],
            DB::table('trip_vehicle_details')->where('trip_id', $trip->id)->pluck('vehicle_identity_id')->map(fn ($id) => (int) $id)->all());
    }

    public function test_a_unit_on_an_overlapping_open_trip_is_refused_and_left_out_of_the_list(): void
    {
        $busy = $this->trip('confirmed', 1);
        $this->putUnits($busy, [$this->units[0]]);

        $trip = $this->trip('confirmed', 2, ['schedule_at' => now()->addDay()->setTime(11, 0)]);
        $service = app(TripService::class);

        $this->assertSame([$this->units[0]], $service->busyIdentityIds($trip));
        $this->assertNotNull($service->vehicleAssignmentRefusal($trip, $this->vehicleId, $this->detailId($trip), [$this->units[0], $this->units[1]]));
        $this->assertNull($service->vehicleAssignmentRefusal($trip, $this->vehicleId, $this->detailId($trip), [$this->units[1], $this->units[2]]));

        // The assign modal still lists every unit, and marks the busy one "Already booked" (not selectable).
        $busyAttribute = fn (string $html) => html_entity_decode((string) (preg_match('/data-busy="([^"]*)"/', $html, $m) ? $m[1] : ''));
        foreach ([
            $this->asVendor()->get(route('vendor.trip.details', $trip->id))->assertOk()->getContent(),
            $this->actingAsRentalAdmin()->get(route('admin.rental.trip.details', $trip->id))->assertOk()->getContent(),
        ] as $html) {
            $this->assertStringContainsString('PLA', $html);
            $this->assertStringContainsString('PLB', $html);
            $this->assertSame([$this->units[0]], json_decode($busyAttribute($html), true));
            $this->assertStringContainsString('data-busy-label="Already booked"', $html);
        }

        // A trip later the same day, a canceled one and a released unit don't hold it.
        $later = $this->trip('confirmed', 1, ['schedule_at' => now()->addDay()->setTime(13, 0)]);
        $this->assertSame([], $service->busyIdentityIds($later));
        DB::table('trips')->where('id', $busy->id)->update(['trip_status' => 'canceled']);
        $this->assertSame([], $service->busyIdentityIds($trip));

        // Vendor web assigns the free pair.
        $this->asVendor()->post(route('vendor.trip.assign.vehicle'), ['trip_id' => $trip->id, 'vehicle_id' => $this->vehicleId,
            'details_id' => $this->detailId($trip), 'vehicle_identity_ids' => [$this->units[1], $this->units[2]]])->assertRedirect();
        $this->assertSame(2, DB::table('trip_vehicle_details')->where('trip_id', $trip->id)->count());
    }

    public function test_vendor_api_assignment_answers_403_with_the_reason(): void
    {
        $trip = $this->trip('confirmed');
        $put = fn (array $units) => $this->putJson('/api/v1/rental/vendor/trip/assign-vehicle', ['trip_id' => $trip->id,
            'vehicle_id' => $this->vehicleId, 'trip_details_id' => $this->detailId($trip), 'vehicle_identity_ids' => json_encode($units)], $this->vendorHeaders());

        $put([$this->units[0]])->assertForbidden()->assertJsonPath('errors.0.code', 'vehicle');
        $put([$this->units[0], $this->units[1]])->assertOk();
        $this->assertSame(2, DB::table('trip_vehicle_details')->where('trip_id', $trip->id)->count());

        $ongoing = $this->trip('ongoing');
        $this->putJson('/api/v1/rental/vendor/trip/assign-vehicle', ['trip_id' => $ongoing->id, 'vehicle_id' => $this->vehicleId,
            'trip_details_id' => $this->detailId($ongoing), 'vehicle_identity_ids' => json_encode([$this->units[2], $this->units[1]])], $this->vendorHeaders())
            ->assertForbidden();
    }

    // 3. Panel cancel rules and unit release

    public function test_admin_cancel_needs_an_active_admin_reason_and_releases_the_units(): void
    {
        $trip = $this->trip('confirmed');
        $this->putUnits($trip, [$this->units[0], $this->units[1]]);
        $cancel = fn (array $body) => $this->actingAsRentalAdmin()
            ->post(route('admin.rental.trip.status', ['id' => $trip->id, 'status' => 'canceled']), $body)->assertRedirect();

        $cancel([]);
        $cancel(['cancellation_reason' => 'Old admin reason']);
        $cancel(['cancellation_reason' => 'Provider reason']);
        $this->assertSame('confirmed', $this->tripStatus($trip));

        $cancel(['cancellation_reason' => 'Admin reason', 'cancellation_note' => 'No car']);
        $fresh = $trip->fresh();
        $this->assertSame(['canceled', 'admin', 'Admin reason'], [$fresh->trip_status, $fresh->canceled_by, $fresh->cancellation_reason]);
        $this->assertSame(0, DB::table('trip_vehicle_details')->where(['trip_id' => $trip->id, 'is_completed' => 0])->count(), 'units released');
    }

    public function test_vendor_web_cancel_needs_an_active_provider_reason(): void
    {
        $trip = $this->trip('confirmed');
        $this->putUnits($trip, [$this->units[0], $this->units[1]]);
        $cancel = fn (array $body) => $this->asVendor()->post(route('vendor.trip.status', ['id' => $trip->id, 'status' => 'canceled']), $body)->assertRedirect();

        $cancel(['cancellation_reason' => 'Admin reason']);
        $this->assertSame('confirmed', $this->tripStatus($trip));

        $cancel(['cancellation_reason' => 'Provider reason']);
        $this->assertSame('canceled', $this->tripStatus($trip));
        $this->assertSame(0, DB::table('trip_vehicle_details')->where(['trip_id' => $trip->id, 'is_completed' => 0])->count());
    }

    public function test_customer_and_vendor_api_cancels_release_the_units(): void
    {
        $byCustomer = $this->trip('confirmed');
        $this->putUnits($byCustomer, [$this->units[0], $this->units[1]]);
        app(TripService::class)->cancel($byCustomer->load('trip_details'), 'Customer reason');
        $this->assertSame(0, DB::table('trip_vehicle_details')->where(['trip_id' => $byCustomer->id, 'is_completed' => 0])->count());

        $byVendor = $this->trip('confirmed', 1);
        $this->putUnits($byVendor, [$this->units[2]]);
        $this->getJson('/api/v1/rental/vendor/trip/status?trip_id='.$byVendor->id.'&trip_status=canceled&cancellation_reason='.urlencode('Provider reason'), $this->vendorHeaders())
            ->assertOk();
        $this->assertSame(0, DB::table('trip_vehicle_details')->where(['trip_id' => $byVendor->id, 'is_completed' => 0])->count());
    }

    // 4. Paid → unpaid

    public function test_a_settled_completed_trip_can_not_go_back_to_unpaid(): void
    {
        $trip = $this->trip('completed', 1, ['payment_status' => 'paid']);
        DB::table('trip_transactions')->insert(['trip_id' => $trip->id, 'provider_id' => $this->storeId, 'zone_id' => $this->zoneId,
            'module_id' => $this->moduleId, 'trip_amount' => 100, 'store_amount' => 90, 'admin_commission' => 10, 'created_at' => now(), 'updated_at' => now()]);

        $this->actingAsRentalAdmin()->get(route('admin.rental.trip.payment.status', ['id' => $trip->id, 'status' => 'unpaid']))->assertRedirect();
        $this->asVendor()->get(route('vendor.trip.payment.status', ['id' => $trip->id, 'status' => 'unpaid']))->assertRedirect();
        $this->getJson('/api/v1/rental/vendor/trip/payment?trip_id='.$trip->id.'&payment_status=unpaid', $this->vendorHeaders())
            ->assertForbidden()->assertJsonPath('errors.0.code', 'payment_status');

        $this->assertSame('paid', DB::table('trips')->where('id', $trip->id)->value('payment_status'));
    }

    // 5. Invoice

    public function test_the_invoice_counts_each_line_once_and_carries_the_trip_facts(): void
    {
        $trip = $this->trip('completed', 3, ['additional_charge' => 7, 'ref_bonus_amount' => 4, 'payment_status' => 'paid']);

        $html = $this->actingAsRentalAdmin()->get(route('admin.rental.trip.generate-invoice', $trip->id))->assertOk()->getContent();
        $this->assertStringContainsString(\App\CentralLogics\Helpers::format_currency(300), $html);
        $this->assertStringNotContainsString(\App\CentralLogics\Helpers::format_currency(900), $html);
        $this->assertStringContainsString(\App\CentralLogics\Helpers::format_currency(100).'/Hr', $html, 'unit rate');
        foreach (['Rent type', 'Payment status', 'Payment method', 'Referral discount', \App\CentralLogics\Helpers::format_currency(7)] as $text) {
            $this->assertStringContainsString($text, $html);
        }

        $canceled = $this->trip('canceled', 1);
        $this->asVendor()->get(route('vendor.trip.generate-invoice', $canceled->id))->assertOk()->assertSee('Canceled');
    }

    // 6–8. Details pages

    public function test_details_show_fuel_and_toll_terms_rent_type_and_hide_zero_lines(): void
    {
        $trip = $this->trip('confirmed', 1, ['charges_snapshot' => json_encode(['lines' => [
            ['vehicle_id' => $this->vehicleId, 'customer_bears_fuel_cost' => 1, 'customer_bears_toll_cost' => 0],
        ]]), 'coupon_discount_amount' => 0, 'additional_charge' => 0]);

        $admin = $this->actingAsRentalAdmin()->get(route('admin.rental.trip.details', $trip->id))->assertOk()
            ->assertSee('Trip details')->assertDontSee('Trips details')
            ->assertSee('Rent type')->assertDontSee('Driven by')
            ->assertSee('Customer pays')->assertSee('Included')
            ->assertSee('01700000000')
            ->getContent();
        // The edit modal keeps its own (live-updated) coupon row; the summary drops the $0 one.
        $this->assertSame(1, substr_count($admin, 'Coupon discount'));
        // Hourly: no destination on the map.
        $this->assertStringContainsString('data-destination-location-lat=""', $admin);

        $this->asVendor()->get(route('vendor.trip.details', $trip->id))->assertOk()
            ->assertSee('Rent type')->assertSee('Customer pays')
            ->assertSee('data-destination-location-lat=""', false);

        $noSnapshot = $this->trip('confirmed', 1);
        $this->actingAsRentalAdmin()->get(route('admin.rental.trip.details', $noSnapshot->id))->assertOk()->assertDontSee('Customer pays');
    }

    public function test_details_dropdown_offers_next_steps_and_closed_trips_have_no_setup(): void
    {
        $pending = $this->trip('pending');
        $admin = $this->actingAsRentalAdmin()->get(route('admin.rental.trip.details', $pending->id))->assertOk()->getContent();
        $this->assertStringContainsString(route('admin.rental.trip.status', ['id' => $pending->id, 'status' => 'confirmed']), $admin);
        $this->assertStringNotContainsString(route('admin.rental.trip.status', ['id' => $pending->id, 'status' => 'ongoing']), $admin);

        $vendor = $this->asVendor()->get(route('vendor.trip.details', $pending->id))->assertOk()->getContent();
        $this->assertStringNotContainsString(route('vendor.trip.status', ['id' => $pending->id, 'status' => 'ongoing']), $vendor);

        $canceled = $this->trip('canceled');
        $this->actingAsRentalAdmin()->get(route('admin.rental.trip.details', $canceled->id))->assertOk()->assertDontSee('Trip setup');
        $this->asVendor()->get(route('vendor.trip.details', $canceled->id))->assertOk()->assertDontSee('Trip setup');
    }

    public function test_customer_card_shows_the_trip_count_and_one_way_trips_keep_the_route(): void
    {
        $this->trip('completed', 1);
        $trip = $this->trip('confirmed', 1, ['trip_type' => 'one_way',
            'destination_location' => json_encode(['location_name' => 'Airport', 'lat' => '23.85', 'lng' => '90.40'])]);

        $this->actingAsRentalAdmin()->get(route('admin.rental.trip.details', $trip->id))->assertOk()
            ->assertSee('<span class="font-bold">2</span>', false)
            ->assertSee('data-destination-location-lat="23.85"', false);
    }

    // 9. Temporarily closed provider

    public function test_booking_a_temporarily_closed_provider_says_so(): void
    {
        DB::table('stores')->where('id', $this->storeId)->update(['active' => 0]);
        $validate = new \ReflectionMethod(TripService::class, 'validateBooking');

        $result = $validate->invoke(app(TripService::class), ['provider_id' => $this->storeId, 'zone_ids' => [$this->zoneId]], now()->addHour(),
            (object) ['pickup_location' => ['lat' => $this->lat, 'lng' => $this->lng]]);

        $this->assertSame('provider_temporarily_closed', $result['code'] ?? null);
        $this->assertSame('This provider is temporarily closed', $result['message']);
    }
}
