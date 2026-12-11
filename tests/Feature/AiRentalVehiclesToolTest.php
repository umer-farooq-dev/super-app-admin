<?php

namespace Tests\Feature;

use App\CentralLogics\Helpers;
use App\Services\System\BusinessSettingService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Laravel\Ai\Tools\Request;
use Modules\AI\app\Agents\AiResponseContext;
use Modules\AI\app\Agents\Tools\GetRentalCategoriesTool;
use Modules\AI\app\Agents\Tools\GetRentalProvidersTool;
use Modules\AI\app\Agents\Tools\GetRentalVehiclesTool;
use Modules\Rental\Support\RentalCustomerDocuments;
use Modules\Rental\Support\RentalTripTypes;
use Tests\Concerns\BuildsRentalFixtures;
use Tests\TestCase;

/**
 * The assistant's rental tools quote what the customer app would: only bookable vehicles, rates
 * from vehicle_prices per flow and trip type after the discount, self-drive only while it can be
 * booked, and a provider's pickup zones matched however they are stored.
 */
class AiRentalVehiclesToolTest extends TestCase
{
    use BuildsRentalFixtures;
    use DatabaseTransactions;

    private string $keyword;

    protected function setUp(): void
    {
        parent::setUp();

        if (! addon_published_status('Rental')) {
            $this->markTestSkipped('the Rental module is off');
        }

        $this->buildRentalFixtures();
        $this->keyword = 'zzaiveh'.uniqid();
        DB::table('vehicles')->where('id', $this->vehicleId)->update(['name' => $this->keyword.'a']);
    }

    protected function tearDown(): void
    {
        RentalTripTypes::forget();
        BusinessSettingService::forgetCache();
        parent::tearDown();
    }

    public function test_rates_come_from_vehicle_prices_after_the_discount(): void
    {
        $reply = $this->vehicles();

        $this->assertStringContainsString('18/hr (was 20)', $reply);
        $this->assertStringContainsString('810/month', $reply);
        $this->assertStringContainsString('72/day', $reply);
    }

    public function test_the_legacy_price_columns_change_nothing(): void
    {
        DB::table('vehicles')->where('id', $this->vehicleId)->update(['hourly_price' => 999, 'day_wise_price' => 999, 'distance_price' => 999]);

        $reply = $this->vehicles();

        $this->assertStringNotContainsString('999', $reply);
        $this->assertStringContainsString('18/hr', $reply);
    }

    public function test_self_drive_rates_show_only_while_self_drive_is_bookable(): void
    {
        $this->providerOffersSelfDrive();

        $this->assertTrue(RentalTripTypes::selfDrivenBookable(), 'the fixture should make self-drive bookable');
        $this->assertStringContainsString('self-drive: 15/hr', $this->vehicles());

        $this->switchSelfDrive(false);

        $reply = $this->vehicles();
        $this->assertStringNotContainsString('self-drive:', $reply);
        $this->assertStringContainsString('Self-drive is not bookable right now.', $reply);
        $this->assertStringContainsString('18/hr', $reply);
    }

    public function test_a_self_drive_only_vehicle_is_hidden_when_self_drive_is_off(): void
    {
        $this->providerOffersSelfDrive();
        DB::table('vehicles')->where('id', $this->vehicleId)->update(['driver_driven_status' => 0]);

        $this->assertStringContainsString($this->keyword.'a', $this->vehicles());

        $this->switchSelfDrive(false);

        $this->assertStringNotContainsString($this->keyword.'a', $this->vehicles());
    }

    public function test_the_budget_filter_reads_the_discounted_rate_of_the_asked_trip_type(): void
    {
        $this->assertStringNotContainsString($this->keyword.'a', $this->vehicles(['pricing_type' => 'monthly', 'max_price' => 800]));
        $this->assertStringContainsString($this->keyword.'a', $this->vehicles(['pricing_type' => 'monthly', 'max_price' => 1000]));
    }

    public function test_cheapest_sorts_on_the_rate(): void
    {
        $cheaper = $this->secondVehicle($this->storeId, hourly: 5);

        $reply = $this->vehicles(['pricing_type' => 'hourly', 'sort' => 'cheapest']);

        $this->assertNotFalse(strpos($reply, $this->keyword.'b'));
        $this->assertLessThan(strpos($reply, $this->keyword.'a'), strpos($reply, $this->keyword.'b'), $reply);
        $this->assertGreaterThan(0, $cheaper);
    }

    public function test_a_provider_whose_pickup_zones_are_stored_as_ints_is_matched(): void
    {
        DB::table('stores')->where('id', $this->storeId)->update(['pickup_zone_id' => json_encode([$this->zoneId])]);

        $this->assertStringContainsString($this->keyword.'a', $this->vehicles());
    }

    public function test_an_inactive_providers_vehicle_is_hidden(): void
    {
        DB::table('stores')->where('id', $this->storeId)->update(['active' => 0]);

        $this->assertStringNotContainsString($this->keyword.'a', $this->vehicles());
    }

    public function test_self_drive_mentions_the_deposit_and_the_documents(): void
    {
        $this->providerOffersSelfDrive();
        DB::table('vehicles')->where('id', $this->vehicleId)->update(['security_deposit_status' => 1, 'security_deposit' => 100]);

        $reply = $this->vehicles();

        $this->assertStringContainsString('security deposit 100 paid online', $reply);
        $this->assertStringContainsString('Self-drive bookings need these documents on file', $reply);
        $this->assertStringContainsString(RentalCustomerDocuments::label(RentalCustomerDocuments::DRIVING_LICENSE), $reply);
    }

    public function test_categories_count_only_vehicles_customers_can_book(): void
    {
        $name = 'zz-ai-cat-'.uniqid();
        $categoryId = DB::table('vehicle_categories')->insertGetId(['name' => $name, 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('vehicles')->where('id', $this->vehicleId)->update(['category_id' => $categoryId]);

        $inactiveProvider = $this->secondProvider(['active' => 0]);
        DB::table('vehicles')->where('id', $this->secondVehicle($inactiveProvider, hourly: 5))->update(['category_id' => $categoryId]);

        $reply = (new GetRentalCategoriesTool(new AiResponseContext, $this->moduleId, [$this->zoneId]))
            ->handle(new Request(['limit' => 10]));

        $this->assertStringContainsString($name.' (1 vehicles)', $reply);
    }

    public function test_providers_match_pickup_zones_stored_as_ints(): void
    {
        $name = 'zz-ai-provider-'.uniqid();
        DB::table('stores')->where('id', $this->storeId)->update(['name' => $name, 'pickup_zone_id' => json_encode([$this->zoneId])]);

        $reply = (new GetRentalProvidersTool(new AiResponseContext, $this->moduleId, [$this->zoneId]))
            ->handle(new Request(['keyword' => $name, 'limit' => 5]));

        $this->assertStringContainsString($name, $reply);
    }

    private function vehicles(array $args = []): string
    {
        return (new GetRentalVehiclesTool(new AiResponseContext, $this->moduleId, [$this->zoneId]))->handle(new Request($args + [
            'keyword' => $this->keyword, 'brand_id' => null, 'category_id' => null, 'pricing_type' => null,
            'driven_by' => null, 'max_price' => null, 'sort' => null, 'limit' => 8,
        ]));
    }

    private function providerOffersSelfDrive(): void
    {
        DB::table('store_configs')->updateOrInsert(['store_id' => $this->storeId], [
            'rental_driver_driven_status' => 1, 'rental_self_driven_status' => 1,
        ]);
    }

    private function switchSelfDrive(bool $on): void
    {
        DB::table('business_settings')->updateOrInsert(['key' => 'rental_self_driven'], ['value' => json_encode(['status' => (int) $on, 'types' => RentalTripTypes::SELF_TYPES])]);
        Helpers::clearBusinessSettingsCache();
        BusinessSettingService::forgetCache();
        RentalTripTypes::forget();
    }

    private function secondProvider(array $columns = []): int
    {
        return DB::table('stores')->insertGetId($columns + [
            'name' => 'zz-ai-second-provider', 'phone' => '01700000001', 'vendor_id' => DB::table('vendors')->value('id'),
            'zone_id' => $this->zoneId, 'module_id' => $this->moduleId, 'status' => 1, 'active' => 1,
            'store_business_model' => 'commission', 'pickup_zone_id' => json_encode([(string) $this->zoneId]),
            'latitude' => $this->lat, 'longitude' => $this->lng, 'minimum_order' => 0, 'tax' => 0,
            'approval_status' => 'approved', 'delivery_time' => '10-20 min', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function secondVehicle(int $providerId, float $hourly): int
    {
        $id = DB::table('vehicles')->insertGetId([
            'name' => $this->keyword.'b', 'provider_id' => $providerId, 'zone_id' => $this->zoneId, 'status' => 1,
            'driver_driven_status' => 1, 'self_driven_status' => 0,
            'driver_discount_type' => 'percent', 'driver_discount' => 0,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        DB::table('vehicle_prices')->insert([
            'vehicle_id' => $id, 'driven_by' => 'driver', 'trip_type' => 'hourly', 'price' => $hourly, 'status' => 1,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return $id;
    }
}
