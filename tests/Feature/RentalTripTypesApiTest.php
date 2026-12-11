<?php

namespace Tests\Feature;

use App\Services\System\BusinessSettingService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Rental\Support\RentalTripTypes;
use Tests\Concerns\BuildsRentalFixtures;
use Tests\TestCase;

/**
 * The customer rental API across the flow split (13 Oct plan, step 3): new trip types price and
 * book, the hidden-cart checkout replaces its draft, self-driven stays closed, and app builds
 * released before the split — no `driven_by`, `distance_wise` — still book.
 *
 * Builds its own rental module, store, schedule and vehicle inside the transaction, so it needs
 * nothing from the developer's database beyond one zone.
 */
class RentalTripTypesApiTest extends TestCase
{
    use DatabaseTransactions;
    use BuildsRentalFixtures;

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

    private function pickup(): array
    {
        return ['lat' => $this->lat, 'lng' => $this->lng, 'location_name' => 'Pickup'];
    }

    private function addToCart(array $payload, string $guest = '9100001')
    {
        return $this->postJson('/api/v1/rental/user/cart/add-to-cart', array_merge([
            'guest_id' => $guest,
            'vehicle_id' => $this->vehicleId,
            'quantity' => 1,
            'pickup_location' => $this->pickup(),
            'destination_location' => ['lat' => $this->lat, 'lng' => $this->lng, 'location_name' => 'Drop'],
            'pickup_time' => now()->addHour()->format('Y-m-d H:i:s'),
        ], $payload), $this->headers());
    }

    private function cartLines(string $guest = '9100001')
    {
        return DB::table('rental_carts')->where('user_id', $guest)->where('is_guest', 1)->get();
    }

    public function test_monthly_trip_prices_through_the_cart(): void
    {
        $this->addToCart(['driven_by' => 'driver', 'rental_type' => 'monthly', 'duration' => 2])->assertOk();

        // 900 × 2 months, less the 10% driver discount.
        $this->assertEqualsWithDelta(1620.0, (float) $this->cartLines()->first()->price, 0.001);
        $draft = DB::table('rental_cart_user_data')->where('user_id', '9100001')->first();
        $this->assertSame('monthly', $draft->rental_type);
        $this->assertSame('driver', $draft->driven_by);
        $this->assertEqualsWithDelta(1440.0, (float) $draft->estimated_hours, 0.001);
    }

    public function test_round_way_adds_the_stay_charge(): void
    {
        $start = now()->addDay()->setTime(10, 0);
        $this->addToCart([
            'driven_by' => 'driver', 'rental_type' => 'round_way', 'distance' => 100,
            'pickup_time' => $start->format('Y-m-d H:i:s'),
            'return_at' => $start->copy()->addDays(2)->format('Y-m-d H:i:s'),
        ])->assertOk();

        // (3 × 100 km + 25 × 2 stay days) less 10%.
        $this->assertEqualsWithDelta(315.0, (float) $this->cartLines()->first()->price, 0.001);
    }

    public function test_round_way_needs_a_return_time(): void
    {
        $this->addToCart(['driven_by' => 'driver', 'rental_type' => 'round_way', 'distance' => 100])->assertStatus(422);
    }

    public function test_new_client_checkout_replaces_the_draft(): void
    {
        $this->addToCart(['driven_by' => 'driver', 'rental_type' => 'hourly', 'duration' => 2])->assertOk();
        $this->addToCart(['driven_by' => 'driver', 'rental_type' => 'hourly', 'duration' => 3, 'quantity' => 2])->assertOk();

        $lines = $this->cartLines();
        $this->assertCount(1, $lines);
        $this->assertSame(2, (int) $lines->first()->quantity);
        // 20 × 3 h less 10%, for two vehicles.
        $this->assertEqualsWithDelta(108.0, (float) $lines->first()->price, 0.001);
    }

    public function test_legacy_client_still_appends_and_books_distance_wise_as_one_way(): void
    {
        $this->addToCart(['rental_type' => 'distance_wise', 'distance' => 50, 'destination_time' => 2])->assertOk();
        // The same vehicle twice is still refused for an old client, as before.
        $this->addToCart(['rental_type' => 'distance_wise', 'distance' => 50, 'destination_time' => 2])->assertStatus(403);

        $this->assertEqualsWithDelta(90.0, (float) $this->cartLines()->first()->price, 0.001);
        $this->assertSame('one_way', DB::table('rental_cart_user_data')->where('user_id', '9100001')->value('rental_type'));

        $response = $this->postJson('/api/v1/rental/user/trip/trip-booking', [
            'guest_id' => '9100001',
            'trip_amount' => 1,
            'trip_type' => 'distance_wise',
            'provider_id' => $this->storeId,
            'contact_person_name' => 'Guest',
            'contact_person_number' => '+8801700000001',
            'contact_person_email' => 'guest@example.com',
        ], $this->headers());

        $response->assertCreated();
        $trip = DB::table('trips')->where('user_id', '9100001')->latest('id')->first();
        $this->assertSame('one_way', $trip->trip_type);
        $this->assertSame('driver', $trip->driven_by);
        $detail = DB::table('trip_details')->where('trip_id', $trip->id)->first();
        $this->assertSame('one_way', $detail->rental_type);
        // Undiscounted price on the line, discount recorded beside it — as before the split.
        $this->assertEqualsWithDelta(100.0, (float) $detail->price, 0.001);
        $this->assertEqualsWithDelta(10.0, (float) $detail->discount_on_trip, 0.001);
        $this->assertSame(0, DB::table('rental_carts')->where('user_id', '9100001')->count(), 'the draft is cleared on booking');
    }

    public function test_round_way_books_with_return_time_and_stay(): void
    {
        $start = now()->addDay()->setTime(10, 0);
        $this->addToCart([
            'driven_by' => 'driver', 'rental_type' => 'round_way', 'distance' => 100,
            'pickup_time' => $start->format('Y-m-d H:i:s'),
            'return_at' => $start->copy()->addDays(2)->format('Y-m-d H:i:s'),
        ])->assertOk();

        // Booked for later: an instant booking (scheduled 0) starts now (round 5, decision 10).
        DB::table('stores')->where('id', $this->storeId)->update(['schedule_order' => 1]);
        DB::table('business_settings')->updateOrInsert(['key' => 'schedule_order'], ['value' => 1]);
        \App\CentralLogics\Helpers::clearBusinessSettingsCache();
        $this->postJson('/api/v1/rental/user/trip/trip-booking', [
            'guest_id' => '9100001', 'trip_amount' => 1, 'trip_type' => 'round_way', 'driven_by' => 'driver',
            'provider_id' => $this->storeId, 'schedule_at' => $start->format('Y-m-d H:i:s'), 'scheduled' => 1,
            'contact_person_name' => 'Guest', 'contact_person_number' => '+8801700000001', 'contact_person_email' => 'guest@example.com',
        ], $this->headers())->assertCreated();

        $trip = DB::table('trips')->where('user_id', '9100001')->latest('id')->first();
        $this->assertSame('round_way', $trip->trip_type);
        $this->assertSame(2, (int) $trip->stay_days);
        $this->assertSame($start->copy()->addDays(2)->format('Y-m-d H:i:s'), $trip->return_at);
        $this->assertSame($start->copy()->addDays(2)->format('Y-m-d H:i:s'), $trip->estimated_trip_end_time);
        $this->assertEqualsWithDelta(50.0, (float) DB::table('trip_details')->where('trip_id', $trip->id)->value('stay_charge'), 0.001);
    }

    // Rental's own "Scheduled trip" toggle must work standalone -- it must not depend on the
    // platform-wide "Schedule order" business setting (that one governs Food/Parcel).
    public function test_scheduled_trip_books_with_the_platform_wide_schedule_order_setting_off(): void
    {
        $start = now()->addDay()->setTime(10, 0);
        $this->addToCart([
            'driven_by' => 'driver', 'rental_type' => 'round_way', 'distance' => 100,
            'pickup_time' => $start->format('Y-m-d H:i:s'),
            'return_at' => $start->copy()->addDays(2)->format('Y-m-d H:i:s'),
        ])->assertOk();

        DB::table('stores')->where('id', $this->storeId)->update(['schedule_order' => 1]);
        DB::table('business_settings')->updateOrInsert(['key' => 'schedule_order'], ['value' => 0]);
        \App\CentralLogics\Helpers::clearBusinessSettingsCache();

        $this->postJson('/api/v1/rental/user/trip/trip-booking', [
            'guest_id' => '9100001', 'trip_amount' => 1, 'trip_type' => 'round_way', 'driven_by' => 'driver',
            'provider_id' => $this->storeId, 'schedule_at' => $start->format('Y-m-d H:i:s'), 'scheduled' => 1,
            'contact_person_name' => 'Guest', 'contact_person_number' => '+8801700000001', 'contact_person_email' => 'guest@example.com',
        ], $this->headers())->assertCreated();
    }

    public function test_scheduled_vehicle_search_shows_the_provider_with_the_platform_wide_schedule_order_setting_off(): void
    {
        DB::table('stores')->where('id', $this->storeId)->update(['schedule_order' => 1]);
        DB::table('business_settings')->updateOrInsert(['key' => 'schedule_order'], ['value' => 0]);
        \App\CentralLogics\Helpers::clearBusinessSettingsCache();

        $response = $this->getJson(
            '/api/v1/rental/vehicle/search?'.http_build_query(['date' => now()->addDay()->format('Y-m-d H:i:s'), 'offset' => 1, 'limit' => 50]),
            $this->headers()
        );

        $response->assertOk();
        $ids = collect($response->json('content.data') ?? $response->json('content.vehicles') ?? [])->pluck('id');
        $this->assertContains($this->vehicleId, $ids);
    }

    public function test_self_driven_is_refused_when_the_provider_does_not_offer_it(): void
    {
        $this->addToCart(['driven_by' => 'self', 'rental_type' => 'hourly', 'duration' => 2])
            ->assertStatus(403)
            ->assertJsonPath('errors.0.code', 'cart_item');

        $this->assertCount(0, $this->cartLines());
    }

    public function test_self_driven_one_way_is_not_a_valid_request(): void
    {
        $this->addToCart(['driven_by' => 'self', 'rental_type' => 'one_way', 'distance' => 10, 'destination_time' => 1])->assertStatus(403);
    }

    public function test_type_switched_off_by_the_provider_is_refused(): void
    {
        DB::table('store_configs')->updateOrInsert(['store_id' => $this->storeId], [
            'rental_driver_driven_status' => 1, 'rental_driver_driven_types' => json_encode(['hourly']),
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->addToCart(['driven_by' => 'driver', 'rental_type' => 'monthly', 'duration' => 1])->assertStatus(403);
        $this->addToCart(['driven_by' => 'driver', 'rental_type' => 'hourly', 'duration' => 1])->assertOk();
    }

    public function test_search_filters_by_flow_and_type_and_shows_pricing(): void
    {
        $search = fn (array $query) => $this->getJson('/api/v1/rental/vehicle/search?'.http_build_query($query + ['offset' => 1, 'limit' => 50]), $this->headers());

        $ids = fn ($response) => collect($response->json('content.data') ?? $response->json('content.vehicles') ?? [])->pluck('id')->all();

        $monthly = $search(['trip_type' => 'monthly', 'driven_by' => 'driver']);
        $monthly->assertOk();
        $this->assertContains($this->vehicleId, $ids($monthly));

        DB::table('vehicle_prices')->where('vehicle_id', $this->vehicleId)->where('trip_type', 'monthly')->update(['status' => 0]);
        $this->assertNotContains($this->vehicleId, $ids($search(['trip_type' => 'monthly', 'driven_by' => 'driver'])));

        // An old client asking for distance_wise finds the vehicle through its one-way rate.
        $this->assertContains($this->vehicleId, $ids($search(['trip_type' => 'distance_wise'])));
    }

    public function test_vehicle_details_carry_per_flow_pricing(): void
    {
        $detail = fn () => $this->getJson('/api/v1/rental/vehicle/get-vehicle-details/'.$this->vehicleId, $this->headers())->json('content');

        // A provider that never opened its settings offers no self-driven, whatever the vehicle says.
        $this->assertSame([], $detail()['pricing']['self']['types']);

        DB::table('store_configs')->updateOrInsert(['store_id' => $this->storeId], [
            'rental_self_driven_status' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);

        $response = $this->getJson('/api/v1/rental/vehicle/get-vehicle-details/'.$this->vehicleId, $this->headers());
        $response->assertOk();

        $content = $response->json('content');
        $this->assertSame(['hourly', 'day_wise', 'monthly', 'one_way', 'round_way'], collect($content['pricing']['driver']['types'])->pluck('trip_type')->all());
        $this->assertSame(['hourly'], collect($content['pricing']['self']['types'])->pluck('trip_type')->all());
        $this->assertTrue($content['pricing']['self']['bookable'], 'the admin has self-driven on');
        // Lowest discounted rate on offer: one-way 2 less 10%.
        $this->assertEqualsWithDelta(1.8, $content['start_from'], 0.0001);
        $this->assertArrayHasKey('hourly_price', $content, 'old fields stay for released builds');
    }

    public function test_config_lists_trip_types(): void
    {
        $response = $this->getJson('/api/v1/config', ['Accept' => 'application/json']);
        $response->assertOk();

        $types = $response->json('content.rental_trip_types') ?? $response->json('rental_trip_types');
        $this->assertSame(RentalTripTypes::DRIVER_TYPES, $types['driver_driven']['types']);
        $this->assertTrue($types['self_driven']['bookable'], 'the admin has self-driven on');
    }

    /** A guest browsing self-driven vehicles needs to know the document requirement before login,
     *  same settings RentalCustomerDocumentService enforces per-user at booking time. */
    public function test_config_lists_self_driven_document_requirements(): void
    {
        DB::table('business_settings')->updateOrInsert(['key' => \Modules\Rental\Support\RentalCustomerDocuments::SETTING_KEY], [
            'value' => json_encode(['driving_license' => 1, 'identity' => ['status' => 1, 'types' => ['national_id']]]),
        ]);

        $response = $this->getJson('/api/v1/config', ['Accept' => 'application/json']);
        $response->assertOk();

        $types = $response->json('content.rental_trip_types') ?? $response->json('rental_trip_types');
        $this->assertSame(1, $types['self_driven']['documents']['driving_license']);
        $this->assertSame(1, $types['self_driven']['documents']['identity']['status']);
        $this->assertSame(['national_id'], $types['self_driven']['documents']['identity']['types']);
    }

    public function test_new_client_one_way_needs_a_drive_time(): void
    {
        $this->addToCart(['driven_by' => 'driver', 'rental_type' => 'one_way', 'distance' => 20])->assertStatus(422);
    }

    public function test_old_client_get_cart_naming_the_type_keeps_the_saved_hours(): void
    {
        $this->addToCart(['rental_type' => 'hourly', 'estimated_hours' => 4])->assertOk();

        $this->getJson('/api/v1/rental/user/cart/get-cart?'.http_build_query(['guest_id' => '9100001', 'rental_type' => 'hourly']), $this->headers())->assertOk();

        // 20 × 4 h less 10%, not repriced at zero hours.
        $this->assertEqualsWithDelta(72.0, (float) $this->cartLines()->first()->price, 0.001);
        $this->assertEqualsWithDelta(4.0, (float) DB::table('rental_cart_user_data')->where('user_id', '9100001')->value('estimated_hours'), 0.001);
    }

    public function test_round_way_without_a_return_time_is_refused_at_booking(): void
    {
        $start = now()->addDay()->setTime(10, 0);
        $this->addToCart([
            'driven_by' => 'driver', 'rental_type' => 'round_way', 'distance' => 100,
            'pickup_time' => $start->format('Y-m-d H:i:s'),
            'return_at' => $start->copy()->addDays(2)->format('Y-m-d H:i:s'),
        ])->assertOk();
        // What a reorder leaves behind: the trip type without a return time.
        DB::table('rental_cart_user_data')->where('user_id', '9100001')->update(['return_at' => null]);

        $this->postJson('/api/v1/rental/user/trip/trip-booking', [
            'guest_id' => '9100001', 'trip_amount' => 1, 'trip_type' => 'round_way', 'driven_by' => 'driver',
            'provider_id' => $this->storeId, 'schedule_at' => $start->format('Y-m-d H:i:s'),
            'contact_person_name' => 'Guest', 'contact_person_number' => '+8801700000001', 'contact_person_email' => 'guest@example.com',
        ], $this->headers())->assertStatus(403);
    }

    public function test_deleting_a_vehicle_removes_its_rates(): void
    {
        \Modules\Rental\Entities\Vehicle::find($this->vehicleId)->delete();

        $this->assertSame(0, DB::table('vehicle_prices')->where('vehicle_id', $this->vehicleId)->count());
    }
}
