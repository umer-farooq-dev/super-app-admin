<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Modules\Rental\Entities\Trips;
use Modules\Rental\Services\Trip\TripDepositService;
use Modules\Rental\Support\RentalTripTypes;
use Modules\Rental\Support\TripInvoiceLink;
use Modules\Rental\Traits\TripLogicTrait;
use Tests\Concerns\BuildsRentalFixtures;
use Tests\TestCase;

/**
 * Round 5, customer booking side (decisions 4, 5, 8, 9, 10, 11, 22, 23, 25).
 */
class RentalBookingRound5Test extends TestCase
{
    use BuildsRentalFixtures;
    use DatabaseTransactions;

    private int $userId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildRentalFixtures();

        $this->userId = DB::table('users')->insertGetId([
            'f_name' => 'Round', 'l_name' => 'Five', 'phone' => '+88017'.random_int(10000000, 99999999),
            'email' => 'r5-'.Str::random(6).'@example.com', 'password' => bcrypt('secret'),
            'wallet_balance' => 500, 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('business_settings')->updateOrInsert(['key' => 'wallet_status'], ['value' => 1]);
        DB::table('business_settings')->updateOrInsert(['key' => 'repeat_order_option'], ['value' => 1]);
        DB::table('business_settings')->updateOrInsert(['key' => 'additional_charge_status'], ['value' => 1]);
        DB::table('business_settings')->updateOrInsert(['key' => 'additional_charge'], ['value' => 5]);
        \App\CentralLogics\Helpers::clearBusinessSettingsCache();
    }

    protected function tearDown(): void
    {
        RentalTripTypes::forget();
        parent::tearDown();
    }

    private function headers(bool $user = false): array
    {
        return ($user ? ['Authorization' => 'Bearer test'] : [])
            + ['moduleId' => (string) $this->moduleId, 'zoneId' => json_encode([$this->zoneId]), 'Accept' => 'application/json'];
    }

    private function customer(): \App\Models\User
    {
        return \App\Models\User::findOrFail($this->userId);
    }

    private function addToCart(array $payload, string $guest = '9150001')
    {
        return $this->postJson('/api/v1/rental/user/cart/add-to-cart', array_merge([
            'guest_id' => $guest, 'vehicle_id' => $this->vehicleId, 'quantity' => 1, 'driven_by' => 'driver',
            'pickup_location' => ['lat' => $this->lat, 'lng' => $this->lng, 'location_name' => 'Pickup'],
            'destination_location' => ['lat' => $this->lat, 'lng' => $this->lng, 'location_name' => 'Drop'],
            'pickup_time' => now()->addHour()->format('Y-m-d H:i:s'),
        ], $payload), $this->headers());
    }

    private function book(array $payload = [], string $guest = '9150001')
    {
        return $this->postJson('/api/v1/rental/user/trip/trip-booking', array_merge([
            'guest_id' => $guest, 'trip_amount' => 1, 'trip_type' => 'hourly', 'driven_by' => 'driver',
            'provider_id' => $this->storeId, 'contact_person_name' => 'Guest',
            'contact_person_number' => '+8801700000001', 'contact_person_email' => 'guest@example.com',
        ], $payload), $this->headers());
    }

    private function trip(array $overrides = []): int
    {
        $id = DB::table('trips')->insertGetId($overrides + [
            'provider_id' => $this->storeId, 'zone_id' => $this->zoneId, 'module_id' => $this->moduleId,
            'user_id' => $this->userId, 'is_guest' => 0, 'trip_amount' => 100, 'tax_amount' => 0,
            'trip_status' => 'completed', 'payment_status' => 'paid', 'payment_method' => 'cash_payment',
            'trip_type' => 'hourly', 'driven_by' => 'driver', 'quantity' => 1, 'estimated_hours' => 2, 'distance' => 12.5,
            'scheduled' => 1, 'schedule_at' => '2026-10-13 08:00:00', 'estimated_trip_end_time' => '2026-10-13 10:00:00',
            'return_at' => null, 'user_info' => json_encode(['contact_person_name' => 'Round Five', 'contact_person_number' => '+8801711111111']),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('trip_details')->insert(['trip_id' => $id, 'vehicle_id' => $this->vehicleId, 'quantity' => 1, 'price' => 100,
            'rental_type' => $overrides['trip_type'] ?? 'hourly', 'distance' => $overrides['distance'] ?? 12.5,
            'estimated_hours' => 2, 'tax_status' => 'excluded', 'tax_percentage' => 0, 'created_at' => now(), 'updated_at' => now()]);

        return $id;
    }

    // Decision 4 — rebook keeps the one-way drive time.
    public function test_reorder_keeps_the_one_way_drive_time(): void
    {
        $tripId = $this->trip(['trip_type' => 'one_way', 'distance' => 40, 'estimated_trip_end_time' => '2026-10-13 11:30:00']);

        $this->actingAs($this->customer(), 'api')
            ->postJson('/api/v1/rental/user/trip/reorder', ['trip_id' => $tripId], $this->headers(true))
            ->assertOk()->assertJsonPath('content.added_count', 1);

        $draft = DB::table('rental_cart_user_data')->where(['user_id' => $this->userId, 'is_guest' => 0])->first();
        $this->assertSame('one_way', $draft->rental_type);
        $this->assertEqualsWithDelta(3.5, (float) $draft->destination_time, 0.001);
    }

    // Decision 5 — a paid deposit can't be paid again, and a late gateway callback never adds.
    public function test_a_paid_deposit_is_refused_and_a_second_callback_does_not_add(): void
    {
        $tripId = $this->trip(['trip_status' => 'pending', 'payment_status' => 'unpaid', 'driven_by' => 'self', 'trip_type' => 'day_wise']);
        DB::table('trip_deposits')->insert(['trip_id' => $tripId, 'user_id' => $this->userId, 'provider_id' => $this->storeId,
            'amount' => 100, 'status' => 'unpaid', 'created_at' => now(), 'updated_at' => now()]);
        $deposits = app(TripDepositService::class);

        $this->assertTrue($deposits->markPaid(Trips::findOrFail($tripId), 'stripe', 'ref-1', 'customer', 100));

        $this->actingAs($this->customer(), 'api')->postJson('/api/v1/rental/user/trip/payment',
            ['trip_id' => $tripId, 'payment_method' => 'wallet', 'payment_for' => 'deposit'], $this->headers(true))
            ->assertForbidden()->assertJsonPath('errors.0.code', 'deposit_paid');
        $this->assertEqualsWithDelta(500.0, (float) DB::table('users')->where('id', $this->userId)->value('wallet_balance'), 0.001);

        // The same callback again: nothing recorded. Another payment: logged for a manual refund only.
        $this->assertFalse($deposits->markPaid(Trips::findOrFail($tripId), 'stripe', 'ref-1', 'customer', 100));
        $this->assertSame(1, DB::table('trip_deposit_ledger')->where('trip_id', $tripId)->count());
        $this->assertFalse($deposits->markPaid(Trips::findOrFail($tripId), 'stripe', 'ref-2', 'customer', 100));
        $this->assertEqualsWithDelta(100.0, (float) DB::table('trip_deposits')->where('trip_id', $tripId)->value('amount'), 0.001);
        $this->assertStringContainsString('refund by hand', (string) DB::table('trip_deposit_ledger')->where('trip_id', $tripId)->latest('id')->value('note'));
    }

    // Decision 8 — the invoice link is signed and expires; a guessed id is refused.
    public function test_the_trip_invoice_needs_a_valid_signature(): void
    {
        $tripId = $this->trip();
        $this->assertTrue(app('router')->getRoutes()->getByName('admin.trip_invoice')->gatherMiddleware() !== []
            && in_array('signed', app('router')->getRoutes()->getByName('admin.trip_invoice')->gatherMiddleware(), true));

        $this->get('/admin/trip-invoice/'.base64_encode((string) $tripId).'?type=trip')->assertForbidden();

        $url = TripInvoiceLink::url($tripId);
        $this->assertTrue(URL::hasValidSignature(Request::create($url)));
        $this->assertStringContainsString('expires=', $url);

        // Another trip's id with this signature is refused.
        $tampered = str_replace(urlencode(base64_encode((string) $tripId)), urlencode(base64_encode((string) ($tripId + 1))), $url);
        $this->assertNotSame($url, $tampered);
        $this->get($tampered)->assertForbidden();

        // An expired link is refused.
        $this->travel(TripInvoiceLink::VALID_DAYS + 1)->days();
        $this->assertFalse(URL::hasValidSignature(Request::create($url)));
    }

    // Decision 9 — reviews only for the customer's own completed trip and a unit assigned to it.
    public function test_a_review_needs_an_own_completed_trip_and_an_assigned_unit(): void
    {
        $identity = (int) DB::table('vehicle_identities')->where('vehicle_id', $this->vehicleId)->value('id');
        $review = fn (int $tripId, int $identityId) => $this->actingAs($this->customer(), 'api')->postJson('/api/v1/rental/user/review/add', [
            'vehicle_id' => $this->vehicleId, 'trip_id' => $tripId, 'vehicle_identity_id' => $identityId, 'rating' => 5, 'comment' => 'Fine',
        ], $this->headers(true));

        $otherUser = DB::table('users')->insertGetId(['f_name' => 'O', 'l_name' => 'T', 'phone' => '+88019'.random_int(10000000, 99999999),
            'email' => 'r5o-'.Str::random(6).'@example.com', 'password' => bcrypt('x'), 'created_at' => now(), 'updated_at' => now()]);
        $review($this->trip(['user_id' => $otherUser]), $identity)->assertForbidden()->assertJsonPath('errors.0.code', 'review');

        $review($this->trip(['trip_status' => 'ongoing']), $identity)->assertForbidden();

        $tripId = $this->trip();
        $review($tripId, $identity)->assertStatus(422);

        DB::table('trip_vehicle_details')->insert(['trip_id' => $tripId, 'vehicle_id' => $this->vehicleId, 'vehicle_identity_id' => $identity,
            'trip_details_id' => DB::table('trip_details')->where('trip_id', $tripId)->value('id'), 'created_at' => now(), 'updated_at' => now()]);
        $review($tripId, $identity)->assertCreated();
        $this->assertSame(1, DB::table('vehicle_reviews')->where('trip_id', $tripId)->count());
    }

    // Decision 10 — an instant booking starts now, whatever time was sent.
    public function test_an_instant_booking_starts_now(): void
    {
        $this->addToCart(['rental_type' => 'hourly', 'duration' => 2])->assertOk();
        $this->book(['scheduled' => 0, 'schedule_at' => now()->addDays(3)->format('Y-m-d H:i:s')])->assertCreated();

        $trip = DB::table('trips')->where('user_id', '9150001')->latest('id')->first();
        $this->assertSame(0, (int) $trip->scheduled);
        $this->assertLessThan(120, abs(now()->diffInSeconds(\Carbon\Carbon::parse($trip->schedule_at))));
    }

    // Decision 11 — distance and hours above 0 in cart, booking and trip edit.
    public function test_distance_and_hours_must_be_above_zero(): void
    {
        $this->addToCart(['rental_type' => 'one_way', 'distance' => 0, 'destination_time' => 1])->assertStatus(422)->assertJsonPath('errors.0.code', 'distance');
        $this->addToCart(['rental_type' => 'round_way', 'distance' => -3, 'return_at' => now()->addDay()->format('Y-m-d H:i:s')])->assertStatus(422);
        $this->addToCart(['rental_type' => 'hourly', 'estimated_hours' => 0])->assertStatus(422)->assertJsonPath('errors.0.code', 'estimated_hours');
        $this->addToCart(['rental_type' => 'one_way', 'distance' => 0.5, 'destination_time' => 0.5])->assertOk();

        // A draft that holds 0 km (an old draft or a rebook) is refused at booking too.
        DB::table('rental_cart_user_data')->where('user_id', '9150001')->update(['distance' => 0]);
        $this->book(['trip_type' => 'one_way'])->assertStatus(422)->assertJsonPath('errors.0.code', 'distance');
        $this->postJson('/api/v1/rental/user/trip/get-tax', ['guest_id' => '9150001', 'provider_id' => $this->storeId], $this->headers())
            ->assertStatus(422);

        // Trip edit.
        $oneWay = Trips::with('trip_details')->findOrFail($this->trip(['trip_type' => 'one_way', 'distance' => 40, 'trip_status' => 'pending']));
        $this->assertNotNull(TripLogicTrait::editRefusal($oneWay, ['distance' => 0, 'estimatedHours' => 0]));
        $hourly = Trips::with('trip_details')->findOrFail($this->trip(['trip_status' => 'pending']));
        $this->assertNotNull(TripLogicTrait::editRefusal($hourly, ['distance' => 0, 'estimatedHours' => 0]));
        $this->assertNull(TripLogicTrait::editRefusal($hourly, ['distance' => 0, 'estimatedHours' => 1.5]));
    }

    // Decisions 22 and 23 — trip payload carries user_info and scheduled; last trips carry distance and times.
    public function test_customer_trip_payloads_carry_contact_schedule_and_distance(): void
    {
        $tripId = $this->trip(['trip_type' => 'round_way', 'return_at' => '2026-10-15 08:00:00']);

        $this->actingAs($this->customer(), 'api')->getJson('/api/v1/rental/user/trip/get-trip-details?trip_id='.$tripId, $this->headers(true))
            ->assertOk()
            ->assertJsonPath('content.scheduled', 1)
            ->assertJsonPath('content.user_info.contact_person_name', 'Round Five');

        $last = $this->actingAs($this->customer(), 'api')
            ->getJson('/api/v1/rental/customer/trip/last', $this->headers(true))->assertOk()->json('content');
        $row = collect($last)->firstWhere('id', $tripId);
        $this->assertNotNull($row);
        $this->assertEqualsWithDelta(12.5, (float) $row['distance'], 0.001);
        $this->assertStringStartsWith('2026-10-13 08:00', (string) $row['schedule_at']);
        $this->assertNotNull($row['return_at']);
    }

    // A provider now temporarily closed shouldn't still clutter "last trips" with its old bookings.
    public function test_last_trips_excludes_a_now_temporarily_closed_provider(): void
    {
        $openTripId = $this->trip();

        $closedStore = (array) DB::table('stores')->where('id', $this->storeId)->first();
        unset($closedStore['id']);
        $closedStore['active'] = 0;
        $closedStore['phone'] = '0171'.random_int(1000000, 9999999);
        $closedStoreId = DB::table('stores')->insertGetId($closedStore);
        $closedTripId = $this->trip(['provider_id' => $closedStoreId]);

        $ids = collect(
            $this->actingAs($this->customer(), 'api')
                ->getJson('/api/v1/rental/customer/trip/last', $this->headers(true))->assertOk()->json('content')
        )->pluck('id');

        $this->assertTrue($ids->contains($openTripId));
        $this->assertFalse($ids->contains($closedTripId));
    }

    public function test_trip_details_carry_full_provider_and_vehicle_image_urls(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('store/rental-provider.png', 'provider');
        Storage::disk('public')->put('store/cover/rental-provider-cover.png', 'cover');
        Storage::disk('public')->put('vehicle/rental-car.png', 'vehicle');

        DB::table('stores')->where('id', $this->storeId)->update([
            'logo' => 'rental-provider.png',
            'cover_photo' => 'rental-provider-cover.png',
        ]);
        DB::table('vehicles')->where('id', $this->vehicleId)->update(['thumbnail' => 'rental-car.png']);

        $tripId = $this->trip();
        DB::table('trip_details')->where('trip_id', $tripId)->update([
            'vehicle_details' => json_encode(['name' => 'Test sedan', 'thumbnail' => 'rental-car.png']),
        ]);

        $content = $this->actingAs($this->customer(), 'api')
            ->getJson('/api/v1/rental/user/trip/get-trip-details?trip_id='.$tripId, $this->headers(true))
            ->assertOk()
            ->json('content');

        $this->assertStringEndsWith('/store/rental-provider.png', $content['provider']['logo_full_url']);
        $this->assertStringEndsWith('/store/cover/rental-provider-cover.png', $content['provider']['cover_photo_full_url']);
        $this->assertStringEndsWith('/vehicle/rental-car.png', $content['trip_details'][0]['vehicle']['thumbnail_full_url']);
        $this->assertStringEndsWith('/vehicle/rental-car.png', $content['trip_details'][0]['vehicle_details']['thumbnail_full_url']);
        $this->assertSame(
            $content['trip_details'][0]['vehicle_details']['thumbnail_full_url'],
            $content['trip_details'][0]['vehicle_image_full_url']
        );
    }

    // Decision 25 — get-tax returns the breakdown, and its total is what booking stores.
    public function test_get_tax_breakdown_matches_the_booking(): void
    {
        $this->addToCart(['rental_type' => 'hourly', 'duration' => 3])->assertOk();

        $content = $this->postJson('/api/v1/rental/user/trip/get-tax', ['guest_id' => '9150001', 'provider_id' => $this->storeId], $this->headers())
            ->assertOk()->json('content');
        $breakdown = $content['breakdown'];

        // 20 × 3 h with the vehicle's 10% discount, plus the 5 additional charge.
        $this->assertEqualsWithDelta(60.0, $breakdown['subtotal'], 0.001);
        $this->assertEqualsWithDelta(6.0, $breakdown['vehicle_discount'], 0.001);
        $this->assertEqualsWithDelta(6.0, $breakdown['discount_on_trip'], 0.001);
        $this->assertSame('vendor', $breakdown['discount_on_trip_by']);
        $this->assertEqualsWithDelta(5.0, $breakdown['additional_charge'], 0.001);
        foreach (['provider_discount', 'coupon_discount', 'referral_discount', 'pro_discount', 'tax_amount', 'tax_status', 'total', 'security_deposit'] as $key) {
            $this->assertArrayHasKey($key, $breakdown);
        }

        $this->book()->assertCreated();
        $booked = (float) DB::table('trips')->where('user_id', '9150001')->latest('id')->value('trip_amount');
        $this->assertEqualsWithDelta($booked, $breakdown['total'], 0.01);
        // 54 after the discount plus the 5 charge, and whatever excluded tax the platform has set up.
        $tax = $breakdown['tax_status'] === 'excluded' ? (float) $breakdown['tax_amount'] : 0.0;
        $this->assertEqualsWithDelta(59.0 + $tax, $booked, 0.01);
    }
}
