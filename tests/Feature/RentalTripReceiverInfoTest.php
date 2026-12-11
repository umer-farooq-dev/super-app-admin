<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\Vendor;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Rental\Entities\Trips;
use Modules\Rental\Support\RentalTripTypes;
use Tests\Concerns\BuildsRentalFixtures;
use Tests\TestCase;

/**
 * Receiver information (11 Nov 2026): the customer may name who receives the trip — name, phone,
 * email — at booking. It is stored on the trip, shown as a card on both panels' trip details and
 * returned by the vendor app's trip details.
 */
class RentalTripReceiverInfoTest extends TestCase
{
    use BuildsRentalFixtures;
    use DatabaseTransactions;

    private User $user;

    private Vendor $vendor;

    private string $token;

    private const RECEIVER = ['name' => 'Rafi Receiver', 'phone' => '+8801700000099', 'email' => 'rafi.receiver@example.com'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildRentalFixtures();
        $this->setPrices([['driver', 'hourly', 20]]);

        $this->user = User::forceCreate([
            'f_name' => 'Recv', 'l_name' => 'Customer', 'phone' => '+88018'.random_int(10000000, 99999999),
            'email' => 'recv-'.Str::random(6).'@example.com', 'password' => bcrypt('secret'),
        ]);

        $this->vendor = Vendor::findOrFail(DB::table('stores')->where('id', $this->storeId)->value('vendor_id'));
        $this->token = Str::random(40);
        $this->vendor->forceFill(['auth_token' => $this->token, 'login_remember_token' => Str::random(20), 'status' => 1])->save();
    }

    protected function tearDown(): void
    {
        RentalTripTypes::forget();
        parent::tearDown();
    }

    private function customerHeaders(): array
    {
        return ['Authorization' => 'Bearer test', 'moduleId' => (string) $this->moduleId,
            'zoneId' => json_encode([$this->zoneId]), 'Accept' => 'application/json'];
    }

    private function book(array $extra = [])
    {
        $this->actingAs($this->user, 'api')->postJson('/api/v1/rental/user/cart/add-to-cart', [
            'vehicle_id' => $this->vehicleId, 'quantity' => 1, 'driven_by' => 'driver', 'rental_type' => 'hourly', 'duration' => 2,
            'pickup_location' => ['lat' => $this->lat, 'lng' => $this->lng, 'location_name' => 'Pickup'],
            'destination_location' => ['lat' => $this->lat, 'lng' => $this->lng, 'location_name' => 'Drop'],
            'pickup_time' => now()->addHour()->format('Y-m-d H:i:s'),
        ], $this->customerHeaders())->assertOk();

        return $this->actingAs($this->user, 'api')->postJson('/api/v1/rental/user/trip/trip-booking', $extra + [
            'trip_amount' => 1, 'trip_type' => 'hourly', 'driven_by' => 'driver', 'provider_id' => $this->storeId, 'scheduled' => 0,
        ], $this->customerHeaders());
    }

    private function storedReceiver(int $tripId): ?array
    {
        return Trips::findOrFail($tripId)->receiver_info;
    }

    public function test_booking_stores_the_receiver_and_the_vendor_app_details_return_it(): void
    {
        $tripId = $this->book(['receiver_info' => self::RECEIVER])->assertCreated()->json('content.trip_id');

        $this->assertSame(self::RECEIVER, $this->storedReceiver($tripId));

        $this->getJson('/api/v1/rental/vendor/trip/details?trip_id='.$tripId, [
            'Authorization' => 'Bearer '.$this->token, 'vendorType' => 'owner', 'storeId' => (string) $this->storeId,
            'moduleId' => (string) $this->moduleId, 'Accept' => 'application/json',
        ])->assertOk()->assertJsonPath('content.receiver_info', self::RECEIVER);
    }

    public function test_the_receiver_may_be_sent_as_a_json_string(): void
    {
        $tripId = $this->book(['receiver_info' => json_encode(self::RECEIVER)])->assertCreated()->json('content.trip_id');

        $this->assertSame(self::RECEIVER, $this->storedReceiver($tripId));
    }

    public function test_booking_without_a_receiver_stores_null(): void
    {
        $tripId = $this->book()->assertCreated()->json('content.trip_id');
        $this->assertNull($this->storedReceiver($tripId));

        $tripId = $this->book(['receiver_info' => ['name' => '', 'phone' => '', 'email' => '']])->assertCreated()->json('content.trip_id');
        $this->assertNull($this->storedReceiver($tripId), 'three blanks are no receiver');
    }

    public function test_a_bad_receiver_is_refused(): void
    {
        $this->book(['receiver_info' => ['email' => 'not-an-email']])->assertStatus(422)
            ->assertJsonPath('errors.0.code', 'receiver_info.email');
        $this->book(['receiver_info' => ['phone' => 'abc']])->assertStatus(422)
            ->assertJsonPath('errors.0.code', 'receiver_info.phone');
        $this->book(['receiver_info' => 'not json'])->assertStatus(422)
            ->assertJsonPath('errors.0.code', 'receiver_info');
        $this->assertSame(0, DB::table('trips')->where('user_id', $this->user->id)->count());
    }

    public function test_both_panels_show_the_receiver_card_only_when_there_is_one(): void
    {
        $with = $this->book(['receiver_info' => self::RECEIVER])->assertCreated()->json('content.trip_id');
        $without = $this->book()->assertCreated()->json('content.trip_id');

        $vendor = fn () => $this->actingAs($this->vendor, 'vendor')->withSession([
            'login_remember_token' => $this->vendor->login_remember_token, 'vendor_store_id' => $this->storeId,
        ]);

        foreach ([
            'admin' => [fn () => $this->actingAsRentalAdmin(), 'admin.rental.trip.details'],
            'vendor' => [$vendor, 'vendor.trip.details'],
        ] as $panel => [$as, $route]) {
            $as()->get(route($route, $with))->assertOk()
                ->assertSeeInOrder(['Receiver information', self::RECEIVER['name'], self::RECEIVER['phone'], self::RECEIVER['email']], false);
            $as()->get(route($route, $without))->assertOk()->assertDontSee('Receiver information');
        }
    }
}
