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
 * A self-driven fare whose own discount exactly cancels it (net 0) broke two separate ways:
 * `get-tax` threw a real `DivisionByZeroError` whenever the TaxModule addon is published (it
 * allocates any further discount proportionally across cart lines by each line's share of the
 * post-discount total -- when every line's own discount already brought it to 0, that total is 0
 * too, and dividing by it crashes regardless of whether a store-wide discount exists at all); and
 * separately, `update-user-data` silently reset the draft's flow to driver-driven whenever a
 * current-build client resent `rental_type` without resending `driven_by` -- a signal meant for
 * genuinely legacy clients that predate the self/driver split, not for a current client confirming
 * trip details on a draft that already knows its own flow.
 */
class RentalZeroNetCheckoutTest extends TestCase
{
    use BuildsRentalFixtures;
    use DatabaseTransactions;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildRentalFixtures();

        $this->user = User::forceCreate([
            'f_name' => 'Zero', 'l_name' => 'Net', 'phone' => '+88016'.random_int(10000000, 99999999),
            'email' => 'zero-net-'.Str::random(6).'@example.com', 'password' => bcrypt('secret'), 'status' => 1,
        ]);

        DB::table('business_settings')->updateOrInsert(['key' => 'rental_self_driven'],
            ['value' => json_encode(['status' => 1, 'types' => ['hourly']])]);
        \App\CentralLogics\Helpers::clearBusinessSettingsCache();
        DB::table('store_configs')->updateOrInsert(['store_id' => $this->storeId], [
            'rental_self_driven_status' => 1, 'rental_self_driven_types' => json_encode(['hourly']),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        RentalTripTypes::forget();

        DB::table('vehicles')->where('id', $this->vehicleId)->update([
            'self_driven_status' => 1, 'hourly_price' => 80,
            'self_discount_type' => 'amount', 'self_discount' => 80,
            'driver_discount_type' => 'amount', 'driver_discount' => 0,
        ]);
        DB::table('vehicle_prices')->updateOrInsert(
            ['vehicle_id' => $this->vehicleId, 'driven_by' => 'self', 'trip_type' => 'hourly'],
            ['price' => 80, 'status' => 1, 'created_at' => now(), 'updated_at' => now()]
        );
    }

    protected function tearDown(): void
    {
        RentalTripTypes::forget();
        parent::tearDown();
    }

    private function headers(): array
    {
        return ['Authorization' => 'Bearer test', 'moduleId' => (string) $this->moduleId, 'zoneId' => json_encode([$this->zoneId]), 'Accept' => 'application/json'];
    }

    private function addToCart()
    {
        return $this->actingAs($this->user, 'api')->postJson('/api/v1/rental/user/cart/add-to-cart', [
            'vehicle_id' => $this->vehicleId, 'quantity' => 1, 'driven_by' => 'self', 'rental_type' => 'hourly', 'duration' => 1,
            'pickup_location' => ['lat' => $this->lat, 'lng' => $this->lng],
            'pickup_time' => now()->addHour()->format('Y-m-d H:i:s'),
        ], $this->headers());
    }

    public function test_get_tax_does_not_divide_by_zero_when_the_self_fare_nets_to_zero(): void
    {
        if (! addon_published_status('TaxModule')) {
            $this->markTestSkipped('TaxModule is not published here');
        }

        $this->addToCart()->assertOk();

        $response = $this->actingAs($this->user, 'api')->postJson('/api/v1/rental/user/trip/get-tax', [
            'trip_amount' => 0, 'trip_type' => 'hourly', 'provider_id' => $this->storeId, 'coupon_code' => '',
            'latitude' => $this->lat, 'longitude' => $this->lng, 'scheduled' => 0,
        ], $this->headers())->assertOk();

        $this->assertEqualsWithDelta(80.0, $response->json('content.breakdown.subtotal'), 0.001);
        $this->assertEqualsWithDelta(80.0, $response->json('content.breakdown.vehicle_discount'), 0.001);
    }

    public function test_updating_trip_details_keeps_the_drafts_own_flow_when_driven_by_is_not_resent(): void
    {
        $userDataId = $this->addToCart()->assertOk()->json('content.user_data.id');

        $this->actingAs($this->user, 'api')
            ->putJson('/api/v1/rental/user/cart/update-user-data/'.$userDataId, ['rental_type' => 'hourly', 'duration' => 1], $this->headers())
            ->assertOk()
            ->assertJsonPath('content.user_data.driven_by', 'self')
            ->assertJsonPath('content.carts.0.price', 0.0);
    }
}
