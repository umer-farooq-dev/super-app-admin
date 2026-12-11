<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\Rental\Support\RentalTripTypes;
use Tests\Concerns\BuildsRentalFixtures;
use Tests\TestCase;

/**
 * Charges & self-driven plan, step 1: the provider's trip limits are enforced in the cart and at
 * booking, and the cart quote carries the charges a trip may add beyond its fare.
 */
class RentalTripChargesApiTest extends TestCase
{
    use BuildsRentalFixtures;
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildRentalFixtures();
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

    private function addToCart(array $payload)
    {
        return $this->postJson('/api/v1/rental/user/cart/add-to-cart', array_merge([
            'guest_id' => '9100002',
            'vehicle_id' => $this->vehicleId,
            'quantity' => 1,
            'pickup_location' => ['lat' => $this->lat, 'lng' => $this->lng, 'location_name' => 'Pickup'],
            'destination_location' => ['lat' => $this->lat, 'lng' => $this->lng, 'location_name' => 'Drop'],
            'pickup_time' => now()->addHour()->format('Y-m-d H:i:s'),
        ], $payload), $this->headers());
    }

    private function limits(array $values): void
    {
        DB::table('store_configs')->updateOrInsert(['store_id' => $this->storeId], $values + ['rental_trip_limits_status' => 1]);
    }

    public function test_a_trip_shorter_than_the_provider_rents_is_refused(): void
    {
        $this->limits(['rental_min_duration_hours' => 4, 'rental_max_duration_hours' => 48]);

        $this->addToCart(['driven_by' => 'driver', 'rental_type' => 'hourly', 'duration' => 2])
            ->assertStatus(403)
            ->assertSee('4');

        $this->addToCart(['driven_by' => 'driver', 'rental_type' => 'hourly', 'duration' => 5])->assertOk();
    }

    public function test_a_distance_trip_beyond_the_limit_is_refused(): void
    {
        $this->limits(['rental_min_distance' => 5, 'rental_max_distance' => 40]);

        $this->addToCart(['driven_by' => 'driver', 'rental_type' => 'one_way', 'distance' => 50, 'destination_time' => 2])->assertStatus(403);
        $this->addToCart(['driven_by' => 'driver', 'rental_type' => 'one_way', 'distance' => 30, 'destination_time' => 2])->assertOk();
    }

    public function test_limits_off_change_nothing(): void
    {
        $this->limits(['rental_trip_limits_status' => 0, 'rental_min_duration_hours' => 10]);

        $this->addToCart(['driven_by' => 'driver', 'rental_type' => 'hourly', 'duration' => 2])->assertOk();
    }

    public function test_the_cart_quote_carries_the_charges(): void
    {
        DB::table('vehicles')->where('id', $this->vehicleId)->update([
            'customer_bears_fuel_cost' => 1, 'customer_bears_toll_cost' => 0,
            'security_deposit_status' => 1, 'security_deposit' => 100,
            'extra_time_charge_status' => 1, 'extra_time_charge_unit' => 'hour', 'driver_extra_time_charge' => 12,
        ]);

        $charges = $this->addToCart(['driven_by' => 'driver', 'rental_type' => 'hourly', 'duration' => 2])
            ->assertOk()->json('content.charges');

        $this->assertSame('driver', $charges['driven_by']);
        $this->assertEqualsWithDelta(0.0, $charges['security_deposit'], 0.001, 'the deposit is for self-driven trips only');
        $this->assertEqualsWithDelta(12.0, $charges['lines'][0]['extra_time_charge'], 0.001);
        $this->assertSame('hour', $charges['lines'][0]['extra_time_unit']);
        $this->assertSame(1, $charges['lines'][0]['customer_bears_fuel_cost']);
        $this->assertNull($charges['trip_limits_message']);
    }

    public function test_booking_is_refused_when_the_trip_falls_outside_new_limits(): void
    {
        $this->addToCart(['driven_by' => 'driver', 'rental_type' => 'hourly', 'duration' => 2])->assertOk();
        $this->limits(['rental_min_duration_hours' => 4]);

        $this->postJson('/api/v1/rental/user/trip/trip-booking', [
            'guest_id' => '9100002', 'trip_amount' => 1, 'trip_type' => 'hourly', 'driven_by' => 'driver',
            'provider_id' => $this->storeId,
            'contact_person_name' => 'Guest', 'contact_person_number' => '+8801700000001', 'contact_person_email' => 'guest@example.com',
        ], $this->headers())->assertStatus(403)->assertSee('trip_limits');
    }
}
