<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Vendor;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Rental\Support\RentalTripTypes;
use Tests\Concerns\BuildsRentalFixtures;
use Tests\TestCase;

/**
 * Two rental bugs that predate the flow split:
 *
 *  - a provider saved without a pickup time took both settings pages down (explode() on null);
 *  - vehicle bulk import in "update" mode wrote to the `items` table, and the vendor's version
 *    checked the sheet's ids against every store's vehicles.
 */
class RentalProviderSettingsAndBulkImportTest extends TestCase
{
    use BuildsRentalFixtures;
    use DatabaseTransactions;

    private Admin $admin;

    private Vendor $vendor;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildRentalFixtures();

        $this->admin = Admin::forceCreate([
            'f_name' => 'Rental', 'l_name' => 'Admin', 'email' => 'bulk-admin-'.Str::random(6).'@example.com',
            'password' => bcrypt('secret'), 'role_id' => 1, 'is_logged_in' => 1, 'login_remember_token' => Str::random(20),
        ]);
        $this->vendor = Vendor::findOrFail(DB::table('stores')->where('id', $this->storeId)->value('vendor_id'));
        $this->vendor->forceFill(['login_remember_token' => Str::random(20), 'status' => 1])->save();
    }

    protected function tearDown(): void
    {
        RentalTripTypes::forget();
        parent::tearDown();
    }

    private function asAdmin(): self
    {
        return $this->actingAs($this->admin, 'admin')->withSession([
            'current_module' => $this->moduleId,
            'login_remember_token' => $this->admin->login_remember_token,
        ]);
    }

    private function asVendor(): self
    {
        return $this->actingAs($this->vendor, 'vendor')->withSession([
            'login_remember_token' => $this->vendor->login_remember_token,
            'vendor_store_id' => $this->storeId,
        ]);
    }

    private function sheet(array $rows): UploadedFile
    {
        $headers = array_keys($rows[0]);
        $path = tempnam(sys_get_temp_dir(), 'rental').'.csv';
        $handle = fopen($path, 'w');
        fputcsv($handle, $headers);
        foreach ($rows as $row) {
            fputcsv($handle, array_values($row));
        }
        fclose($handle);

        return new UploadedFile($path, 'vehicles.csv', 'text/csv', null, true);
    }

    private function row(int $id, int $providerId, string $name): array
    {
        return [
            'Id' => $id, 'Name' => $name, 'Description' => 'Updated by sheet', 'Thumbnail' => 'def.png', 'Images' => '[]',
            'ZoneId' => $this->zoneId, 'ProviderId' => $providerId, 'BrandId' => 1, 'CategoryId' => 1,
            'Model' => 'X', 'Type' => 'car', 'EngineCapacity' => 1500, 'EnginePower' => 100, 'SeatingCapacity' => 4,
            'AirCondition' => 1, 'FuelType' => 'octane', 'TransmissionType' => 'automatic', 'MultipleVehicles' => 0,
            'Tag' => '', 'Documents' => '[]', 'Status' => 1, 'NewTag' => 1,
            'DriverDrivenStatus' => 1, 'SelfDrivenStatus' => 0,
            'DriverHourlyPrice' => 22, 'DriverDayWisePrice' => 0, 'DriverMonthlyPrice' => 950, 'DriverOneWayPrice' => 0, 'DriverRoundWayPrice' => 0,
            'SelfHourlyPrice' => 0, 'SelfDayWisePrice' => 0, 'SelfMonthlyPrice' => 0,
            'DriverDiscountType' => 'percent', 'DriverDiscount' => 0, 'SelfDiscountType' => 'percent', 'SelfDiscount' => 0,
            'RoundWayStayCharge' => 0, 'BagCapacity' => 2,
            'CustomerBearsFuelCost' => 1, 'CustomerBearsTollCost' => 0, 'SecurityDepositStatus' => 1, 'SecurityDeposit' => 150,
            'ExtraTimeChargeStatus' => 0, 'ExtraTimeChargeUnit' => 'minute', 'DriverExtraTimeCharge' => 0, 'SelfExtraTimeCharge' => 0,
        ];
    }

    public function test_admin_provider_settings_tab_survives_a_missing_pickup_time(): void
    {
        DB::table('stores')->where('id', $this->storeId)->update(['delivery_time' => null]);

        $this->asAdmin()->get(route('admin.rental.provider.details', [$this->storeId, 'settings']))->assertOk();
    }

    /**
     * D-88: the new-request details screen printed $store->package->package_name inside the
     * `store_business_model == 'none'` branch, and 'none' is exactly the state a store is in
     * when its subscription payment failed -- so package_id can be null and the screen 500'd.
     */
    public function test_admin_new_request_details_survives_a_store_with_no_package(): void
    {
        DB::table('stores')->where('id', $this->storeId)
            ->update(['store_business_model' => 'none', 'package_id' => null]);

        $this->asAdmin()
            ->get(route('admin.rental.provider.new-requests-details', $this->storeId))
            ->assertOk();
    }

    public function test_vendor_settings_page_survives_a_missing_pickup_time(): void
    {
        DB::table('stores')->where('id', $this->storeId)->update(['delivery_time' => null]);

        $this->asVendor()->get(route('vendor.business-settings.store-setup'))->assertOk();
    }

    public function test_vendor_vehicle_details_show_info_identity_and_price_cards(): void
    {
        $this->asVendor()->get(route('vendor.vehicle.details', $this->vehicleId))
            ->assertOk()
            ->assertSee(translate('messages.Vehicle information'))
            ->assertSee(translate('messages.Vehicle identity information'))
            ->assertSee(translate('messages.Driver driven price & charges'));
    }

    public function test_vendor_provider_setup_saves_everything_in_one_form(): void
    {
        $this->asVendor()->get(route('vendor.business-settings.store-setup'))
            ->assertOk()
            ->assertSee('id="rental_trip_limits_section"', false)
            ->assertSee('id="rental_self_driven_section"', false);

        $this->asVendor()->post(route('vendor.provider-setup.update'), [
            'schedule_order' => 1, 'gst_status' => 1, 'gst' => 'GST-77',
            'minimum_delivery_time' => 15, 'maximum_delivery_time' => 40, 'delivery_time_type' => 'min',
            'pickup_zones' => [$this->zoneId],
            'driver' => ['status' => 1, 'types' => ['hourly', 'one_way']],
            'self' => ['status' => 0],
            'trip_limits' => ['status' => 1, 'min_duration' => 2, 'max_duration' => 10, 'min_distance' => 5, 'max_distance' => 300],
            'meta_title' => 'Provider meta',
        ])->assertSessionHasNoErrors();

        $store = \App\Models\Store::with('storeConfig')->find($this->storeId);
        $this->assertSame('15-40 min', $store->delivery_time);
        $this->assertSame('Provider meta', $store->meta_title);
        $this->assertTrue(RentalTripTypes::providerAllows($store, 'driver', 'one_way'));
        $this->assertFalse(RentalTripTypes::providerAllows($store, 'driver', 'monthly'));
        $this->assertSame(1, (int) $store->storeConfig->rental_trip_limits_status);
        $this->assertEqualsWithDelta(300.0, (float) $store->storeConfig->rental_max_distance, 0.001);
    }

    public function test_vendor_trip_limits_need_a_max_above_the_min(): void
    {
        $this->asVendor()->post(route('vendor.provider-setup.update'), [
            'minimum_delivery_time' => 15, 'maximum_delivery_time' => 40, 'delivery_time_type' => 'min',
            'trip_limits' => ['status' => 1, 'min_duration' => 10, 'max_duration' => 2, 'min_distance' => 5, 'max_distance' => 300],
        ])->assertSessionHasErrors('trip_limits.max_duration');
    }

    public function test_admin_bulk_update_writes_the_vehicle_not_an_item(): void
    {
        $itemsBefore = DB::table('items')->count();

        $this->asAdmin()->post(route('admin.rental.provider.vehicle.bulk_import'), [
            'button' => 'update',
            'products_file' => $this->sheet([$this->row($this->vehicleId, $this->storeId, 'Renamed by sheet')]),
        ])->assertSessionHasNoErrors();

        $this->assertSame($itemsBefore, DB::table('items')->count(), 'the update must not touch items');
        $this->assertSame('Renamed by sheet', DB::table('vehicles')->where('id', $this->vehicleId)->value('name'));
        $this->assertEqualsWithDelta(950.0, (float) DB::table('vehicle_prices')->where(['vehicle_id' => $this->vehicleId, 'driven_by' => 'driver', 'trip_type' => 'monthly'])->value('price'), 0.001);
        $this->assertSame(2, (int) DB::table('vehicles')->where('id', $this->vehicleId)->value('bag_capacity'));
        $this->assertEqualsWithDelta(150.0, (float) DB::table('vehicles')->where('id', $this->vehicleId)->value('security_deposit'), 0.001);
    }

    public function test_vendor_bulk_update_changes_its_own_vehicle(): void
    {
        $this->asVendor()->post(route('vendor.vehicle.bulk_import'), [
            'button' => 'update',
            'products_file' => $this->sheet([$this->row($this->vehicleId, $this->storeId, 'Vendor renamed')]),
        ])->assertSessionHasNoErrors();

        $this->assertSame('Vendor renamed', DB::table('vehicles')->where('id', $this->vehicleId)->value('name'));
    }

    public function test_vendor_bulk_update_refuses_another_stores_vehicle(): void
    {
        $otherStore = DB::table('stores')->insertGetId([
            'name' => 'Someone else', 'phone' => '01700000099', 'vendor_id' => $this->vendor->id + 1000,
            'zone_id' => $this->zoneId, 'module_id' => $this->moduleId, 'status' => 1, 'active' => 1,
            'minimum_order' => 0, 'tax' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $foreign = DB::table('vehicles')->insertGetId([
            'name' => 'Not yours', 'provider_id' => $otherStore, 'zone_id' => $this->zoneId, 'status' => 1,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->asVendor()->post(route('vendor.vehicle.bulk_import'), [
            'button' => 'update',
            'products_file' => $this->sheet([$this->row($foreign, $this->storeId, 'Hijacked')]),
        ]);

        $this->assertSame('Not yours', DB::table('vehicles')->where('id', $foreign)->value('name'));
        $this->assertSame((int) $otherStore, (int) DB::table('vehicles')->where('id', $foreign)->value('provider_id'));
    }
}
