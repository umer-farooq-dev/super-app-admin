<?php

namespace Tests\Feature;

use App\CentralLogics\Helpers;
use App\Models\Admin;
use App\Models\Module;
use App\Models\Store;
use App\Models\Vendor;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Rental and Service providers are vendors like any other (multi-store plan, Phase 2): the admin
 * forms attach a provider to an existing vendor, and editing or deleting a provider leaves the
 * vendor's sign-in and other stores alone.
 */
class ProviderVendorPickerTest extends TestCase
{
    use DatabaseTransactions;

    private Admin $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $admin = Admin::where('role_id', 1)->first();

        if (! $admin) {
            $this->markTestSkipped('dataset needs the master admin');
        }

        $this->admin = $admin;
    }

    protected function tearDown(): void
    {
        Helpers::clearBusinessSettingsCache();
        parent::tearDown();
    }

    public function test_the_service_provider_forms_pick_a_vendor_instead_of_creating_one(): void
    {
        $provider = $this->providerOf('service');

        $create = $this->asAdmin()->get(route('admin.service.provider.create', ['module_id' => $provider->module_id]))->assertOk()->getContent();
        $this->assertStringContainsString('js-vendor-select', $create);
        $this->assertStringNotContainsString('name="password"', $create);

        $edit = $this->asAdmin()->get(route('admin.service.provider.edit', [$provider->id, 'module_id' => $provider->module_id]))->assertOk()->getContent();
        $this->assertStringNotContainsString('name="f_name"', $edit);
        $this->assertStringNotContainsString('name="password"', $edit);
    }

    public function test_service_provider_create_attaches_to_the_vendor_and_is_approved(): void
    {
        $provider = $this->providerOf('service');
        $vendor = Vendor::findOrFail($provider->vendor_id);
        $vendorCount = Vendor::count();
        $phone = '+8801'.random_int(100000000, 999999999);

        $response = $this->asAdmin()->post(route('admin.service.provider.store', ['module_id' => $provider->module_id]), [
            'vendor_id' => $vendor->id,
            'name' => ['Second provider'], 'lang' => ['default'], 'address' => ['Service road 2'],
            'email' => 'provider-'.Str::random(6).'@example.test',
            'phone' => $phone,
            'zone_id' => $provider->zone_id,
            'latitude' => $provider->latitude, 'longitude' => $provider->longitude,
            'minimum_delivery_time' => 20, 'maximum_delivery_time' => 30, 'delivery_time_type' => 'min',
            'logo' => UploadedFile::fake()->image('logo.png'),
            'business_plan' => 'commission-base',
        ])->assertOk();

        $created = Store::withoutGlobalScopes()->where('phone', $phone)->first();
        $this->assertNotNull($created, 'provider was not created: '.$response->getContent());
        $this->assertSame($vendor->id, (int) $created->vendor_id);
        $this->assertTrue($created->isApproved());
        $this->assertSame($vendorCount, Vendor::count());
    }

    public function test_deleting_a_service_provider_keeps_the_vendor(): void
    {
        $provider = $this->providerOf('service');
        $copy = $this->copyStore($provider);

        $this->asAdmin()->delete(route('admin.service.provider.delete', [$copy->id, 'module_id' => $copy->module_id]))->assertRedirect();

        $this->assertNull(Store::withoutGlobalScopes()->find($copy->id));
        $this->assertNotNull(Vendor::find($provider->vendor_id));
    }

    public function test_the_rental_provider_forms_pick_a_vendor_instead_of_creating_one(): void
    {
        $provider = $this->providerOf('rental');

        $create = $this->asAdmin()->get(route('admin.rental.provider.create', ['module_id' => $provider->module_id]))->assertOk()->getContent();
        $this->assertStringContainsString('js-vendor-select', $create);
        $this->assertStringNotContainsString('name="password"', $create);

        $edit = $this->asAdmin()->get(route('admin.rental.provider.edit-basic-setup', [$provider->id, 'module_id' => $provider->module_id]))->assertOk()->getContent();
        $this->assertStringNotContainsString('name="f_name"', $edit);
        $this->assertStringNotContainsString('name="password"', $edit);
    }

    /** The redesigned create page (19 Nov) sends the plan as two hidden fields; commission sends an empty package_id. */
    public function test_rental_provider_create_saves_the_plan_the_new_form_sends(): void
    {
        $provider = $this->providerOf('rental');
        $package = DB::table('subscription_packages')->where('module_type', 'rental')->where('status', 1)->first();

        foreach ([['commission-base', '', 'commission'], ['subscription-base', (string) $package?->id, 'subscription']] as [$plan, $packageId, $model]) {
            if ($model === 'subscription' && ! $package) {
                continue;
            }
            $phone = '+8801'.random_int(100000000, 999999999);

            $this->asAdmin()->post(url('admin/rental/provider/create').'?module_id='.$provider->module_id, [
                'vendor_id' => $provider->vendor_id,
                'name' => ['Rental layout '.$model], 'lang' => ['default'], 'address' => ['Rental road'],
                'email' => 'rental-'.Str::random(6).'@example.test', 'phone' => $phone,
                'zone_id' => $provider->zone_id, 'pickup_zones' => [$provider->zone_id],
                'latitude' => $provider->latitude, 'longitude' => $provider->longitude,
                'minimum_delivery_time' => 20, 'maximum_delivery_time' => 30, 'delivery_time_type' => 'min',
                'logo' => UploadedFile::fake()->image('logo.png'),
                'business_plan' => $plan, 'package_id' => $packageId, 'plan_choice' => $packageId ?: 'commission',
            ])->assertRedirect();

            $created = Store::withoutGlobalScopes()->where('phone', $phone)->first();
            $this->assertNotNull($created, "the {$model} provider was not created");
            $this->assertSame($model, $created->store_business_model);
        }
    }

    public function test_editing_a_rental_provider_leaves_the_vendor_password_and_status_alone(): void
    {
        $provider = $this->providerOf('rental');
        $vendor = Vendor::findOrFail($provider->vendor_id);
        $passwordBefore = $vendor->password;
        Store::withoutGlobalScopes()->whereKey($provider->id)->update(['status' => 0]);
        DB::table('business_settings')->updateOrInsert(['key' => 'toggle_store_registration'], ['value' => '1']);
        Helpers::clearBusinessSettingsCache();

        $this->asAdmin()->post(url('admin/rental/provider/edit-basic-setup/'.$provider->id).'?module_id='.$provider->module_id, [
            'name' => ['Renamed provider'], 'lang' => ['default'], 'address' => ['Rental road 9'],
            'email' => 'rental-'.Str::random(6).'@example.test',
            'phone' => $provider->phone,
            'zone_id' => $provider->zone_id,
            'latitude' => $provider->latitude, 'longitude' => $provider->longitude,
            'minimum_delivery_time' => 20, 'maximum_delivery_time' => 30, 'delivery_time_type' => 'min',
            'pickup_zones' => [$provider->zone_id],
        ])->assertRedirect();

        $this->assertSame('Renamed provider', DB::table('stores')->where('id', $provider->id)->value('name'));
        $this->assertSame($passwordBefore, $vendor->fresh()->password, 'a blank password field no longer resets the owner password');
        $this->assertSame(0, (int) DB::table('stores')->where('id', $provider->id)->value('status'), 'editing no longer switches the provider on');
    }

    private function providerOf(string $moduleType): Store
    {
        $moduleId = Module::where('module_type', $moduleType)->value('id');
        $provider = $moduleId ? Store::withoutGlobalScopes()->where('module_id', $moduleId)->whereNotNull('vendor_id')->approved()->first() : null;

        if (! $provider || ! addon_published_status(ucfirst($moduleType))) {
            $this->markTestSkipped("dataset has no approved $moduleType provider");
        }

        return $provider;
    }

    private function copyStore(Store $from): Store
    {
        $raw = (array) DB::table('stores')->where('id', $from->id)->first();
        unset($raw['id']);
        $raw['phone'] = '+8801'.random_int(100000000, 999999999);
        $raw['slug'] = 'probe-provider-'.Str::random(8);
        $raw['created_at'] = $raw['updated_at'] = now();

        return Store::withoutGlobalScopes()->findOrFail(DB::table('stores')->insertGetId($raw));
    }

    private function asAdmin(): self
    {
        return $this->actingAs($this->admin, 'admin')
            ->withSession(['login_remember_token' => $this->admin->login_remember_token]);
    }
}
