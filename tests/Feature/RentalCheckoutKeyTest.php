<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Order\CartService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Rental\Support\RentalTripTypes;
use Tests\Concerns\BuildsRentalFixtures;
use Tests\TestCase;

/**
 * One checkout draft per device (31 Oct). A customer signed in on web and app at once picks a car
 * on each: neither "Book now" replaces the other's car, booking on one leaves the other's draft, and
 * booking refuses a draft that changed since the client last showed it.
 */
class RentalCheckoutKeyTest extends TestCase
{
    use BuildsRentalFixtures;
    use DatabaseTransactions;

    private User $user;

    private int $secondVehicleId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildRentalFixtures();

        $first = $this->vehicleId;
        $this->secondVehicleId = DB::table('vehicles')->insertGetId(
            ['name' => 'Second sedan'] + collect((array) DB::table('vehicles')->find($first))->except(['id', 'name'])->all()
        );
        DB::table('vehicle_identities')->insert([
            'vehicle_id' => $this->secondVehicleId, 'provider_id' => $this->storeId,
            'vin_number' => 'VINC'.Str::random(4), 'license_plate_number' => 'PLC',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->vehicleId = $this->secondVehicleId;
        $this->setPrices([['driver', 'hourly', 20]]);
        $this->vehicleId = $first;

        $this->user = User::forceCreate([
            'f_name' => 'Two', 'l_name' => 'Devices', 'phone' => '+88018'.random_int(10000000, 99999999),
            'email' => 'devices-'.Str::random(6).'@example.com', 'password' => bcrypt('secret'),
        ]);
    }

    protected function tearDown(): void
    {
        RentalTripTypes::forget();
        parent::tearDown();
    }

    private function headers(?string $key): array
    {
        return ['Authorization' => 'Bearer test', 'moduleId' => (string) $this->moduleId,
            'zoneId' => json_encode([$this->zoneId]), 'Accept' => 'application/json']
            + ($key === null ? [] : ['checkoutKey' => $key]);
    }

    private function addToCart(?string $key, int $vehicleId)
    {
        return $this->actingAs($this->user, 'api')->postJson('/api/v1/rental/user/cart/add-to-cart', [
            'vehicle_id' => $vehicleId, 'quantity' => 1, 'driven_by' => 'driver', 'rental_type' => 'hourly', 'duration' => 2,
            'pickup_location' => ['lat' => $this->lat, 'lng' => $this->lng, 'location_name' => 'Pickup'],
            'destination_location' => ['lat' => $this->lat, 'lng' => $this->lng, 'location_name' => 'Drop'],
            'pickup_time' => now()->addHour()->format('Y-m-d H:i:s'),
        ], $this->headers($key));
    }

    private function cartVehicles(?string $key): array
    {
        return collect($this->actingAs($this->user, 'api')->getJson('/api/v1/rental/user/cart/get-cart', $this->headers($key))
            ->assertOk()->json('content.carts'))->pluck('vehicle_id')->map(fn ($id) => (int) $id)->all();
    }

    private function book(?string $key, array $extra = [])
    {
        return $this->actingAs($this->user, 'api')->postJson('/api/v1/rental/user/trip/trip-booking', $extra + [
            'trip_amount' => 1, 'trip_type' => 'hourly', 'driven_by' => 'driver', 'provider_id' => $this->storeId, 'scheduled' => 0,
            'contact_person_name' => 'Two', 'contact_person_number' => '+8801700000008', 'contact_person_email' => 'two@example.com',
        ], $this->headers($key));
    }

    private function bookedVehicle(int $tripId): int
    {
        return (int) DB::table('trip_details')->where('trip_id', $tripId)->value('vehicle_id');
    }

    public function test_each_device_keeps_its_own_car_and_booking_one_leaves_the_other(): void
    {
        $this->addToCart('web-1', $this->vehicleId)->assertOk();
        $this->addToCart('app-1', $this->secondVehicleId)->assertOk();

        $this->assertSame([$this->vehicleId], $this->cartVehicles('web-1'), 'the app\'s Book now did not replace the web car');
        $this->assertSame([$this->secondVehicleId], $this->cartVehicles('app-1'));

        $web = $this->book('web-1')->assertCreated()->json('content.trip_id');
        $this->assertSame($this->vehicleId, $this->bookedVehicle($web));
        $this->assertSame([], $this->cartVehicles('web-1'));
        $this->assertSame([$this->secondVehicleId], $this->cartVehicles('app-1'), 'booking on web left the app draft');

        $app = $this->book('app-1')->assertCreated()->json('content.trip_id');
        $this->assertSame($this->secondVehicleId, $this->bookedVehicle($app));
    }

    public function test_booking_refuses_a_draft_changed_since_the_client_showed_it(): void
    {
        $shown = $this->addToCart('web-1', $this->vehicleId)->assertOk()->json('content.draft_version');
        $this->assertSame(64, strlen($shown));

        // Same key on a second tab: the draft now holds another car.
        $current = $this->addToCart('web-1', $this->secondVehicleId)->assertOk()->json('content.draft_version');
        $this->assertNotSame($shown, $current);

        $this->book('web-1', ['draft_version' => $shown])->assertStatus(403)->assertJsonPath('errors.0.code', 'cart');
        $this->assertSame(0, DB::table('trips')->where('user_id', $this->user->id)->count());

        $trip = $this->book('web-1', ['draft_version' => $current])->assertCreated()->json('content.trip_id');
        $this->assertSame($this->secondVehicleId, $this->bookedVehicle($trip));
    }

    public function test_clients_without_a_key_keep_the_one_shared_draft(): void
    {
        $this->addToCart(null, $this->vehicleId)->assertOk();
        $this->addToCart('app-1', $this->secondVehicleId)->assertOk();

        $this->assertSame([$this->vehicleId], $this->cartVehicles(null));
        $this->assertSame([$this->vehicleId], $this->cartVehicles('bad key!'), 'a malformed key falls back to the shared draft');
        $this->assertSame([$this->secondVehicleId], $this->cartVehicles('app-1'));
    }

    public function test_sign_in_replaces_only_the_draft_under_the_guests_key(): void
    {
        $this->addToCart('web-1', $this->vehicleId)->assertOk();
        $this->addToCart('app-1', $this->vehicleId)->assertOk();

        $guestId = '9160'.random_int(100, 999);
        $this->postJson('/api/v1/rental/user/cart/add-to-cart', [
            'guest_id' => $guestId, 'vehicle_id' => $this->secondVehicleId, 'quantity' => 1, 'driven_by' => 'driver',
            'rental_type' => 'hourly', 'duration' => 2,
            'pickup_location' => ['lat' => $this->lat, 'lng' => $this->lng, 'location_name' => 'Pickup'],
            'pickup_time' => now()->addHour()->format('Y-m-d H:i:s'),
        ], ['moduleId' => (string) $this->moduleId, 'zoneId' => json_encode([$this->zoneId]), 'Accept' => 'application/json', 'checkoutKey' => 'app-1'])
            ->assertOk();

        app(CartService::class)->mergeGuestCart($this->user->id, $guestId);

        $this->assertSame([$this->vehicleId], $this->cartVehicles('web-1'), 'the other device keeps its draft');
        $this->assertSame([$this->secondVehicleId], $this->cartVehicles('app-1'), 'the signed-in device takes the guest draft');
        $this->assertSame(0, DB::table('rental_carts')->where('user_id', $guestId)->where('is_guest', 1)->count());
    }
}
