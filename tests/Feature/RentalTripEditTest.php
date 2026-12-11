<?php

namespace Tests\Feature;

use App\Models\Admin;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Rental\Entities\Trips;
use Modules\Rental\Support\RentalTripTypes;
use Tests\Concerns\BuildsRentalFixtures;
use Tests\TestCase;

/**
 * Trip edit against the charges work: pending trips only (panel and vendor app), quantity fixed
 * once the deposit is paid, an unpaid deposit and the frozen charge terms follow the new quantity,
 * provider trip limits on a changed distance / duration, a self-driven pickup never moves, and a
 * decimal distance survives the panel's parsing.
 */
class RentalTripEditTest extends TestCase
{
    use BuildsRentalFixtures;
    use DatabaseTransactions;

    private Admin $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildRentalFixtures();
        DB::table('vehicles')->where('id', $this->vehicleId)->update(['security_deposit_status' => 1, 'security_deposit' => 100]);

        $this->admin = Admin::forceCreate([
            'f_name' => 'Edit', 'l_name' => 'Admin', 'email' => 'edit-'.Str::random(6).'@example.com',
            'password' => bcrypt('secret'), 'role_id' => 1, 'is_logged_in' => 1, 'login_remember_token' => Str::random(20),
        ]);
    }

    protected function tearDown(): void
    {
        RentalTripTypes::forget();
        parent::tearDown();
    }

    private function headers(): array
    {
        return ['moduleId' => (string) $this->moduleId, 'zoneId' => json_encode([$this->zoneId]), 'Accept' => 'application/json'];
    }

    /** A guest's driver-driven one-way trip of 10 km, booked through the API. */
    private function bookOneWay(): Trips
    {
        $this->postJson('/api/v1/rental/user/cart/add-to-cart', [
            'guest_id' => '9100031', 'vehicle_id' => $this->vehicleId, 'quantity' => 1,
            'driven_by' => 'driver', 'rental_type' => 'one_way', 'distance' => 10, 'destination_time' => 0.5,
            'pickup_location' => ['lat' => $this->lat, 'lng' => $this->lng, 'location_name' => 'Pickup'],
            'destination_location' => ['lat' => $this->lat, 'lng' => $this->lng, 'location_name' => 'Drop'],
            'pickup_time' => now()->addHour()->format('Y-m-d H:i:s'),
        ], $this->headers())->assertOk();

        $this->postJson('/api/v1/rental/user/trip/trip-booking', [
            'guest_id' => '9100031', 'trip_amount' => 1, 'trip_type' => 'one_way', 'driven_by' => 'driver',
            'provider_id' => $this->storeId,
            'contact_person_name' => 'Guest', 'contact_person_number' => '+8801700000031', 'contact_person_email' => 'g31@example.com',
        ], $this->headers())->assertCreated();

        return Trips::with('trip_details')->where('user_id', 9100031)->latest('id')->firstOrFail();
    }

    private function edit(Trips $trip, array $input, bool $save = true)
    {
        return $this->actingAs($this->admin, 'admin')
            ->withSession(['current_module' => $this->moduleId, 'login_remember_token' => $this->admin->login_remember_token])
            ->postJson(route('admin.rental.trip.get-calculation'), $input + [
                'trip_id' => $trip->id, 'vehicle_ids' => [$this->vehicleId], 'quantities' => [1], 'prices' => [20],
                'update' => $save ? 1 : 0,
            ]);
    }

    public function test_quantity_edit_moves_an_unpaid_deposit_and_the_charge_terms(): void
    {
        $trip = $this->bookOneWay();
        // Same vehicle, now with an unpaid deposit term frozen on the trip.
        $snapshot = $trip->charges_snapshot;
        $snapshot['lines'][0]['security_deposit'] = 100;
        $trip->forceFill(['charges_snapshot' => $snapshot])->save();
        DB::table('trip_deposits')->insert(['trip_id' => $trip->id, 'amount' => 100, 'status' => 'unpaid', 'created_at' => now(), 'updated_at' => now()]);

        $this->edit($trip, ['quantities' => [2], 'quantityUpdate' => $this->vehicleId])->assertOk()->assertJsonPath('status', 'updated');

        $trip->refresh();
        $this->assertSame(2, (int) $trip->quantity);
        $this->assertSame(2, $trip->charges_snapshot['lines'][0]['quantity']);
        $this->assertEqualsWithDelta(200.0, (float) DB::table('trip_deposits')->where('trip_id', $trip->id)->value('amount'), 0.001);
    }

    public function test_quantity_is_fixed_once_the_deposit_is_paid(): void
    {
        $trip = $this->bookOneWay();
        DB::table('trip_deposits')->insert(['trip_id' => $trip->id, 'amount' => 100, 'status' => 'paid', 'created_at' => now(), 'updated_at' => now()]);

        $this->edit($trip, ['quantities' => [2], 'quantityUpdate' => $this->vehicleId], false)
            ->assertStatus(400)->assertJsonPath('message', translate('messages.Vehicle quantity can not change after the security deposit is paid'));
        $this->assertSame(1, (int) $trip->fresh()->quantity);

        // Other edits still go through.
        $this->edit($trip, ['distance' => '12.5 km', 'update_distance' => 1])->assertOk();
        $this->assertEqualsWithDelta(12.5, (float) $trip->fresh()->distance, 0.001, 'the decimal point is kept');
    }

    public function test_a_changed_distance_must_stay_within_the_provider_limits(): void
    {
        $trip = $this->bookOneWay();
        DB::table('store_configs')->updateOrInsert(['store_id' => $this->storeId], ['rental_trip_limits_status' => 1, 'rental_max_distance' => 20]);

        $this->edit($trip, ['distance' => '35 km', 'update_distance' => 1])->assertStatus(400);
        $this->assertEqualsWithDelta(10.0, (float) $trip->fresh()->distance, 0.001);

        // A quantity-only edit isn't held to limits the provider set later.
        $this->edit($trip, ['quantities' => [2], 'quantityUpdate' => $this->vehicleId])->assertOk();
    }

    public function test_only_pending_trips_are_edited_and_a_self_driven_pickup_stays(): void
    {
        $trip = $this->bookOneWay();
        $trip->forceFill(['trip_status' => 'confirmed'])->save();
        $this->edit($trip, ['quantities' => [2], 'quantityUpdate' => $this->vehicleId])->assertStatus(400);

        $trip->forceFill(['trip_status' => 'pending', 'driven_by' => 'self'])->save();
        $this->edit($trip, ['pickup_location' => 'Elsewhere', 'pickup_lat' => $this->lat, 'pickup_lng' => $this->lng])->assertOk();
        $this->assertSame('Pickup', $trip->fresh()->pickup_location['location_name']);
    }

    public function test_the_vendor_app_edits_pending_trips_only(): void
    {
        $trip = $this->bookOneWay();
        $trip->forceFill(['trip_status' => 'ongoing'])->save();

        $vendorId = (int) DB::table('stores')->where('id', $this->storeId)->value('vendor_id');
        $token = Str::random(40);
        DB::table('vendors')->where('id', $vendorId)->update(['auth_token' => $token, 'status' => 1]);

        $this->putJson('/api/v1/rental/vendor/trip/edit-trip', ['trip_id' => $trip->id, 'distance' => 12], [
            'Authorization' => 'Bearer '.$token, 'vendorType' => 'owner', 'storeId' => (string) $this->storeId,
            'moduleId' => (string) $this->moduleId, 'Accept' => 'application/json',
        ])->assertStatus(403);
        $this->assertEqualsWithDelta(10.0, (float) $trip->fresh()->distance, 0.001);
    }

    /** 19 Nov report (trip 100623): a fare typed in Edit Trip snapped back, because the page posts update_distance as the text "false". */
    public function test_a_typed_fare_is_kept_when_the_page_posts_its_flags_as_text(): void
    {
        $trip = $this->bookOneWay();
        $asThePageSendsIt = ['prices' => [25], 'quantityUpdate' => 'false', 'update_distance' => 'false'];

        $this->edit($trip, $asThePageSendsIt + ['update' => 'false'], false)
            ->assertOk()->assertJsonPath('details.0.calculated_price', 25)->assertJsonPath('subTotal', 25);

        $this->edit($trip, $asThePageSendsIt)->assertOk()->assertJsonPath('status', 'updated');
        $this->assertEqualsWithDelta(25.0, (float) DB::table('trip_details')->where('trip_id', $trip->id)->value('calculated_price'), 0.001);
    }

    /** Another customer's pending trip holding one of the fixture vehicle's two units over $trip's window. */
    private function holdOtherUnit(Trips $trip): void
    {
        $other = DB::table('trips')->insertGetId([
            'provider_id' => $this->storeId, 'zone_id' => $this->zoneId, 'module_id' => $this->moduleId,
            'user_id' => 9100032, 'is_guest' => 1, 'trip_amount' => 100, 'tax_amount' => 0,
            'trip_status' => 'pending', 'payment_status' => 'unpaid', 'payment_method' => 'cash_payment',
            'trip_type' => 'hourly', 'driven_by' => 'driver', 'quantity' => 1,
            'schedule_at' => $trip->schedule_at, 'estimated_trip_end_time' => $trip->estimated_trip_end_time,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('trip_details')->insert(['trip_id' => $other, 'vehicle_id' => $this->vehicleId, 'quantity' => 1, 'price' => 100,
            'tax_status' => 'excluded', 'tax_percentage' => 0, 'vehicle_details' => json_encode(['name' => 'Test sedan']),
            'created_at' => now(), 'updated_at' => now()]);
    }

    private function vendorToken(): string
    {
        $token = Str::random(40);
        DB::table('vendors')->where('id', DB::table('stores')->where('id', $this->storeId)->value('vendor_id'))
            ->update(['auth_token' => $token, 'status' => 1]);

        return $token;
    }

    /** 19 Nov live report: an edit to quantity 2 saved while another trip held the vehicle's second unit. */
    public function test_an_admin_quantity_edit_is_refused_when_the_units_are_not_free(): void
    {
        $trip = $this->bookOneWay();
        $this->holdOtherUnit($trip);

        $this->edit($trip, ['quantities' => [2], 'quantityUpdate' => $this->vehicleId])
            ->assertStatus(400)->assertJsonPath('message', 'Test sedan: '.translate('messages.Max vehicle available quantity is').' 1');
        $this->assertSame(1, (int) $trip->fresh()->quantity);
        $this->assertSame(1, (int) DB::table('trip_details')->where('trip_id', $trip->id)->value('quantity'));

        // An edit that adds no unit and keeps the window still goes through.
        $this->edit($trip, ['prices' => [25]])->assertOk();
    }

    public function test_the_vendor_panel_quantity_edit_is_refused_when_the_units_are_not_free(): void
    {
        $trip = $this->bookOneWay();
        $this->holdOtherUnit($trip);
        $vendor = \App\Models\Vendor::find(DB::table('stores')->where('id', $this->storeId)->value('vendor_id'));
        $vendor->forceFill(['login_remember_token' => Str::random(20), 'status' => 1])->save();

        $this->actingAs($vendor, 'vendor')
            ->withSession(['login_remember_token' => $vendor->login_remember_token, 'vendor_store_id' => $this->storeId])
            ->postJson(route('vendor.trip.get-calculation'), [
                'trip_id' => $trip->id, 'vehicle_ids' => [$this->vehicleId], 'quantities' => [2], 'prices' => [20],
                'quantityUpdate' => $this->vehicleId, 'update' => 1,
            ])->assertStatus(400);

        $this->assertSame(1, (int) $trip->fresh()->quantity);
    }

    public function test_the_vendor_app_quantity_edit_is_refused_when_the_units_are_not_free(): void
    {
        $trip = $this->bookOneWay();
        $this->holdOtherUnit($trip);

        $this->putJson('/api/v1/rental/vendor/trip/edit-trip', [
            'trip_id' => $trip->id, 'vehicle_quantities' => json_encode([$this->vehicleId => 2]),
        ], [
            'Authorization' => 'Bearer '.$this->vendorToken(), 'vendorType' => 'owner', 'storeId' => (string) $this->storeId,
            'moduleId' => (string) $this->moduleId, 'Accept' => 'application/json',
        ])->assertStatus(403);

        $this->assertSame(1, (int) $trip->fresh()->quantity);
    }

    public function test_moving_a_trip_onto_a_full_window_is_refused_and_onto_a_free_one_is_not(): void
    {
        $trip = $this->bookOneWay();
        $later = now()->addDay()->setTime(10, 0);
        // Both units are taken tomorrow 10:00, none now.
        $this->holdOtherUnit(new Trips(['schedule_at' => $later, 'estimated_trip_end_time' => $later->copy()->addHours(3)]));
        $this->holdOtherUnit(new Trips(['schedule_at' => $later, 'estimated_trip_end_time' => $later->copy()->addHours(3)]));

        $this->edit($trip, ['schedule_at' => $later->format('Y-m-d H:i:s'), 'scheduled' => 1])->assertStatus(400);
        $this->edit($trip, ['schedule_at' => now()->addDays(2)->format('Y-m-d H:i:s'), 'scheduled' => 1])->assertOk();
    }

    public function test_the_vendor_app_edits_a_self_driven_trip_whatever_the_provider_location(): void
    {
        // A self-driven trip starts at the provider's location, which may sit outside its pickup zones.
        $trip = $this->bookOneWay();
        $trip->forceFill(['driven_by' => 'self', 'pickup_location' => ['location_name' => 'Provider', 'lat' => '0.0001', 'lng' => '0.0001']])->save();

        $vendorId = (int) DB::table('stores')->where('id', $this->storeId)->value('vendor_id');
        $token = Str::random(40);
        DB::table('vendors')->where('id', $vendorId)->update(['auth_token' => $token, 'status' => 1]);

        $response = $this->putJson('/api/v1/rental/vendor/trip/edit-trip', ['trip_id' => $trip->id, 'distance' => 12], [
            'Authorization' => 'Bearer '.$token, 'vendorType' => 'owner', 'storeId' => (string) $this->storeId,
            'moduleId' => (string) $this->moduleId, 'Accept' => 'application/json',
        ]);

        $this->assertNotSame('coordinates', $response->json('errors.0.code'), (string) $response->getContent());
        $response->assertOk();
        $this->assertSame('Provider', $trip->fresh()->pickup_location['location_name']);
    }
}
