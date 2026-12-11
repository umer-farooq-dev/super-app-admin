<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Store;
use App\Models\Vendor;
use App\Support\Vendor\StoreContext;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Modules\Rental\Support\RentalTripTypes;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\BuildsRentalFixtures;
use Tests\Concerns\BuildsVendorRoleFixtures;
use Tests\TestCase;

/**
 * Adversarial tests for the V4 VIN/plate pre-check endpoints and the V11 pickup-zone warning
 * (chunk 2). Same fixture shape as RentalVehicleWizardPrecheckTest; every row is built here and
 * rolled back. Tests that fail today name a weakness; the passing ones guard a defence.
 */
class RentalVehicleWizardPrecheckAdversaryTest extends TestCase
{
    use BuildsRentalFixtures;
    use BuildsVendorRoleFixtures;
    use DatabaseTransactions;

    private Vendor $owner;

    private Store $store;

    private Store $otherStore;

    private Admin $admin;

    private int $categoryId;

    private int $brandId;

    private int $otherVehicleId;

    private string $takenPlate;

    private string $takenVin;

    private int $ownVehicleId;

    private string $ownPlate;

    private string $ownVin;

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
            'f_name' => 'Rental', 'l_name' => 'Admin', 'email' => 'precheck-adv-'.Str::random(6).'@example.com',
            'password' => bcrypt('secret'), 'role_id' => 1, 'is_logged_in' => 1, 'login_remember_token' => Str::random(20),
        ]);

        $this->categoryId = DB::table('vehicle_categories')->insertGetId(['name' => 'Sedan', 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $this->brandId = DB::table('vehicle_brands')->insertGetId(['name' => 'Toyota', 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);

        $this->otherStore = $this->copyStoreTo($this->makeVendor($this->zoneId), $this->store, ['zone_id' => $this->zoneId, 'name' => 'Adversary rival '.Str::random(6)]);
        $this->takenPlate = 'TK-'.Str::upper(Str::random(6));
        $this->takenVin = 'TKV-'.Str::upper(Str::random(8));
        $this->otherVehicleId = $this->makeVehicle($this->otherStore->id, $this->takenVin, $this->takenPlate);

        $this->ownVin = 'OWV-'.Str::upper(Str::random(8));
        $this->ownPlate = 'OW-'.Str::upper(Str::random(6));
        $this->ownVehicleId = $this->makeVehicle($this->storeId, $this->ownVin, $this->ownPlate);
    }

    protected function tearDown(): void
    {
        RentalTripTypes::forget();
        \App\Navigation\VendorNav::flush();
        parent::tearDown();
    }

    // Fixtures and helpers -----------------------------------------------------------------------

    private function makeVehicle(int $providerId, string $vin, string $plate): int
    {
        $id = DB::table('vehicles')->insertGetId([
            'name' => 'Adversary car '.Str::random(4), 'provider_id' => $providerId, 'zone_id' => $this->zoneId, 'status' => 1,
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

    private function asOwner(mixed $store = null): self
    {
        return $this->asVendor($this->owner, $store ?? $this->store)->withSession(['local' => 'en']);
    }

    private function asAdminUser(): self
    {
        $this->forgetActor();

        return $this->actingAs($this->admin, 'admin')->withSession([
            'current_module' => $this->moduleId,
            'login_remember_token' => $this->admin->login_remember_token,
            'local' => 'en',
        ]);
    }

    private function actor(string $panel): self
    {
        return $panel === 'admin' ? $this->asAdminUser() : $this->asOwner();
    }

    private function url(string $panel, int|string|null $id = null): string
    {
        $name = $panel === 'admin' ? 'admin.rental.provider.vehicle.check-identities' : 'vendor.vehicle.check-identities';

        return $id === null ? route($name) : route($name).'/'.rawurlencode((string) $id);
    }

    private function precheck(self $actor, string $url, array $body, bool $json = false, string $method = 'POST'): TestResponse
    {
        $actor = $actor->withHeaders(['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json']);

        // call() ignores withHeaders(), so pass them as server vars: a form-encoded body still goes as AJAX.
        return $json ? $actor->json($method, $url, $body) : $actor->call($method, $url, $body, [], [], $actor->transformHeadersToServerVars([]));
    }

    private function snippet(TestResponse $response): string
    {
        return 'status '.$response->getStatusCode().': '.Str::limit(strip_tags((string) $response->getContent()), 400);
    }

    private function assertNo500And422(TestResponse $response, string $why): void
    {
        $this->assertSame(422, $response->getStatusCode(), $why.' -- '.$this->snippet($response));
        $this->assertIsArray($response->json('errors'));
    }

    /** @return array<string, array{0: string}> */
    public static function panels(): array
    {
        return ['vendor' => ['vendor'], 'admin' => ['admin']];
    }

    // 1. Authorization ----------------------------------------------------------------------------

    /**
     * VehicleService::find() drops the provider filter when StoreContext::id() is null
     * (`when($providerId, ...)`). Only VendorMiddleware::storeGate keeps a Business-level session
     * away from this route; this pins that.
     */
    public function test_business_level_session_cannot_name_a_foreign_vehicle(): void
    {
        $response = $this->precheck($this->asOwner(StoreContext::BUSINESS), $this->url('vendor', $this->otherVehicleId), $this->body([$this->takenVin], [$this->takenPlate]), true);

        $this->assertNotContains($response->getStatusCode(), [200, 422, 500], $this->snippet($response));
        $this->assertStringNotContainsString('"ok"', (string) $response->getContent());
    }

    public function test_foreign_vehicle_id_is_indistinguishable_from_a_missing_one(): void
    {
        $foreign = $this->precheck($this->asOwner(), $this->url('vendor', $this->otherVehicleId), $this->body([$this->freeVin()], [$this->freePlate()]), true);
        $missing = $this->precheck($this->asOwner(), $this->url('vendor', 999999999), $this->body([$this->freeVin()], [$this->freePlate()]), true);

        $foreign->assertNotFound();
        $missing->assertNotFound();
        // The 404 message echoes the id the caller sent; past that id the two answers must match.
        // Debug traces (APP_DEBUG in tests) carry call-site line numbers, so compare message and shape.
        $shape = fn (TestResponse $response, string $id) => [
            str_replace($id, '{id}', (string) $response->json('message')),
            $response->json('exception'),
            array_keys((array) $response->json()),
        ];
        $this->assertSame($shape($missing, '999999999'), $shape($foreign, (string) $this->otherVehicleId));

        // Ownership is decided before validation: an empty body on a foreign id is still 404, not 422.
        $this->precheck($this->asOwner(), $this->url('vendor', $this->otherVehicleId), [], true)->assertNotFound();
    }

    public function test_vehicle_of_the_owners_other_rental_store_is_404_from_this_store(): void
    {
        $secondStore = $this->copyStoreTo($this->owner, $this->store, ['zone_id' => $this->zoneId]);
        $secondVin = $this->freeVin();
        $secondPlate = $this->freePlate();
        $secondVehicle = $this->makeVehicle($secondStore->id, $secondVin, $secondPlate);

        $this->precheck($this->asOwner($this->store), $this->url('vendor', $secondVehicle), $this->body([$secondVin], [$secondPlate]), true)->assertNotFound();
        // Control: from its own store it passes.
        $this->assertSame(['ok' => true], $this->precheck($this->asOwner($secondStore), $this->url('vendor', $secondVehicle), $this->body([$secondVin], [$secondPlate]), true)->json());
    }

    public function test_employee_of_another_vendor_cannot_reach_the_owners_vehicle(): void
    {
        $rival = $this->makeVendor($this->zoneId);
        $rivalStore = $this->copyStoreTo($rival, $this->store, ['zone_id' => $this->zoneId]); // a rental store, so the 404 comes from findForProvider
        $employee = $this->makeEmployee($rival, $this->makeRole($rival, ['vehicle']), $rivalStore);

        // The session names the owner's store, which the employee may not access.
        $response = $this->precheck($this->asEmployee($employee, $this->store)->withSession(['local' => 'en']), $this->url('vendor', $this->ownVehicleId), $this->body([$this->ownVin], [$this->ownPlate]), true);

        $response->assertNotFound();
    }

    public function test_vendor_session_is_refused_by_the_admin_endpoint(): void
    {
        $response = $this->precheck($this->asOwner(), $this->url('admin'), $this->body([$this->freeVin()], [$this->takenPlate]), true);

        $response->assertStatus(302);
        $this->assertStringNotContainsString('"errors"', (string) $response->getContent());
        $this->assertStringNotContainsString('"ok"', (string) $response->getContent());
    }

    public function test_admin_session_is_refused_by_the_vendor_endpoint(): void
    {
        $response = $this->precheck($this->asAdminUser(), $this->url('vendor'), $this->body([$this->freeVin()], [$this->takenPlate]), true);

        $response->assertStatus(302);
        $this->assertStringNotContainsString('"errors"', (string) $response->getContent());
        $this->assertStringNotContainsString('"ok"', (string) $response->getContent());
    }

    /** @return array<string, array{0: string, 1: string}> */
    public static function badIds(): array
    {
        $cases = [];
        foreach (['vendor', 'admin'] as $panel) {
            foreach (['abc', '-1', '99999999999999999999999999', '1.5', '%27%20OR%201%3D1'] as $id) {
                $cases["$panel: $id"] = [$panel, $id];
            }
        }

        return $cases;
    }

    #[DataProvider('badIds')]
    public function test_guessed_ids_are_404(string $panel, string $id): void
    {
        $response = $this->precheck($this->actor($panel), $this->url($panel, rawurldecode($id)), $this->body([$this->freeVin()], [$this->freePlate()]), true);

        $this->assertSame(404, $response->getStatusCode(), $this->snippet($response));
    }

    public function test_foreign_id_with_a_numeric_prefix_is_404(): void
    {
        // MySQL casts '123abc' to 123; with the provider filter the foreign row is still not found.
        $response = $this->precheck($this->asOwner(), $this->url('vendor', $this->otherVehicleId.'abc'), $this->body([$this->takenVin], [$this->takenPlate]), true);

        $this->assertSame(404, $response->getStatusCode(), $this->snippet($response));
    }

    /** @return array<string, array{0: string, 1: string}> */
    public static function verbs(): array
    {
        $cases = [];
        foreach (['vendor', 'admin'] as $panel) {
            foreach (['GET', 'PUT', 'PATCH', 'DELETE'] as $verb) {
                $cases["$panel $verb"] = [$panel, $verb];
            }
        }

        return $cases;
    }

    #[DataProvider('verbs')]
    public function test_wrong_verbs_are_refused(string $panel, string $verb): void
    {
        $response = $this->precheck($this->actor($panel), $this->url($panel), $this->body([$this->freeVin()], [$this->takenPlate]), true, $verb);

        $this->assertSame(405, $response->getStatusCode(), $this->snippet($response));
        $this->assertStringNotContainsString('"ok"', (string) $response->getContent());
    }

    public function test_method_spoofing_does_not_reach_the_check(): void
    {
        $response = $this->precheck($this->asOwner(), $this->url('vendor'), $this->body([$this->freeVin()], [$this->freePlate()]) + ['_method' => 'PUT']);

        $this->assertSame(405, $response->getStatusCode(), $this->snippet($response));
    }

    // 2. Body shapes (AC9e: always 422, never 500) ------------------------------------------------

    /**
     * Each row is `required|string|max|distinct:ignore_case|unique` with no `bail`. `string` fails
     * on an array row, `unique` is then skipped, but `distinct` still runs and calls
     * preg_quote(array) (ValidatesAttributes::validateDistinct) -> TypeError -> 500.
     */
    #[DataProvider('panels')]
    public function test_nested_array_row_is_422_not_500(string $panel): void
    {
        $response = $this->precheck($this->actor($panel), $this->url($panel), $this->body([['X', 'Y']], [$this->freePlate()]), true);

        $this->assertNo500And422($response, 'vehicle[vin_number][0][] must be refused as a field error');
    }

    #[DataProvider('panels')]
    public function test_array_next_to_a_string_row_is_422_not_500(string $panel): void
    {
        // The string row is compared against an array row by preg_grep -> "Array to string conversion".
        $response = $this->precheck($this->actor($panel), $this->url($panel), $this->body([$this->freeVin(), $this->freeVin()], [$this->freePlate(), ['nested' => 'x']]), true);

        $this->assertNo500And422($response, 'vehicle[license_plate_number][1][nested] must be refused as a field error');
    }

    /** distinct:ignore_case compiles the value into a /u pattern; a broken UTF-8 byte breaks it. */
    #[DataProvider('panels')]
    public function test_invalid_utf8_is_422_not_500(string $panel): void
    {
        // Seen: ErrorException "preg_grep(): Compilation failed: UTF-8 error" at ValidatesAttributes.php:886.
        // Form-encoded on purpose: json() cannot encode the raw byte.
        $response = $this->precheck($this->actor($panel), $this->url($panel), $this->body([$this->freeVin()], ["AB\xC3"]));

        $this->assertNo500And422($response, 'a broken UTF-8 byte in a plate must be a field error');
        $this->assertArrayHasKey('vehicle.license_plate_number.0', $response->json('errors'));
    }

    /** The broken byte in a sibling row: row 0's distinct pass greps over it before row 1 is checked. */
    #[DataProvider('panels')]
    public function test_invalid_utf8_in_a_later_row_is_422_on_that_row(string $panel): void
    {
        $response = $this->precheck($this->actor($panel), $this->url($panel), $this->body([$this->freeVin(), $this->freeVin()], [$this->freePlate(), "AB\xC3"]));

        $this->assertNo500And422($response, 'a broken UTF-8 byte in row 1 must be a field error');
        $this->assertArrayHasKey('vehicle.license_plate_number.1', $response->json('errors'));
        $this->assertArrayNotHasKey('vehicle.license_plate_number.0', $response->json('errors'));
    }

    /**
     * An empty-array row survives Arr::dot as a leaf, so distinct on the valid sibling would grep
     * over it ("Array to string conversion", a 500). Only plainRow's sibling check stops that.
     */
    #[DataProvider('panels')]
    public function test_empty_array_next_to_a_valid_row_is_422_not_500(string $panel): void
    {
        foreach ([
            'plate' => $this->body([$this->freeVin(), $this->freeVin()], [$this->freePlate(), []]),
            'vin' => $this->body([$this->freeVin(), []], [$this->freePlate(), $this->freePlate()]),
        ] as $case => $body) {
            $this->assertNo500And422($this->precheck($this->actor($panel), $this->url($panel), $body, true), "empty array $case row");
        }
    }

    /** Form-encoded rows that are blank after trimming, and rows sent as nested form arrays. */
    #[DataProvider('panels')]
    public function test_blank_and_nested_form_rows_are_422(string $panel): void
    {
        foreach ([
            'spaces only' => $this->body([$this->freeVin()], ['   ']),
            'tabs and newlines' => $this->body([$this->freeVin()], ["\t\n "]),
            'empty string' => $this->body([''], [$this->freePlate()]),
            'nested form row' => $this->body([$this->freeVin(), $this->freeVin()], [$this->freePlate(), ['a' => ['b' => 'c']]]),
            'empty nested form row' => $this->body([[]], [$this->freePlate()]),
        ] as $case => $body) {
            $this->assertNo500And422($this->precheck($this->actor($panel), $this->url($panel), $body), $case);
        }
    }

    /** The save path uses the same identityRules(), so the 500 reaches vehicle create too. */
    public function test_nested_array_row_on_vendor_create_is_a_validation_error_not_500(): void
    {
        $payload = $this->createPayload(['vehicle' => ['vin_number' => [['X']], 'license_plate_number' => [$this->freePlate()]]]);

        $response = $this->asOwner()->post(route('vendor.vehicle.create'), $payload);

        $this->assertNotSame(500, $response->getStatusCode(), $this->snippet($response));
        $response->assertSessionHasErrors('vehicle.vin_number.0');
    }

    /** @return array<string, array{0: string, 1: string}> */
    public static function refusedShapes(): array
    {
        $cases = [];
        foreach (['vendor', 'admin'] as $panel) {
            foreach (['vehicle as string', 'vehicle null', 'rows null', 'row null', 'integer row', 'boolean row', '10000 characters'] as $case) {
                $cases["$panel: $case"] = [$panel, $case];
            }
        }

        return $cases;
    }

    #[DataProvider('refusedShapes')]
    public function test_odd_shapes_are_422(string $panel, string $case): void
    {
        $body = match ($case) {
            'vehicle as string' => ['vehicle' => 'abc'],
            'vehicle null' => ['vehicle' => null],
            'rows null' => ['vehicle' => ['vin_number' => null, 'license_plate_number' => null]],
            'row null' => $this->body([null], [$this->freePlate()]),
            'integer row' => $this->body([12345], [$this->freePlate()]),
            'boolean row' => $this->body([true], [$this->freePlate()]),
            '10000 characters' => $this->body([str_repeat('V', 10000)], [str_repeat('P', 10000)]),
        };

        $this->assertNo500And422($this->precheck($this->actor($panel), $this->url($panel), $body, true), $case);
    }

    #[DataProvider('panels')]
    public function test_sql_fragments_and_wildcards_are_literal(string $panel): void
    {
        foreach (["' OR '1'='1", '%', '_', "TK-%' -- ", '\\'] as $fragment) {
            $response = $this->precheck($this->actor($panel), $this->url($panel), $this->body([$this->freeVin()], [$fragment]), true);
            $this->assertSame(['ok' => true], $response->json(), "a free literal '$fragment' must pass -- ".$this->snippet($response));
        }
        $this->assertSame(1, DB::table('vehicle_identities')->where('license_plate_number', $this->takenPlate)->count(), 'nothing was rewritten');
    }

    #[DataProvider('panels')]
    public function test_unicode_and_rtl_values_are_checked(string $panel): void
    {
        $arabic = 'ص ب '.random_int(1000, 9999);
        $this->makeVehicle($this->otherStore->id, $this->freeVin(), $arabic);

        $taken = $this->precheck($this->actor($panel), $this->url($panel), $this->body([$this->freeVin()], [$arabic]), true);
        $this->assertSame(422, $taken->getStatusCode(), $this->snippet($taken));
        $this->assertArrayHasKey('vehicle.license_plate_number.0', $taken->json('errors'));

        $rtlFree = "\u{202E}".'ب ت '.random_int(1000, 9999);
        $free = $this->precheck($this->actor($panel), $this->url($panel), $this->body([$this->freeVin()], [$rtlFree]), true);
        $this->assertSame(['ok' => true], $free->json(), $this->snippet($free));
    }

    #[DataProvider('panels')]
    public function test_same_value_repeated_after_trimming_is_caught(string $panel): void
    {
        $plate = $this->freePlate();
        $response = $this->precheck($this->actor($panel), $this->url($panel), $this->body([$this->freeVin(), $this->freeVin(), $this->freeVin()], [$plate, '  '.$plate.'  ', strtolower($plate)]), true);

        $this->assertSame(422, $response->getStatusCode(), $this->snippet($response));
        $this->assertNotEmpty(collect($response->json('errors'))->keys()->filter(fn ($key) => str_starts_with($key, 'vehicle.license_plate_number.'))->all());
    }

    /**
     * vehicle_identities is utf8mb4_unicode_ci (accent- and width-insensitive), but
     * distinct:ignore_case compares in PHP. Two rows the database calls equal pass the check
     * (and save), after which every later check calls that plate taken.
     */
    #[DataProvider('panels')]
    public function test_accent_variants_in_one_request_count_as_the_same_plate(string $panel): void
    {
        $base = 'EX-'.random_int(100000, 999999);
        $accented = 'ÉX-'.substr($base, 3);
        $this->assertSame(1, (int) DB::selectOne('select ? = ? collate utf8mb4_unicode_ci as same', [$base, $accented])->same, 'the DB collation treats them as one plate');

        $response = $this->precheck($this->actor($panel), $this->url($panel), $this->body([$this->freeVin(), $this->freeVin()], [$base, $accented]), true);

        $this->assertSame(422, $response->getStatusCode(), 'plates the database treats as equal must not both pass -- '.$this->snippet($response));
    }

    public function test_extra_fields_write_nothing(): void
    {
        $before = [DB::table('vehicles')->count(), DB::table('vehicle_identities')->count(), DB::table('vehicles')->where('id', $this->otherVehicleId)->value('provider_id')];

        $body = $this->body([$this->freeVin()], [$this->freePlate()]) + [
            'provider_id' => $this->otherStore->id, 'vehicle_id' => $this->otherVehicleId, 'status' => 0, 'id' => $this->otherVehicleId,
        ];
        $body['vehicle']['provider_id'] = $this->otherStore->id;
        $this->assertSame(['ok' => true], $this->precheck($this->asOwner(), $this->url('vendor'), $body, true)->json());

        $this->assertSame($before, [DB::table('vehicles')->count(), DB::table('vehicle_identities')->count(), DB::table('vehicles')->where('id', $this->otherVehicleId)->value('provider_id')]);
    }

    // 3. Information leak -------------------------------------------------------------------------

    #[DataProvider('panels')]
    public function test_taken_answer_names_no_owner(string $panel): void
    {
        $response = $this->precheck($this->actor($panel), $this->url($panel), $this->body([$this->takenVin], [$this->takenPlate]), true);
        $response->assertStatus(422);
        $content = (string) $response->getContent();

        $this->assertSame(['message', 'errors'], array_keys($response->json()));
        $this->assertStringNotContainsString($this->otherStore->name, $content);
        $this->assertStringNotContainsString('"provider', $content);
        $this->assertStringNotContainsString('vehicle_identities', $content);
        $this->assertStringNotContainsString((string) $this->otherVehicleId.',', $content);
    }

    // 4. Many rows --------------------------------------------------------------------------------

    /**
     * There is no row cap. A JSON body skips max_input_vars, so one request with N rows runs 2N
     * unique queries plus an N^2 distinct pass. Spec has no cap (OQ17: no throttle), so this only
     * pins "no 500" and prints the cost.
     */
    public function test_one_thousand_rows_do_not_crash(): void
    {
        $vins = $plates = [];
        for ($i = 0; $i < 1000; $i++) {
            $vins[] = 'BULKV-'.$i.'-'.Str::random(6);
            $plates[] = 'BULKP-'.$i.'-'.Str::random(6);
        }

        $queries = 0;
        DB::listen(function () use (&$queries) {
            $queries++;
        });
        $memory = memory_get_usage(true);
        $started = microtime(true);

        $response = $this->precheck($this->asOwner(), $this->url('vendor'), $this->body($vins, $plates), true);

        $seconds = microtime(true) - $started;
        fwrite(STDERR, sprintf("\n[adversary] 1000 rows: status %d, %d queries, %.2fs, +%d MB\n", $response->getStatusCode(), $queries, $seconds, (memory_get_usage(true) - $memory) / 1048576));

        $this->assertSame(['ok' => true], $response->json(), $this->snippet($response));
    }

    /**
     * plainRow() runs before max:255 and folds every other row again for each row (Normalizer,
     * preg_replace, mb_strtolower per pair). Rows that max:255 refuses anyway are folded first, so
     * a few MB of combining marks keeps one PHP worker busy for many seconds.
     */
    public function test_oversized_rows_are_refused_before_the_accent_fold(): void
    {
        $vins = $plates = [];
        for ($i = 0; $i < 50; $i++) {
            $vins[] = 'BIGV-'.$i.'-'.Str::random(6);
            $plates[] = 'P'.$i.str_repeat("e\u{0301}", 20000); // 40001 chars, far over max:255
        }

        $started = microtime(true);
        $response = $this->precheck($this->asOwner(), $this->url('vendor'), $this->body($vins, $plates), true);
        $seconds = microtime(true) - $started;

        $this->assertNo500And422($response, '50 oversized plate rows');
        $this->assertLessThan(1.5, $seconds, sprintf('50 rows over max:255 took %.2fs to refuse', $seconds));
    }

    /** @return array<string, array{0: string, 1: string, 2: string}> */
    public static function collationTwinsTheFoldMisses(): array
    {
        $cases = [];
        foreach (['vendor', 'admin'] as $panel) {
            foreach (['full-width letter' => ['AB-', 'ＡB-'], 'sharp s' => ['SS-', 'ß-'], 'fi ligature' => ['FI-', 'ﬁ-']] as $label => [$a, $b]) {
                $cases["$panel: $label"] = [$panel, $a, $b];
            }
        }

        return $cases;
    }

    /** The fold drops only U+0300-U+036F marks; utf8mb4_unicode_ci also equates width, ß/ss and ligatures. */
    #[DataProvider('collationTwinsTheFoldMisses')]
    public function test_other_collation_twins_in_one_request_count_as_the_same_plate(string $panel, string $a, string $b): void
    {
        $suffix = (string) random_int(100000, 999999);
        [$a, $b] = [$a.$suffix, $b.$suffix];
        $this->assertSame(1, (int) DB::selectOne('select ? = ? collate utf8mb4_unicode_ci as same', [$a, $b])->same, 'the DB collation treats them as one plate');

        $response = $this->precheck($this->actor($panel), $this->url($panel), $this->body([$this->freeVin(), $this->freeVin()], [$a, $b]), true);

        $this->assertSame(422, $response->getStatusCode(), 'plates the database treats as equal must not both pass -- '.$this->snippet($response));
    }

    /**
     * max:255 now fails each oversized row on its own, but `distinct:ignore_case` on every short
     * row still runs preg_grep over all sibling rows, oversized ones included. 1000 short rows
     * next to 200 rows of 40001 chars (~12 MB) is one request that keeps a worker busy for seconds.
     */
    public function test_short_rows_next_to_oversized_rows_are_refused_quickly(): void
    {
        $vins = $plates = [];
        for ($i = 0; $i < 1200; $i++) {
            $vins[] = 'MIXV-'.$i.'-'.Str::random(6);
            $plates[] = $i < 1000 ? 'MIXP-'.$i.'-'.Str::random(6) : 'P'.$i.str_repeat("e\u{0301}", 20000);
        }

        $started = microtime(true);
        $response = $this->precheck($this->asOwner(), $this->url('vendor'), $this->body($vins, $plates), true);
        $seconds = microtime(true) - $started;

        $this->assertNo500And422($response, '200 oversized rows next to 1000 short ones');
        $this->assertArrayHasKey('vehicle.license_plate_number.1000', $response->json('errors'));
        // 1000 short rows alone take ~1.2s here; the oversized siblings add the rest.
        $this->assertLessThan(4.0, $seconds, sprintf('took %.2fs to refuse', $seconds));
    }

    // 5. V11 pickup-zone warning ------------------------------------------------------------------

    private function createPayload(array $overrides = []): array
    {
        return array_merge([
            'name' => ['Adversary sedan '.Str::random(6)], 'description' => ['Comfortable sedan'], 'lang' => ['default'],
            'brand_id' => $this->brandId, 'category_id' => $this->categoryId,
            'model' => 'X1', 'type' => 'family', 'seating_capacity' => 4, 'bag_capacity' => 2, 'fuel_type' => 'petrol', 'transmission_type' => 'automatic',
            'engine_capacity' => 1500, 'engine_power' => 150,
            'vehicle' => ['vin_number' => [$this->freeVin()], 'license_plate_number' => [$this->freePlate()]],
            'thumbnail' => UploadedFile::fake()->image('thumb.png'),
            'driver_driven_status' => 1, 'self_driven_status' => 0,
            'prices' => ['driver' => ['hourly' => ['status' => 1, 'price' => 30]]],
        ], $overrides);
    }

    /** @return array<string, array{0: string}> */
    public static function emptyishPickupZones(): array
    {
        // stores.pickup_zone_id is a MySQL JSON column: malformed text cannot be stored at all.
        return ['JSON object' => ['{}'], 'JSON null' => ['null']];
    }

    #[DataProvider('emptyishPickupZones')]
    public function test_create_warns_for_any_unusable_pickup_zone_value(string $pickupZone): void
    {
        DB::table('stores')->where('id', $this->storeId)->update(['pickup_zone_id' => $pickupZone]);
        $this->forgetActor();
        $payload = $this->createPayload();

        $response = $this->asOwner()->post(route('vendor.vehicle.create'), $payload);

        $this->assertNotSame(500, $response->getStatusCode(), $this->snippet($response));
        $response->assertSessionHasNoErrors()->assertRedirect(route('vendor.vehicle.list'));
        $messages = collect(array_values((array) session('toastr::messages')))->where('type', 'warning')->pluck('message')->all();
        $this->assertContains(translate('messages.Add a pickup zone in Provider configuration so customers can find this vehicle'), $messages);
    }

    public function test_precheck_never_queues_the_pickup_zone_warning(): void
    {
        DB::table('stores')->where('id', $this->storeId)->update(['pickup_zone_id' => null]);
        $this->forgetActor();

        $this->precheck($this->asOwner(), $this->url('vendor'), $this->body([$this->freeVin()], [$this->freePlate()]), true)->assertOk();

        $this->assertSame([], array_values((array) session('toastr::messages')));
    }
}
