<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Rental\Entities\Trips;
use Modules\Rental\Services\Trip\TripSettlementService;
use Modules\Rental\Support\RentalTripTypes;
use Tests\Concerns\BuildsRentalFixtures;
use Tests\TestCase;

/**
 * Charges plan, step 2: extra time, fuel and toll at completion (D5–D7, D10). An unpaid trip's
 * fare grows by them, and the fare can only be paid once the trip is completed.
 */
class RentalTripSettlementTest extends TestCase
{
    use BuildsRentalFixtures;
    use DatabaseTransactions;

    private const BACK = '2026-10-13 11:01:00';

    private string $token;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildRentalFixtures();

        $vendorId = (int) DB::table('stores')->where('id', $this->storeId)->value('vendor_id');
        $this->token = Str::random(40);
        DB::table('vendors')->where('id', $vendorId)->update(['auth_token' => $this->token, 'status' => 1]);

        // The commission transaction credits the super admin's wallet.
        if (! DB::table('admins')->where('role_id', 1)->exists()) {
            \App\Models\Admin::forceCreate(['f_name' => 'Super', 'l_name' => 'Admin', 'email' => 'settle-'.Str::random(6).'@example.com',
                'password' => bcrypt('secret'), 'role_id' => 1]);
        }
    }

    protected function tearDown(): void
    {
        RentalTripTypes::forget();
        parent::tearDown();
    }

    private function headers(): array
    {
        return ['Authorization' => 'Bearer '.$this->token, 'vendorType' => 'owner', 'storeId' => (string) $this->storeId,
            'moduleId' => (string) $this->moduleId, 'Accept' => 'application/json'];
    }

    /** A 2-hour trip that was due back an hour ago: $10 per started hour, customer bears fuel. */
    private function trip(string $paymentStatus, string $unit = 'hour', float $taxPercent = 5): Trips
    {
        $id = DB::table('trips')->insertGetId([
            'provider_id' => $this->storeId, 'zone_id' => $this->zoneId, 'module_id' => $this->moduleId,
            'trip_amount' => 100, 'tax_amount' => 0, 'trip_status' => 'ongoing', 'payment_status' => $paymentStatus,
            'payment_method' => $paymentStatus === 'paid' ? 'digital_payment' : 'cash_payment',
            'trip_type' => 'hourly', 'driven_by' => 'driver', 'quantity' => 1,
            'user_info' => json_encode(['contact_person_name' => 'Guest', 'contact_person_number' => '0100', 'contact_person_email' => 'g@example.com']),
            'pickup_location' => json_encode(['location_name' => 'A', 'lat' => '23.8', 'lng' => '90.4']), 'destination_location' => json_encode(['location_name' => 'B', 'lat' => '23.9', 'lng' => '90.5']),
            'schedule_at' => '2026-10-13 08:00:00', 'estimated_trip_end_time' => '2026-10-13 10:00:00',
            'charges_snapshot' => json_encode(['driven_by' => 'driver', 'lines' => [[
                'vehicle_id' => $this->vehicleId, 'quantity' => 1, 'security_deposit' => 0, 'extra_time_charge' => 10,
                'extra_time_unit' => $unit, 'customer_bears_fuel_cost' => 1, 'customer_bears_toll_cost' => 0,
            ]]]),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('trip_details')->insert(['trip_id' => $id, 'vehicle_id' => $this->vehicleId, 'quantity' => 1, 'price' => 100, 'vehicle_details' => json_encode(['name' => 'Test car']),
            'tax_status' => 'excluded', 'tax_percentage' => $taxPercent, 'created_at' => now(), 'updated_at' => now()]);

        return Trips::findOrFail($id);
    }

    public function test_late_return_rounds_up_to_the_unit_with_no_grace(): void
    {
        $preview = app(TripSettlementService::class)->preview($this->trip('unpaid'), ['returned_at' => self::BACK, 'fuel_cost' => 15, 'toll_cost' => 9]);

        $this->assertSame(61, $preview['late_minutes']);
        $this->assertEqualsWithDelta(20.0, $preview['extra_time_charge'], 0.001, '61 minutes is two started hours');
        $this->assertEqualsWithDelta(1.0, $preview['extra_time_tax'], 0.001);
        $this->assertEqualsWithDelta(15.0, $preview['fuel_cost'], 0.001);
        $this->assertEqualsWithDelta(0.0, $preview['toll_cost'], 0.001, 'toll is not on the customer for this vehicle');

        $perMinute = app(TripSettlementService::class)->preview($this->trip('unpaid', 'minute'), ['returned_at' => self::BACK]);
        $this->assertEqualsWithDelta(610.0, $perMinute['extra_time_charge'], 0.001);
    }

    public function test_an_unpaid_trip_grows_and_its_commission_skips_fuel(): void
    {
        $trip = $this->trip('unpaid');
        app(TripSettlementService::class)->settle($trip, ['returned_at' => self::BACK, 'fuel_cost' => 15]);
        $trip->refresh();

        $this->assertEqualsWithDelta(136.0, (float) $trip->trip_amount, 0.001, '100 + 20 + 1 tax + 15 fuel');
        $this->assertEqualsWithDelta(1.0, (float) $trip->tax_amount, 0.001);

        // Settling twice changes nothing.
        app(TripSettlementService::class)->settle($trip, ['returned_at' => self::BACK, 'fuel_cost' => 99]);
        $this->assertEqualsWithDelta(136.0, (float) $trip->fresh()->trip_amount, 0.001);

        DB::table('stores')->where('id', $this->storeId)->update(['comission' => 10, 'store_business_model' => 'commission']);
        $trip->update(['payment_status' => 'paid', 'trip_status' => 'completed']);
        app(\Modules\Rental\Services\Trip\TripService::class)->ensureTransaction($trip->fresh(['provider.vendor']));
        $row = DB::table('trip_transactions')->where('trip_id', $trip->id)->first();

        $this->assertEqualsWithDelta(12.0, (float) $row->admin_commission, 0.001, '10% of 120 fare, fuel left out');
        $this->assertEqualsWithDelta(15.0, (float) $row->pass_through_amount, 0.001);
        $this->assertEqualsWithDelta(124.0, (float) $row->store_amount, 0.001, '120 - 12 + 1 tax + 15 fuel');
    }

    public function test_the_fare_is_paid_only_after_the_trip_is_completed(): void
    {
        $trip = $this->trip('unpaid');

        $this->getJson('/api/v1/rental/vendor/trip/payment?trip_id='.$trip->id.'&payment_status=paid', $this->headers())
            ->assertStatus(403)->assertJsonFragment(['code' => 'trip_not_completed']);
        $this->assertSame('unpaid', $trip->fresh()->payment_status);

        $service = app(\Modules\Rental\Services\Trip\TripService::class);
        $this->assertFalse($service->fareIsPayable($trip));
        $trip->update(['trip_status' => 'completed']);
        $this->assertTrue($service->fareIsPayable($trip->fresh()));
    }

    public function test_the_vendor_app_previews_the_settlement(): void
    {
        $trip = $this->trip('unpaid');

        $content = $this->getJson('/api/v1/rental/vendor/trip/settlement-preview?trip_id='.$trip->id.'&fuel_cost=15&returned_at='.urlencode(self::BACK), $this->headers())
            ->assertOk()->json('content');

        $this->assertEqualsWithDelta(36.0, $content['extras_total'], 0.001);
        $this->assertArrayNotHasKey('balance_due', $content);
    }

    public function test_a_return_time_in_the_future_or_before_the_start_is_refused(): void
    {
        $trip = $this->trip('unpaid');
        $service = app(TripSettlementService::class);

        $this->assertNull($service->returnTimeRefusal($trip, self::BACK));
        $this->assertNull($service->returnTimeRefusal($trip, null), 'none sent = now');
        $this->assertSame('returned_at', $service->returnTimeRefusal($trip, now()->addDay()->toDateTimeString())['code'] ?? null);
        $this->assertSame('returned_at', $service->returnTimeRefusal($trip, '2026-10-13 07:59:00')['code'] ?? null, 'before the schedule');
        $this->assertSame('returned_at', $service->returnTimeRefusal($trip, 'not a time')['code'] ?? null);

        // Once the trip went ongoing, that is its start; the same minute is allowed (minute input).
        $trip->ongoing = '2026-10-13 09:00:30';
        $this->assertNotNull($service->returnTimeRefusal($trip, '2026-10-13 08:59:00'));
        $this->assertNull($service->returnTimeRefusal($trip, '2026-10-13 09:00:00'));
    }

    public function test_a_future_return_time_is_refused_by_the_vendor_app_and_the_panel(): void
    {
        $trip = $this->trip('unpaid');
        $future = urlencode(now()->addDay()->toDateTimeString());

        $this->getJson('/api/v1/rental/vendor/trip/settlement-preview?trip_id='.$trip->id.'&returned_at='.$future, $this->headers())
            ->assertForbidden()->assertJsonPath('errors.0.code', 'returned_at');

        // Completing with it is refused before anything is settled.
        $identity = DB::table('vehicle_identities')->where('vehicle_id', $this->vehicleId)->value('id');
        DB::table('trip_vehicle_details')->insert(['trip_id' => $trip->id, 'vehicle_id' => $this->vehicleId, 'vehicle_identity_id' => $identity,
            'created_at' => now(), 'updated_at' => now()]);
        $this->getJson('/api/v1/rental/vendor/trip/status?trip_id='.$trip->id.'&trip_status=completed&returned_at='.$future, $this->headers())
            ->assertForbidden()->assertJsonPath('errors.0.code', 'returned_at');
        $this->assertNull($trip->fresh()->settled_at);
        $this->assertSame('ongoing', $trip->fresh()->trip_status);

        $this->actingAsRentalAdmin()->getJson(route('admin.rental.trip.settlement-preview', $trip->id).'?returned_at='.$future)
            ->assertStatus(422)->assertJsonStructure(['message']);
    }

    public function test_trip_details_page_offers_completion_and_payment_after_it(): void
    {
        $admin = \App\Models\Admin::where('role_id', 1)->first();
        $trip = $this->trip('unpaid');

        $this->actingAsRentalAdmin($admin)->get(route('admin.rental.trip.details', $trip->id))
            ->assertOk()->assertSee('tripCompleteModal', false)->assertSee(route('admin.rental.trip.settlement-preview', $trip->id), false)
            ->assertDontSee(route('admin.rental.trip.payment.status', ['id' => $trip->id, 'status' => 'paid']), false);

        app(TripSettlementService::class)->settle($trip, ['returned_at' => self::BACK, 'fuel_cost' => 15]);
        $trip->update(['trip_status' => 'completed']);

        $this->actingAsRentalAdmin($admin)->get(route('admin.rental.trip.details', $trip->id))
            ->assertOk()->assertSee(route('admin.rental.trip.payment.status', ['id' => $trip->id, 'status' => 'paid']), false)
            ->assertSee('Fuel cost')->assertDontSee('id="tripCompleteModal"', false);
    }

    /** A guest trip the customer API can find. */
    private function guestTrip(string $status): Trips
    {
        $trip = $this->trip('unpaid');
        $trip->forceFill(['user_id' => '9100003', 'is_guest' => 1, 'trip_status' => $status])->save();

        return $trip->fresh();
    }

    private function customerHeaders(): array
    {
        return ['zoneId' => json_encode([$this->zoneId]), 'moduleId' => (string) $this->moduleId, 'Accept' => 'application/json'];
    }

    public function test_the_customer_pays_only_after_the_trip_ends(): void
    {
        $trip = $this->guestTrip('ongoing');

        $this->postJson('/api/v1/rental/user/trip/payment', ['guest_id' => '9100003', 'trip_id' => $trip->id, 'payment_method' => 'cash_payment'], $this->customerHeaders())
            ->assertStatus(403)->assertSee('You can pay after your trip ends');
    }

    public function test_rental_trips_take_no_offline_payment(): void
    {
        $trip = $this->guestTrip('completed');

        $this->postJson('/api/v1/rental/user/trip/payment', [
            'guest_id' => '9100003', 'trip_id' => $trip->id, 'payment_method' => 'offline_payment', 'method_id' => 1,
        ], $this->customerHeaders())->assertStatus(422);
    }
}
