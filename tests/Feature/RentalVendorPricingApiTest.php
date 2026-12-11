<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Rental\Entities\Trips;
use Modules\Rental\Support\RentalTripTypes;
use Modules\Rental\Support\TripMeasure;
use Tests\Concerns\BuildsRentalFixtures;
use Tests\TestCase;

/**
 * The vendor app side of the flow split (13 Oct plan, step 4): vehicles save per-flow rates in the
 * new shape and still accept the pre-split shape, the old columns follow the driver rates, the
 * store's own flow switches have their endpoint, and trip edits end when the trip does.
 */
class RentalVendorPricingApiTest extends TestCase
{
    use BuildsRentalFixtures;
    use DatabaseTransactions;

    private string $token;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildRentalFixtures();

        $vendorId = (int) DB::table('stores')->where('id', $this->storeId)->value('vendor_id');
        $this->token = Str::random(40);
        DB::table('vendors')->where('id', $vendorId)->update(['auth_token' => $this->token, 'status' => 1]);
        if (DB::getSchemaBuilder()->hasColumn('vendors', 'approval_status')) {
            DB::table('vendors')->where('id', $vendorId)->update(['approval_status' => 'approved']);
        }
    }

    protected function tearDown(): void
    {
        RentalTripTypes::forget();
        parent::tearDown();
    }

    private function headers(): array
    {
        return [
            'Authorization' => 'Bearer '.$this->token,
            'vendorType' => 'owner',
            'storeId' => (string) $this->storeId,
            'moduleId' => (string) $this->moduleId,
            'Accept' => 'application/json',
        ];
    }

    private function vehiclePayload(array $pricing): array
    {
        // The app now follows the panel's vehicle rules: active category / brand, model, type, fuel,
        // transmission and a thumbnail are required.
        $categoryId = DB::table('vehicle_categories')->insertGetId(['name' => 'Pricing cat', 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $brandId = DB::table('vehicle_brands')->insertGetId(['name' => 'Pricing brand', 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);

        return array_merge([
            'category_id' => $categoryId,
            'brand_id' => $brandId,
            'model' => 'PT', 'type' => 'van', 'fuel_type' => 'diesel', 'transmission_type' => 'manual',
            'thumbnail' => \Illuminate\Http\UploadedFile::fake()->image('thumb.png'),
            'translations' => json_encode([
                ['locale' => 'en', 'key' => 'name', 'value' => 'Pricing test van'],
                ['locale' => 'en', 'key' => 'description', 'value' => 'For the flow split'],
            ]),
            'vehicle' => ['vin_number' => ['VIN-PT-'.Str::random(5)], 'license_plate_number' => ['PT-1']],
            'seating_capacity' => 7,
        ], $pricing);
    }

    private function createdVehicleId(): int
    {
        return (int) DB::table('vehicles')->where('provider_id', $this->storeId)->where('id', '!=', $this->vehicleId)->latest('id')->value('id');
    }

    public function test_new_shape_saves_both_flows_and_mirrors_driver_rates_into_old_columns(): void
    {
        $this->postJson('/api/v1/rental/vendor/vehicle/create', $this->vehiclePayload([
            'driver_driven_status' => 1,
            'self_driven_status' => 1,
            'prices' => json_encode([
                'driver' => ['hourly' => ['status' => 1, 'price' => 25], 'monthly' => ['status' => 1, 'price' => 1000], 'round_way' => ['status' => 1, 'price' => 3]],
                'self' => ['day_wise' => ['status' => 1, 'price' => 60]],
            ]),
            'driver_discount_type' => 'percent', 'driver_discount' => 5,
            'self_discount_type' => 'amount', 'self_discount' => 10,
            'round_way_stay_charge' => 30,
            'bag_capacity' => 4,
        ]), $this->headers())->assertSuccessful();

        $id = $this->createdVehicleId();
        $vehicle = DB::table('vehicles')->find($id);
        $this->assertSame(4, (int) $vehicle->bag_capacity);
        $this->assertEqualsWithDelta(30.0, (float) $vehicle->round_way_stay_charge, 0.001);
        $this->assertSame('amount', $vehicle->self_discount_type);
        // Old columns follow the driver rates for app builds released before the split.
        $this->assertSame(1, (int) $vehicle->trip_hourly);
        $this->assertEqualsWithDelta(25.0, (float) $vehicle->hourly_price, 0.001);
        $this->assertSame(0, (int) $vehicle->trip_distance);
        $this->assertSame('percent', $vehicle->discount_type);

        $rows = DB::table('vehicle_prices')->where('vehicle_id', $id)->where('status', 1)->get()
            ->mapWithKeys(fn ($row) => ["{$row->driven_by}.{$row->trip_type}" => (float) $row->price])->all();
        $this->assertEqualsCanonicalizing(['driver.hourly' => 25.0, 'driver.monthly' => 1000.0, 'driver.round_way' => 3.0, 'self.day_wise' => 60.0], $rows);
    }

    public function test_old_app_shape_still_saves_as_driver_rates(): void
    {
        $this->postJson('/api/v1/rental/vendor/vehicle/create', $this->vehiclePayload([
            'trip_hourly' => 1, 'hourly_price' => 12,
            'trip_distance' => 1, 'distance_price' => 1.5,
            'discount_type' => 'amount', 'discount_price' => 1,
        ]), $this->headers())->assertSuccessful();

        $id = $this->createdVehicleId();
        $rows = DB::table('vehicle_prices')->where('vehicle_id', $id)->where('status', 1)->pluck('price', 'trip_type')->map(fn ($p) => (float) $p)->all();
        $this->assertEqualsCanonicalizing(['hourly' => 12.0, 'one_way' => 1.5], $rows);
        $this->assertSame('amount', DB::table('vehicles')->where('id', $id)->value('driver_discount_type'));
    }

    public function test_an_enabled_type_needs_a_price(): void
    {
        $this->postJson('/api/v1/rental/vendor/vehicle/create', $this->vehiclePayload([
            'driver_driven_status' => 1,
            'prices' => ['driver' => ['hourly' => ['status' => 1, 'price' => 0]]],
        ]), $this->headers())->assertStatus(422);
    }

    public function test_vehicle_detail_lists_every_saved_rate_with_its_status(): void
    {
        DB::table('vehicle_prices')->where('vehicle_id', $this->vehicleId)->where('trip_type', 'monthly')->update(['status' => 0]);

        $content = $this->getJson('/api/v1/rental/vendor/vehicle/details/'.$this->vehicleId, $this->headers())->assertOk()->json('content');

        $monthly = collect($content['pricing']['driver']['types'])->firstWhere('trip_type', 'monthly');
        $this->assertSame(0, $monthly['status'], 'vendors see switched-off rates so their form can show them');
        $this->assertEqualsWithDelta(900.0, $monthly['price'], 0.001);
    }

    public function test_store_rental_config_round_trip(): void
    {
        $this->getJson('/api/v1/rental/vendor/rental-config', $this->headers())
            ->assertOk()
            ->assertJsonPath('content.driver.status', 1)
            ->assertJsonPath('content.self.bookable', true);

        $this->postJson('/api/v1/rental/vendor/rental-config', [
            'driver_driven_status' => 1,
            'driver_driven_types' => ['hourly', 'one_way'],
            'self_driven_status' => 0,
        ], $this->headers())->assertOk()->assertJsonPath('content.driver.types', ['hourly', 'one_way']);

        $store = \App\Models\Store::with('storeConfig')->find($this->storeId);
        $this->assertFalse(RentalTripTypes::providerAllows($store, 'driver', 'monthly'));
        $this->assertTrue(RentalTripTypes::providerAllows($store, 'driver', 'one_way'));
    }

    public function test_store_rental_config_rejects_self_driven_one_way(): void
    {
        $this->postJson('/api/v1/rental/vendor/rental-config', [
            'driver_driven_status' => 1,
            'self_driven_status' => 1,
            'self_driven_types' => ['one_way'],
        ], $this->headers())->assertStatus(422);
    }

    public function test_edited_trip_ends_when_it_should(): void
    {
        $start = now()->addDay()->setTime(9, 0);
        $trip = new Trips([
            'trip_type' => 'hourly', 'schedule_at' => $start, 'estimated_trip_end_time' => $start->copy()->addHours(3),
        ]);
        $this->assertSame($start->copy()->addHours(5)->format('Y-m-d H:i'), TripMeasure::editedEndTime($trip, $start, 5)->format('Y-m-d H:i'));

        // A legacy distance trip keeps its original 2-hour drive when only the start moves.
        $legacy = new Trips([
            'trip_type' => 'distance_wise', 'schedule_at' => $start, 'estimated_trip_end_time' => $start->copy()->addHours(2),
        ]);
        $later = $start->copy()->addHour();
        $this->assertSame($later->copy()->addHours(2)->format('Y-m-d H:i'), TripMeasure::editedEndTime($legacy, $later, 0)->format('Y-m-d H:i'));
    }

    private function trip(array $values): int
    {
        return DB::table('trips')->insertGetId($values + [
            'provider_id' => $this->storeId, 'zone_id' => $this->zoneId, 'module_id' => $this->moduleId,
            'trip_amount' => 100, 'trip_status' => 'pending', 'payment_status' => 'unpaid', 'payment_method' => 'cash_on_delivery',
            'trip_type' => 'hourly', 'driven_by' => 'driver', 'quantity' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_trip_list_filters_by_flow_and_type(): void
    {
        $oneWay = $this->trip(['trip_type' => 'one_way']);
        $legacy = $this->trip(['trip_type' => 'distance_wise']);
        $hourly = $this->trip(['trip_type' => 'hourly']);
        $self = $this->trip(['trip_type' => 'hourly', 'driven_by' => 'self']);

        $ids = fn (string $query) => collect($this->getJson('/api/v1/rental/vendor/trip/list/all?'.$query, $this->headers())
            ->assertOk()->json('content.data') ?? [])->pluck('id')->all();

        $byType = $ids('trip_type=one_way');
        $this->assertContains($oneWay, $byType);
        $this->assertContains($legacy, $byType, 'one-way finds distance-wise trips booked before the split');
        $this->assertNotContains($hourly, $byType);

        $byFlow = $ids('driven_by=self');
        $this->assertSame([$self], $byFlow);
    }

    public function test_trip_summary_counts_completed_trips(): void
    {
        $this->trip(['trip_status' => 'completed', 'completed' => now()]);
        $this->trip(['trip_status' => 'completed', 'completed' => now()->subMonths(2)]);
        $this->trip(['trip_status' => 'pending']);

        $content = $this->getJson('/api/v1/rental/vendor/trip/summary', $this->headers())->assertOk()->json('content');

        $this->assertSame(2, $content['total_completed']);
        $this->assertSame(1, $content['today']);
    }

    public function test_earning_statistics_split_by_flow(): void
    {
        foreach ([['driver', 120, 20], ['self', 80, 0]] as [$flow, $amount, $tax]) {
            DB::table('trip_transactions')->insert([
                'provider_id' => $this->storeId, 'trip_id' => $this->trip(['driven_by' => $flow]),
                'trip_amount' => $amount, 'store_amount' => $amount, 'tax' => $tax, 'driven_by' => $flow,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        $content = $this->getJson('/api/v1/rental/vendor/earning-statistics', $this->headers())->assertOk()->json('content');
        $month = $content['monthly'][now()->month - 1];

        $this->assertEqualsWithDelta(100.0, $month['driver'], 0.001, 'store_amount - tax');
        $this->assertEqualsWithDelta(80.0, $month['self'], 0.001);
        $this->assertEqualsWithDelta(180.0, $content['totals']['today'], 0.001);
    }
}
