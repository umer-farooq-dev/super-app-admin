<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Modules\Rental\Console\PruneCheckoutDrafts;
use Modules\Rental\Entities\Trips;
use Modules\Rental\Events\TripBooked;
use Modules\Rental\Services\Trip\TripService;
use Modules\Rental\Support\RentalTripTypes;
use Tests\Concerns\BuildsRentalFixtures;
use Tests\TestCase;

/**
 * A trip with a security deposit is held until the deposit is paid (21 Oct): nobody sees it, the
 * checkout draft stays, retrying pays the same trip, a changed draft clears it, and a payment that
 * lands after the hold was cleared goes to the customer's wallet.
 */
class RentalDepositHoldTest extends TestCase
{
    use BuildsRentalFixtures;
    use DatabaseTransactions;

    private User $user;

    /** The device the next call comes from; null is the shared draft of clients without a key. */
    private ?string $checkoutKey = null;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        Storage::fake(config('filesystems.default'));
        $this->buildRentalFixtures();

        DB::table('store_configs')->updateOrInsert(['store_id' => $this->storeId], [
            'rental_self_driven_status' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('vehicles')->where('id', $this->vehicleId)->update(['security_deposit_status' => 1, 'security_deposit' => 100, 'total_trip' => 0]);
        DB::table('business_settings')->updateOrInsert(['key' => 'rental_self_driven_documents'],
            ['value' => json_encode(['driving_license' => 1, 'identity' => ['status' => 0, 'types' => []]])]);
        DB::table('business_settings')->updateOrInsert(['key' => 'wallet_status'], ['value' => 1]);
        \App\CentralLogics\Helpers::clearBusinessSettingsCache();
        RentalTripTypes::forget();

        $this->user = User::forceCreate([
            'f_name' => 'Hold', 'l_name' => 'Me', 'phone' => '+88019'.random_int(10000000, 99999999),
            'email' => 'hold-'.Str::random(6).'@example.com', 'password' => bcrypt('secret'), 'wallet_balance' => 500,
        ]);

        $this->actingAs($this->user, 'api')->post('/api/v1/rental/user/documents', [
            'type' => 'driving_license', 'number' => 'DL-1', 'expiry_date' => now()->addYear()->toDateString(),
            'images' => [UploadedFile::fake()->image('f.jpg')],
        ], $this->headers())->assertOk();
    }

    protected function tearDown(): void
    {
        RentalTripTypes::forget();
        parent::tearDown();
    }

    private function headers(): array
    {
        return ['Authorization' => 'Bearer test', 'moduleId' => (string) $this->moduleId,
            'zoneId' => json_encode([$this->zoneId]), 'Accept' => 'application/json']
            + ($this->checkoutKey === null ? [] : ['checkoutKey' => $this->checkoutKey]);
    }

    private function addToCart(int $quantity = 2, string $pickupAt = '+1 hour')
    {
        return $this->actingAs($this->user, 'api')->postJson('/api/v1/rental/user/cart/add-to-cart', [
            'vehicle_id' => $this->vehicleId, 'quantity' => $quantity, 'driven_by' => 'self', 'rental_type' => 'hourly', 'duration' => 2,
            'pickup_location' => ['lat' => $this->lat + 0.0001, 'lng' => $this->lng + 0.0001, 'location_name' => 'Customer home'],
            'pickup_time' => now()->modify($pickupAt)->format('Y-m-d H:i:s'),
        ], $this->headers());
    }

    private function getCart()
    {
        return $this->actingAs($this->user, 'api')->getJson('/api/v1/rental/user/cart/get-cart', $this->headers());
    }

    private function book(array $extra = [])
    {
        return $this->actingAs($this->user, 'api')->postJson('/api/v1/rental/user/trip/trip-booking', $extra + [
            'trip_amount' => 1, 'trip_type' => 'hourly', 'driven_by' => 'self', 'provider_id' => $this->storeId, 'scheduled' => 0,
            'contact_person_name' => 'Hold', 'contact_person_number' => '+8801700000009', 'contact_person_email' => 'hold@example.com',
        ], $this->headers());
    }

    /** The gateway's success callback, as PaymentRequest hands it to the hook. */
    private function gatewayPaid(int $tripId, float $amount = 200, string $id = 'pay-1'): void
    {
        trip_deposit_payment_success((object) ['id' => $id, 'attribute_id' => $tripId, 'payer_id' => $this->user->id,
            'payment_method' => 'stripe', 'transaction_ref' => 'ref-'.$id, 'payment_amount' => $amount]);
    }

    private function heldTrip(): ?object
    {
        return DB::table('trips')->where('user_id', $this->user->id)->where('awaiting_deposit', 1)->latest('id')->first();
    }

    private function wallet(): float
    {
        return (float) DB::table('users')->where('id', $this->user->id)->value('wallet_balance');
    }

    public function test_booking_holds_the_trip_out_of_sight_and_keeps_the_cart(): void
    {
        Event::fake([TripBooked::class]);
        $this->addToCart()->assertOk();

        $booked = $this->book()->assertCreated()->json('content');

        $this->assertTrue($booked['awaiting_deposit']);
        $this->assertEqualsWithDelta(200.0, $booked['security_deposit'], 0.001);
        $this->assertNotNull($this->heldTrip());
        $this->assertNull(Trips::find($booked['trip_id']), 'nobody sees a held trip');
        $this->assertNotNull(Trips::held()->find($booked['trip_id']));
        Event::assertNotDispatched(TripBooked::class);
        $this->assertSame(0, (int) DB::table('vehicles')->where('id', $this->vehicleId)->value('total_trip'), 'trip count waits for the deposit');
        $this->assertTrue(app(TripService::class)->hasNoPastTrips($this->user->id), 'a held trip is no past trip');

        // The cart is kept and names the held trip.
        $cart = $this->getCart()->assertOk()->json('content');
        $this->assertCount(1, $cart['carts']);
        $this->assertSame($booked['trip_id'], $cart['held_trip']['trip_id']);
        $this->assertNotNull($this->heldTrip(), 'an unchanged draft keeps the hold');
    }

    public function test_each_device_holds_its_own_trip_and_placing_one_leaves_the_other(): void
    {
        $this->checkoutKey = 'web-1';
        $this->addToCart()->assertOk();
        $web = $this->book()->assertCreated()->json('content.trip_id');

        $this->checkoutKey = 'app-1';
        $this->addToCart(1)->assertOk();
        $this->assertNull($this->getCart()->json('content.held_trip'), 'the web hold is not the app\'s to pay');
        $app = $this->book()->assertCreated()->json('content.trip_id');
        $this->assertNotNull(Trips::held()->find($web), 'booking on the app kept the web hold');

        $this->checkoutKey = 'web-1';
        $this->assertSame($web, $this->getCart()->json('content.held_trip.trip_id'));
        $this->gatewayPaid($web);
        $this->assertNotNull(Trips::find($web), 'the web trip is placed');

        $this->checkoutKey = 'app-1';
        $this->assertSame($app, $this->getCart()->json('content.held_trip.trip_id'), 'placing on web left the app hold');
        $this->assertCount(1, $this->getCart()->json('content.carts'), 'and the app draft');
    }

    public function test_a_paid_deposit_places_the_trip_once(): void
    {
        Event::fake([TripBooked::class]);
        $this->addToCart()->assertOk();
        $tripId = $this->book()->assertCreated()->json('content.trip_id');

        $this->gatewayPaid($tripId);

        $trip = Trips::find($tripId);
        $this->assertNotNull($trip, 'placed: everyone sees it');
        $this->assertSame(0, $trip->awaiting_deposit);
        $this->assertNull($trip->hold);
        $this->assertSame('paid', DB::table('trip_deposits')->where('trip_id', $tripId)->value('status'));
        Event::assertDispatchedTimes(TripBooked::class, 1);
        $this->assertSame(2, (int) DB::table('vehicles')->where('id', $this->vehicleId)->value('total_trip'));
        $this->assertNull($this->getCart()->json('content.held_trip'));
        $this->assertSame(0, DB::table('rental_carts')->where('user_id', $this->user->id)->count(), 'the draft is cleared once placed');

        // A second callback (or a racing wallet payment) never places it again.
        $this->gatewayPaid($tripId, 200, 'pay-2');
        Event::assertDispatchedTimes(TripBooked::class, 1);
    }

    public function test_a_failed_payment_keeps_the_hold_and_a_retry_places_it(): void
    {
        $this->addToCart()->assertOk();
        $tripId = $this->book()->assertCreated()->json('content.trip_id');

        trip_deposit_payment_fail((object) ['attribute_id' => $tripId]);
        $this->assertNotNull($this->heldTrip(), 'still held, still hidden');

        $this->actingAs($this->user, 'api')->postJson('/api/v1/rental/user/trip/payment',
            ['trip_id' => $tripId, 'payment_for' => 'deposit', 'payment_method' => 'wallet'], $this->headers())->assertOk();

        $this->assertNotNull(Trips::find($tripId));
        $this->assertEqualsWithDelta(300.0, $this->wallet(), 0.001);
    }

    public function test_a_changed_cart_clears_the_hold(): void
    {
        $this->addToCart()->assertOk();
        $tripId = $this->book()->assertCreated()->json('content.trip_id');

        $this->addToCart(1)->assertOk();

        $this->assertNull($this->heldTrip());
        $this->assertSame(0, DB::table('trips')->where('id', $tripId)->count());
        $this->assertSame(0, DB::table('trip_details')->where('trip_id', $tripId)->count());
        $this->assertSame(0, DB::table('trip_deposits')->where('trip_id', $tripId)->count());
    }

    public function test_booking_again_replaces_the_hold(): void
    {
        $this->addToCart()->assertOk();
        $first = $this->book()->assertCreated()->json('content.trip_id');
        $second = $this->book()->assertCreated()->json('content.trip_id');

        $this->assertNotSame($first, $second);
        $this->assertSame(1, DB::table('trips')->where('user_id', $this->user->id)->where('awaiting_deposit', 1)->count());
        $this->assertSame($second, $this->heldTrip()->id);
    }

    public function test_a_payment_for_a_cleared_hold_goes_to_the_wallet_once(): void
    {
        $this->addToCart()->assertOk();
        $tripId = $this->book()->assertCreated()->json('content.trip_id');
        $this->addToCart(1)->assertOk();

        $this->gatewayPaid($tripId, 200, 'late-1');
        $this->gatewayPaid($tripId, 200, 'late-1');

        $this->assertEqualsWithDelta(700.0, $this->wallet(), 0.001, 'credited once per payment request');
        $this->assertSame(0, DB::table('trips')->where('id', $tripId)->count(), 'nothing is revived');
    }

    public function test_a_wallet_deposit_at_booking_places_it_or_books_nothing(): void
    {
        Event::fake([TripBooked::class]);
        $this->addToCart()->assertOk();

        DB::table('users')->where('id', $this->user->id)->update(['wallet_balance' => 50]);
        $this->book(['deposit_payment_method' => 'wallet'])->assertStatus(403)->assertJsonPath('errors.0.code', 'payment');
        $this->assertSame(0, DB::table('trips')->where('user_id', $this->user->id)->count(), 'refused before anything is written');

        DB::table('users')->where('id', $this->user->id)->update(['wallet_balance' => 500]);
        $booked = $this->book(['deposit_payment_method' => 'wallet'])->assertCreated()->json('content');

        $this->assertFalse($booked['awaiting_deposit']);
        $this->assertNotNull(Trips::find($booked['trip_id']));
        $this->assertEqualsWithDelta(300.0, $this->wallet(), 0.001);
        Event::assertDispatchedTimes(TripBooked::class, 1);
    }

    public function test_a_scheduled_hold_cannot_be_paid_after_its_pickup_time(): void
    {
        $this->addToCart()->assertOk();
        $tripId = $this->book()->assertCreated()->json('content.trip_id');
        DB::table('trips')->where('id', $tripId)->update(['scheduled' => 1, 'schedule_at' => now()->subMinute()]);

        $this->actingAs($this->user, 'api')->postJson('/api/v1/rental/user/trip/payment',
            ['trip_id' => $tripId, 'payment_for' => 'deposit', 'payment_method' => 'wallet'], $this->headers())
            ->assertStatus(403)->assertSee('The pickup time has passed');
        $this->assertNotNull($this->heldTrip());
    }

    /** A gateway payment started for this trip and not finished yet. */
    private function paymentInFlight(int $tripId): void
    {
        DB::table('payment_requests')->insert(['id' => (string) Str::uuid(), 'payer_id' => $this->user->id, 'payment_amount' => 200,
            'success_hook' => 'trip_deposit_payment_success', 'failure_hook' => 'trip_deposit_payment_fail', 'currency_code' => 'USD',
            'payment_method' => 'stripe', 'is_paid' => 0, 'attribute' => 'trip_deposit', 'attribute_id' => $tripId,
            'payment_platform' => 'app', 'created_at' => now(), 'updated_at' => now()]);
    }

    public function test_a_trip_that_no_longer_passes_is_cancelled_with_its_deposit_claimable(): void
    {
        Event::fake([TripBooked::class, \Modules\Rental\Events\TripStatusChanged::class]);
        $this->addToCart()->assertOk();
        $tripId = $this->book()->assertCreated()->json('content.trip_id');

        // The licence expired while the customer was paying.
        DB::table('rental_customer_documents')->where('user_id', $this->user->id)->update(['expiry_date' => now()->subDay()->toDateString()]);
        $this->gatewayPaid($tripId);

        $trip = Trips::find($tripId);
        $this->assertNotNull($trip, 'visible as a cancelled trip');
        $this->assertSame('canceled', $trip->trip_status);
        $this->assertSame(0, $trip->awaiting_deposit);
        $this->assertSame('paid', DB::table('trip_deposits')->where('trip_id', $tripId)->value('status'));
        $this->assertTrue(app(\Modules\Rental\Services\Trip\TripDepositService::class)->isClaimable($trip), 'claimed back through the usual flow');
        Event::assertNotDispatched(TripBooked::class);
        Event::assertDispatched(\Modules\Rental\Events\TripStatusChanged::class);
    }

    public function test_an_instant_hold_can_be_paid_for_an_hour_and_starts_when_placed(): void
    {
        $this->addToCart()->assertOk();
        $tripId = $this->book()->assertCreated()->json('content.trip_id');
        $booked = DB::table('trips')->where('id', $tripId)->first();

        $this->travel(20)->minutes();
        $this->gatewayPaid($tripId);

        $trip = DB::table('trips')->where('id', $tripId)->first();
        $this->assertSame(0, (int) $trip->awaiting_deposit);
        $this->assertSame(20 * 60, (int) \Carbon\Carbon::parse($booked->schedule_at)->diffInSeconds(\Carbon\Carbon::parse($trip->schedule_at)), 'start moves to the payment');
        $this->assertSame(20 * 60, (int) \Carbon\Carbon::parse($booked->estimated_trip_end_time)->diffInSeconds(\Carbon\Carbon::parse($trip->estimated_trip_end_time)), 'the end moves with it');
        $this->assertTrue(\Carbon\Carbon::parse($trip->created_at)->gte(now()->subSeconds(5)), 'dated from the payment');
    }

    public function test_an_instant_hold_past_its_hour_is_refused_and_a_late_payment_cancels_it(): void
    {
        $this->addToCart()->assertOk();
        $tripId = $this->book()->assertCreated()->json('content.trip_id');
        $this->travel(61)->minutes();

        $this->actingAs($this->user, 'api')->postJson('/api/v1/rental/user/trip/payment',
            ['trip_id' => $tripId, 'payment_for' => 'deposit', 'payment_method' => 'wallet'], $this->headers())
            ->assertStatus(403)->assertSee('The pickup time has passed');

        $this->gatewayPaid($tripId);
        $this->assertSame('canceled', Trips::find($tripId)?->trip_status);
    }

    public function test_a_hold_with_a_payment_in_flight_is_kept_and_its_late_payment_becomes_claimable(): void
    {
        $this->addToCart()->assertOk();
        $tripId = $this->book()->assertCreated()->json('content.trip_id');
        $this->paymentInFlight($tripId);

        $this->addToCart(1)->assertOk();

        $kept = DB::table('trips')->where('id', $tripId)->first();
        $this->assertNotNull($kept, 'not deleted while its payment may still land');
        $this->assertSame('canceled', $kept->trip_status);
        $this->assertSame(1, (int) $kept->awaiting_deposit, 'still hidden');
        $this->assertNull($this->getCart()->json('content.held_trip'), 'and not offered for payment');

        $this->gatewayPaid($tripId);

        $trip = Trips::find($tripId);
        $this->assertSame('canceled', $trip->trip_status);
        $this->assertTrue(app(\Modules\Rental\Services\Trip\TripDepositService::class)->isClaimable($trip));
        $this->assertEqualsWithDelta(500.0, $this->wallet(), 0.001, 'refunded through the claim, not credited straight away');
    }

    public function test_an_invalid_coupon_at_payment_cancels_instead_of_placing(): void
    {
        $this->addToCart()->assertOk();
        $tripId = $this->book()->assertCreated()->json('content.trip_id');
        // A coupon that has expired by the time the deposit is paid.
        $code = 'HOLD'.Str::upper(Str::random(5));
        DB::table('coupons')->insert(['title' => 'Hold', 'code' => $code, 'start_date' => now()->subDays(5), 'expire_date' => now()->subDay(),
            'discount' => 1, 'discount_type' => 'amount', 'coupon_type' => 'default', 'status' => 1, 'module_id' => $this->moduleId,
            'created_at' => now(), 'updated_at' => now()]);
        DB::table('trips')->where('id', $tripId)->update(['coupon_code' => $code]);

        $this->gatewayPaid($tripId);

        $this->assertSame('canceled', Trips::find($tripId)?->trip_status);
    }

    /**
     * The hold itself was never counted as held (21 Oct design), so another customer can take the
     * vehicle's last unit while this deposit sits unpaid. Paying it must re-check the vehicle, not
     * place a trip the vehicle no longer has room for.
     */
    public function test_a_unit_taken_by_another_booking_while_the_deposit_is_pending_cancels_the_hold_instead_of_overbooking(): void
    {
        $this->addToCart()->assertOk(); // quantity 2 -- both of the vehicle's units
        $tripId = $this->book()->assertCreated()->json('content.trip_id');
        $hold = DB::table('trips')->where('id', $tripId)->first();

        $other = DB::table('users')->insertGetId([
            'f_name' => 'Other', 'l_name' => 'Customer', 'phone' => '+88018'.random_int(10000000, 99999999),
            'email' => 'other-'.Str::random(6).'@example.com', 'password' => bcrypt('secret'),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $otherTripId = DB::table('trips')->insertGetId([
            'provider_id' => $this->storeId, 'zone_id' => $this->zoneId, 'module_id' => $this->moduleId,
            'user_id' => $other, 'is_guest' => 0, 'trip_amount' => 100, 'tax_amount' => 0,
            'trip_status' => 'pending', 'payment_status' => 'unpaid', 'payment_method' => 'cash_payment',
            'trip_type' => 'hourly', 'driven_by' => 'driver', 'quantity' => 1,
            'schedule_at' => $hold->schedule_at, 'estimated_trip_end_time' => $hold->estimated_trip_end_time,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('trip_details')->insert(['trip_id' => $otherTripId, 'vehicle_id' => $this->vehicleId, 'quantity' => 1, 'price' => 100,
            'tax_status' => 'excluded', 'tax_percentage' => 0, 'vehicle_details' => json_encode(['name' => 'Test sedan']),
            'created_at' => now(), 'updated_at' => now()]);

        // Only 1 of the vehicle's 2 units is free now, but this hold still asks for 2.
        $this->gatewayPaid($tripId);

        $trip = Trips::find($tripId);
        $this->assertSame('canceled', $trip->trip_status, 'refused instead of placed over the vehicle\'s real remaining capacity');
        $this->assertSame(0, $trip->awaiting_deposit);
        $this->assertSame('paid', DB::table('trip_deposits')->where('trip_id', $tripId)->value('status'));
        $this->assertTrue(app(\Modules\Rental\Services\Trip\TripDepositService::class)->isClaimable($trip), 'claimed back through the usual flow');
    }

    public function test_the_draft_prune_clears_holds_left_without_a_draft(): void
    {
        $this->addToCart()->assertOk();
        $this->book()->assertCreated();
        DB::table('rental_cart_user_data')->where('user_id', $this->user->id)->update(['updated_at' => now()->subDays(PruneCheckoutDrafts::STALE_AFTER_DAYS + 1)]);

        $this->artisan('rental:prune-checkout-drafts')->assertSuccessful();

        $this->assertNull($this->heldTrip());
    }
}
