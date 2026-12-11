<?php

namespace Tests\Feature;

use App\Models\EmployeeRole;
use App\Models\VendorEmployee;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Modules\Rental\Services\Report\ProviderEarningStatisticsService;
use Modules\Rental\Support\RentalTripTypes;
use Tests\Concerns\BuildsRentalFixtures;
use Tests\TestCase;

/**
 * Round 5 vendor app API decisions: one earnings rule and week (6), the panel's vehicle form rules
 * and SEO meta (15), employee permissions (16), partial business setup saves (17), and trip
 * status counts / taxonomy counts / busy units / active drivers (26).
 */
class RentalVendorApiRound5Test extends TestCase
{
    use BuildsRentalFixtures;
    use DatabaseTransactions;

    private string $token;

    private int $vendorId;

    private int $categoryId;

    private int $brandId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildRentalFixtures();
        Storage::fake('public');

        $this->vendorId = (int) DB::table('stores')->where('id', $this->storeId)->value('vendor_id');
        $this->token = Str::random(40);
        DB::table('vendors')->where('id', $this->vendorId)->update(['auth_token' => $this->token, 'status' => 1]);

        $this->categoryId = DB::table('vehicle_categories')->insertGetId(['name' => 'R5 cat', 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $this->brandId = DB::table('vehicle_brands')->insertGetId(['name' => 'R5 brand', 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('vehicles')->where('id', $this->vehicleId)->update(['category_id' => $this->categoryId, 'brand_id' => $this->brandId]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        RentalTripTypes::forget();
        parent::tearDown();
    }

    private function headers(?string $token = null, string $type = 'owner'): array
    {
        return [
            'Authorization' => 'Bearer '.($token ?? $this->token),
            'vendorType' => $type,
            'storeId' => (string) $this->storeId,
            'moduleId' => (string) $this->moduleId,
            'Accept' => 'application/json',
        ];
    }

    private function employeeToken(array $modules): string
    {
        $role = EmployeeRole::forceCreate(['name' => 'r5 role', 'modules' => json_encode($modules), 'status' => 1, 'store_id' => $this->storeId]);
        $employee = VendorEmployee::forceCreate([
            'f_name' => 'R5', 'l_name' => 'Employee', 'email' => 'r5-'.Str::random(8).'@example.test',
            'phone' => '+8801'.random_int(100000000, 999999999), 'password' => bcrypt('Secret#1234'),
            'employee_role_id' => $role->id, 'vendor_id' => $this->vendorId, 'store_id' => $this->storeId,
            'status' => 1, 'is_logged_in' => 1, 'auth_token' => Str::random(40),
        ]);
        return $employee->auth_token;
    }

    private function trip(array $overrides = []): int
    {
        return DB::table('trips')->insertGetId($overrides + [
            'provider_id' => $this->storeId, 'zone_id' => $this->zoneId, 'pickup_zone_id' => $this->zoneId, 'module_id' => $this->moduleId,
            'user_id' => 9100019, 'is_guest' => 1, 'trip_amount' => 100, 'tax_amount' => 0,
            'trip_status' => 'pending', 'payment_status' => 'unpaid', 'payment_method' => 'cash_payment',
            'trip_type' => 'hourly', 'driven_by' => 'driver', 'quantity' => 1, 'scheduled' => 0,
            'schedule_at' => now(), 'created_at' => now(), 'updated_at' => now(), 'checked' => 1,
            'user_info' => json_encode(['contact_person_name' => 'Guest', 'contact_person_number' => '1', 'contact_person_email' => 'g@x.y']),
        ]);
    }

    private function transaction(float $storeAmount, float $tax, Carbon $at): void
    {
        DB::table('trip_transactions')->insert([
            'provider_id' => $this->storeId, 'vendor_id' => $this->vendorId, 'trip_id' => $this->trip(['trip_status' => 'completed']),
            'zone_id' => $this->zoneId, 'module_id' => $this->moduleId, 'trip_amount' => $storeAmount + $tax,
            'store_amount' => $storeAmount, 'admin_commission' => 0, 'tax' => $tax, 'admin_expense' => 0, 'store_expense' => 0,
            'discount_amount_by_store' => 0, 'additional_charge' => 0, 'ref_bonus_amount' => 0, 'is_subscribed' => 0,
            'commission_percentage' => 0, 'admin_net_income' => 0, 'pro_discount' => 0, 'driven_by' => 'driver',
            'extra_time_amount' => 0, 'pass_through_amount' => 0, 'created_at' => $at, 'updated_at' => $at,
        ]);
    }

    private function vehiclePayload(array $overrides = []): array
    {
        return array_merge([
            'category_id' => $this->categoryId,
            'brand_id' => $this->brandId,
            'translations' => json_encode([
                ['locale' => 'en', 'key' => 'name', 'value' => 'R5 van'],
                ['locale' => 'en', 'key' => 'description', 'value' => 'Round five'],
            ]),
            'model' => 'X1', 'type' => 'van', 'fuel_type' => 'diesel', 'transmission_type' => 'manual', 'seating_capacity' => 7,
            'vehicle' => ['vin_number' => ['VIN-R5-'.Str::random(6)], 'license_plate_number' => ['R5-'.Str::random(4)]],
            'thumbnail' => UploadedFile::fake()->image('thumb.png'),
            'trip_hourly' => 1, 'hourly_price' => 12, 'discount_type' => 'percent', 'discount_price' => 0,
        ], $overrides);
    }

    // --- 6: earnings and periods ---

    public function test_week_starts_monday_and_is_clamped_to_the_month(): void
    {
        $starts = ProviderEarningStatisticsService::periodStarts(Carbon::parse('2026-10-15 10:00:00'));
        $this->assertSame('2026-10-12 00:00:00', $starts['this_week']->toDateTimeString());

        // Thursday 1 Oct: the Monday is in September, so the week starts with the month.
        $starts = ProviderEarningStatisticsService::periodStarts(Carbon::parse('2026-10-01 10:00:00'));
        $this->assertSame('2026-10-01 00:00:00', $starts['this_week']->toDateTimeString());
        $this->assertSame($starts['this_month']->toDateTimeString(), $starts['this_week']->toDateTimeString());
    }

    /** Provider screens include the tax (settled 2026-11-16), as the Business overview counts it. */
    public function test_profile_stats_and_earning_statistics_use_one_rule_with_tax(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-10-01 12:00:00'));
        $this->transaction(100, 10, now()->subHour());                       // today
        $this->transaction(50, 5, Carbon::parse('2026-09-29 12:00:00'));      // same Monday week, last month

        $stats = $this->getJson('/api/v1/rental/vendor/profile', $this->headers())->assertOk()->json('content');
        $totals = $this->getJson('/api/v1/rental/vendor/earning-statistics', $this->headers())->assertOk()->json('content.totals');

        $this->assertEqualsWithDelta(100.0, $stats['todays_earning'], 0.001);
        $this->assertEqualsWithDelta(100.0, $stats['this_week_earning'], 0.001, 'the week never reaches into last month');
        $this->assertEqualsWithDelta(100.0, $stats['this_month_earning'], 0.001);
        $this->assertEqualsWithDelta($stats['todays_earning'], $totals['today'], 0.001);
        $this->assertEqualsWithDelta($stats['this_week_earning'], $totals['this_week'], 0.001);
        $this->assertEqualsWithDelta($stats['this_month_earning'], $totals['this_month'], 0.001);
    }

    public function test_earning_statistics_without_month_has_no_daily_key(): void
    {
        $content = $this->getJson('/api/v1/rental/vendor/earning-statistics?year=2026', $this->headers())->assertOk()->json('content');

        $this->assertArrayNotHasKey('daily', $content);
        $this->assertCount(12, $content['monthly']);
    }

    public function test_earning_statistics_with_month_lists_every_day_and_adds_up_to_the_monthly_figure(): void
    {
        $this->transaction(100, 10, Carbon::parse('2026-03-02 09:00:00'));                       // driver, 100 (tax included)
        $this->transaction(50, 5, Carbon::parse('2026-03-02 18:00:00'));                         // driver, 50
        $this->transaction(40, 0, Carbon::parse('2026-03-31 23:30:00'));                         // last day
        $this->transaction(70, 0, Carbon::parse('2026-04-01 00:10:00'));                         // other month, must not count
        DB::table('trip_transactions')->where('store_amount', 40)->update(['driven_by' => 'self']);

        $content = $this->getJson('/api/v1/rental/vendor/earning-statistics?year=2026&month=3', $this->headers())->assertOk()->json('content');

        $this->assertSame(3, $content['month']);
        $this->assertCount(31, $content['daily']);
        $this->assertSame(range(1, 31), array_column($content['daily'], 'day'));
        $this->assertEqualsWithDelta(150.0, $content['daily'][1]['driver'], 0.001);
        $this->assertEqualsWithDelta(0.0, $content['daily'][1]['self'], 0.001);
        $this->assertEqualsWithDelta(40.0, $content['daily'][30]['self'], 0.001);
        $this->assertEqualsWithDelta(0.0, $content['daily'][0]['total'], 0.001);

        $march = $content['monthly'][2];
        $this->assertEqualsWithDelta($march['total'], array_sum(array_column($content['daily'], 'total')), 0.001);
        $this->assertEqualsWithDelta($march['driver'], array_sum(array_column($content['daily'], 'driver')), 0.001);
        $this->assertEqualsWithDelta($march['self'], array_sum(array_column($content['daily'], 'self')), 0.001);
    }

    public function test_earning_statistics_daily_has_the_right_number_of_days(): void
    {
        $this->assertCount(30, $this->getJson('/api/v1/rental/vendor/earning-statistics?year=2026&month=4', $this->headers())->assertOk()->json('content.daily'));
        $this->assertCount(29, $this->getJson('/api/v1/rental/vendor/earning-statistics?year=2024&month=2', $this->headers())->assertOk()->json('content.daily'));
        $this->assertCount(28, $this->getJson('/api/v1/rental/vendor/earning-statistics?year=2026&month=2', $this->headers())->assertOk()->json('content.daily'));
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('badMonths')]
    public function test_earning_statistics_rejects_a_bad_month(string $month): void
    {
        $this->getJson('/api/v1/rental/vendor/earning-statistics?year=2026&month='.$month, $this->headers())->assertStatus(422);
    }

    public static function badMonths(): array
    {
        return ['zero' => ['0'], 'thirteen' => ['13'], 'text' => ['abc']];
    }

    // --- 26: trip summary ---

    public function test_trip_summary_has_per_status_counts(): void
    {
        $this->trip(['trip_status' => 'pending']);
        $this->trip(['trip_status' => 'pending']);
        $this->trip(['trip_status' => 'confirmed']);
        $this->trip(['trip_status' => 'completed', 'completed' => now()]);

        $content = $this->getJson('/api/v1/rental/vendor/trip/summary', $this->headers())->assertOk()->json('content');

        $this->assertSame(2, $content['status_counts']['pending']);
        $this->assertSame(1, $content['status_counts']['confirmed']);
        $this->assertSame(1, $content['status_counts']['completed']);
        $this->assertSame(4, $content['status_counts']['all']);
        $this->assertSame(1, $content['total_completed']);
        $this->assertLessThanOrEqual($content['this_month'], $content['this_week']);
    }

    // --- 15: vehicle add / edit ---

    public function test_vehicle_create_uses_panel_rules_with_optional_bag_capacity_and_saves_meta(): void
    {
        $this->postJson('/api/v1/rental/vendor/vehicle/create', $this->vehiclePayload([
            'meta_title' => 'R5 meta', 'meta_description' => 'R5 meta description', 'meta_index' => 1,
        ]), $this->headers())->assertSuccessful();

        $id = (int) DB::table('vehicles')->where('provider_id', $this->storeId)->where('model', 'X1')->value('id');
        $this->assertNotSame(0, $id);
        $this->assertNull(DB::table('vehicles')->where('id', $id)->value('bag_capacity'));
        $this->assertSame('R5 van', DB::table('vehicles')->where('id', $id)->value('name'));
        $this->assertSame('R5 meta', DB::table('vehicle_seo_data')->where('vehicle_id', $id)->value('title'));

        $edit = $this->getJson('/api/v1/rental/vendor/vehicle/edit/'.$id, $this->headers())->assertOk()->json('content');
        $this->assertSame('R5 meta', $edit['seo_data']['title']);

        // An update that doesn't send the SEO step leaves it alone.
        $vin = DB::table('vehicle_identities')->where('vehicle_id', $id)->value('vin_number');
        $plate = DB::table('vehicle_identities')->where('vehicle_id', $id)->value('license_plate_number');
        $payload = $this->vehiclePayload(['bag_capacity' => 3, 'vehicle' => ['vin_number' => [$vin], 'license_plate_number' => [$plate]]]);
        unset($payload['thumbnail']);
        $this->postJson('/api/v1/rental/vendor/vehicle/update/'.$id, $payload, $this->headers())->assertSuccessful();
        $this->assertSame(3, (int) DB::table('vehicles')->where('id', $id)->value('bag_capacity'));
        $this->assertSame('R5 meta', DB::table('vehicle_seo_data')->where('vehicle_id', $id)->value('title'));
    }

    public function test_vehicle_create_refuses_what_the_panel_refuses(): void
    {
        $url = '/api/v1/rental/vendor/vehicle/create';

        $this->postJson($url, $this->vehiclePayload(['bag_capacity' => 0]), $this->headers())
            ->assertStatus(422);
        $this->postJson($url, $this->vehiclePayload(['vehicle' => ['vin_number' => ['DUP-1', 'dup-1'], 'license_plate_number' => ['P-1', 'P-2']]]), $this->headers())
            ->assertStatus(422);
        $taken = DB::table('vehicle_identities')->where('vehicle_id', $this->vehicleId)->value('vin_number');
        $this->postJson($url, $this->vehiclePayload(['vehicle' => ['vin_number' => [$taken], 'license_plate_number' => ['NEW-PL']]]), $this->headers())
            ->assertStatus(422);
        DB::table('vehicle_brands')->where('id', $this->brandId)->update(['status' => 0]);
        $this->postJson($url, $this->vehiclePayload(), $this->headers())->assertStatus(422);
        DB::table('vehicle_brands')->where('id', $this->brandId)->update(['status' => 1]);
        $this->postJson($url, $this->vehiclePayload(['translations' => json_encode([['locale' => 'en', 'key' => 'name', 'value' => '']])]), $this->headers())
            ->assertStatus(422);
        $this->postJson($url, $this->vehiclePayload(['model' => '']), $this->headers())->assertStatus(422);
    }

    // --- 16: permissions ---

    public function test_employee_needs_the_role_module_owner_always_passes(): void
    {
        $token = $this->employeeToken(['trip']);
        $headers = $this->headers($token, 'employee');

        $this->getJson('/api/v1/rental/vendor/trip/summary', $headers)->assertOk();
        $this->getJson('/api/v1/rental/vendor/vehicle/list', $headers)->assertForbidden()->assertJsonPath('errors.0.code', 'permission');
        $this->getJson('/api/v1/rental/vendor/driver/list', $headers)->assertForbidden();
        $this->getJson('/api/v1/rental/vendor/get-earning-report', $headers)->assertForbidden();
        $this->postJson('/api/v1/rental/vendor/update-business-setup', ['schedule_trip' => 1], $headers)->assertForbidden();
        $this->postJson('/api/v1/rental/vendor/profile/update', ['f_name' => 'X'], $headers)->assertForbidden()->assertJsonPath('errors.0.code', 'owner_only');

        // business_section grants store_setup, as on the panel.
        $setup = $this->headers($this->employeeToken(['business_section', 'vehicle']), 'employee');
        $this->getJson('/api/v1/rental/vendor/rental-config', $setup)->assertOk();
        $this->getJson('/api/v1/rental/vendor/vehicle/list', $setup)->assertOk();
        $this->getJson('/api/v1/rental/vendor/category/list', $setup)->assertOk();

        $this->getJson('/api/v1/rental/vendor/vehicle/list', $this->headers())->assertOk();
        $this->getJson('/api/v1/rental/vendor/driver/list', $this->headers())->assertOk();
    }

    // --- 17: business setup ---

    public function test_business_setup_keeps_what_is_not_sent(): void
    {
        DB::table('stores')->where('id', $this->storeId)->update([
            'gst' => json_encode(['status' => 1, 'code' => 'GST-9']), 'delivery_time' => '10-20 min', 'schedule_order' => 0,
        ]);
        $zones = DB::table('stores')->where('id', $this->storeId)->value('pickup_zone_id');

        $this->postJson('/api/v1/rental/vendor/update-business-setup', ['schedule_trip' => 1], $this->headers())->assertOk();

        $store = DB::table('stores')->find($this->storeId);
        $this->assertSame(1, (int) $store->schedule_order);
        $this->assertSame($zones, $store->pickup_zone_id);
        $this->assertSame(['status' => 1, 'code' => 'GST-9'], json_decode($store->gst, true));
        $this->assertSame('10-20 min', $store->delivery_time);
        $this->assertSame('Rental test provider', $store->name);

        $this->postJson('/api/v1/rental/vendor/update-business-setup', [
            'translations' => [['locale' => 'en', 'key' => 'name', 'value' => ''], ['locale' => 'en', 'key' => 'address', 'value' => 'Road 1']],
        ], $this->headers())->assertStatus(422);

        $this->postJson('/api/v1/rental/vendor/update-business-setup', ['minimum_pickup_time' => 5], $this->headers())->assertStatus(422);
    }

    public function test_business_setup_saves_the_meta_data_settings(): void
    {
        $this->postJson('/api/v1/rental/vendor/update-business-setup', [
            'meta_title' => 'Best rentals', 'meta_description' => 'Cars and vans for every trip',
            'meta_index' => 0, 'meta_no_follow' => 'nofollow', 'meta_no_snippet' => 'nosnippet',
            'meta_max_snippet' => 1, 'meta_max_snippet_value' => 120,
            'meta_max_image_preview' => 1, 'meta_max_image_preview_value' => 'large',
        ], $this->headers())->assertOk();

        $store = DB::table('stores')->find($this->storeId);
        $meta = json_decode($store->meta_data, true);

        $this->assertSame('Best rentals', $store->meta_title);
        $this->assertSame('Cars and vans for every trip', $store->meta_description);
        $this->assertSame(0, (int) $meta['meta_index']);
        $this->assertSame('nofollow', $meta['meta_no_follow']);
        $this->assertSame('nosnippet', $meta['meta_no_snippet']);
        $this->assertSame(1, $meta['meta_max_snippet']);
        $this->assertSame(120, $meta['meta_max_snippet_value']);
        $this->assertSame('large', $meta['meta_max_image_preview_value']);
    }

    public function test_business_setup_without_meta_fields_keeps_the_saved_meta_data(): void
    {
        DB::table('stores')->where('id', $this->storeId)->update([
            'meta_title' => 'Kept', 'meta_description' => 'Kept too', 'meta_data' => json_encode(['meta_index' => 0, 'meta_no_follow' => 'nofollow']),
        ]);

        $this->postJson('/api/v1/rental/vendor/update-business-setup', ['schedule_trip' => 1], $this->headers())->assertOk();

        $store = DB::table('stores')->find($this->storeId);
        $this->assertSame('Kept', $store->meta_title);
        $this->assertSame('Kept too', $store->meta_description);
        $this->assertSame('nofollow', json_decode($store->meta_data, true)['meta_no_follow']);
    }

    public function test_business_setup_still_takes_meta_title_inside_translations(): void
    {
        $this->postJson('/api/v1/rental/vendor/update-business-setup', [
            'translations' => [
                ['locale' => 'en', 'key' => 'name', 'value' => 'Rental test provider'],
                ['locale' => 'en', 'key' => 'address', 'value' => 'Road 1'],
                ['locale' => 'en', 'key' => 'meta_title', 'value' => 'From translations'],
            ],
        ], $this->headers())->assertOk();

        $this->assertSame('From translations', DB::table('stores')->where('id', $this->storeId)->value('meta_title'));
    }

    public function test_business_setup_rejects_an_over_long_meta_title(): void
    {
        $this->postJson('/api/v1/rental/vendor/update-business-setup', ['meta_title' => str_repeat('a', 101)], $this->headers())->assertStatus(422);
    }

    // --- 26: taxonomy, units, drivers ---

    public function test_category_list_is_active_only_with_vendor_vehicle_counts(): void
    {
        $unused = DB::table('vehicle_categories')->insertGetId(['name' => 'R5 unused', 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $inactive = DB::table('vehicle_categories')->insertGetId(['name' => 'R5 off', 'status' => 0, 'created_at' => now(), 'updated_at' => now()]);

        $rows = collect($this->getJson('/api/v1/rental/vendor/category/list?limit=200', $this->headers())->assertOk()->json('content.data'))->keyBy('id');
        $this->assertTrue($rows->has($unused));
        $this->assertFalse($rows->has($inactive));
        $this->assertSame(1, $rows[$this->categoryId]['vehicle_count']);
        $this->assertSame(0, $rows[$unused]['vehicle_count']);

        $used = collect($this->getJson('/api/v1/rental/vendor/category/list?limit=200&with_vehicles=1', $this->headers())->assertOk()->json('content.data'))->pluck('id');
        $this->assertTrue($used->contains($this->categoryId));
        $this->assertFalse($used->contains($unused));

        $brands = collect($this->getJson('/api/v1/rental/vendor/brand/list?limit=200&with_vehicles=1', $this->headers())->assertOk()->json('content.data'));
        $this->assertSame(1, $brands->firstWhere('id', $this->brandId)['vehicle_count']);
    }

    public function test_units_carry_busy_and_driver_list_hides_inactive(): void
    {
        [$busyUnit, $freeUnit] = DB::table('vehicle_identities')->where('vehicle_id', $this->vehicleId)->orderBy('id')->pluck('id')->all();

        $other = $this->trip(['trip_status' => 'confirmed', 'schedule_at' => now()->addHour(), 'estimated_trip_end_time' => now()->addHours(3)]);
        $detailId = DB::table('trip_details')->insertGetId(['trip_id' => $other, 'vehicle_id' => $this->vehicleId, 'quantity' => 1,
            'vehicle_details' => json_encode(['name' => 'Test sedan']), 'created_at' => now(), 'updated_at' => now()]);
        DB::table('trip_vehicle_details')->insert(['trip_id' => $other, 'trip_details_id' => $detailId, 'vehicle_id' => $this->vehicleId,
            'vehicle_identity_id' => $busyUnit, 'is_completed' => 0, 'created_at' => now(), 'updated_at' => now()]);

        $trip = $this->trip(['trip_status' => 'confirmed', 'schedule_at' => now()->addHours(2), 'estimated_trip_end_time' => now()->addHours(4)]);
        DB::table('trip_details')->insert(['trip_id' => $trip, 'vehicle_id' => $this->vehicleId, 'quantity' => 1,
            'vehicle_details' => json_encode(['name' => 'Test sedan']), 'created_at' => now(), 'updated_at' => now()]);

        $units = collect($this->getJson('/api/v1/rental/vendor/vehicle/details/'.$this->vehicleId.'?trip_id='.$trip, $this->headers())
            ->assertOk()->json('content.vehicle_identities'))->keyBy('id');
        $this->assertTrue($units[$busyUnit]['busy']);
        $this->assertFalse($units[$freeUnit]['busy']);

        $detailUnits = collect($this->getJson('/api/v1/rental/vendor/trip/details?trip_id='.$trip, $this->headers())
            ->assertOk()->json('content.trip_details.0.vehicle.vehicle_identities'))->keyBy('id');
        $this->assertTrue($detailUnits[$busyUnit]['busy']);
        $this->assertFalse($detailUnits[$freeUnit]['busy']);

        // Drivers are the vendor's and work in one zone (decision #33).
        $provider = DB::table('stores')->where('id', $this->storeId)->first(['vendor_id', 'zone_id']);
        $active = DB::table('vehicle_drivers')->insertGetId(['provider_id' => $this->storeId, 'vendor_id' => $provider->vendor_id, 'zone_id' => $provider->zone_id, 'first_name' => 'On', 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $inactive = DB::table('vehicle_drivers')->insertGetId(['provider_id' => $this->storeId, 'vendor_id' => $provider->vendor_id, 'zone_id' => $provider->zone_id, 'first_name' => 'Off', 'status' => 0, 'created_at' => now(), 'updated_at' => now()]);
        $ids = collect($this->getJson('/api/v1/rental/vendor/driver/list?limit=100', $this->headers())->assertOk()->json('content.data'))->pluck('id');
        $this->assertTrue($ids->contains($active));
        $this->assertFalse($ids->contains($inactive));
        $all = collect($this->getJson('/api/v1/rental/vendor/driver/list?limit=100&status=all', $this->headers())->assertOk()->json('content.data'))->pluck('id');
        $this->assertTrue($all->contains($inactive));
    }

    public function test_trip_details_carry_full_urls_for_every_returned_image(): void
    {
        foreach ([
            'profile/trip-customer.png',
            'store/trip-provider.png',
            'store/cover/trip-provider-cover.png',
            'vehicle/trip-vehicle.png',
            'vehicle/trip-gallery.png',
            'vehicle/trip-snapshot.png',
            'vehicle/trip-snapshot-gallery.png',
            'driver/trip-driver.png',
        ] as $path) {
            Storage::disk('public')->put($path, 'image');
        }

        DB::table('stores')->where('id', $this->storeId)->update([
            'logo' => 'trip-provider.png',
            'cover_photo' => 'trip-provider-cover.png',
        ]);
        DB::table('vehicles')->where('id', $this->vehicleId)->update([
            'thumbnail' => 'trip-vehicle.png',
            'images' => json_encode([['img' => 'trip-gallery.png', 'storage' => 'public']]),
        ]);

        $customer = \App\Models\User::forceCreate([
            'f_name' => 'Trip', 'l_name' => 'Customer',
            'phone' => '+88019'.random_int(10000000, 99999999),
            'email' => 'trip-image-'.Str::random(6).'@example.com',
            'password' => bcrypt('secret'), 'image' => 'trip-customer.png',
        ]);
        $provider = DB::table('stores')->where('id', $this->storeId)->first(['vendor_id', 'zone_id']);
        $driverId = DB::table('vehicle_drivers')->insertGetId([
            'provider_id' => $this->storeId, 'vendor_id' => $provider->vendor_id, 'zone_id' => $provider->zone_id,
            'first_name' => 'Image', 'last_name' => 'Driver', 'image' => 'trip-driver.png', 'status' => 1,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $identityId = (int) DB::table('vehicle_identities')->where('vehicle_id', $this->vehicleId)->value('id');
        $tripId = $this->trip(['user_id' => $customer->id, 'is_guest' => 0]);
        $detailId = DB::table('trip_details')->insertGetId([
            'trip_id' => $tripId, 'vehicle_id' => $this->vehicleId, 'quantity' => 1,
            'vehicle_details' => json_encode([
                'name' => 'Booked sedan', 'thumbnail' => 'trip-snapshot.png',
                'images' => [['img' => 'trip-snapshot-gallery.png', 'storage' => 'public']],
                'storage' => [['key' => 'image', 'value' => 'public']],
            ]),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('trip_vehicle_details')->insert([
            'trip_id' => $tripId, 'trip_details_id' => $detailId, 'vehicle_id' => $this->vehicleId,
            'vehicle_identity_id' => $identityId, 'vehicle_driver_id' => $driverId, 'is_completed' => 0,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $content = $this->getJson('/api/v1/rental/vendor/trip/details?trip_id='.$tripId, $this->headers())
            ->assertOk()->json('content');

        $this->assertStringEndsWith('/profile/trip-customer.png', $content['customer']['image_full_url']);
        $this->assertStringEndsWith('/store/trip-provider.png', $content['provider']['logo_full_url']);
        $this->assertStringEndsWith('/store/cover/trip-provider-cover.png', $content['provider']['cover_photo_full_url']);
        $this->assertStringEndsWith('/vehicle/trip-vehicle.png', $content['trip_details'][0]['vehicle']['thumbnail_full_url']);
        $this->assertStringEndsWith('/vehicle/trip-snapshot.png', $content['trip_details'][0]['vehicle_details']['thumbnail_full_url']);
        $this->assertStringEndsWith('/vehicle/trip-snapshot-gallery.png', $content['trip_details'][0]['vehicle_details']['images_full_url'][0]);
        $this->assertSame(
            $content['trip_details'][0]['vehicle_details']['thumbnail_full_url'],
            $content['trip_details'][0]['vehicle_image_full_url']
        );
        $this->assertSame(
            $content['trip_details'][0]['vehicle_details']['images_full_url'],
            $content['trip_details'][0]['vehicle_images_full_url']
        );
        $this->assertStringEndsWith('/driver/trip-driver.png', $content['vehicle_identity'][0]['driver_data']['image_full_url']);
        $this->assertStringEndsWith('/vehicle/trip-vehicle.png', $content['vehicle_identity'][0]['vehicles']['thumbnail_full_url']);

        // Existing filename fields remain stable for older app builds.
        $this->assertSame('trip-customer.png', $content['customer']['image']);
        $this->assertSame('trip-snapshot.png', $content['trip_details'][0]['vehicle_details']['thumbnail']);
    }
}
