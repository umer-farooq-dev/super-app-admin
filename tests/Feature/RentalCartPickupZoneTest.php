<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Concerns\BuildsRentalFixtures;
use Tests\TestCase;

/**
 * `stores.pickup_zone_id` is a JSON array of zone ids, but not consistently typed: the vendor
 * panel casts each id to int before encoding (`ProviderController::update`), the admin panel does
 * not. `Store::scopeServingPickupZones()` must match a cart's vehicle against either encoding, or
 * every cart line for a store saved under the untested encoding silently disappears on the very
 * next cart read (`RentalCartService::deleteUnavailableLines()`, which this test exercises end to
 * end through the real HTTP cart endpoints, not just the scope in isolation).
 */
class RentalCartPickupZoneTest extends TestCase
{
    use BuildsRentalFixtures;
    use DatabaseTransactions;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildRentalFixtures();

        $this->user = User::forceCreate([
            'f_name' => 'Zone', 'l_name' => 'Tester', 'phone' => '+88017'.random_int(10000000, 99999999),
            'email' => 'zone-'.Str::random(6).'@example.com', 'password' => bcrypt('secret'),
        ]);
    }

    private function headers(): array
    {
        return ['Authorization' => 'Bearer test', 'moduleId' => (string) $this->moduleId,
            'zoneId' => json_encode([$this->zoneId]), 'Accept' => 'application/json'];
    }

    private function addToCart()
    {
        return $this->actingAs($this->user, 'api')->postJson('/api/v1/rental/user/cart/add-to-cart', [
            'vehicle_id' => $this->vehicleId, 'quantity' => 1, 'driven_by' => 'driver', 'rental_type' => 'hourly', 'duration' => 2,
            'pickup_location' => ['lat' => $this->lat, 'lng' => $this->lng],
            'pickup_time' => now()->addHour()->format('Y-m-d H:i:s'),
        ], $this->headers());
    }

    private function getCart()
    {
        return $this->actingAs($this->user, 'api')->getJson('/api/v1/rental/user/cart/get-cart', $this->headers());
    }

    public function test_a_cart_line_survives_when_the_store_saved_its_pickup_zone_as_an_integer(): void
    {
        // The vendor-panel encoding (ProviderController::update: `array_map('intval', ...)`).
        DB::table('stores')->where('id', $this->storeId)->update(['pickup_zone_id' => json_encode([(int) $this->zoneId])]);

        $this->addToCart()->assertOk()->assertJsonCount(1, 'content.carts');
        $this->getCart()->assertOk()->assertJsonCount(1, 'content.carts');
    }

    public function test_a_cart_line_survives_when_the_store_saved_its_pickup_zone_as_a_string(): void
    {
        // The admin-panel / fixture encoding, kept working so neither form regresses the other.
        DB::table('stores')->where('id', $this->storeId)->update(['pickup_zone_id' => json_encode([(string) $this->zoneId])]);

        $this->addToCart()->assertOk()->assertJsonCount(1, 'content.carts');
        $this->getCart()->assertOk()->assertJsonCount(1, 'content.carts');
    }

    public function test_adding_to_cart_is_still_refused_for_a_store_not_serving_the_zone_at_all(): void
    {
        DB::table('stores')->where('id', $this->storeId)->update(['pickup_zone_id' => json_encode([999999])]);

        $this->addToCart()->assertStatus(403)->assertJsonPath('errors.0.code', 'cart_item');
    }
}
