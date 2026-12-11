<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Vendor;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Modules\Rental\Support\RentalTripTypes;
use Tests\Concerns\BuildsRentalFixtures;
use Tests\TestCase;

/**
 * QA fixes on the vehicle form (AP-027…AP-032, AP-035, AP-036, VP-006, VP-007): step 1 field
 * rules, provider / brand / VIN checks on both panels, document types, the SEO rules, and the
 * pricing step following the platform and provider trip-type settings.
 */
class RentalVehicleFormFixTest extends TestCase
{
    use BuildsRentalFixtures;
    use DatabaseTransactions;

    private Admin $admin;

    private Vendor $vendor;

    private int $categoryId;

    private int $brandId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildRentalFixtures();
        Storage::fake('public');

        $this->admin = Admin::forceCreate([
            'f_name' => 'Rental', 'l_name' => 'Admin', 'email' => 'form-admin-'.Str::random(6).'@example.com',
            'password' => bcrypt('secret'), 'role_id' => 1, 'is_logged_in' => 1, 'login_remember_token' => Str::random(20),
        ]);
        $this->vendor = Vendor::findOrFail(DB::table('stores')->where('id', $this->storeId)->value('vendor_id'));
        $this->vendor->forceFill(['login_remember_token' => Str::random(20), 'status' => 1])->save();
        DB::table('stores')->where('id', $this->storeId)->update(['item_section' => 1]);

        $this->categoryId = DB::table('vehicle_categories')->insertGetId(['name' => 'Sedan', 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $this->brandId = DB::table('vehicle_brands')->insertGetId(['name' => 'Toyota', 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('vehicles')->where('id', $this->vehicleId)->update(['brand_id' => $this->brandId, 'category_id' => $this->categoryId]);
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

    private function payload(array $overrides = [], bool $withProvider = true): array
    {
        $payload = array_merge([
            'name' => ['Form sedan'], 'description' => ['Comfortable sedan'], 'lang' => ['default'],
            'provider_id' => $this->storeId, 'brand_id' => $this->brandId, 'category_id' => $this->categoryId,
            'model' => 'X1', 'type' => 'family', 'seating_capacity' => 4, 'bag_capacity' => 2, 'fuel_type' => 'petrol', 'transmission_type' => 'automatic',
            'engine_capacity' => 1500, 'engine_power' => 150,
            'vehicle' => ['vin_number' => ['VIN-'.Str::random(8)], 'license_plate_number' => ['PL-'.Str::random(6)]],
            'thumbnail' => UploadedFile::fake()->image('thumb.png'),
            'driver_driven_status' => 1, 'self_driven_status' => 0,
            'prices' => ['driver' => ['hourly' => ['status' => 1, 'price' => 30]]],
        ], $overrides);
        if (! $withProvider) {
            unset($payload['provider_id']);
        }

        return $payload;
    }

    private function storeVehicle(array $overrides = [])
    {
        return $this->asAdmin()->post(route('admin.rental.provider.vehicle.create'), $this->payload($overrides));
    }

    private function vendorStoreVehicle(array $overrides = [])
    {
        return $this->asVendor()->post(route('vendor.vehicle.create'), $this->payload($overrides, false));
    }

    private function setProviderFlows(array $driverTypes, bool $selfOn, array $selfTypes = []): void
    {
        DB::table('store_configs')->updateOrInsert(['store_id' => $this->storeId], [
            'rental_driver_driven_status' => 1, 'rental_driver_driven_types' => json_encode($driverTypes),
            'rental_self_driven_status' => (int) $selfOn, 'rental_self_driven_types' => json_encode($selfTypes),
        ]);
    }

    private function setPlatformDriverTypes(array $types): void
    {
        DB::table('business_settings')->updateOrInsert(['key' => 'rental_driver_driven'], ['value' => json_encode(['status' => 1, 'types' => $types])]);
        \App\CentralLogics\Helpers::clearBusinessSettingsCache();
        RentalTripTypes::forget();
    }

    // ---- pages -----------------------------------------------------------------------------

    public function test_admin_create_and_edit_pages_render_the_new_field_rules(): void
    {
        $html = $this->asAdmin()->get(route('admin.rental.provider.vehicle.create'))->assertOk()->getContent();

        $this->assertStringContainsString('id="default_name_counter"', $html);
        $this->assertMatchesRegularExpression('/id="default_name"[^>]*maxlength="255"/s', $html);
        $this->assertStringContainsString('data-trip-types=', $html);
        $this->assertStringContainsString('accept=".pdf,.jpg,.jpeg,.png"', $html);
        $this->assertStringNotContainsString('Type your business name', $html);
        $this->assertStringNotContainsString('Type business address', $html);
        $this->assertDoesNotMatchRegularExpression('/name="engine_capacity"[^>]*required/s', $html, 'engine capacity is optional on the server');
        $this->assertStringContainsString("tokenSeparators: [',', ';']", file_get_contents(base_path('Modules/Rental/public/assets/js/admin/view-pages/vehicle-create.js')));
        $this->assertStringContainsString('beforeunload', $html);
        $this->assertStringContainsString('meta_max_snippet_value', $html);

        $html = $this->asAdmin()->get(route('admin.rental.provider.vehicle.edit', $this->vehicleId))->assertOk()->getContent();
        $this->assertStringContainsString('id="input-container"', $html);
        $this->assertSame(2, substr_count($html, 'name="vehicle[vin_number][]"'), 'one row per saved unit, no extra empty row');
    }

    public function test_vendor_create_and_edit_pages_render(): void
    {
        $html = $this->asVendor()->get(route('vendor.vehicle.create'))->assertOk()->getContent();
        $this->assertStringNotContainsString('name="provider_id"', $html);
        $this->assertStringContainsString('id="default_name_counter"', $html);
        $this->assertStringNotContainsString('Type your business name', $html);
        $this->assertStringNotContainsString('Type business address', $html);
        $this->assertStringNotContainsString(translate('Store name'), $html);

        $this->asVendor()->get(route('vendor.vehicle.edit', $this->vehicleId))->assertOk()
            ->assertSee('name="prices[driver][monthly][price]"', false);
    }

    public function test_provider_meta_tab_renders_with_the_seo_rules(): void
    {
        $this->asAdmin()->get(route('admin.rental.provider.details', ['id' => $this->storeId, 'tab' => 'meta-data']))
            ->assertOk()
            ->assertSee('vehicle-meta-section', false)
            ->assertSee('meta_max_snippet_value', false);
    }

    // ---- step 1 -----------------------------------------------------------------------------

    public function test_name_is_trimmed_required_and_limited(): void
    {
        $this->storeVehicle(['name' => ['    ']])->assertSessionHasErrors('name.0');
        $this->storeVehicle(['name' => [str_repeat('a', 256)]])->assertSessionHasErrors('name.0');
        $this->storeVehicle(['description' => [str_repeat('a', 1001)]])->assertSessionHasErrors('description.0');
        $this->assertSame(0, DB::table('vehicles')->where('name', '')->orWhereNull('name')->count());

        $this->vendorStoreVehicle(['name' => ['   ']])->assertSessionHasErrors('name.0');
    }

    public function test_engine_values_must_be_positive_when_given(): void
    {
        $this->storeVehicle(['engine_capacity' => 0])->assertSessionHasErrors('engine_capacity');
        $this->storeVehicle(['engine_power' => -100])->assertSessionHasErrors('engine_power');
        $this->vendorStoreVehicle(['engine_capacity' => 0])->assertSessionHasErrors('engine_capacity');

        $this->storeVehicle(['engine_capacity' => '', 'engine_power' => ''])->assertSessionHasNoErrors();
    }

    public function test_provider_must_be_an_active_approved_rental_store(): void
    {
        $foodModule = DB::table('modules')->insertGetId([
            'module_name' => 'Food test', 'module_type' => 'food', 'status' => 1, 'stores_count' => 0,
            'theme_id' => 1, 'all_zone_service' => 1, 'slug' => 'food-test-'.Str::random(6), 'created_at' => now(), 'updated_at' => now(),
        ]);
        $base = (array) DB::table('stores')->where('id', $this->storeId)->first();
        unset($base['id']);
        $foodStore = DB::table('stores')->insertGetId(['module_id' => $foodModule, 'name' => 'Food store', 'slug' => 'food-'.Str::random(6), 'phone' => '0171'.random_int(1000000, 9999999)] + $base);
        $closedStore = DB::table('stores')->insertGetId(['status' => 0, 'name' => 'Closed Rentals', 'slug' => 'closed-'.Str::random(6), 'phone' => '0172'.random_int(1000000, 9999999)] + $base);

        $this->storeVehicle(['provider_id' => $foodStore])->assertSessionHasErrors('provider_id');
        $this->storeVehicle(['provider_id' => $closedStore])->assertSessionHasErrors('provider_id');

        $html = $this->asAdmin()->get(route('admin.rental.provider.vehicle.create'))->getContent();
        $this->assertStringNotContainsString('Closed Rentals', $html);
        $this->assertStringNotContainsString('Food store', $html);
    }

    public function test_brand_and_category_must_be_active(): void
    {
        $inactiveBrand = DB::table('vehicle_brands')->insertGetId(['name' => 'Renault', 'status' => 0, 'created_at' => now(), 'updated_at' => now()]);
        $inactiveCategory = DB::table('vehicle_categories')->insertGetId(['name' => 'Limousine', 'status' => 0, 'created_at' => now(), 'updated_at' => now()]);

        $this->storeVehicle(['brand_id' => $inactiveBrand])->assertSessionHasErrors('brand_id');
        $this->storeVehicle(['category_id' => $inactiveCategory])->assertSessionHasErrors('category_id');
        $this->vendorStoreVehicle(['brand_id' => $inactiveBrand])->assertSessionHasErrors('brand_id');
    }

    public function test_vin_and_plate_are_required_distinct_and_unique_on_both_panels(): void
    {
        $taken = DB::table('vehicle_identities')->where('vehicle_id', $this->vehicleId)->first();

        foreach (['storeVehicle', 'vendorStoreVehicle'] as $post) {
            $this->{$post}(['vehicle' => ['vin_number' => ['DUP-1', 'DUP-1'], 'license_plate_number' => ['P-1', 'P-2']]])
                ->assertSessionHasErrors('vehicle.vin_number.1');
            $this->{$post}(['vehicle' => ['vin_number' => ['V-1', 'V-2'], 'license_plate_number' => ['SAME', 'SAME']]])
                ->assertSessionHasErrors('vehicle.license_plate_number.1');
            $this->{$post}(['vehicle' => ['vin_number' => [$taken->vin_number], 'license_plate_number' => ['NEW-'.Str::random(4)]]])
                ->assertSessionHasErrors('vehicle.vin_number.0');
            $this->{$post}(['vehicle' => ['vin_number' => ['V-9', 'V-10'], 'license_plate_number' => ['P-9', '']]])
                ->assertSessionHasErrors('vehicle.license_plate_number.1');
        }
        $this->assertSame(0, DB::table('vehicles')->where('name', 'Form sedan')->count());
    }

    public function test_update_keeps_the_vehicles_own_units_and_rejects_others(): void
    {
        $own = DB::table('vehicle_identities')->where('vehicle_id', $this->vehicleId)->get();
        $vehicle = ['vin_number' => $own->pluck('vin_number')->all(), 'license_plate_number' => $own->pluck('license_plate_number')->all()];
        $pricing = ['prices' => ['driver' => ['hourly' => ['status' => 1, 'price' => 20]]]];

        $this->asAdmin()->post(route('admin.rental.provider.vehicle.edit', $this->vehicleId), $this->payload(['vehicle' => $vehicle, 'thumbnail' => null] + $pricing))
            ->assertSessionHasNoErrors()->assertRedirect();
        $this->asVendor()->post(route('vendor.vehicle.edit', $this->vehicleId), $this->payload(['vehicle' => $vehicle, 'thumbnail' => null] + $pricing, false))
            ->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame(2, DB::table('vehicle_identities')->where('vehicle_id', $this->vehicleId)->count());

        // Another vehicle can't take them.
        $this->storeVehicle(['vehicle' => ['vin_number' => ['FREE-1'], 'license_plate_number' => [$own[0]->license_plate_number]]])
            ->assertSessionHasErrors('vehicle.license_plate_number.0');
    }

    /**
     * Moving a vehicle to another provider must carry its existing units with it -- a unit left
     * behind on the old provider can never pass TripService::vehicleAssignmentRefusal()'s
     * provider check, so every trip booked against the vehicle under its new provider would be
     * stuck unable to assign any of its own units.
     */
    public function test_changing_a_vehicles_provider_moves_its_existing_units_too(): void
    {
        $base = (array) DB::table('stores')->where('id', $this->storeId)->first();
        unset($base['id']);
        $otherStore = DB::table('stores')->insertGetId(['name' => 'Other Rentals', 'slug' => 'other-'.Str::random(6), 'phone' => '0173'.random_int(1000000, 9999999)] + $base);

        $own = DB::table('vehicle_identities')->where('vehicle_id', $this->vehicleId)->get();
        $vehicle = ['vin_number' => $own->pluck('vin_number')->all(), 'license_plate_number' => $own->pluck('license_plate_number')->all()];

        $this->asAdmin()->post(route('admin.rental.provider.vehicle.edit', $this->vehicleId),
            $this->payload(['provider_id' => $otherStore, 'vehicle' => $vehicle, 'thumbnail' => null]))
            ->assertSessionHasNoErrors()->assertRedirect();

        $this->assertSame($otherStore, DB::table('vehicles')->where('id', $this->vehicleId)->value('provider_id'));
        $identityProviders = DB::table('vehicle_identities')->where('vehicle_id', $this->vehicleId)->pluck('provider_id');
        $this->assertNotEmpty($identityProviders);
        $this->assertTrue($identityProviders->every(fn ($id) => $id === $otherStore));
    }

    public function test_documents_accept_only_pdf_and_images(): void
    {
        $this->storeVehicle(['documents' => [UploadedFile::fake()->create('setup.exe', 10, 'application/x-msdownload')]])
            ->assertSessionHasErrors('documents.0');
        $this->vendorStoreVehicle(['documents' => [UploadedFile::fake()->create('archive.zip', 10, 'application/zip')]])
            ->assertSessionHasErrors('documents.0');

        $this->storeVehicle(['documents' => [UploadedFile::fake()->create('registration.pdf', 10, 'application/pdf')]])
            ->assertSessionHasNoErrors();
    }

    // ---- SEO ------------------------------------------------------------------------------

    public function test_seo_fields_are_validated_when_the_step_is_sent(): void
    {
        // SEO data is optional on vehicle add / edit.
        $this->storeVehicle(['meta_title' => '', 'meta_description' => ''])->assertSessionHasNoErrors();
        $this->storeVehicle(['meta_title' => str_repeat('t', 101), 'meta_description' => 'ok'])->assertSessionHasErrors('meta_title');
        $this->storeVehicle(['meta_title' => 'ok', 'meta_description' => str_repeat('d', 201)])->assertSessionHasErrors('meta_description');
        $this->storeVehicle(['meta_title' => 'ok', 'meta_description' => 'ok', 'meta_image' => UploadedFile::fake()->image('meta.gif')])
            ->assertSessionHasErrors('meta_image');
        $this->storeVehicle(['meta_title' => 'ok', 'meta_description' => 'ok', 'meta_max_snippet' => 1, 'meta_max_snippet_value' => 'abc'])
            ->assertSessionHasErrors('meta_max_snippet_value');
        $this->vendorStoreVehicle(['meta_title' => '', 'meta_description' => ''])->assertSessionHasNoErrors();

        // Unticked: the value is ignored; -1 means no limit.
        $this->storeVehicle([
            'meta_title' => 'Toyota Corolla', 'meta_description' => 'Sedan for city trips',
            'meta_max_snippet' => 1, 'meta_max_snippet_value' => -1, 'meta_max_video_preview_value' => 'abc',
        ])->assertSessionHasNoErrors();
        $vehicleId = DB::table('vehicles')->where('name', 'Form sedan')->value('id');
        $this->assertSame('Toyota Corolla', DB::table('vehicle_seo_data')->where('vehicle_id', $vehicleId)->value('title'));
    }

    // ---- pricing follows settings ---------------------------------------------------------

    public function test_pricing_rejects_types_the_provider_switched_off(): void
    {
        $this->setProviderFlows(['hourly', 'day_wise'], false);

        $response = $this->storeVehicle([
            'self_driven_status' => 1,
            'prices' => ['driver' => ['hourly' => ['status' => 1, 'price' => 30]], 'self' => ['monthly' => ['status' => 1, 'price' => 800]]],
        ])->assertSessionHasErrors('prices.self.monthly.price');
        $this->assertStringContainsString(RentalTripTypes::label('monthly'), session('errors')->first('prices.self.monthly.price'));

        $this->vendorStoreVehicle(['prices' => ['driver' => ['monthly' => ['status' => 1, 'price' => 900]]]])
            ->assertSessionHasErrors('prices.driver.monthly.price');
        $this->vendorStoreVehicle()->assertSessionHasNoErrors();

        // The vendor's step 2 only offers what its settings allow.
        $html = $this->asVendor()->get(route('vendor.vehicle.create'))->getContent();
        $this->assertStringContainsString('name="prices[driver][day_wise][price]"', $html);
        $this->assertMatchesRegularExpression('/rental-type-option d-none"[^>]*data-flow="driver" data-type="monthly"/', $html);
    }

    public function test_pricing_rejects_types_the_platform_switched_off(): void
    {
        $this->setPlatformDriverTypes(['hourly', 'day_wise', 'one_way', 'round_way']);

        $this->storeVehicle(['prices' => ['driver' => ['monthly' => ['status' => 1, 'price' => 900]]]])
            ->assertSessionHasErrors('prices.driver.monthly.price');

        $html = $this->asAdmin()->get(route('admin.rental.provider.vehicle.create'))->getContent();
        $this->assertStringNotContainsString('name="prices[driver][monthly][price]"', $html);
    }

    public function test_a_saved_fare_for_a_switched_off_type_stays_but_is_locked(): void
    {
        $this->setPlatformDriverTypes(['hourly', 'day_wise', 'one_way', 'round_way']);
        $own = DB::table('vehicle_identities')->where('vehicle_id', $this->vehicleId)->get();
        $vehicle = ['vin_number' => $own->pluck('vin_number')->all(), 'license_plate_number' => $own->pluck('license_plate_number')->all()];

        $html = $this->asAdmin()->get(route('admin.rental.provider.vehicle.edit', $this->vehicleId))->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/type="hidden" name="prices\[driver\]\[monthly\]\[price\]" value="900/', $html);
        $this->assertStringContainsString(translate('messages.Saved fares for trip types that are now switched off are kept but cannot be edited or booked'), $html);

        // Sent back unchanged: accepted and kept.
        $this->asAdmin()->post(route('admin.rental.provider.vehicle.edit', $this->vehicleId), $this->payload([
            'vehicle' => $vehicle, 'thumbnail' => null,
            'prices' => ['driver' => ['hourly' => ['status' => 1, 'price' => 20], 'monthly' => ['status' => 1, 'price' => 900]]],
        ]))->assertSessionHasNoErrors();
        $this->assertEqualsWithDelta(900.0, (float) DB::table('vehicle_prices')->where(['vehicle_id' => $this->vehicleId, 'driven_by' => 'driver', 'trip_type' => 'monthly'])->value('price'), 0.001);

        // Changed: refused.
        $this->asAdmin()->post(route('admin.rental.provider.vehicle.edit', $this->vehicleId), $this->payload([
            'vehicle' => $vehicle, 'thumbnail' => null,
            'prices' => ['driver' => ['hourly' => ['status' => 1, 'price' => 20], 'monthly' => ['status' => 1, 'price' => 950]]],
        ]))->assertSessionHasErrors('prices.driver.monthly.price');
    }
}
