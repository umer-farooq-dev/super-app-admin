<?php

namespace Tests\Feature;

use App\Http\Middleware\VerifyCsrfToken;
use App\Models\Admin;
use App\Models\AdminRole;
use App\Models\Store;
use App\Models\Vendor;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Modules\Rental\Support\RentalTripTypes;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\BuildsRentalFixtures;
use Tests\Concerns\BuildsVendorRoleFixtures;
use Tests\TestCase;

/**
 * V4 and V11. The vehicle wizard asks the server "are these VIN / plate values free?" before Next
 * moves on (so chosen images are not lost to a duplicate error at save time), on the vendor and the
 * admin panel; and a vendor who saves a vehicle while the provider has no pickup zone gets a warning.
 *
 * Every test builds its own rows (an owned rental store, a second provider with a vehicle whose
 * plate and VIN are "taken") inside a rolled-back transaction.
 */
class RentalVehicleWizardPrecheckTest extends TestCase
{
    use BuildsRentalFixtures;
    use BuildsVendorRoleFixtures;
    use DatabaseTransactions;

    private Vendor $owner;

    private Store $store;

    private Admin $admin;

    private int $categoryId;

    private int $brandId;

    /** The other provider's vehicle (W) and the plate and VIN it holds. */
    private int $otherVehicleId;

    private string $takenPlate;

    private string $takenVin;

    /** The owner's vehicles V1 and V2 with their own plates and VINs. */
    private int $ownVehicleId;

    private int $secondOwnVehicleId;

    private string $ownPlate;

    private string $ownVin;

    private string $secondPlate;

    protected function setUp(): void
    {
        parent::setUp();

        if (! addon_published_status('Rental')) {
            $this->markTestSkipped('the Rental addon is not published');
        }

        $this->buildRentalFixtures();
        Storage::fake('public');
        app()->setLocale('en');

        $this->owner = $this->makeVendor($this->zoneId);
        DB::table('stores')->where('id', $this->storeId)->update(['vendor_id' => $this->owner->id, 'item_section' => 1]);
        $this->store = Store::withoutGlobalScopes()->findOrFail($this->storeId);

        $this->admin = Admin::forceCreate([
            'f_name' => 'Rental', 'l_name' => 'Admin', 'email' => 'precheck-admin-'.Str::random(6).'@example.com',
            'password' => bcrypt('secret'), 'role_id' => 1, 'is_logged_in' => 1, 'login_remember_token' => Str::random(20),
        ]);

        $this->categoryId = DB::table('vehicle_categories')->insertGetId(['name' => 'Sedan', 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $this->brandId = DB::table('vehicle_brands')->insertGetId(['name' => 'Toyota', 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);

        // Another provider (another vendor) whose vehicle holds the "taken" plate and VIN.
        $other = $this->copyStoreTo($this->makeVendor($this->zoneId), $this->store, ['zone_id' => $this->zoneId]);
        $this->takenPlate = 'TK-'.Str::upper(Str::random(6));
        $this->takenVin = 'TKV-'.Str::upper(Str::random(8));
        $this->otherVehicleId = $this->makeVehicle($other->id, $this->takenVin, $this->takenPlate);

        $this->ownVin = 'OWV-'.Str::upper(Str::random(8));
        $this->ownPlate = 'OW-'.Str::upper(Str::random(6));
        $this->ownVehicleId = $this->makeVehicle($this->storeId, $this->ownVin, $this->ownPlate);
        $this->secondPlate = 'O2-'.Str::upper(Str::random(6));
        $this->secondOwnVehicleId = $this->makeVehicle($this->storeId, 'O2V-'.Str::upper(Str::random(8)), $this->secondPlate);
    }

    protected function tearDown(): void
    {
        RentalTripTypes::forget();
        \App\Navigation\VendorNav::flush();
        parent::tearDown();
    }

    // Fixtures --------------------------------------------------------------------------------

    private function makeVehicle(int $providerId, string $vin, string $plate): int
    {
        $id = DB::table('vehicles')->insertGetId([
            'name' => 'Precheck car '.Str::random(4), 'provider_id' => $providerId, 'zone_id' => $this->zoneId, 'status' => 1,
            'driver_driven_status' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('vehicle_identities')->insert([
            'vehicle_id' => $id, 'provider_id' => $providerId, 'vin_number' => $vin, 'license_plate_number' => $plate,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return $id;
    }

    private function freeVin(): string
    {
        return 'FREE-V-'.Str::upper(Str::random(8));
    }

    private function freePlate(): string
    {
        return 'FREE-P-'.Str::upper(Str::random(6));
    }

    private function body(array $vins, array $plates): array
    {
        return ['vehicle' => ['vin_number' => $vins, 'license_plate_number' => $plates]];
    }

    // Actors ----------------------------------------------------------------------------------

    private function asOwner(): self
    {
        return $this->asVendor($this->owner, $this->store)->withSession(['local' => 'en']);
    }

    private function asAdminUser(?Admin $admin = null): self
    {
        $admin ??= $this->admin;
        $this->forgetActor();

        return $this->actingAs($admin, 'admin')->withSession([
            'current_module' => $this->moduleId,
            'login_remember_token' => $admin->login_remember_token,
            'local' => 'en',
        ]);
    }

    private function actor(string $panel): self
    {
        return $panel === 'admin' ? $this->asAdminUser() : $this->asOwner();
    }

    private function url(string $panel, ?int $id = null): string
    {
        $name = $panel === 'admin' ? 'admin.rental.provider.vehicle.check-identities' : 'vendor.vehicle.check-identities';

        return $id === null ? route($name) : route($name, $id);
    }

    /** What the wizard sends: a form post with the ajax-framework headers. */
    private function precheck(self $actor, string $url, array $body, bool $json = false): TestResponse
    {
        $actor = $actor->withHeaders(['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json']);

        return $json ? $actor->postJson($url, $body) : $actor->post($url, $body);
    }

    private function assertTaken(TestResponse $response, string $field, string $message): void
    {
        $response->assertStatus(422);
        $errors = $response->json('errors');
        $this->assertIsArray($errors);
        $this->assertArrayHasKey($field, $errors);
        $this->assertSame($message, $errors[$field][0]);
    }

    private function assertPasses(TestResponse $response): void
    {
        $response->assertOk();
        $this->assertSame(['ok' => true], $response->json());
    }

    /** @return array<string, array{0: string}> */
    public static function panels(): array
    {
        return ['vendor' => ['vendor'], 'admin' => ['admin']];
    }

    // AC6 - AC8: vendor ---------------------------------------------------------------------

    public function test_vendor_precheck_refuses_a_taken_plate(): void
    {
        $response = $this->precheck($this->asOwner(), $this->url('vendor'), $this->body([$this->freeVin()], [$this->takenPlate]));

        $this->assertTaken($response, 'vehicle.license_plate_number.0', translate('messages.The license plate number has already been taken'));
        $this->assertArrayNotHasKey('vehicle.vin_number.0', $response->json('errors'), 'the free VIN is not blamed');
    }

    public function test_vendor_precheck_refuses_a_taken_or_repeated_vin(): void
    {
        $taken = $this->precheck($this->asOwner(), $this->url('vendor'), $this->body([$this->takenVin], [$this->freePlate()]));
        $this->assertTaken($taken, 'vehicle.vin_number.0', translate('messages.The VIN number has already been taken'));
        $this->assertArrayNotHasKey('vehicle.license_plate_number.0', $taken->json('errors'), 'the free plate is not blamed');

        $vin = $this->freeVin();
        $twice = $this->precheck($this->asOwner(), $this->url('vendor'), $this->body([$vin, $vin], [$this->freePlate(), $this->freePlate()]));
        $twice->assertStatus(422);
        $messages = collect($twice->json('errors'))->only(['vehicle.vin_number.0', 'vehicle.vin_number.1'])->flatten()->all();
        $this->assertContains(translate('messages.The same VIN number is entered twice'), $messages);
    }

    public function test_vendor_precheck_passes_free_values_and_writes_nothing(): void
    {
        $vehicles = DB::table('vehicles')->count();
        $identities = DB::table('vehicle_identities')->count();

        $response = $this->precheck($this->asOwner(), $this->url('vendor'), $this->body([$this->freeVin(), $this->freeVin()], [$this->freePlate(), $this->freePlate()]));

        $this->assertPasses($response);
        $this->assertSame($vehicles, DB::table('vehicles')->count());
        $this->assertSame($identities, DB::table('vehicle_identities')->count());
    }

    // AC9, AC9b: edit ---------------------------------------------------------------------

    public function test_vendor_precheck_on_edit_excludes_only_own_vehicle(): void
    {
        // The owner's own vehicle keeps its own plate and VIN.
        $own = $this->precheck($this->asOwner(), $this->url('vendor', $this->ownVehicleId), $this->body([$this->ownVin], [$this->ownPlate]));
        $this->assertPasses($own);

        // Another provider's vehicle: 404, even though its own values would pass if W were excluded.
        $foreign = $this->precheck($this->asOwner(), $this->url('vendor', $this->otherVehicleId), $this->body([$this->takenVin], [$this->takenPlate]));
        $foreign->assertNotFound();

        $this->precheck($this->asOwner(), $this->url('vendor', 999999999), $this->body([$this->freeVin()], [$this->freePlate()]))->assertNotFound();
    }

    public function test_edit_precheck_refuses_a_plate_of_another_own_vehicle(): void
    {
        $response = $this->precheck($this->asOwner(), $this->url('vendor', $this->secondOwnVehicleId), $this->body([$this->freeVin()], [$this->ownPlate]));

        $this->assertTaken($response, 'vehicle.license_plate_number.0', translate('messages.The license plate number has already been taken'));
    }

    // AC9c: who may call it ---------------------------------------------------------------

    /** @return array<string, array{0: string}> */
    public static function actors(): array
    {
        return [
            'guest' => ['guest'],
            'employee without vehicle' => ['employee_without'],
            'employee with vehicle (control)' => ['employee_with'],
            'non-rental owner' => ['non_rental'],
            'owner of a store under review' => ['under_review'],
        ];
    }

    #[DataProvider('actors')]
    public function test_precheck_access(string $actor): void
    {
        $url = $this->url('vendor');
        $taken = $this->body([$this->freeVin()], [$this->takenPlate]);
        $free = $this->body([$this->freeVin()], [$this->freePlate()]);

        switch ($actor) {
            case 'guest':
                $this->forgetActor();
                $response = $this->precheck($this, $url, $taken, true);
                $response->assertStatus(302);
                $this->assertStringNotContainsString('"errors"', (string) $response->getContent());
                $this->assertStringNotContainsString('"ok"', (string) $response->getContent(), 'a guest gets no JSON answer');
                break;

            case 'employee_without':
                $employee = $this->makeEmployee($this->owner, $this->makeRole($this->owner, ['dashboard']), $this->store);
                $response = $this->precheck($this->asEmployee($employee, $this->store)->withSession(['local' => 'en']), $url, $taken, true);
                // ModulePermissionMiddleware always redirects: never 403, 200 or 422.
                $response->assertStatus(302);
                break;

            case 'employee_with':
                $employee = $this->makeEmployee($this->owner, $this->makeRole($this->owner, ['vehicle']), $this->store);
                $response = $this->precheck($this->asEmployee($employee, $this->store)->withSession(['local' => 'en']), $url, $free, true);
                $this->assertPasses($response);
                break;

            case 'non_rental':
                $foodModuleId = DB::table('modules')->insertGetId([
                    'module_name' => 'Food test', 'module_type' => 'food', 'status' => 1, 'stores_count' => 0,
                    'theme_id' => 1, 'all_zone_service' => 1, 'slug' => 'food-test-'.Str::random(6),
                    'created_at' => now(), 'updated_at' => now(),
                ]);
                $foodOwner = $this->makeVendor($this->zoneId);
                $foodStore = $this->copyStoreTo($foodOwner, $this->store, ['module_id' => $foodModuleId, 'zone_id' => $this->zoneId]);
                $response = $this->precheck($this->asVendor($foodOwner, $foodStore)->withSession(['local' => 'en']), $url, $taken, true);
                $this->assertContains($response->getStatusCode(), [302, 403, 404], 'a non-rental owner is refused, never answered with 200 or 422');
                break;

            case 'under_review':
                DB::table('stores')->where('id', $this->storeId)->update(['approval_status' => Store::APPROVAL_PENDING, 'status' => 0]);
                $this->forgetActor();
                $this->assertPasses($this->precheck($this->asOwner(), $url, $free, true));
                $this->assertTaken($this->precheck($this->asOwner(), $url, $taken, true), 'vehicle.license_plate_number.0', translate('messages.The license plate number has already been taken'));
                break;
        }
    }

    // AC9d: CSRF ----------------------------------------------------------------------------

    public function test_precheck_is_csrf_protected(): void
    {
        foreach (['vendor.vehicle.check-identities', 'admin.rental.provider.vehicle.check-identities'] as $name) {
            $route = Route::getRoutes()->getByName($name);
            $this->assertNotNull($route, "the route $name must exist");
            $this->assertContains('POST', $route->methods());

            $stack = app('router')->resolveMiddleware($route->gatherMiddleware(), $route->excludedMiddleware());
            $this->assertContains(VerifyCsrfToken::class, $stack, "$name must run through the CSRF check (the web group)");

            $uri = '/'.ltrim($route->uri(), '/');
            foreach ((new VerifyCsrfToken(app(), app('encrypter')))->getExcludedPaths() as $pattern) {
                $this->assertFalse(Str::is('/'.ltrim($pattern, '/'), $uri), "$uri must not match the CSRF exception $pattern");
            }
        }
    }

    // AC9e: input shapes --------------------------------------------------------------------

    /** @return array<string, array{0: string, 1: string}> panel and input shape */
    public static function shapes(): array
    {
        $cases = [];
        foreach (['vendor', 'admin'] as $panel) {
            foreach (['empty arrays', 'strings instead of arrays', 'a 300 character VIN', 'plates repeated by case', 'a taken plate with spaces', 'no vehicle key'] as $case) {
                $cases["$panel: $case"] = [$panel, $case];
            }
        }

        return $cases;
    }

    #[DataProvider('shapes')]
    public function test_precheck_input_shapes(string $panel, string $case): void
    {
        $vin = $this->freeVin();
        $plate = $this->freePlate();
        $message = null;

        switch ($case) {
            case 'empty arrays':
                $body = $this->body([], []);
                $keys = ['vehicle.vin_number', 'vehicle.license_plate_number'];
                $all = true;
                break;
            case 'strings instead of arrays':
                $body = ['vehicle' => ['vin_number' => 'ABC', 'license_plate_number' => 'XYZ']];
                $keys = ['vehicle.vin_number', 'vehicle.license_plate_number'];
                $all = true;
                break;
            case 'a 300 character VIN':
                $body = $this->body([str_repeat('V', 300)], [$plate]);
                $keys = ['vehicle.vin_number.0'];
                $all = true;
                break;
            case 'plates repeated by case':
                $repeated = 'ab-'.Str::random(4);
                $body = $this->body([$vin, $this->freeVin()], [$repeated, strtoupper($repeated)]);
                $keys = ['vehicle.license_plate_number.0', 'vehicle.license_plate_number.1'];
                $all = false;
                $message = translate('messages.The same license plate number is entered twice');
                break;
            case 'a taken plate with spaces':
                $body = $this->body([$vin], ['  '.$this->takenPlate.'  ']);
                $keys = ['vehicle.license_plate_number.0'];
                $all = true;
                $message = translate('messages.The license plate number has already been taken');
                break;
            default: // no vehicle key
                $body = ['something' => 'else'];
                $keys = ['vehicle'];
                $all = false;
                break;
        }

        $response = $this->precheck($this->actor($panel), $this->url($panel), $body, true);

        $response->assertStatus(422);
        $errors = $response->json('errors');
        $this->assertIsArray($errors);
        $this->assertNotEmpty($errors);
        foreach (array_keys($errors) as $key) {
            $this->assertStringStartsWith('vehicle', $key, "error keyed by field, got $key");
        }
        $reported = array_values(array_intersect($keys, array_keys($errors)));
        $this->assertNotEmpty($reported, 'expected an error on one of: '.implode(', ', $keys).' got '.implode(', ', array_keys($errors)));
        if ($all) {
            $this->assertSame([], array_values(array_diff($keys, array_keys($errors))), 'every one of these fields must report an error');
        }
        if ($message !== null) {
            $messages = collect($errors)->only($keys)->flatten()->all();
            $this->assertContains($message, $messages);
        }
    }

    // AC10: admin ---------------------------------------------------------------------------

    public function test_admin_precheck_refuses_taken_values(): void
    {
        $plate = $this->precheck($this->asAdminUser(), $this->url('admin'), $this->body([$this->freeVin()], [$this->takenPlate]));
        $this->assertTaken($plate, 'vehicle.license_plate_number.0', translate('messages.The license plate number has already been taken'));

        $vin = $this->precheck($this->asAdminUser(), $this->url('admin'), $this->body([$this->takenVin], [$this->freePlate()]));
        $this->assertTaken($vin, 'vehicle.vin_number.0', translate('messages.The VIN number has already been taken'));

        $same = $this->freeVin();
        $twice = $this->precheck($this->asAdminUser(), $this->url('admin'), $this->body([$same, $same], [$this->freePlate(), $this->freePlate()]));
        $twice->assertStatus(422);
        $this->assertContains(translate('messages.The same VIN number is entered twice'), collect($twice->json('errors'))->only(['vehicle.vin_number.0', 'vehicle.vin_number.1'])->flatten()->all());

        $vehicles = DB::table('vehicles')->count();
        $identities = DB::table('vehicle_identities')->count();
        $this->assertPasses($this->precheck($this->asAdminUser(), $this->url('admin'), $this->body([$this->freeVin()], [$this->freePlate()])));
        $this->assertSame($vehicles, DB::table('vehicles')->count());
        $this->assertSame($identities, DB::table('vehicle_identities')->count());

        // Edit: any provider's vehicle may be named (no ownership limit) and keeps its own values.
        $this->assertPasses($this->precheck($this->asAdminUser(), $this->url('admin', $this->otherVehicleId), $this->body([$this->takenVin], [$this->takenPlate])));
        $this->assertPasses($this->precheck($this->asAdminUser(), $this->url('admin', $this->ownVehicleId), $this->body([$this->ownVin], [$this->ownPlate])));

        // Another vehicle's plate still clashes on edit.
        $clash = $this->precheck($this->asAdminUser(), $this->url('admin', $this->secondOwnVehicleId), $this->body([$this->freeVin()], [$this->ownPlate]));
        $this->assertTaken($clash, 'vehicle.license_plate_number.0', translate('messages.The license plate number has already been taken'));

        $this->precheck($this->asAdminUser(), $this->url('admin', 999999999), $this->body([$this->freeVin()], [$this->freePlate()]))->assertNotFound();
    }

    public function test_admin_precheck_access(): void
    {
        $free = $this->body([$this->freeVin()], [$this->freePlate()]);
        $taken = $this->body([$this->freeVin()], [$this->takenPlate]);

        $withoutRole = AdminRole::forceCreate(['name' => 'Role '.Str::random(5), 'modules' => json_encode(['dashboard']), 'status' => 1]);
        $without = Admin::forceCreate([
            'f_name' => 'Emp', 'l_name' => 'Without', 'email' => 'precheck-emp-'.Str::random(6).'@example.com', 'password' => bcrypt('secret'),
            'role_id' => $withoutRole->id, 'is_logged_in' => 1, 'login_remember_token' => Str::random(20),
        ]);
        $this->precheck($this->asAdminUser($without), $this->url('admin'), $taken, true)->assertStatus(302);

        $withRole = AdminRole::forceCreate(['name' => 'Role '.Str::random(5), 'modules' => json_encode(['vehicle']), 'status' => 1]);
        $with = Admin::forceCreate([
            'f_name' => 'Emp', 'l_name' => 'With', 'email' => 'precheck-emp-'.Str::random(6).'@example.com', 'password' => bcrypt('secret'),
            'role_id' => $withRole->id, 'is_logged_in' => 1, 'login_remember_token' => Str::random(20),
        ]);
        $this->assertPasses($this->precheck($this->asAdminUser($with), $this->url('admin'), $free, true));

        $this->forgetActor();
        $guest = $this->precheck($this, $this->url('admin'), $taken, true);
        $guest->assertStatus(302);
        $this->assertStringNotContainsString('"ok"', (string) $guest->getContent(), 'a guest gets no JSON answer');
    }

    // AC11: the forms carry the check -----------------------------------------------------------

    /** @return array<string, array{0: string, 1: string}> */
    public static function wizardPages(): array
    {
        return [
            'vendor create' => ['vendor', 'create'],
            'vendor edit' => ['vendor', 'edit'],
            'admin create' => ['admin', 'create'],
            'admin edit' => ['admin', 'edit'],
        ];
    }

    #[DataProvider('wizardPages')]
    public function test_wizard_forms_carry_the_check_url_and_script(string $panel, string $page): void
    {
        $route = ($panel === 'admin' ? 'admin.rental.provider.vehicle.' : 'vendor.vehicle.').$page;
        $html = $this->actor($panel)->get($page === 'edit' ? route($route, $this->ownVehicleId) : route($route))->assertOk()->getContent();

        $expected = $page === 'edit' ? $this->url($panel, $this->ownVehicleId) : $this->url($panel);
        $this->assertSame(1, preg_match('/<form\b[^>]*vehicle-wizard-form[^>]*>/s', $html, $form), 'the wizard form tag is missing');
        $this->assertStringContainsString('data-identity-check-url="'.$expected.'"', $form[0]);

        $this->assertMatchesRegularExpression('/let identitiesChecked\s*=\s*false/', $html);
        $this->assertMatchesRegularExpression('/data\([\'"]identity-check-url[\'"]\)|identityCheckUrl/', $html);

        $this->assertSame(1, preg_match('/on\(\s*[\'"]submit[\'"]\s*,\s*[\'"]\.vehicle-wizard-form[\'"]/', $html, $submit, PREG_OFFSET_CAPTURE), 'the submit handler is missing');
        $this->assertStringContainsString('identitiesChecked', substr($html, $submit[0][1]), 'the submit handler must use the flag');
    }

    // AC13, AC13b: pickup zone note ---------------------------------------------------------

    private function createPayload(array $overrides = []): array
    {
        return array_merge([
            'name' => ['Precheck sedan '.Str::random(6)], 'description' => ['Comfortable sedan'], 'lang' => ['default'],
            'brand_id' => $this->brandId, 'category_id' => $this->categoryId,
            'model' => 'X1', 'type' => 'family', 'seating_capacity' => 4, 'bag_capacity' => 2, 'fuel_type' => 'petrol', 'transmission_type' => 'automatic',
            'engine_capacity' => 1500, 'engine_power' => 150,
            'vehicle' => ['vin_number' => [$this->freeVin()], 'license_plate_number' => [$this->freePlate()]],
            'thumbnail' => UploadedFile::fake()->image('thumb.png'),
            'driver_driven_status' => 1, 'self_driven_status' => 0,
            'prices' => ['driver' => ['hourly' => ['status' => 1, 'price' => 30]]],
        ], $overrides);
    }

    private function setPickupZone(?string $value): void
    {
        DB::table('stores')->where('id', $this->storeId)->update(['pickup_zone_id' => $value]);
        $this->forgetActor();
    }

    /** @return list<array<string, mixed>> the queued toastr entries */
    private function toasts(): array
    {
        return array_values((array) session('toastr::messages'));
    }

    private function toastMessages(string $type): array
    {
        return collect($this->toasts())->where('type', $type)->pluck('message')->all();
    }

    /** @return array<string, array{0: string|null}> */
    public static function emptyPickupZones(): array
    {
        return ['NULL' => [null], 'empty list' => ['[]']];
    }

    #[DataProvider('emptyPickupZones')]
    public function test_create_warns_when_the_provider_has_no_pickup_zone(?string $pickupZone): void
    {
        $this->setPickupZone($pickupZone);
        $payload = $this->createPayload();

        $this->asOwner()->post(route('vendor.vehicle.create'), $payload)
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('vendor.vehicle.list'));

        $this->assertNotNull(DB::table('vehicle_identities')->where('vin_number', $payload['vehicle']['vin_number'][0])->first(), 'the vehicle is saved');
        $this->assertContains(translate('messages.Add a pickup zone in Provider configuration so customers can find this vehicle'), $this->toastMessages('warning'));
        $this->assertContains(translate('Added successfully'), $this->toastMessages('success'));
    }

    public function test_create_does_not_warn_when_a_pickup_zone_is_set(): void
    {
        $this->setPickupZone('['.$this->zoneId.']');
        $payload = $this->createPayload();

        $this->asOwner()->post(route('vendor.vehicle.create'), $payload)
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('vendor.vehicle.list'));

        $this->assertNotNull(DB::table('vehicle_identities')->where('vin_number', $payload['vehicle']['vin_number'][0])->first(), 'the vehicle is saved');
        $this->assertContains(translate('Added successfully'), $this->toastMessages('success'));
        $this->assertSame([], $this->toastMessages('warning'));
    }

    public function test_failed_create_does_not_warn(): void
    {
        $this->setPickupZone(null);
        $payload = $this->createPayload(['vehicle' => ['vin_number' => [$this->freeVin()], 'license_plate_number' => [$this->takenPlate]]]);
        $vehicles = DB::table('vehicles')->count();

        $this->asOwner()->post(route('vendor.vehicle.create'), $payload)
            ->assertSessionHasErrors('vehicle.license_plate_number.0');

        $this->assertSame($vehicles, DB::table('vehicles')->count(), 'no vehicle is created');
        $this->assertSame([], $this->toastMessages('warning'), 'a failed create queues no pickup-zone warning');
        $this->assertSame([], $this->toastMessages('success'));
    }
}
