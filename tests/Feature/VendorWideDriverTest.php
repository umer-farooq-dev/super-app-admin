<?php

namespace Tests\Feature;

use App\Models\Store;
use App\Models\Vendor;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Rental\Entities\Trips;
use Modules\Rental\Entities\VehicleDriver;
use Modules\Rental\Services\Trip\TripService;
use Modules\Rental\Services\Vehicle\VehicleDriverService;
use Tests\TestCase;

/**
 * Drivers belong to the VENDOR and work in one zone (plan decision #33, extended to drivers
 * 2026-10-18). There is no provider assignment: a driver drives for every Rental provider of
 * their vendor in their zone. Trip assignment and the assign-driver list go through forStore().
 */
class VendorWideDriverTest extends TestCase
{
    use DatabaseTransactions;

    private Store $providerA;

    private Store $providerB;

    private Store $otherZone;

    protected function setUp(): void
    {
        parent::setUp();

        if (! addon_published_status('Rental')) {
            $this->markTestSkipped('the Rental addon is not published');
        }

        $template = Store::withoutGlobalScopes()->approved()->withModuleType('rental')
            ->whereNotNull('zone_id')->whereNotNull('vendor_id')->orderBy('id')->first();

        if (! $template) {
            $this->markTestSkipped('dataset needs an approved Rental provider with a vendor and a zone');
        }

        $otherZoneId = DB::table('zones')->where('id', '!=', $template->zone_id)->value('id');

        if (! $otherZoneId) {
            $this->markTestSkipped('dataset needs a second zone');
        }

        $this->providerA = $template;
        $this->providerB = $this->sibling($template, $template->zone_id);
        $this->otherZone = $this->sibling($template, $otherZoneId);
    }

    public function test_the_eligible_providers_are_the_vendors_approved_rental_providers(): void
    {
        $ids = $this->service()->eligibleProviders($this->providerA->vendor_id)->pluck('id')->all();

        $this->assertContains($this->providerA->id, $ids);
        $this->assertContains($this->providerB->id, $ids);
        $this->assertContains($this->otherZone->id, $ids);
    }

    public function test_a_pending_provider_is_not_eligible(): void
    {
        $this->providerB->forceFill(['approval_status' => Store::APPROVAL_PENDING])->saveQuietly();

        $this->assertNotContains($this->providerB->id, $this->service()->eligibleProviders($this->providerA->vendor_id)->pluck('id')->all());
    }

    public function test_a_driver_drives_for_every_provider_of_the_vendor_in_their_zone(): void
    {
        $driver = $this->driver();

        $this->assertTrue(VehicleDriver::forStore($this->providerA->id)->whereKey($driver->id)->exists());
        $this->assertTrue(VehicleDriver::forStore($this->providerB->id)->whereKey($driver->id)->exists());
        $this->assertFalse(VehicleDriver::forStore($this->otherZone->id)->whereKey($driver->id)->exists());
    }

    public function test_a_store_of_another_module_gets_no_drivers(): void
    {
        $moduleId = DB::table('modules')->where('module_type', '!=', 'rental')->value('id');

        if (! $moduleId) {
            $this->markTestSkipped('dataset needs a module outside Rental');
        }

        $driver = $this->driver();
        $this->providerB->forceFill(['module_id' => $moduleId])->saveQuietly();

        $this->assertFalse(VehicleDriver::forStore($this->providerB->id)->whereKey($driver->id)->exists());
    }

    public function test_a_driver_does_not_drive_for_another_vendors_provider(): void
    {
        $foreignVendor = Vendor::where('id', '!=', $this->providerA->vendor_id)->value('id');

        if (! $foreignVendor) {
            $this->markTestSkipped('dataset needs a second vendor');
        }

        $driver = $this->driver();
        $this->providerB->forceFill(['vendor_id' => $foreignVendor])->saveQuietly();

        $this->assertFalse(VehicleDriver::forStore($this->providerB->id)->whereKey($driver->id)->exists());
    }

    public function test_every_driver_of_a_vendor_is_listed_at_the_business_level(): void
    {
        $here = $this->driver();
        $there = $this->driver($this->otherZone->zone_id);

        $ids = $this->service()->getList(['vendor_id' => $this->providerA->vendor_id], ['per_page' => 500])->pluck('id')->all();

        $this->assertContains($here->id, $ids);
        $this->assertContains($there->id, $ids);
    }

    public function test_the_list_can_ask_for_the_drivers_of_one_provider(): void
    {
        $here = $this->driver();
        $there = $this->driver($this->otherZone->zone_id);

        $ids = $this->service()->getList(['vendor_id' => $this->providerA->vendor_id, 'provider_id' => $this->providerB->id], ['per_page' => 500])->pluck('id')->all();

        $this->assertContains($here->id, $ids);
        $this->assertNotContains($there->id, $ids);
    }

    public function test_updating_the_zone_moves_the_providers_a_driver_drives_for(): void
    {
        $driver = $this->service()->update($this->driver(), ['zone_id' => $this->otherZone->zone_id] + $this->profile());

        $this->assertFalse(VehicleDriver::forStore($this->providerA->id)->whereKey($driver->id)->exists());
        $this->assertTrue(VehicleDriver::forStore($this->otherZone->id)->whereKey($driver->id)->exists());
    }

    public function test_the_assign_driver_list_of_a_trip_is_its_providers_eligible_drivers(): void
    {
        $here = $this->driver();
        $there = $this->driver($this->otherZone->zone_id);

        $trip = new Trips(['provider_id' => $this->providerB->id]);
        $trip->setRelation('provider', $this->providerB);
        app(TripService::class)->loadAssignableDrivers($trip);

        $ids = $trip->provider->vehicleDriver->pluck('id')->all();
        $this->assertContains($here->id, $ids);
        $this->assertNotContains($there->id, $ids);
    }

    public function test_the_app_adds_a_driver_with_a_zone_and_no_provider_from_the_business_level(): void
    {
        $vendor = Vendor::findOrFail($this->providerA->vendor_id);
        $vendor->forceFill(['auth_token' => Str::random(40)])->saveQuietly();
        $headers = ['Authorization' => 'Bearer '.$vendor->auth_token, 'vendorType' => 'owner', 'Accept' => 'application/json'];
        $email = 'api-driver-'.Str::random(8).'@example.test';

        $this->post('/api/v1/rental/vendor/driver/create', [
            'first_name' => 'Api', 'last_name' => 'Driver', 'email' => $email,
            'phone' => '+8801'.random_int(100000000, 999999999),
            'identity_type' => 'nid', 'identity_number' => 'ID-'.Str::random(6),
            'zone_id' => $this->providerA->zone_id,
            'image' => \Illuminate\Http\UploadedFile::fake()->image('driver.png'),
        ], $headers)->assertSuccessful();

        $row = VehicleDriver::where('email', $email)->firstOrFail();
        $this->assertSame((int) $vendor->id, (int) $row->vendor_id);
        $this->assertSame((int) $this->providerA->zone_id, (int) $row->zone_id);
        $this->assertNull($row->provider_id);
    }

    private function service(): VehicleDriverService
    {
        return app(VehicleDriverService::class);
    }

    private function profile(): array
    {
        return [
            'first_name' => 'Probe', 'last_name' => 'Driver',
            'email' => 'driver-'.Str::random(8).'@example.test',
            'phone' => '+8801'.random_int(100000000, 999999999),
            'identity_type' => 'nid', 'identity_number' => 'ID-'.Str::random(6),
            'image_file' => null, 'identity_files' => [],
        ];
    }

    private function driver(?int $zoneId = null): VehicleDriver
    {
        return $this->service()->create([
            'vendor_id' => $this->providerA->vendor_id,
            'zone_id' => $zoneId ?? $this->providerA->zone_id,
        ] + $this->profile());
    }

    /** Another approved Rental provider for the same vendor, in the given zone. */
    private function sibling(Store $template, int $zoneId): Store
    {
        $store = $template->replicate(['slug']);
        $store->name = 'RD Probe '.Str::random(6);
        $store->slug = 'rd-probe-'.Str::random(8);
        $store->email = 'rd-probe-'.Str::random(8).'@example.test';
        $store->phone = '+8801'.random_int(100000000, 999999999);
        $store->zone_id = $zoneId;
        $store->approval_status = Store::APPROVAL_APPROVED;
        $store->status = 1;
        $store->save();

        return $store;
    }
}
