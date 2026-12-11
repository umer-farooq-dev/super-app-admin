<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Module;
use App\Models\Store;
use App\Models\Vendor;
use App\Services\Zone\ModuleZoneService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * The admin's Add store on a vendor's page offers Rental and Service as business types
 * (2026-11-22), like the vendor's own Add store. A rental store needs its pickup zones.
 */
class AdminAddStoreByTypeTest extends TestCase
{
    use DatabaseTransactions;

    private Admin $admin;

    private Vendor $vendor;

    private Store $anchor;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = Admin::where('role_id', 1)->first() ?? $this->markTestSkipped('needs the master admin');

        // A store whose zone serves both rental and service gives a valid pin inside that zone.
        $this->anchor = Store::withoutGlobalScopes()->whereNotNull('latitude')->orderBy('id')->get()
            ->first(fn (Store $store) => $this->moduleOfType('rental', $store->zone_id) && $this->moduleOfType('service', $store->zone_id))
            ?? $this->markTestSkipped('needs a zone connected to both rental and service');

        $this->vendor = Vendor::forceCreate([
            'f_name' => 'Probe', 'l_name' => 'Vendor',
            'email' => 'vendor-'.Str::random(8).'@example.test',
            'phone' => '+8801'.random_int(100000000, 999999999),
            'password' => bcrypt('Secret#12345'),
            'approval_status' => Vendor::APPROVAL_APPROVED, 'status' => 1,
            'zone_id' => $this->anchor->zone_id,
        ]);
    }

    public function test_the_picker_offers_rental_and_service_with_their_type(): void
    {
        $rows = collect($this->asAdmin()
            ->getJson(route('admin.users.vendor.store-modules', ['zone_id' => $this->anchor->zone_id]))
            ->assertOk()->json());

        foreach (['rental', 'service'] as $type) {
            $this->assertTrue($rows->contains(fn ($row) => $row['id'] === $this->moduleOfType($type, $this->anchor->zone_id)->id && $row['type'] === $type), "{$type} not offered");
        }
    }

    public function test_the_form_has_the_pickup_zone_field_hidden_and_disabled(): void
    {
        $html = $this->asAdmin()->get(route('admin.users.vendor.add-store', $this->vendor->id))->assertOk()->getContent();

        $this->assertMatchesRegularExpression('/id="store-pickup-zones" hidden/', $html);
        $this->assertMatchesRegularExpression('/<select name="pickup_zones\[\]"[^>]*\bdisabled>/s', $html);
        $this->assertStringContainsString('id="store-time-label"', $html);
    }

    public function test_a_rental_store_needs_pickup_zones_and_saves_them(): void
    {
        $rental = $this->moduleOfType('rental', $this->anchor->zone_id);

        $refused = $this->submit($this->payload($rental))->assertOk();
        $this->assertSame('pickup_zones', $refused->json('errors.0.code'));
        $this->assertSame(0, Store::withoutGlobalScopes()->where('vendor_id', $this->vendor->id)->count());

        $this->submit($this->payload($rental) + ['pickup_zones' => [(string) $this->anchor->zone_id]])
            ->assertOk()->assertJsonStructure(['redirect']);

        $store = Store::withoutGlobalScopes()->where('vendor_id', $this->vendor->id)->firstOrFail();
        $this->assertSame($rental->id, (int) $store->module_id);
        $this->assertSame([(int) $this->anchor->zone_id], json_decode($store->getRawOriginal('pickup_zone_id'), true));
    }

    public function test_a_service_store_is_created_without_pickup_zones(): void
    {
        $service = $this->moduleOfType('service', $this->anchor->zone_id);

        $this->submit($this->payload($service))->assertOk()->assertJsonStructure(['redirect']);

        $store = Store::withoutGlobalScopes()->where('vendor_id', $this->vendor->id)->firstOrFail();
        $this->assertSame($service->id, (int) $store->module_id);
    }

    private function payload(Module $module): array
    {
        return [
            'vendor_id' => $this->vendor->id,
            'store_module_id' => $module->id,
            'name' => ['Branch '.Str::random(4)], 'lang' => ['default'], 'address' => ['Branch road'],
            'email' => 'branch-'.Str::random(6).'@example.test',
            'phone' => '+8801'.random_int(100000000, 999999999),
            'zone_id' => $this->anchor->zone_id,
            'latitude' => $this->anchor->latitude, 'longitude' => $this->anchor->longitude,
            'minimum_delivery_time' => 20, 'maximum_delivery_time' => 30, 'delivery_time_type' => 'min',
            'logo' => UploadedFile::fake()->image('logo.png'),
            'cover_photo' => UploadedFile::fake()->image('cover.png'),
            'tin' => 'TIN-1234', 'tin_expire_date' => now()->addYear()->toDateString(),
        ];
    }

    private function submit(array $payload)
    {
        return $this->asAdmin()->post(route('admin.users.vendor.add-store.submit', $this->vendor->id), $payload);
    }

    private function moduleOfType(string $type, $zoneId): ?Module
    {
        return Module::where('status', 1)->where('module_type', $type)
            ->whereIn('id', app(ModuleZoneService::class)->connectedModuleIds($zoneId))->first();
    }

    private function asAdmin(): self
    {
        return $this->actingAs($this->admin, 'admin')
            ->withSession(['login_remember_token' => $this->admin->login_remember_token]);
    }
}
