<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Rental\Support\RentalTripTypes;
use Tests\Concerns\BuildsRentalFixtures;
use Tests\TestCase;

/**
 * Round 5 customer catalog (DECISIONS_R5 items 1, 2, 3, 7, 13, 14, 19, 20, 21, 24): open-hours
 * filter only with a pickup time, self-only vehicles hidden while self-driven can't be booked,
 * `driven_by=any`, fixed-amount discounts per trip on the card, id tie-break, the price range,
 * wishlist availability, model / engine power, `is_open`, and provider card ratings / counts.
 */
class RentalCatalogRound5Test extends TestCase
{
    use DatabaseTransactions;
    use BuildsRentalFixtures;

    private int $userId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildRentalFixtures();
        DB::table('store_configs')->updateOrInsert(['store_id' => $this->storeId], [
            'rental_driver_driven_status' => 1, 'rental_self_driven_status' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        // Provider lists and the wishlist need the module served in the zone.
        DB::table('module_zone')->insert(['module_id' => $this->moduleId, 'zone_id' => $this->zoneId]);
        $this->userId = DB::table('users')->insertGetId([
            'f_name' => 'Cat', 'l_name' => 'Five', 'phone' => '+88016'.random_int(10000000, 99999999),
            'email' => 'c5-'.Str::random(6).'@example.com', 'password' => bcrypt('secret'),
            'created_at' => now(), 'updated_at' => now(),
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

    /** A copy of the fixture vehicle with its own rates. */
    private function addVehicle(array $attributes, array $prices): int
    {
        $row = (array) DB::table('vehicles')->where('id', $this->vehicleId)->first();
        unset($row['id']);
        $id = DB::table('vehicles')->insertGetId(array_merge($row, ['slug' => 'v-'.Str::random(6)], $attributes));
        foreach ($prices as [$flow, $type, $price]) {
            DB::table('vehicle_prices')->insert(['vehicle_id' => $id, 'driven_by' => $flow, 'trip_type' => $type, 'price' => $price,
                'status' => 1, 'created_at' => now(), 'updated_at' => now()]);
        }
        DB::table('vehicle_identities')->insert(['vehicle_id' => $id, 'provider_id' => $this->storeId, 'vin_number' => 'VIN'.Str::random(6),
            'license_plate_number' => 'PL'.Str::random(4), 'created_at' => now(), 'updated_at' => now()]);

        return $id;
    }

    private function selfOnlyVehicle(): int
    {
        return $this->addVehicle(['name' => 'Self only', 'driver_driven_status' => 0, 'self_driven_status' => 1], [['self', 'hourly', 15]]);
    }

    private function list(string $path, array $query = []): \Illuminate\Testing\TestResponse
    {
        return $this->getJson('/api/v1/rental/vehicle/'.$path.'?'.http_build_query($query + ['offset' => 1, 'limit' => 50]), $this->headers())->assertOk();
    }

    private function ids(\Illuminate\Testing\TestResponse $response): array
    {
        return collect($response->json('content.data'))->pluck('id')->all();
    }

    private function search(array $query): array
    {
        return $this->ids($this->list('search', $query + ['provider_id' => $this->storeId]));
    }

    private function closedNow(): void
    {
        // Open only on a day that isn't today.
        DB::table('store_schedule')->where('store_id', $this->storeId)->delete();
        DB::table('store_schedule')->insert(['store_id' => $this->storeId, 'day' => (int) now()->addDays(2)->format('w'),
            'opening_time' => '00:00:00', 'closing_time' => '23:59:59', 'created_at' => now(), 'updated_at' => now()]);
    }

    // 1. Open hours only with a pickup time ---------------------------------------------------

    public function test_open_hours_filter_applies_only_when_a_pickup_time_is_sent(): void
    {
        $this->closedNow();

        $this->assertContains($this->vehicleId, $this->ids($this->list('get-provider-vehicles', ['provider_id' => $this->storeId])));
        $this->assertContains($this->vehicleId, $this->search(['driven_by' => 'driver']));
        $this->assertNotContains($this->vehicleId, $this->search(['driven_by' => 'driver', 'date' => now()->subMinute()->format('Y-m-d H:i:s')]));
    }

    // 2 + 3. Self-only vehicles and driven_by=any ---------------------------------------------

    public function test_self_only_vehicle_is_listed_only_while_self_driven_is_bookable(): void
    {
        $selfOnly = $this->selfOnlyVehicle();
        $topRated = fn () => $this->ids($this->list('top-rated'));

        $this->assertContains($selfOnly, $topRated());
        $this->assertContains($selfOnly, $this->search(['driven_by' => 'self']));
        $this->assertContains($selfOnly, $this->ids($this->list('get-provider-vehicles', ['provider_id' => $this->storeId])));

        $this->activatePaymentGateway(false);

        $this->assertNotContains($selfOnly, $topRated());
        $this->assertContains($this->vehicleId, $topRated());
        $this->assertSame([], $this->search(['driven_by' => 'self']));
        $this->assertSame([$this->vehicleId], $this->ids($this->list('get-provider-vehicles', ['provider_id' => $this->storeId])));
    }

    public function test_any_is_the_default_for_provider_pages_and_category_browse_only(): void
    {
        $selfOnly = $this->selfOnlyVehicle();
        $category = (int) (DB::table('vehicles')->max('category_id') ?? 0) + 1000;
        DB::table('vehicles')->whereIn('id', [$this->vehicleId, $selfOnly])->update(['category_id' => $category]);

        $this->assertEqualsCanonicalizing([$this->vehicleId, $selfOnly], $this->ids($this->list('get-provider-vehicles', ['provider_id' => $this->storeId])));
        $this->assertEqualsCanonicalizing([$this->vehicleId, $selfOnly], $this->search(['category_ids' => json_encode([$category])]));
        $this->assertEqualsCanonicalizing([$this->vehicleId, $selfOnly], $this->search(['driven_by' => 'any']));
        // An explicit option keeps its behaviour; no option and no category stays driver-driven.
        $this->assertSame([$this->vehicleId], $this->search(['driven_by' => 'driver', 'category_ids' => json_encode([$category])]));
        $this->assertSame([$this->vehicleId], $this->search([]));
        $this->assertSame([$this->vehicleId], $this->ids($this->list('get-provider-vehicles', ['provider_id' => $this->storeId, 'driven_by' => 'driver'])));
        // any + a type: only vehicles offering that type in a flow that has it.
        $this->assertSame([$this->vehicleId], $this->search(['driven_by' => 'any', 'trip_type' => 'one_way']));
    }

    // 7. Fixed-amount discount is per trip ----------------------------------------------------

    public function test_amount_discount_leaves_the_card_rate_whole_and_sends_the_trip_discount(): void
    {
        DB::table('vehicles')->where('id', $this->vehicleId)->update(['driver_discount_type' => 'amount', 'driver_discount' => 5]);
        DB::table('vehicle_prices')->where('vehicle_id', $this->vehicleId)->where('driven_by', 'self')->update(['status' => 0]);

        $content = $this->getJson('/api/v1/rental/vehicle/get-vehicle-details/'.$this->vehicleId, $this->headers())->assertOk()->json('content');
        $hourly = collect($content['pricing']['driver']['types'])->firstWhere('trip_type', 'hourly');
        $this->assertEqualsWithDelta(20.0, $hourly['discounted_price'], 0.0001);
        $this->assertEqualsWithDelta(5.0, $content['pricing']['driver']['trip_discount'], 0.0001);
        $this->assertSame('amount', $content['pricing']['driver']['discount_type']);
        // Lowest rate on offer: one-way $2, whole.
        $this->assertEqualsWithDelta(2.0, $content['start_from'], 0.0001);
        $this->assertSame('driver', $content['start_from_driven_by']);

        // Search filters on the same figure: $20 is inside 19.5–20, $15 would not be.
        $this->assertSame([$this->vehicleId], $this->search(['driven_by' => 'driver', 'trip_type' => 'hourly', 'min_price' => 19.5, 'max_price' => 20]));
        $this->assertSame([], $this->search(['driven_by' => 'driver', 'trip_type' => 'hourly', 'min_price' => 14, 'max_price' => 15.5]));

        // Percent stays per unit: 10% off $20.
        DB::table('vehicles')->where('id', $this->vehicleId)->update(['driver_discount_type' => 'percent', 'driver_discount' => 10]);
        $content = $this->getJson('/api/v1/rental/vehicle/get-vehicle-details/'.$this->vehicleId, $this->headers())->json('content');
        $this->assertEqualsWithDelta(18.0, collect($content['pricing']['driver']['types'])->firstWhere('trip_type', 'hourly')['discounted_price'], 0.0001);
        $this->assertEqualsWithDelta(0.0, $content['pricing']['driver']['trip_discount'], 0.0001);
    }

    // 13. Paging tie-break --------------------------------------------------------------------

    public function test_price_sort_pages_through_ties_without_repeats(): void
    {
        $twin = $this->addVehicle(['name' => 'Twin'], [['driver', 'hourly', 20]]);
        $page = fn (int $offset) => $this->ids($this->list('search', [
            'provider_id' => $this->storeId, 'driven_by' => 'driver', 'trip_type' => 'hourly', 'sortby_price' => 'asc', 'limit' => 1, 'offset' => $offset,
        ]));

        $this->assertSame([[$this->vehicleId], [$twin]], [$page(1), $page(2)]);
    }

    // 14. Price range ---------------------------------------------------------------------------

    public function test_price_range_has_decimals_follows_the_results_and_min_works_alone(): void
    {
        $this->setPrices([['driver', 'hourly', 20.5]]);
        $dear = $this->addVehicle(['name' => 'Dear wagon', 'driver_discount' => 0], [['driver', 'hourly', 50.25]]);
        $range = fn (array $query) => $this->list('search', $query + ['provider_id' => $this->storeId, 'driven_by' => 'driver', 'trip_type' => 'hourly'])->json('content');

        $all = $range([]);
        $this->assertEqualsWithDelta(18.45, $all['min_price'], 0.0001);
        $this->assertEqualsWithDelta(50.25, $all['max_price'], 0.0001);

        // Same filters except price: a name search narrows the range, a price filter doesn't.
        $named = $range(['name' => 'Dear']);
        $this->assertEqualsWithDelta(50.25, $named['min_price'], 0.0001);
        $priced = $range(['min_price' => 30]);
        $this->assertEqualsWithDelta(18.45, $priced['min_price'], 0.0001);
        $this->assertSame([$dear], collect($priced['data'])->pluck('id')->all(), 'Min works without Max');
        $this->assertSame([$this->vehicleId], collect($range(['max_price' => 18.45])['data'])->pluck('id')->all(), 'Max is inclusive');
    }

    // 19. Wishlist ------------------------------------------------------------------------------

    public function test_wishlist_keeps_unavailable_vehicles_flagged(): void
    {
        DB::table('rental_wishlishes')->insert(['user_id' => $this->userId, 'vehicle_id' => $this->vehicleId, 'created_at' => now(), 'updated_at' => now()]);
        $wishlist = fn () => $this->actingAs(\App\Models\User::findOrFail($this->userId), 'api')
            ->getJson('/api/v1/rental/user/wish-list?offset=1&limit=10', $this->headers() + ['Authorization' => 'Bearer test'])
            ->assertOk()->json('content.vehicles');

        $this->assertTrue($wishlist()[0]['is_available']);

        DB::table('vehicles')->where('id', $this->vehicleId)->update(['status' => 0]);
        $rows = $wishlist();
        $this->assertSame($this->vehicleId, $rows[0]['id']);
        $this->assertFalse($rows[0]['is_available']);

        // Self-only and self-driven not bookable: unavailable too.
        DB::table('vehicles')->where('id', $this->vehicleId)->update(['status' => 1, 'driver_driven_status' => 0]);
        $this->activatePaymentGateway(false);
        $this->assertFalse($wishlist()[0]['is_available']);
    }

    // 20 + 21. Payload fields and is_open ------------------------------------------------------

    public function test_vehicle_payloads_carry_model_engine_power_and_provider_open_state(): void
    {
        DB::table('vehicles')->where('id', $this->vehicleId)->update(['model' => 'X5', 'engine_power' => 300]);

        $detail = fn (array $query = []) => $this->getJson('/api/v1/rental/vehicle/get-vehicle-details/'.$this->vehicleId.'?'.http_build_query($query), $this->headers())->assertOk()->json('content');
        $content = $detail();
        $this->assertSame('X5', $content['model']);
        $this->assertEquals(300, $content['engine_power']);
        $this->assertTrue($content['provider']['is_open']);

        $listed = collect($this->list('search', ['provider_id' => $this->storeId])->json('content.data'))->firstWhere('id', $this->vehicleId);
        $this->assertSame('X5', $listed['model']);
        $this->assertArrayHasKey('engine_power', $listed);

        $this->closedNow();
        $openDay = now()->addDays(2)->setTime(10, 0)->format('Y-m-d H:i:s');
        $this->assertFalse($detail()['provider']['is_open']);
        $this->assertTrue($detail(['date' => $openDay])['provider']['is_open']);

        $provider = fn (array $query = []) => $this->getJson('/api/v1/rental/provider/get-provider-details/'.$this->storeId.'?'.http_build_query($query), $this->headers())->assertOk()->json('content');
        $this->assertFalse($provider()['is_open']);
        $this->assertTrue($provider(['date' => $openDay])['is_open']);
    }

    // 24. Provider cards ------------------------------------------------------------------------

    public function test_provider_cards_carry_rating_and_count_active_vehicles_only(): void
    {
        $this->addVehicle(['name' => 'Off car', 'status' => 0], [['driver', 'hourly', 30]]);
        DB::table('stores')->where('id', $this->storeId)->update(['rating' => json_encode([1 => 0, 2 => 0, 3 => 0, 4 => 1, 5 => 1])]);

        foreach (['popular', 'latest'] as $list) {
            $card = collect($this->getJson('/api/v1/rental/provider/'.$list.'?offset=1&limit=50', $this->headers())->assertOk()->json('content.data'))
                ->firstWhere('id', $this->storeId);
            $this->assertNotNull($card, $list);
            $this->assertSame(1, $card['vehicles_count'], $list);
            $this->assertEqualsWithDelta(4.5, $card['avg_rating'], 0.001, $list);
            $this->assertSame(2, $card['rating_count'], $list);
        }

        // Units of active vehicles only: the fixture's two, not the inactive car's.
        $content = $this->getJson('/api/v1/rental/vehicle/get-vehicle-details/'.$this->vehicleId, $this->headers())->assertOk()->json('content');
        $this->assertSame(2, (int) $content['provider']['provider_total_vehicle_count']);
        $this->assertSame(2, (int) $this->getJson('/api/v1/rental/provider/get-provider-details/'.$this->storeId, $this->headers())->json('content.total_vehicle_count'));
    }
}
