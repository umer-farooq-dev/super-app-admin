<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Store;
use App\Models\Vendor;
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
 * Guards around the accent-folding rule for VIN / plate rows entered twice in ONE request (the database
 * collation utf8mb4_unicode_ci treats "E" and "É" as the same plate). The fix must refuse those, and
 * must NOT start refusing rows that really differ: other scripts (Bangla, Arabic, Cyrillic, Chinese),
 * a different base letter with an accent, and it must keep refusing case / space variants.
 *
 * Each test states, with the database itself, whether the two values count as equal, so a wrong
 * assumption about the collation fails loudly instead of hiding a bug.
 */
class RentalVehicleWizardAccentFoldTest extends TestCase
{
    use BuildsRentalFixtures;
    use BuildsVendorRoleFixtures;
    use DatabaseTransactions;

    private const TWICE_PLATE = 'The same license plate number is entered twice';

    private const TWICE_VIN = 'The same VIN number is entered twice';

    private Vendor $owner;

    private Store $store;

    private Admin $admin;

    private int $categoryId;

    private int $brandId;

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
            'f_name' => 'Rental', 'l_name' => 'Admin', 'email' => 'accent-admin-'.Str::random(6).'@example.com',
            'password' => bcrypt('secret'), 'role_id' => 1, 'is_logged_in' => 1, 'login_remember_token' => Str::random(20),
        ]);

        $this->categoryId = DB::table('vehicle_categories')->insertGetId(['name' => 'Sedan', 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $this->brandId = DB::table('vehicle_brands')->insertGetId(['name' => 'Toyota', 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);
    }

    protected function tearDown(): void
    {
        RentalTripTypes::forget();
        \App\Navigation\VendorNav::flush();
        parent::tearDown();
    }

    // Helpers ---------------------------------------------------------------------------------

    private function freeVin(): string
    {
        return 'ACC-V-'.Str::upper(Str::random(8));
    }

    private function freePlate(): string
    {
        return 'ACC-P-'.Str::upper(Str::random(6));
    }

    /** A random string of $length letters taken from $pool (a list of single characters). */
    private function randomFrom(array $pool, int $length = 6): string
    {
        $out = '';
        for ($i = 0; $i < $length; $i++) {
            $out .= $pool[random_int(0, count($pool) - 1)];
        }

        return $out;
    }

    /** @return list<string> */
    private function banglaLetters(): array
    {
        return ['ক', 'খ', 'চ', 'ছ', 'ট', 'ত', 'দ', 'ন', 'প', 'ব', 'ম', 'র', 'ল', 'স', 'হ'];
    }

    private function body(array $vins, array $plates): array
    {
        return ['vehicle' => ['vin_number' => $vins, 'license_plate_number' => $plates]];
    }

    /** True when the database treats the two values as the same text (what the unique check sees). */
    private function dbEqual(string $a, string $b): bool
    {
        return (bool) DB::selectOne('select ? = ? collate utf8mb4_unicode_ci as same', [$a, $b])->same;
    }

    private function asOwner(): self
    {
        return $this->asVendor($this->owner, $this->store)->withSession(['local' => 'en']);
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

    private function url(string $panel): string
    {
        return route($panel === 'admin' ? 'admin.rental.provider.vehicle.check-identities' : 'vendor.vehicle.check-identities');
    }

    /** What the wizard sends: a JSON post with the ajax-framework headers. */
    private function precheck(string $panel, array $body): TestResponse
    {
        return $this->actor($panel)
            ->withHeaders(['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json'])
            ->postJson($this->url($panel), $body);
    }

    private function snippet(TestResponse $response): string
    {
        return 'status '.$response->getStatusCode().': '.Str::limit(strip_tags((string) $response->getContent()), 400);
    }

    /** 422 with the "entered twice" text on the SECOND row of $field. */
    private function assertEnteredTwice(TestResponse $response, string $field, string $message, string $why): void
    {
        $this->assertSame(422, $response->getStatusCode(), $why.' -- '.$this->snippet($response));
        $errors = $response->json('errors');
        $this->assertIsArray($errors);
        $key = "vehicle.$field.1";
        $this->assertArrayHasKey($key, $errors, $why.' -- error keys: '.implode(', ', array_keys($errors)));
        $this->assertContains(translate('messages.'.$message), $errors[$key], $why);
    }

    private function assertPasses(TestResponse $response, string $why): void
    {
        $this->assertSame(200, $response->getStatusCode(), $why.' -- '.$this->snippet($response));
        $this->assertSame(['ok' => true], $response->json(), $why);
    }

    /** @return array<string, array{0: string}> */
    public static function panels(): array
    {
        return ['vendor' => ['vendor'], 'admin' => ['admin']];
    }

    // 1. Case-only and space variants are still refused ---------------------------------------

    /** @return array<string, array{0: string, 1: string}> */
    public static function caseAndSpaceVariants(): array
    {
        $cases = [];
        foreach (self::panels() as $panelName => [$panel]) {
            $cases["$panelName: upper vs lower case"] = [$panel, 'case'];
            $cases["$panelName: trailing space"] = [$panel, 'trailing'];
            $cases["$panelName: leading space"] = [$panel, 'leading'];
            $cases["$panelName: leading and trailing spaces and case"] = [$panel, 'both'];
        }

        return $cases;
    }

    #[DataProvider('caseAndSpaceVariants')]
    public function test_case_and_space_variants_in_one_request_are_still_refused(string $panel, string $variant): void
    {
        $plate = 'ab-'.Str::lower(Str::random(6));
        $second = match ($variant) {
            'case' => strtoupper($plate),
            'trailing' => $plate.'  ',
            'leading' => '  '.$plate,
            default => '  '.strtoupper($plate).' ',
        };
        $this->assertTrue($this->dbEqual($plate, trim($second)), 'the database treats them as one plate');

        $this->assertEnteredTwice(
            $this->precheck($panel, $this->body([$this->freeVin(), $this->freeVin()], [$plate, $second])),
            'license_plate_number', self::TWICE_PLATE, "plates $variant variant must still be refused"
        );
    }

    // 2. Different scripts are NOT duplicates -----------------------------------------------------

    /**
     * Pairs that differ in exactly one real letter, in a script the accent rule must leave alone.
     * Each plate is pure non-Latin text (no ASCII at all), so an ASCII transliteration would be empty
     * and every such plate would look identical to a naive "strip to ASCII, compare" fold.
     *
     * @return array<string, array{0: string, 1: string, 2: string}> script, letter A, letter B
     */
    public static function scriptPairs(): array
    {
        $pairs = [
            'bangla ga vs gha' => ['bangla', 'গ', 'ঘ'],
            'bangla ja vs jha' => ['bangla', 'জ', 'ঝ'],
            'arabic ba vs ta' => ['arabic', 'ب', 'ت'],
            'cyrillic ka vs em' => ['cyrillic', 'К', 'М'],
            'chinese jing vs hu' => ['chinese', '京', '沪'],
        ];
        $cases = [];
        foreach (self::panels() as $panelName => [$panel]) {
            foreach ($pairs as $label => [$script, $a, $b]) {
                $cases["$panelName: $label"] = [$panel, $a, $b];
            }
        }

        return $cases;
    }

    #[DataProvider('scriptPairs')]
    public function test_plates_in_other_scripts_that_differ_by_one_letter_are_not_duplicates(string $panel, string $a, string $b): void
    {
        $prefix = $this->randomFrom($this->banglaLetters(), 5);
        $first = $prefix.$a;
        $second = $prefix.$b;
        $this->assertFalse($this->dbEqual($first, $second), 'the database tells these two plates apart');

        $this->assertPasses(
            $this->precheck($panel, $this->body([$this->freeVin(), $this->freeVin()], [$first, $second])),
            "plates $first and $second really differ and must both pass"
        );
    }

    #[DataProvider('panels')]
    public function test_pure_non_latin_plates_of_different_scripts_do_not_collide(string $panel): void
    {
        $plates = [
            $this->randomFrom($this->banglaLetters(), 6),                       // Bangla
            $this->randomFrom(['ب', 'ت', 'س', 'ل', 'م', 'ن'], 6),               // Arabic
            $this->randomFrom(['К', 'М', 'Т', 'Н', 'Д', 'Ж'], 6),               // Cyrillic
            $this->randomFrom(['京', '沪', '津', '渝', '粤', '苏'], 6),         // Chinese
            $this->freePlate(),                                                  // plain ASCII
        ];
        foreach ($plates as $i => $x) {
            foreach (array_slice($plates, $i + 1) as $y) {
                $this->assertFalse($this->dbEqual($x, $y), "precondition: $x and $y differ for the database");
            }
        }

        $this->assertPasses(
            $this->precheck($panel, $this->body(array_map(fn () => $this->freeVin(), $plates), $plates)),
            'plates from five different scripts are five different plates'
        );
    }

    #[DataProvider('panels')]
    public function test_identical_non_latin_plates_are_still_refused(string $panel): void
    {
        // The other side of the rule: the same Bangla plate twice is a real duplicate.
        $plate = $this->randomFrom($this->banglaLetters(), 6);

        $this->assertEnteredTwice(
            $this->precheck($panel, $this->body([$this->freeVin(), $this->freeVin()], [$plate, $plate])),
            'license_plate_number', self::TWICE_PLATE, 'the same Bangla plate twice is a duplicate'
        );
    }

    // 3. Accent variants, both directions and decomposed vs composed -------------------------

    /** @return array<string, array{0: string, 1: string, 2: string, 3: string}> panel, label, first, second (suffix appended) */
    public static function accentDuplicates(): array
    {
        $pairs = [
            'unaccented first, accented second' => ['EX', 'ÉX'],
            'accented first, unaccented second' => ['ÉX', 'EX'],
            'composed first, decomposed second' => ['ÉX', "E\u{0301}X"],
            'decomposed first, composed second' => ["E\u{0301}X", 'ÉX'],
            'decomposed vs unaccented' => ["E\u{0301}X", 'EX'],
            'two different accents on the same letter' => ['ÈX', 'ÉX'],
            'accent and a case difference' => ['éX', 'EX'],
        ];
        $cases = [];
        foreach (self::panels() as $panelName => [$panel]) {
            foreach ($pairs as $label => [$a, $b]) {
                $cases["$panelName: $label"] = [$panel, $label, $a, $b];
            }
        }

        return $cases;
    }

    #[DataProvider('accentDuplicates')]
    public function test_accent_variants_in_one_request_are_refused_in_either_direction(string $panel, string $label, string $a, string $b): void
    {
        $suffix = '-'.random_int(100000, 999999);
        [$first, $second] = [$a.$suffix, $b.$suffix];
        $this->assertTrue($this->dbEqual($first, $second), "precondition ($label): the database treats them as one plate");

        $this->assertEnteredTwice(
            $this->precheck($panel, $this->body([$this->freeVin(), $this->freeVin()], [$first, $second])),
            'license_plate_number', self::TWICE_PLATE, "$label must be refused as entered twice"
        );
    }

    // 4. A different base letter with an accent is NOT a duplicate -----------------------------

    /** @return array<string, array{0: string, 1: string, 2: string}> */
    public static function differentBaseLetters(): array
    {
        $pairs = [
            'E vs F with accent' => ['EX', 'FX'],
            'accented E vs F' => ['ÉX', 'FX'],
            'E vs accented F' => ['EX', "F\u{0301}X"],
            'accented E vs accented F' => ['ÉX', "\u{1E1E}X"], // F with dot above
            'decomposed E vs F' => ["E\u{0301}X", 'FX'],
            'O vs Q' => ['OX', 'QX'],
        ];
        $cases = [];
        foreach (self::panels() as $panelName => [$panel]) {
            foreach ($pairs as $label => [$a, $b]) {
                $cases["$panelName: $label"] = [$panel, $a, $b];
            }
        }

        return $cases;
    }

    #[DataProvider('differentBaseLetters')]
    public function test_plates_with_a_different_base_letter_are_not_duplicates(string $panel, string $a, string $b): void
    {
        $suffix = '-'.random_int(100000, 999999);
        [$first, $second] = [$a.$suffix, $b.$suffix];
        $this->assertFalse($this->dbEqual($first, $second), 'precondition: the database tells them apart');

        $this->assertPasses(
            $this->precheck($panel, $this->body([$this->freeVin(), $this->freeVin()], [$first, $second])),
            "$first and $second differ by a base letter and must both pass"
        );
    }

    // 5. The same rules for VIN rows ----------------------------------------------------------------

    #[DataProvider('panels')]
    public function test_vin_rows_follow_the_same_rules(string $panel): void
    {
        $tail = '-'.Str::upper(Str::random(6));
        $plates = [$this->freePlate(), $this->freePlate()];

        // Accent variant (either direction) is the same VIN.
        $this->assertTrue($this->dbEqual('VÉ'.$tail, 'VE'.$tail));
        $this->assertEnteredTwice(
            $this->precheck($panel, $this->body(['VE'.$tail, 'VÉ'.$tail], $plates)),
            'vin_number', self::TWICE_VIN, 'accented VIN after the plain one'
        );
        $this->assertEnteredTwice(
            $this->precheck($panel, $this->body(['VÉ'.$tail, 'VE'.$tail], $plates)),
            'vin_number', self::TWICE_VIN, 'plain VIN after the accented one'
        );

        // Decomposed vs composed.
        $this->assertEnteredTwice(
            $this->precheck($panel, $this->body(["VE\u{0301}".$tail, 'VÉ'.$tail], $plates)),
            'vin_number', self::TWICE_VIN, 'decomposed vs composed VIN'
        );

        // Case and space variants stay refused.
        $this->assertEnteredTwice(
            $this->precheck($panel, $this->body(['ve'.$tail, ' VE'.$tail.'  '], $plates)),
            'vin_number', self::TWICE_VIN, 'case and space variants of a VIN'
        );

        // A different base letter with an accent is a different VIN.
        $this->assertFalse($this->dbEqual('VÉ'.$tail, 'VF'.$tail));
        $this->assertPasses(
            $this->precheck($panel, $this->body(['VÉ'.$tail, 'VF'.$tail], $plates)),
            'VIN with E-acute and VIN with F are different'
        );

        // Bangla VINs differing by one letter are different VINs.
        $prefix = $this->randomFrom($this->banglaLetters(), 5);
        $this->assertFalse($this->dbEqual($prefix.'গ', $prefix.'ঘ'));
        $this->assertPasses(
            $this->precheck($panel, $this->body([$prefix.'গ', $prefix.'ঘ'], $plates)),
            'Bangla VINs that differ by one letter'
        );
    }

    // The real vehicle create (vendor) --------------------------------------------------------------

    private function createPayload(array $vins, array $plates): array
    {
        return [
            'name' => ['Accent sedan '.Str::random(6)], 'description' => ['Comfortable sedan'], 'lang' => ['default'],
            'brand_id' => $this->brandId, 'category_id' => $this->categoryId,
            'model' => 'X1', 'type' => 'family', 'seating_capacity' => 4, 'bag_capacity' => 2, 'fuel_type' => 'petrol', 'transmission_type' => 'automatic',
            'engine_capacity' => 1500, 'engine_power' => 150,
            'vehicle' => ['vin_number' => $vins, 'license_plate_number' => $plates],
            'thumbnail' => UploadedFile::fake()->image('thumb.png'),
            'driver_driven_status' => 1, 'self_driven_status' => 0,
            'prices' => ['driver' => ['hourly' => ['status' => 1, 'price' => 30]]],
        ];
    }

    /** @return array<string, array{0: string, 1: string, 2: string}> label, first plate, second plate (refused pairs) */
    public static function refusedOnCreate(): array
    {
        $suffix = '-ACC'.random_int(100000, 999999);

        return [
            'accent variant' => ['accent', 'EX'.$suffix, 'ÉX'.$suffix],
            'decomposed vs composed' => ['decomposed', 'ÉX'.$suffix, "E\u{0301}X".$suffix],
            'case variant' => ['case', 'ab'.$suffix, 'AB'.$suffix],
            'trailing space' => ['space', 'cd'.$suffix, 'cd'.$suffix.'  '],
        ];
    }

    #[DataProvider('refusedOnCreate')]
    public function test_vendor_create_refuses_plates_the_database_treats_as_equal(string $label, string $first, string $second): void
    {
        $this->assertTrue($this->dbEqual($first, trim($second)), 'precondition: the database treats them as one plate');
        $vins = [$this->freeVin(), $this->freeVin()];
        $vehicles = DB::table('vehicles')->count();
        $identities = DB::table('vehicle_identities')->count();

        $this->asOwner()->post(route('vendor.vehicle.create'), $this->createPayload($vins, [$first, $second]))
            ->assertSessionHasErrors(['vehicle.license_plate_number.1' => translate('messages.'.self::TWICE_PLATE)]);

        $this->assertSame($vehicles, DB::table('vehicles')->count(), "$label: no vehicle is created");
        $this->assertSame($identities, DB::table('vehicle_identities')->count(), "$label: no identity is created");
    }

    public function test_vendor_create_refuses_vins_the_database_treats_as_equal(): void
    {
        $tail = '-'.Str::upper(Str::random(6));
        $vehicles = DB::table('vehicles')->count();

        $this->asOwner()->post(route('vendor.vehicle.create'), $this->createPayload(['VE'.$tail, 'VÉ'.$tail], [$this->freePlate(), $this->freePlate()]))
            ->assertSessionHasErrors(['vehicle.vin_number.1' => translate('messages.'.self::TWICE_VIN)]);

        $this->assertSame($vehicles, DB::table('vehicles')->count(), 'no vehicle is created');
    }

    /** @return array<string, array{0: string, 1: string}> */
    public static function savedOnCreate(): array
    {
        return [
            'E vs F with accent' => ['É', 'F'],
            'bangla ga vs gha' => ['গ', 'ঘ'],
            'arabic ba vs ta' => ['ب', 'ت'],
            'cyrillic ka vs em' => ['К', 'М'],
            'chinese jing vs hu' => ['京', '沪'],
        ];
    }

    #[DataProvider('savedOnCreate')]
    public function test_vendor_create_saves_plates_that_really_differ(string $a, string $b): void
    {
        $prefix = $this->randomFrom($this->banglaLetters(), 5);
        [$first, $second] = [$prefix.$a, $prefix.$b];
        $this->assertFalse($this->dbEqual($first, $second), 'precondition: the database tells them apart');
        $vins = [$this->freeVin(), $this->freeVin()];

        $this->asOwner()->post(route('vendor.vehicle.create'), $this->createPayload($vins, [$first, $second]))
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('vendor.vehicle.list'));

        $saved = DB::table('vehicle_identities')->whereIn('vin_number', $vins)->orderBy('id')->pluck('license_plate_number')->all();
        $this->assertSame([$first, $second], $saved, 'both rows are saved with their own plate, in order');
    }
}
