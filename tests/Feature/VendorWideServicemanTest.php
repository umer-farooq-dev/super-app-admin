<?php

namespace Tests\Feature;

use App\Models\Store;
use App\Models\Vendor;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Service\Entities\Serviceman;
use Modules\Service\Services\ServicemanService;
use Tests\TestCase;

/**
 * Servicemen belong to the VENDOR and work in one zone (plan decision #33, revised 2026-10-18).
 * There is no provider assignment: a serviceman takes the bookings of every Service provider of
 * their vendor in their zone. Booking pickers and validation go through Serviceman::forStore().
 */
class VendorWideServicemanTest extends TestCase
{
    use DatabaseTransactions;

    private Store $providerA;

    private Store $providerB;

    private Store $otherZone;

    protected function setUp(): void
    {
        parent::setUp();

        if (! service_addon_active()) {
            $this->markTestSkipped('the Service addon is not published');
        }

        $template = Store::withoutGlobalScopes()->approved()->withModuleType('service')
            ->whereNotNull('zone_id')->whereNotNull('vendor_id')->orderBy('id')->first();

        if (! $template) {
            $this->markTestSkipped('dataset needs an approved service provider with a vendor and a zone');
        }

        $otherZoneId = DB::table('zones')->where('id', '!=', $template->zone_id)->value('id');

        if (! $otherZoneId) {
            $this->markTestSkipped('dataset needs a second zone');
        }

        $this->providerA = $template;
        $this->providerB = $this->sibling($template, $template->zone_id);
        $this->otherZone = $this->sibling($template, $otherZoneId);
    }

    public function test_the_eligible_providers_are_the_vendors_approved_service_providers(): void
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

    public function test_a_serviceman_serves_every_provider_of_the_vendor_in_their_zone(): void
    {
        $serviceman = $this->serviceman();

        $this->assertTrue(Serviceman::forStore($this->providerA->id)->assignable()->whereKey($serviceman->id)->exists());
        $this->assertTrue(Serviceman::forStore($this->providerB->id)->assignable()->whereKey($serviceman->id)->exists());
    }

    public function test_a_serviceman_does_not_serve_a_provider_in_another_zone(): void
    {
        $this->assertFalse(Serviceman::forStore($this->otherZone->id)->whereKey($this->serviceman()->id)->exists());
    }

    /** A food or grocery store of the same vendor in the same zone takes no bookings. */
    public function test_a_store_of_another_module_gets_no_servicemen(): void
    {
        $moduleId = DB::table('modules')->where('module_type', '!=', 'service')->value('id');

        if (! $moduleId) {
            $this->markTestSkipped('dataset needs a module outside Service');
        }

        $serviceman = $this->serviceman();
        $this->providerB->forceFill(['module_id' => $moduleId])->saveQuietly();

        $this->assertFalse(Serviceman::forStore($this->providerB->id)->whereKey($serviceman->id)->exists());
    }

    public function test_a_serviceman_does_not_serve_another_vendors_provider(): void
    {
        $foreignVendor = Vendor::where('id', '!=', $this->providerA->vendor_id)->value('id');

        if (! $foreignVendor) {
            $this->markTestSkipped('dataset needs a second vendor');
        }

        $serviceman = $this->serviceman();
        $this->providerB->forceFill(['vendor_id' => $foreignVendor])->saveQuietly();

        $this->assertFalse(Serviceman::forStore($this->providerB->id)->whereKey($serviceman->id)->exists());
    }

    public function test_every_serviceman_of_a_vendor_is_listed_at_the_business_level(): void
    {
        $here = $this->serviceman();
        $there = $this->serviceman($this->otherZone->zone_id);

        $ids = $this->service()->vendorListQuery($this->providerA->vendor_id, null, null)->pluck('id')->all();

        $this->assertContains($here->id, $ids);
        $this->assertContains($there->id, $ids);
    }

    public function test_moving_a_serviceman_to_another_zone_moves_the_providers_they_serve(): void
    {
        $serviceman = $this->serviceman();
        $serviceman = $this->service()->updateForVendor($serviceman, [
            'zone_id' => $this->otherZone->zone_id,
        ] + $serviceman->only(['f_name', 'l_name', 'email', 'phone', 'identity_number', 'identity_type']), null, null, []);

        $this->assertFalse(Serviceman::forStore($this->providerA->id)->whereKey($serviceman->id)->exists());
        $this->assertTrue(Serviceman::forStore($this->otherZone->id)->whereKey($serviceman->id)->exists());
    }

    public function test_the_app_adds_a_serviceman_with_a_zone_and_no_provider_from_the_business_level(): void
    {
        $vendor = Vendor::findOrFail($this->providerA->vendor_id);
        $vendor->forceFill(['auth_token' => Str::random(40)])->saveQuietly();
        $headers = ['Authorization' => 'Bearer '.$vendor->auth_token, 'vendorType' => 'owner', 'Accept' => 'application/json'];
        $email = 'api-sm-'.Str::random(8).'@example.test';

        $response = $this->post('/api/v1/vendor/serviceman/store', [
            'f_name' => 'Api', 'l_name' => 'Serviceman', 'email' => $email,
            'phone' => '+8801'.random_int(100000000, 999999999),
            'identity_type' => 'nid', 'identity_number' => 'ID-'.Str::random(6),
            'password' => 'Secret#12345', 'zone_id' => $this->providerA->zone_id,
            'image' => \Illuminate\Http\UploadedFile::fake()->image('sm.png'),
        ], $headers);
        $response->assertSuccessful();

        $row = Serviceman::withoutGlobalScopes()->where('email', $email)->firstOrFail();
        $this->assertSame((int) $vendor->id, (int) $row->vendor_id);
        $this->assertSame((int) $this->providerA->zone_id, (int) $row->zone_id);
        $this->assertNull($row->provider_id);
    }

    private function service(): ServicemanService
    {
        return app(ServicemanService::class);
    }

    private function serviceman(?int $zoneId = null): Serviceman
    {
        $serviceman = new Serviceman;
        $serviceman->f_name = 'Probe';
        $serviceman->l_name = 'Serviceman';
        $serviceman->email = 'sm-'.Str::random(8).'@example.test';
        $serviceman->phone = '+8801'.random_int(100000000, 999999999);
        $serviceman->identity_number = 'ID-'.Str::random(6);
        $serviceman->identity_type = 'nid';
        $serviceman->vendor_id = $this->providerA->vendor_id;
        $serviceman->zone_id = $zoneId ?? $this->providerA->zone_id;
        $serviceman->type = 'store_wise';
        $serviceman->status = 1;
        $serviceman->active = 1;
        $serviceman->application_status = 'approved';
        $serviceman->password = bcrypt('Secret#12345');
        $serviceman->save();

        return $serviceman;
    }

    /** Another approved Service provider for the same vendor, in the given zone. */
    private function sibling(Store $template, int $zoneId): Store
    {
        $store = $template->replicate(['slug']);
        $store->name = 'SM Probe '.Str::random(6);
        $store->slug = 'sm-probe-'.Str::random(8);
        $store->email = 'sm-probe-'.Str::random(8).'@example.test';
        $store->phone = '+8801'.random_int(100000000, 999999999);
        $store->zone_id = $zoneId;
        $store->approval_status = Store::APPROVAL_APPROVED;
        $store->status = 1;
        $store->save();

        return $store;
    }
}
