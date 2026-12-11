<?php

namespace Tests\Feature;

use App\CentralLogics\Helpers;
use App\Models\Admin;
use App\Models\EmployeeRole;
use App\Models\Vendor;
use App\Models\VendorEmployee;
use App\Services\System\BusinessSettingService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Modules\Rental\Entities\Vehicle;
use Modules\Rental\Support\RentalTripTypes;
use Tests\Concerns\BuildsRentalFixtures;
use Tests\TestCase;

/**
 * Adversary tests for run 20261115-0631, chunk 1 (F8: a vehicle keeps its flow switch while that
 * flow is not offered; F6/F7/F9: the documents and meta image paths). Attacks that the code
 * withstands stay as regression guards; the red ones name a product weakness.
 */
class RentalAdminPanelFailRowsAdversaryTest extends TestCase
{
    use BuildsRentalFixtures;
    use DatabaseTransactions;

    private const MSG_AT_LEAST_ONE_TYPE = 'Turn on at least one trip type with a price for each rental option you offer';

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
            'f_name' => 'Rental', 'l_name' => 'Admin', 'email' => 'failrows-adv-'.Str::random(6).'@example.com',
            'password' => bcrypt('secret'), 'role_id' => 1, 'is_logged_in' => 1, 'login_remember_token' => Str::random(20),
        ]);
        $this->vendor = Vendor::findOrFail(DB::table('stores')->where('id', $this->storeId)->value('vendor_id'));
        $this->vendor->forceFill(['login_remember_token' => Str::random(20), 'status' => 1, 'auth_token' => Str::random(40)])->save();
        if (DB::getSchemaBuilder()->hasColumn('vendors', 'approval_status')) {
            DB::table('vendors')->where('id', $this->vendor->id)->update(['approval_status' => 'approved']);
        }
        DB::table('stores')->where('id', $this->storeId)->update(['item_section' => 1]);

        $this->categoryId = DB::table('vehicle_categories')->insertGetId(['name' => 'Sedan', 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $this->brandId = DB::table('vehicle_brands')->insertGetId(['name' => 'Toyota', 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('vehicles')->where('id', $this->vehicleId)->update([
            'brand_id' => $this->brandId, 'category_id' => $this->categoryId, 'model' => 'X1', 'type' => 'family',
        ]);
    }

    protected function tearDown(): void
    {
        RentalTripTypes::forget();
        parent::tearDown();
    }

    // ---- helpers (copied from RentalAdminPanelFailRowsTest, not shared) -------------------------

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

    private function apiHeaders(?string $token = null, string $type = 'owner'): array
    {
        return [
            'Authorization' => 'Bearer '.($token ?? $this->vendor->auth_token), 'vendorType' => $type,
            'storeId' => (string) $this->storeId, 'moduleId' => (string) $this->moduleId, 'Accept' => 'application/json',
        ];
    }

    private function forgetSettings(): void
    {
        Helpers::clearBusinessSettingsCache();
        BusinessSettingService::forgetCache();
        RentalTripTypes::forget();
    }

    private function platformSelf(bool $on): void
    {
        DB::table('business_settings')->updateOrInsert(['key' => 'rental_self_driven'],
            ['value' => json_encode(['status' => (int) $on, 'types' => RentalTripTypes::SELF_TYPES])]);
        $this->forgetSettings();
    }

    private function setStoreFlows(int $storeId, bool $selfOn, array $selfTypes = []): void
    {
        DB::table('store_configs')->updateOrInsert(['store_id' => $storeId], [
            'rental_driver_driven_status' => 1, 'rental_driver_driven_types' => json_encode(RentalTripTypes::DRIVER_TYPES),
            'rental_self_driven_status' => (int) $selfOn, 'rental_self_driven_types' => json_encode($selfTypes),
        ]);
        RentalTripTypes::forget();
    }

    /** A rental store of ANOTHER vendor, with one vehicle of its own. */
    private function foreignVehicle(): int
    {
        $base = (array) DB::table('stores')->where('id', $this->storeId)->first();
        unset($base['id']);
        $otherVendor = (int) DB::table('vendors')->where('id', '!=', $this->vendor->id)->value('id');
        if (! $otherVendor) {
            $this->markTestSkipped('Needs a second vendor.');
        }
        $storeId = DB::table('stores')->insertGetId(['name' => 'Foreign provider', 'slug' => 'foreign-'.Str::random(6),
            'phone' => '0174'.random_int(1000000, 9999999), 'vendor_id' => $otherVendor] + $base);

        return DB::table('vehicles')->insertGetId([
            'name' => 'Foreign sedan', 'provider_id' => $storeId, 'zone_id' => $this->zoneId, 'status' => 1,
            'driver_driven_status' => 1, 'self_driven_status' => 0, 'brand_id' => $this->brandId, 'category_id' => $this->categoryId,
            'model' => 'F1', 'type' => 'family', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function ownUnits(): array
    {
        $own = DB::table('vehicle_identities')->where('vehicle_id', $this->vehicleId)->get();

        return ['vin_number' => $own->pluck('vin_number')->all(), 'license_plate_number' => $own->pluck('license_plate_number')->all()];
    }

    private function createPayload(array $overrides = [], bool $withProvider = true): array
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

    /** The edit form posted unchanged while self driven is not offered (see RentalAdminPanelFailRowsTest). */
    private function drawnPayload(array $overrides = [], bool $withProvider = true): array
    {
        return $this->createPayload(array_merge([
            'vehicle' => $this->ownUnits(), 'thumbnail' => null,
            'driver_driven_status' => 1, 'self_driven_status' => 0,
            'prices' => ['driver' => ['hourly' => ['status' => 1, 'price' => 20]], 'self' => ['hourly' => ['status' => 1, 'price' => 15]]],
            'driver_discount_type' => 'percent', 'driver_discount' => 10,
            'self_discount_type' => 'percent', 'self_discount' => 25, 'round_way_stay_charge' => 25,
            'security_deposit_status' => 1, 'security_deposit' => 150,
        ], $overrides), $withProvider);
    }

    private function apiPayload(array $overrides = [], bool $update = true): array
    {
        return array_merge([
            'category_id' => $this->categoryId, 'brand_id' => $this->brandId,
            'model' => 'X1', 'type' => 'family', 'fuel_type' => 'petrol', 'transmission_type' => 'automatic', 'seating_capacity' => 4,
            'translations' => json_encode([
                ['locale' => 'en', 'key' => 'name', 'value' => 'Form sedan'],
                ['locale' => 'en', 'key' => 'description', 'value' => 'Comfortable sedan'],
            ]),
            'vehicle' => $update ? $this->ownUnits() : ['vin_number' => ['VIN-'.Str::random(8)], 'license_plate_number' => ['PL-'.Str::random(6)]],
            'driver_driven_status' => 1, 'self_driven_status' => 0,
            'prices' => ['driver' => ['hourly' => ['status' => 1, 'price' => 20]], 'self' => ['hourly' => ['status' => 1, 'price' => 15]]],
            'driver_discount_type' => 'percent', 'driver_discount' => 10,
            'self_discount_type' => 'percent', 'self_discount' => 25,
            'security_deposit_status' => 1, 'security_deposit' => 150,
        ] + ($update ? [] : ['thumbnail' => UploadedFile::fake()->image('thumb.png')]), $overrides);
    }

    private function seedSelfFlowOnVehicle(array $extra = []): void
    {
        DB::table('vehicles')->where('id', $this->vehicleId)->update($extra + [
            'driver_driven_status' => 1, 'self_driven_status' => 1,
            'self_discount_type' => 'percent', 'self_discount' => 25, 'security_deposit_status' => 1, 'security_deposit' => 150,
        ]);
        $this->setPrices([['self', 'hourly', 15]]);
    }

    private function selfSwitch(?int $vehicleId = null): int
    {
        return (int) DB::table('vehicles')->where('id', $vehicleId ?? $this->vehicleId)->value('self_driven_status');
    }

    private function snapshot(int $vehicleId): array
    {
        $row = (array) DB::table('vehicles')->where('id', $vehicleId)->first();
        unset($row['updated_at']);

        return [
            'vehicle' => $row,
            'prices' => DB::table('vehicle_prices')->where('vehicle_id', $vehicleId)->orderBy('id')
                ->get(['driven_by', 'trip_type', 'price', 'status'])->map(fn ($r) => (array) $r)->all(),
        ];
    }

    private function postApiUpdate(array $payload, ?array $headers = null, ?int $vehicleId = null)
    {
        return $this->postJson('/api/v1/rental/vendor/vehicle/update/'.($vehicleId ?? $this->vehicleId), $payload, $headers ?? $this->apiHeaders());
    }

    private function pdfs(int $count): array
    {
        return array_map(fn ($i) => UploadedFile::fake()->create("doc{$i}.pdf", 10, 'application/pdf'), range(1, $count));
    }

    /** Real GIF bytes, whatever the name says. */
    private function realGif(string $name): UploadedFile
    {
        $image = imagecreatetruecolor(4, 4);
        $path = tempnam(sys_get_temp_dir(), 'gif');
        imagegif($image, $path);
        imagedestroy($image);

        return new UploadedFile($path, $name, 'image/gif', null, true);
    }

    // ---- F8: the switch can't be forced on ----------------------------------------------------

    public static function switchVariants(): array
    {
        return [
            'string 1' => ['1'], 'on' => ['on'], 'true bool' => [true], 'string true' => ['true'], 'yes' => ['yes'],
            'two' => [2], 'minus one' => [-1], 'array' => [['1']], 'nested array' => [['self' => 1]], 'missing key' => ['__missing__'],
        ];
    }

    /**
     * @dataProvider switchVariants
     * Platform Self OFF, V's switch is 0 but its self hourly row (15, on) is still stored, so the attacker
     * also sends that "locked" fare unchanged. Whatever the switch value, self must stay off and unbookable.
     */
    public function test_no_switch_variant_turns_a_not_offered_flow_on(mixed $value): void
    {
        $this->platformSelf(false);
        $this->setStoreFlows($this->storeId, true, RentalTripTypes::SELF_TYPES);
        DB::table('vehicles')->where('id', $this->vehicleId)->update(['self_driven_status' => 0]);
        $override = $value === '__missing__' ? [] : ['self_driven_status' => $value];

        $admin = $this->drawnPayload($override);
        $panel = $this->drawnPayload($override, false);
        $app = $this->apiPayload($override);
        if ($value === '__missing__') {
            unset($admin['self_driven_status'], $panel['self_driven_status'], $app['self_driven_status']);
        }

        $this->asAdmin()->post(route('admin.rental.provider.vehicle.edit', $this->vehicleId), $admin);
        $this->assertSame(0, $this->selfSwitch(), 'admin');

        $this->asVendor()->post(route('vendor.vehicle.edit', $this->vehicleId), $panel);
        $this->assertSame(0, $this->selfSwitch(), 'vendor panel');

        $this->postApiUpdate($app);
        $this->assertSame(0, $this->selfSwitch(), 'vendor app');

        // Even after the platform turns self back on, the forced value did not stick.
        $this->platformSelf(true);
        $vehicle = Vehicle::with(['prices', 'provider.storeConfig'])->find($this->vehicleId);
        foreach (RentalTripTypes::SELF_TYPES as $type) {
            $this->assertFalse(RentalTripTypes::bookable($vehicle, 'self', $type), "self {$type} bookable");
        }
    }

    /** `kept_flows` is computed on the server; a client that sends it must still meet R7. */
    public function test_a_forged_kept_flows_key_does_not_skip_r7(): void
    {
        $this->platformSelf(true);
        $this->setStoreFlows($this->storeId, true, RentalTripTypes::SELF_TYPES);
        DB::table('vehicles')->where('id', $this->vehicleId)->update(['self_driven_status' => 0]);
        $forged = ['self_driven_status' => 1, 'kept_flows' => ['self', 'driver'], 'prices' => ['driver' => ['hourly' => ['status' => 1, 'price' => 20]]]];
        $before = $this->snapshot($this->vehicleId);

        $this->asAdmin()->post(route('admin.rental.provider.vehicle.edit', $this->vehicleId), $this->drawnPayload($forged))
            ->assertSessionHasErrors('self_driven_status');
        $this->asVendor()->post(route('vendor.vehicle.edit', $this->vehicleId), $this->drawnPayload($forged, false))
            ->assertSessionHasErrors('self_driven_status');
        $this->postApiUpdate($this->apiPayload($forged))->assertStatus(422);

        $this->assertSame($before, $this->snapshot($this->vehicleId), 'nothing saved');

        $count = DB::table('vehicles')->count();
        $this->asAdmin()->post(route('admin.rental.provider.vehicle.create'), $this->createPayload($forged))
            ->assertSessionHasErrors('self_driven_status');
        $this->assertSame($count, DB::table('vehicles')->count(), 'no vehicle created');
    }

    /** BR-897: a kept switch whose fares the request dropped never makes self bookable later. */
    public function test_a_kept_switch_with_dropped_fares_is_not_bookable_when_self_returns(): void
    {
        $this->platformSelf(false);
        $this->setStoreFlows($this->storeId, true, RentalTripTypes::SELF_TYPES);
        $this->seedSelfFlowOnVehicle();

        $this->postApiUpdate($this->apiPayload(['prices' => ['driver' => ['hourly' => ['status' => 1, 'price' => 20]]]]))->assertSuccessful();
        $this->assertSame(1, $this->selfSwitch(), 'the switch is kept (F8)');

        $this->platformSelf(true);
        $vehicle = Vehicle::with(['prices', 'provider.storeConfig'])->find($this->vehicleId);
        foreach (RentalTripTypes::SELF_TYPES as $type) {
            $this->assertFalse(RentalTripTypes::bookable($vehicle, 'self', $type), "self {$type} bookable with no fare");
        }
    }

    /** BR-897 at the moment of the save: a kept switch (platform off, or provider off) is never bookable. */
    public function test_a_kept_switch_is_not_bookable_right_after_the_save(): void
    {
        foreach (['platform off' => [false, true], 'provider off' => [true, false]] as $case => [$platform, $provider]) {
            $this->platformSelf($platform);
            $this->setStoreFlows($this->storeId, $provider, $provider ? RentalTripTypes::SELF_TYPES : []);
            $this->seedSelfFlowOnVehicle();

            $this->asAdmin()->post(route('admin.rental.provider.vehicle.edit', $this->vehicleId), $this->drawnPayload())->assertSessionHasNoErrors();
            $this->assertSame(1, $this->selfSwitch(), $case.': kept');

            $vehicle = Vehicle::with(['prices', 'provider.storeConfig'])->find($this->vehicleId);
            foreach (RentalTripTypes::SELF_TYPES as $type) {
                $this->assertFalse(RentalTripTypes::bookable($vehicle, 'self', $type), "{$case}: self {$type} bookable");
            }
        }
    }

    // ---- F8: locked fares and the other per-flow checks ----------------------------------------

    /**
     * Guard. The kept self switch (1) must not make the extra-time check demand a self charge on a
     * field the form hides (flowOn is false). Red against diff-1; the working tree now skips kept flows
     * in that loop too.
     */
    public function test_turning_extra_time_on_is_not_blocked_by_a_kept_flow(): void
    {
        $this->platformSelf(false);
        $this->seedSelfFlowOnVehicle(['extra_time_charge_status' => 0, 'self_extra_time_charge' => 0, 'driver_extra_time_charge' => 0]);
        $extra = ['extra_time_charge_status' => 1, 'extra_time_charge_unit' => 'minute', 'driver_extra_time_charge' => 5];

        $this->asAdmin()->post(route('admin.rental.provider.vehicle.edit', $this->vehicleId), $this->drawnPayload($extra + ['self_extra_time_charge' => '']))
            ->assertSessionHasNoErrors();

        $this->postApiUpdate($this->apiPayload($extra))->assertSuccessful();
        $this->assertEqualsWithDelta(5.0, (float) DB::table('vehicles')->where('id', $this->vehicleId)->value('driver_extra_time_charge'), 0.001);
    }

    /**
     * RED (minor, consequence of the kept-flow skip in the extra-time check). The save above leaves
     * self on (kept), extra time on and the self extra-time charge 0. When the admin turns self driven
     * back on, the vehicle is bookable for self with a 0 late-return rate nobody entered: the rule
     * "Enter the extra time charge for each rental option you offer" no longer holds for an offered flow.
     */
    public function test_a_flow_that_returns_is_not_bookable_with_a_zero_extra_time_charge(): void
    {
        $this->platformSelf(false);
        $this->setStoreFlows($this->storeId, true, RentalTripTypes::SELF_TYPES);
        $this->seedSelfFlowOnVehicle(['extra_time_charge_status' => 0, 'self_extra_time_charge' => 0, 'driver_extra_time_charge' => 0]);

        $this->postApiUpdate($this->apiPayload(['extra_time_charge_status' => 1, 'extra_time_charge_unit' => 'minute', 'driver_extra_time_charge' => 5]))->assertSuccessful();

        $this->platformSelf(true);
        $vehicle = Vehicle::with(['prices', 'provider.storeConfig'])->find($this->vehicleId);
        $bookable = RentalTripTypes::bookable($vehicle, 'self', 'hourly');
        $charge = \Modules\Rental\Support\RentalTripCharges::forVehicle($vehicle, 'self');

        $this->assertFalse($bookable && $vehicle->extra_time_charge_status && $charge['extra_time_charge'] <= 0,
            'self hourly is bookable with extra time on and a self extra-time charge of '.$charge['extra_time_charge']);
    }

    /**
     * RED (pre-existing at HEAD, leaves row 34 unfixed for amount discounts). Locked self fares never
     * reach $byFlow, so an unchanged amount-type self discount is compared with 0 and refused
     * ("Discount cannot exceed price") on a field the form hides.
     */
    public function test_an_unchanged_amount_self_discount_on_a_kept_flow_can_be_saved(): void
    {
        $this->platformSelf(false);
        $this->seedSelfFlowOnVehicle(['self_discount_type' => 'amount', 'self_discount' => 5]);

        $this->asAdmin()->post(route('admin.rental.provider.vehicle.edit', $this->vehicleId), $this->drawnPayload([
            'self_discount_type' => 'amount', 'self_discount' => 5,
        ]))->assertSessionDoesntHaveErrors('self_discount');

        $this->assertSame(1, $this->selfSwitch(), 'the self switch is kept');
    }

    /**
     * RED (minor, R8 pre-existing). "Unchanged" allows a 0.0001 slack and the posted value is written,
     * so each save can move a locked (not editable) fare by up to 0.0001, and the moves add up.
     */
    public function test_a_locked_fare_cannot_creep_through_the_unchanged_tolerance(): void
    {
        $this->platformSelf(false);
        $this->seedSelfFlowOnVehicle();
        $creep = ['prices' => ['driver' => ['hourly' => ['status' => 1, 'price' => 20]], 'self' => ['hourly' => ['status' => 1, 'price' => 15.00009]]]];

        $this->asAdmin()->post(route('admin.rental.provider.vehicle.edit', $this->vehicleId), $this->drawnPayload($creep));

        // A second save moves it again from the new value: the drift adds up.
        $creep['prices']['self']['hourly']['price'] = 15.00018;
        $this->asAdmin()->post(route('admin.rental.provider.vehicle.edit', $this->vehicleId), $this->drawnPayload($creep));

        $price = (float) DB::table('vehicle_prices')->where(['vehicle_id' => $this->vehicleId, 'driven_by' => 'self', 'trip_type' => 'hourly'])->value('price');
        $this->assertSame(15.0, $price, 'a locked fare is not editable');
    }

    /** A negative or zero locked fare is not "unchanged". */
    public function test_a_locked_fare_cannot_be_zeroed_or_negated(): void
    {
        $this->platformSelf(false);
        $this->seedSelfFlowOnVehicle();
        $before = $this->snapshot($this->vehicleId);

        foreach ([-15, 0, '0', -0.0001, 'abc'] as $price) {
            $this->asAdmin()->post(route('admin.rental.provider.vehicle.edit', $this->vehicleId), $this->drawnPayload([
                'prices' => ['driver' => ['hourly' => ['status' => 1, 'price' => 20]], 'self' => ['hourly' => ['status' => 1, 'price' => $price]]],
            ]))->assertSessionHasErrors('prices.self.hourly.price');
            $this->assertSame($before, $this->snapshot($this->vehicleId), 'price '.var_export($price, true));
        }

        // '15abc' casts to 15, the stored value: accepted, and the fare does not change.
        $this->asAdmin()->post(route('admin.rental.provider.vehicle.edit', $this->vehicleId), $this->drawnPayload([
            'prices' => ['driver' => ['hourly' => ['status' => 1, 'price' => 20]], 'self' => ['hourly' => ['status' => 1, 'price' => '15abc']]],
        ]));
        $this->assertEqualsWithDelta(15.0, (float) DB::table('vehicle_prices')
            ->where(['vehicle_id' => $this->vehicleId, 'driven_by' => 'self', 'trip_type' => 'hourly'])->value('price'), 0.000001);
    }

    // ---- loop 3: the discount check for kept flows (C1-F3 fix) --------------------------------

    /** Kept self flow with locked hourly 15 and monthly 900 (mixed units): the minimum, 15, is the limit. */
    private function seedMixedLockedSelfFares(): array
    {
        $this->platformSelf(false);
        $this->seedSelfFlowOnVehicle(['self_discount_type' => 'amount', 'self_discount' => 5]);
        $this->setPrices([['self', 'monthly', 900]]);

        return ['driver' => ['hourly' => ['status' => 1, 'price' => 20]],
            'self' => ['hourly' => ['status' => 1, 'price' => 15], 'monthly' => ['status' => 1, 'price' => 900]]];
    }

    /** @return array<string, \Closure(array): \Illuminate\Testing\TestResponse> */
    private function updatePaths(): array
    {
        return [
            'admin' => fn (array $o) => $this->asAdmin()->post(route('admin.rental.provider.vehicle.edit', $this->vehicleId), $this->drawnPayload($o)),
            'vendor panel' => fn (array $o) => $this->asVendor()->post(route('vendor.vehicle.edit', $this->vehicleId), $this->drawnPayload($o, false)),
            'vendor app' => fn (array $o) => $this->postApiUpdate($this->apiPayload($o)),
        ];
    }

    private function refusedOn($response, string $path, string $field): void
    {
        if ($path === 'vendor app') {
            $codes = collect($response->assertStatus(422)->json('errors'))->pluck('code')->all();
            $this->assertContains($field, $codes, "{$path}: error on {$field}");

            return;
        }
        $response->assertSessionHasErrors($field);
    }

    public function test_kept_flow_amount_discount_is_judged_against_the_smallest_saved_fare_on_every_path(): void
    {
        $prices = $this->seedMixedLockedSelfFares();

        foreach ($this->updatePaths() as $path => $send) {
            $before = $this->snapshot($this->vehicleId);
            $this->refusedOn($send(['prices' => $prices, 'self_discount_type' => 'amount', 'self_discount' => 16]), $path, 'self_discount');
            $this->assertSame($before, $this->snapshot($this->vehicleId), "{$path}: nothing saved");

            $response = $send(['prices' => $prices, 'self_discount_type' => 'amount', 'self_discount' => 15]);
            $path === 'vendor app' ? $response->assertSuccessful() : $response->assertSessionHasNoErrors();
            $this->assertEqualsWithDelta(15.0, (float) DB::table('vehicles')->where('id', $this->vehicleId)->value('self_discount'), 0.001, $path);
            $this->assertSame(1, $this->selfSwitch(), "{$path}: kept");
        }
    }

    public static function badKeptDiscounts(): array
    {
        return [
            'negative' => ['amount', -1, 'self_discount'], 'text' => ['amount', 'abc', 'self_discount'],
            'huge amount' => ['amount', 1e15, 'self_discount'], 'percent 100' => ['percent', 100, 'self_discount'],
            'percent 150' => ['percent', 150, 'self_discount'], 'unknown type, huge' => ['bogus', 500, 'self_discount'],
        ];
    }

    /** @dataProvider badKeptDiscounts */
    public function test_bad_discounts_on_a_kept_flow_are_refused(string $type, mixed $value, string $field): void
    {
        $prices = $this->seedMixedLockedSelfFares();

        foreach ($this->updatePaths() as $path => $send) {
            $before = $this->snapshot($this->vehicleId);
            $response = $send(['prices' => $prices, 'self_discount_type' => $type, 'self_discount' => $value]);
            if ($path === 'vendor app') {
                $this->assertSame(422, $response->status(), "{$path}: refused");
            } else {
                $response->assertSessionHasErrors();
            }
            $this->assertSame($before, $this->snapshot($this->vehicleId), "{$path}: nothing saved");
        }
    }

    public function test_a_zero_discount_on_a_kept_flow_saves(): void
    {
        $prices = $this->seedMixedLockedSelfFares();

        $this->asAdmin()->post(route('admin.rental.provider.vehicle.edit', $this->vehicleId), $this->drawnPayload([
            'prices' => $prices, 'self_discount_type' => 'amount', 'self_discount' => 0,
        ]))->assertSessionHasNoErrors();
        $this->assertSame(1, $this->selfSwitch());
    }

    /** A kept flow with no saved fare has no price to discount: a positive amount discount stays refused. */
    public function test_a_kept_flow_with_no_saved_fare_refuses_a_new_amount_discount(): void
    {
        $this->platformSelf(false);
        $this->seedSelfFlowOnVehicle();
        DB::table('vehicle_prices')->where(['vehicle_id' => $this->vehicleId, 'driven_by' => 'self'])->update(['status' => 0]);
        $before = $this->snapshot($this->vehicleId);

        $this->asAdmin()->post(route('admin.rental.provider.vehicle.edit', $this->vehicleId), $this->drawnPayload([
            'prices' => ['driver' => ['hourly' => ['status' => 1, 'price' => 20]]], 'self_discount_type' => 'amount', 'self_discount' => 5,
        ]))->assertSessionHasErrors('self_discount');
        $this->assertSame($before, $this->snapshot($this->vehicleId));
    }

    /** Pin: an offered flow still uses the posted fares (driver hourly 20, day-wise 80). */
    public function test_an_offered_flow_amount_discount_still_uses_the_posted_fares(): void
    {
        $this->platformSelf(false);
        $this->seedSelfFlowOnVehicle();
        $prices = ['driver' => ['hourly' => ['status' => 1, 'price' => 20], 'day_wise' => ['status' => 1, 'price' => 80]],
            'self' => ['hourly' => ['status' => 1, 'price' => 15]]];

        $this->asAdmin()->post(route('admin.rental.provider.vehicle.edit', $this->vehicleId), $this->drawnPayload([
            'prices' => $prices, 'driver_discount_type' => 'amount', 'driver_discount' => 21,
        ]))->assertSessionHasErrors('driver_discount');

        $this->asAdmin()->post(route('admin.rental.provider.vehicle.edit', $this->vehicleId), $this->drawnPayload([
            'prices' => $prices, 'driver_discount_type' => 'amount', 'driver_discount' => 20,
        ]))->assertSessionHasNoErrors();
    }

    /**
     * RED (minor, already at HEAD; the C1-F3 fix covers fully kept flows only). Platform self offers only
     * day-wise; the vehicle also has a locked self hourly fare of 15. The flow is not kept, so the amount
     * discount is judged by the posted day-wise fare (80) alone and 50 is accepted. When the admin
     * turns hourly back on, a one-hour self trip costs 15 - min(50, 15) = 0.
     */
    public function test_a_partly_locked_flow_amount_discount_cannot_exceed_a_locked_fare(): void
    {
        DB::table('business_settings')->updateOrInsert(['key' => 'rental_self_driven'],
            ['value' => json_encode(['status' => 1, 'types' => ['day_wise']])]);
        $this->forgetSettings();
        $this->seedSelfFlowOnVehicle();
        $this->setPrices([['self', 'day_wise', 80]]);

        $this->asAdmin()->post(route('admin.rental.provider.vehicle.edit', $this->vehicleId), $this->drawnPayload([
            'self_driven_status' => 1,
            'prices' => ['driver' => ['hourly' => ['status' => 1, 'price' => 20]],
                'self' => ['hourly' => ['status' => 1, 'price' => 15], 'day_wise' => ['status' => 1, 'price' => 80]]],
            'self_discount_type' => 'amount', 'self_discount' => 50,
        ]))->assertSessionHasErrors('self_discount');
    }

    // ---- ownership and permissions -------------------------------------------------------------

    public function test_vendor_panel_cannot_save_another_providers_vehicle(): void
    {
        $foreign = $this->foreignVehicle();
        $before = $this->snapshot($foreign);

        $this->asVendor()->post(route('vendor.vehicle.edit', $foreign), $this->drawnPayload(['self_driven_status' => 1], false))->assertNotFound();

        $this->assertSame($before, $this->snapshot($foreign));
    }

    public function test_vendor_app_cannot_save_another_stores_vehicle(): void
    {
        $foreign = $this->foreignVehicle();
        $before = $this->snapshot($foreign);

        $response = $this->postApiUpdate($this->apiPayload([], false), null, $foreign);
        $response->assertNotFound();

        $this->assertSame($before, $this->snapshot($foreign));
    }

    public function test_vendor_app_employee_without_the_vehicle_permission_cannot_save(): void
    {
        $this->platformSelf(false);
        $this->seedSelfFlowOnVehicle();
        $role = EmployeeRole::forceCreate(['name' => 'adv role', 'modules' => json_encode(['trip']), 'status' => 1, 'store_id' => $this->storeId]);
        $employee = VendorEmployee::forceCreate([
            'f_name' => 'Adv', 'l_name' => 'Employee', 'email' => 'adv-'.Str::random(8).'@example.test',
            'phone' => '+8801'.random_int(100000000, 999999999), 'password' => bcrypt('Secret#1234'),
            'employee_role_id' => $role->id, 'vendor_id' => $this->vendor->id, 'store_id' => $this->storeId,
            'status' => 1, 'is_logged_in' => 1, 'auth_token' => Str::random(40),
        ]);
        $before = $this->snapshot($this->vehicleId);

        $response = $this->postApiUpdate($this->apiPayload(['driver_driven_status' => 0]), $this->apiHeaders($employee->auth_token, 'employee'));
        $response->assertStatus(403);
        $this->assertSame($before, $this->snapshot($this->vehicleId));

        // Positive control: the same employee with the vehicle module may save, so the 403 above is the permission.
        DB::table('employee_roles')->where('id', $role->id)->update(['modules' => json_encode(['vehicle'])]);
        $this->postApiUpdate($this->apiPayload(), $this->apiHeaders($employee->auth_token, 'employee'))->assertSuccessful();
    }

    // ---- documents and meta image (server backstop for F6/F7/F9) -------------------------------

    public static function badDocuments(): array
    {
        return [
            'oversize pdf' => [fn () => [UploadedFile::fake()->create('big.pdf', 3 * 1024, 'application/pdf')]],
            'exe' => [fn () => [UploadedFile::fake()->create('run.exe', 10, 'application/x-msdownload')]],
            'gif' => [fn () => [UploadedFile::fake()->image('pic.gif')]],
            'array of arrays' => [fn () => [[UploadedFile::fake()->create('a.pdf', 10, 'application/pdf')]]],
            'string' => [fn () => 'not-a-file'],
        ];
    }

    /** @dataProvider badDocuments */
    public function test_update_paths_refuse_bad_documents(\Closure $documents): void
    {
        $before = $this->snapshot($this->vehicleId);

        foreach (['admin' => fn () => $this->asAdmin()->post(route('admin.rental.provider.vehicle.edit', $this->vehicleId), $this->drawnPayload(['documents' => $documents()])),
            'vendor panel' => fn () => $this->asVendor()->post(route('vendor.vehicle.edit', $this->vehicleId), $this->drawnPayload(['documents' => $documents()], false))] as $path => $send) {
            $send()->assertSessionHasErrors();
            $keys = array_keys(session('errors')->getMessages());
            $this->assertNotEmpty(array_filter($keys, fn ($key) => str_starts_with($key, 'documents')), $path.' error on documents: '.implode(', ', $keys));
        }
        $codes = collect($this->postApiUpdate($this->apiPayload(['documents' => $documents()]))->assertStatus(422)->json('errors'))->pluck('code');
        $this->assertTrue($codes->contains(fn ($code) => str_starts_with($code, 'documents')), 'vendor app error on documents: '.$codes->implode(', '));

        $this->assertSame($before, $this->snapshot($this->vehicleId), 'nothing saved');
        $this->assertSame([], Storage::disk('public')->allFiles('vehicle'), 'no file stored');
    }

    /**
     * RED (minor, pre-existing). Every form caps documents at 5 (MAX_FILES in the JS); the server's
     * `documents` rule is only nullable|array, so any client can attach any number.
     */
    public function test_update_refuses_more_than_five_documents(): void
    {
        $this->asAdmin()->post(route('admin.rental.provider.vehicle.edit', $this->vehicleId), $this->drawnPayload(['documents' => $this->pdfs(6)]))
            ->assertSessionHasErrors('documents');
    }

    public function test_update_paths_refuse_a_gif_meta_image(): void
    {
        foreach (['meta.gif' => UploadedFile::fake()->image('meta.gif'), 'real GIF named png' => $this->realGif('meta.png')] as $label => $file) {
            $this->asAdmin()->post(route('admin.rental.provider.vehicle.edit', $this->vehicleId), $this->drawnPayload([
                'meta_title' => 'ok', 'meta_description' => 'ok', 'meta_image' => $file,
            ]))->assertSessionHasErrors('meta_image');
        }

        $this->postApiUpdate($this->apiPayload(['meta_title' => 'ok', 'meta_description' => 'ok', 'meta_image' => $this->realGif('meta.png')]))
            ->assertStatus(422);
    }
}
