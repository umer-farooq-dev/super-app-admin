<?php

namespace Tests\Feature;

use App\CentralLogics\Helpers;
use App\Models\Admin;
use App\Models\Store;
use App\Models\Vendor;
use App\Services\System\BusinessSettingService;
use DOMDocument;
use DOMXPath;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Modules\Rental\Entities\Vehicle;
use Modules\Rental\Services\Trip\TripListFilter;
use Modules\Rental\Support\RentalTripTypes;
use Modules\Rental\Support\VehiclePricingInput;
use Tests\Concerns\BuildsRentalFixtures;
use Tests\Concerns\SweepsRoutes;
use Tests\TestCase;

/**
 * The Admin Panel tab, the 21 Fail rows of the QA sheet (run 20261115): one test per acceptance
 * criterion AC1-AC8, AC11-AC17 of that run's spec.md. The JS-only fixes (AC4-AC7) are checked as
 * source / rendered-markup patterns, because the repo has no JS test harness. AC9b lives in
 * RentalCustomerDocumentCardTest.
 *
 * Tests marked "pin" hold on today's code and guard it; the others fail until the fix exists.
 */
class RentalAdminPanelFailRowsTest extends TestCase
{
    use BuildsRentalFixtures;
    use DatabaseTransactions;
    use SweepsRoutes;

    private const MSG_AT_LEAST_ONE_TYPE = 'Turn on at least one trip type with a price for each rental option you offer';

    private const MSG_AT_LEAST_ONE_OPTION = 'Turn on at least one rental option';

    private const META_HINT = 'Meta image must be a JPG, PNG or WEBP file of up to 2 MB';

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
            'f_name' => 'Rental', 'l_name' => 'Admin', 'email' => 'failrows-admin-'.Str::random(6).'@example.com',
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
        Model::preventLazyLoading(false);
        Model::automaticallyEagerLoadRelationships(true);
        RentalTripTypes::forget();
        parent::tearDown();
    }

    // ---- helpers ------------------------------------------------------------------------------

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

    private function apiHeaders(): array
    {
        return [
            'Authorization' => 'Bearer '.$this->vendor->auth_token, 'vendorType' => 'owner',
            'storeId' => (string) $this->storeId, 'moduleId' => (string) $this->moduleId, 'Accept' => 'application/json',
        ];
    }

    private function xpath(string $html): DOMXPath
    {
        $dom = new DOMDocument;
        libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="utf-8"?>'.$html);
        libxml_clear_errors();

        return new DOMXPath($dom);
    }

    private function hasClass(string $class): string
    {
        return "contains(concat(' ', normalize-space(@class), ' '), ' {$class} ')";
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

    private function cloneStore(string $name): int
    {
        $base = (array) DB::table('stores')->where('id', $this->storeId)->first();
        unset($base['id']);

        return DB::table('stores')->insertGetId(['name' => $name, 'slug' => Str::slug($name).'-'.Str::random(5),
            'phone' => '0174'.random_int(1000000, 9999999)] + $base);
    }

    /** @return array{vin_number: list<string>, license_plate_number: list<string>} */
    private function ownUnits(): array
    {
        $own = DB::table('vehicle_identities')->where('vehicle_id', $this->vehicleId)->get();

        return ['vin_number' => $own->pluck('vin_number')->all(), 'license_plate_number' => $own->pluck('license_plate_number')->all()];
    }

    /** The admin / vendor create form as the wizard posts it (self driven off, one driver fare). */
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

    /**
     * The vehicle's edit form posted unchanged, "as drawn" while the self-driven flow is not
     * offered: the saved self fare comes back as a hidden locked input, the vehicle's own switch
     * posts 0 (no self trip type can be ticked), and the discount and deposit fields are the saved ones.
     */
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

    /** The vendor app's shape of the same form. */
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

    /** Vehicle V as AC8 describes it: self fare 15 (status 1), 25 % self discount, deposit 150. */
    private function seedSelfFlowOnVehicle(): void
    {
        DB::table('vehicles')->where('id', $this->vehicleId)->update([
            'driver_driven_status' => 1, 'self_driven_status' => 1,
            'self_discount_type' => 'percent', 'self_discount' => 25, 'security_deposit_status' => 1, 'security_deposit' => 150,
        ]);
        $this->setPrices([['self', 'hourly', 15]]);
    }

    /** Every column the vehicle save can touch, for "nothing was saved" checks. */
    private function vehicleSnapshot(): array
    {
        $row = (array) DB::table('vehicles')->where('id', $this->vehicleId)->first();
        unset($row['updated_at']);

        return [
            'vehicle' => $row,
            'prices' => DB::table('vehicle_prices')->where('vehicle_id', $this->vehicleId)->orderBy('id')
                ->get(['driven_by', 'trip_type', 'price', 'status'])->map(fn ($r) => (array) $r)->all(),
        ];
    }

    /** Everything AC8 says must survive, with the switch last so the other values are proven first. */
    private function assertSelfFlowIntact(string $message = ''): void
    {
        $vehicle = DB::table('vehicles')->where('id', $this->vehicleId)->first();
        $self = DB::table('vehicle_prices')->where(['vehicle_id' => $this->vehicleId, 'driven_by' => 'self', 'trip_type' => 'hourly'])->first();

        $this->assertSame(1, (int) $vehicle->driver_driven_status, $message.' driver_driven_status');
        $this->assertSame('percent', $vehicle->self_discount_type, $message.' self_discount_type');
        $this->assertEqualsWithDelta(25.0, (float) $vehicle->self_discount, 0.001, $message.' self_discount');
        $this->assertSame(1, (int) $vehicle->security_deposit_status, $message.' security_deposit_status');
        $this->assertEqualsWithDelta(150.0, (float) $vehicle->security_deposit, 0.001, $message.' security_deposit');
        $this->assertNotNull($self, $message.' the self hourly price row');
        $this->assertEqualsWithDelta(15.0, (float) $self->price, 0.001, $message.' self fare');
        $this->assertSame(1, (int) $self->status, $message.' self fare status');
        $this->assertSame(1, (int) $vehicle->self_driven_status, $message.' the vehicle\'s own Self driven switch');
    }

    private function selfSwitch(): int
    {
        return (int) DB::table('vehicles')->where('id', $this->vehicleId)->value('self_driven_status');
    }

    private function postApiUpdate(array $payload)
    {
        return $this->postJson('/api/v1/rental/vendor/vehicle/update/'.$this->vehicleId, $payload, $this->apiHeaders());
    }

    private function errorCodes($response): array
    {
        return collect($response->json('errors') ?? [])->pluck('code')->all();
    }

    private function jsDocumentsBlock(string $relativePath): string
    {
        $js = file_get_contents(base_path($relativePath));
        $start = strpos($js, 'multiple_document_input');

        return $start === false ? '' : substr($js, $start);
    }

    // ---- AC1 (row 3, F1): dashboard status cards -------------------------------------------------

    public function test_dashboard_status_cards_all_say_trip(): void
    {
        $labels = function (string $html, bool $scoped): array {
            $xp = $this->xpath('<div id="wrap">'.$html.'</div>');
            $nodes = $xp->query(($scoped ? '//*[@id="order_stats"]' : '').'//span['.$this->hasClass('mdb-status__label').']');

            return collect(iterator_to_array($nodes))->map(fn ($n) => trim(preg_replace('/\s+/', ' ', $n->textContent)))->all();
        };

        $fragment = $this->asAdmin()->get(route('admin.rental.dashboard'), ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk()->json('delivery_statistics');
        $found = $labels($fragment, true);
        if ($found === []) {
            $found = $labels($fragment, false);
        }
        if ($found === []) {
            $found = $labels($this->asAdmin()->get(route('admin.rental.dashboard'))->assertOk()->getContent(), true);
        }

        $this->assertSame(
            ['Pending trip', 'Confirmed trip', 'Ongoing trip', 'Completed trip', 'Canceled trip', 'Payment failed trip'],
            $found,
            'The six status cards, in order, must all end in "trip".'
        );
    }

    // ---- AC2 (row 13, F2): identity box hides ----------------------------------------------------

    private function identityBox(array $identity): \DOMElement
    {
        DB::table('business_settings')->updateOrInsert(['key' => 'rental_self_driven_documents'],
            ['value' => json_encode(['driving_license' => 1, 'identity' => $identity])]);
        $this->forgetSettings();

        $html = $this->asAdmin()->get(route('admin.business-settings.business-setup', ['tab' => 'rental-booking']))->assertOk()->getContent();
        $boxes = $this->xpath($html)->query('//*['.$this->hasClass('rental-identity-box').']');
        $this->assertSame(1, $boxes->length, 'exactly one .rental-identity-box element');

        return $boxes->item(0);
    }

    public function test_identity_box_hides_when_identity_is_off(): void
    {
        $box = $this->identityBox(['status' => 0, 'types' => ['passport']]);

        $this->assertMatchesRegularExpression('/display\s*:\s*none/i', (string) $box->getAttribute('style'), 'the box carries an inline display: none');

        $inputs = (new DOMXPath($box->ownerDocument))->query('.//input[@name="documents[identity][types][]"]', $box);
        $checked = [];
        foreach ($inputs as $input) {
            $checked[$input->getAttribute('value')] = $input->hasAttribute('checked');
        }
        $this->assertSame(['national_id' => false, 'passport' => true], $checked, 'both options stay rendered inside the box, with the saved state');

        $this->assertDoesNotMatchRegularExpression('/(?<![\w-])d-flex(?![\w-])/', $box->getAttribute('class'),
            'a d-flex class (display: flex !important) on the same element beats the inline display: none, so the box can never hide');
    }

    public function test_identity_box_shows_when_identity_is_on(): void
    {
        $box = $this->identityBox(['status' => 1, 'types' => ['national_id', 'passport']]);

        $this->assertDoesNotMatchRegularExpression('/display\s*:\s*none/i', (string) $box->getAttribute('style'));
        $inputs = (new DOMXPath($box->ownerDocument))->query('.//input[@name="documents[identity][types][]"]', $box);
        $this->assertSame(2, $inputs->length);
    }

    // ---- AC3 (row 26, F4): provider Reviews tab ---------------------------------------------------

    private function armLazyLoadingGuard(): void
    {
        $this->sweepArmLazyLoadingGuard();
        Model::automaticallyEagerLoadRelationships(false);
    }

    private function reviewer(string $first): int
    {
        return DB::table('users')->insertGetId([
            'f_name' => $first, 'l_name' => 'Reviewer', 'phone' => '+880'.random_int(100000000, 999999999),
            'email' => strtolower($first).'-'.Str::random(6).'@example.com', 'password' => bcrypt('secret'),
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function review(int $userId, int $vehicleId, int $minutesAgo = 0): int
    {
        $tripId = DB::table('trips')->insertGetId([
            'provider_id' => $this->storeId, 'zone_id' => $this->zoneId, 'module_id' => $this->moduleId,
            'trip_amount' => 100, 'trip_status' => 'completed', 'payment_status' => 'paid', 'payment_method' => 'cash_payment',
            'trip_type' => 'hourly', 'driven_by' => 'driver', 'quantity' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return DB::table('vehicle_reviews')->insertGetId([
            'provider_id' => $this->storeId, 'module_id' => $this->moduleId, 'user_id' => $userId,
            'trip_id' => $tripId, 'vehicle_id' => $vehicleId, 'rating' => 4,
            'comment' => 'Nice ride', 'status' => 1, 'review_id' => 'RV-'.Str::random(5),
            'created_at' => now()->subMinutes($minutesAgo), 'updated_at' => now(),
        ]);
    }

    public function test_provider_reviews_tab_loads_vehicle_and_customer_eagerly(): void
    {
        $second = DB::table('vehicles')->insertGetId([
            'name' => 'Review coupe', 'provider_id' => $this->storeId, 'zone_id' => $this->zoneId, 'status' => 1,
            'driver_driven_status' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->review($this->reviewer('Alma'), $this->vehicleId);
        $this->review($this->reviewer('Boris'), $second, 1); // older, so the page (latest first) lists it second

        $this->armLazyLoadingGuard();
        $this->withoutExceptionHandling();

        $this->asAdmin()->get(route('admin.rental.provider.details', ['id' => $this->storeId, 'tab' => 'reviews']))
            ->assertOk()
            ->assertSeeInOrder(['Test sedan', 'Alma Reviewer', 'Review coupe', 'Boris Reviewer']);
    }

    public function test_provider_reviews_tab_shows_trip_deleted_for_a_review_without_vehicle(): void
    {
        $this->review($this->reviewer('Alma'), $this->vehicleId);
        $this->review($this->reviewer('Boris'), 987654321, 1); // the vehicle row is gone; older, so listed second

        $this->armLazyLoadingGuard();
        $this->withoutExceptionHandling();

        $this->asAdmin()->get(route('admin.rental.provider.details', ['id' => $this->storeId, 'tab' => 'reviews']))
            ->assertOk()
            ->assertSeeInOrder(['Test sedan', 'Alma Reviewer', 'Trip deleted!', 'Boris Reviewer']);
    }

    // ---- AC4-AC7 (rows 30, 32, 37, F5-F7, F9): JS / rendered-script source checks ------------------

    public function test_image_limit_toast_has_a_space_before_the_number(): void
    {
        $js = file_get_contents(base_path('Modules/Rental/public/assets/js/view-pages/provider/multiple-upload.js'));

        $this->assertSame(1, preg_match("/#max_file_upload_limit_error_text'\\)\\.val\\(\\)\\s*\\+\\s*' '\\s*\\+\\s*MAX_FILES/", $js),
            'the toast joins the message and the limit without a space ("limit is5")');
    }

    public function test_document_picks_sync_the_file_input_on_create_and_edit(): void
    {
        $problems = [];
        foreach ([
            'create' => 'Modules/Rental/public/assets/js/view-pages/provider/multiple-upload.js',
            'edit' => 'Modules/Rental/public/assets/js/admin/view-pages/vehicle-edit.js',
        ] as $page => $path) {
            $block = $this->jsDocumentsBlock($path);
            $syncs = substr_count($block, 'vehicleSyncFileInput(');
            if ($block === '' || $syncs < 3) {
                $problems[] = "$page: documents block calls vehicleSyncFileInput( $syncs time(s); it needs the change, remove and reset handlers (3)";
            }
            if (! preg_match('/vehicleSyncFileInput\([^;]*,\s*\[\]\s*\)/', $block)) {
                $problems[] = "$page: the documents reset handler does not sync with []";
            }
            if (preg_match('/formData\.append\(\s*[\'"]documents\[\][\'"]/', file_get_contents(base_path($path)))) {
                $problems[] = "$page: the FormData built on submit is never used and must go";
            }
        }

        $this->assertSame([], $problems);
    }

    public function test_document_size_rule_is_printed_for_the_scripts(): void
    {
        $html = $this->asAdmin()->get(route('admin.rental.provider.vehicle.create'))->assertOk()->getContent();
        $rules = $this->xpath($html)->query('//*[@id="vehicle-image-rules"]');
        $this->assertSame(1, $rules->length, '#vehicle-image-rules is rendered once');

        $this->assertSame((string) MAX_FILE_SIZE, $rules->item(0)->getAttribute('data-document-max-size'));
        $this->assertSame(
            translate('messages.File size must be less than').' '.MAX_FILE_SIZE.'MB',
            $rules->item(0)->getAttribute('data-document-size-error')
        );
    }

    public function test_document_size_is_checked_at_pick_on_create_and_edit(): void
    {
        $rulesJs = file_get_contents(base_path('Modules/Rental/public/assets/js/view-pages/vehicle-image-rules.js'));
        $problems = [];
        foreach (['window.vehicleDocumentError = function', 'document-max-size', 'document-size-error'] as $needle) {
            if (! str_contains($rulesJs, $needle)) {
                $problems[] = "vehicle-image-rules.js lacks: $needle";
            }
        }
        foreach ([
            'create' => 'Modules/Rental/public/assets/js/view-pages/provider/multiple-upload.js',
            'edit' => 'Modules/Rental/public/assets/js/admin/view-pages/vehicle-edit.js',
        ] as $page => $path) {
            if (! str_contains($this->jsDocumentsBlock($path), 'vehicleDocumentError(')) {
                $problems[] = "$page: documents are not size-checked at pick (no vehicleDocumentError( in the documents block)";
            }
        }

        $this->assertSame([], $problems);
    }

    // pin
    public function test_server_still_refuses_an_oversize_vehicle_document(): void
    {
        $before = DB::table('vehicles')->count();

        $this->asAdmin()->post(route('admin.rental.provider.vehicle.create'), $this->createPayload([
            'documents' => [UploadedFile::fake()->create('big.pdf', 3 * 1024, 'application/pdf')],
        ]))->assertSessionHasErrors('documents.0');

        $this->assertSame($before, DB::table('vehicles')->count(), 'no vehicle row is written');
    }

    public function test_meta_image_hint_is_replaced_on_every_page_with_the_meta_script(): void
    {
        $hint = json_encode(translate('messages.'.self::META_HINT));
        $pages = [
            'admin create' => fn () => $this->asAdmin()->get(route('admin.rental.provider.vehicle.create')),
            'admin edit' => fn () => $this->asAdmin()->get(route('admin.rental.provider.vehicle.edit', $this->vehicleId)),
            'vendor create' => fn () => $this->asVendor()->get(route('vendor.vehicle.create')),
            'vendor edit' => fn () => $this->asVendor()->get(route('vendor.vehicle.edit', $this->vehicleId)),
            'provider SEO tab' => fn () => $this->asAdmin()->get(route('admin.rental.provider.details', ['id' => $this->storeId, 'tab' => 'meta-data'])),
        ];

        $missing = [];
        foreach ($pages as $name => $render) {
            $html = $render()->assertOk()->getContent();
            $found = false;
            foreach (explode(';', $html) as $statement) {
                if (str_contains($statement, 'meta_data_image') && str_contains($statement, '.mx-auto')
                    && preg_match('/p\.gray-dark[^;]*\.(?:text|html)\(\s*'.preg_quote($hint, '/').'/s', $statement)) {
                    $found = true;
                    break;
                }
            }
            if (! $found) {
                $missing[] = $name;
            }
        }

        $this->assertSame([], $missing, 'pages where no statement sets the p.gray-dark hint under #meta_data_image\'s .mx-auto wrapper to the JPG/PNG/WEBP text');
    }

    // pin
    public function test_server_still_refuses_a_gif_meta_image(): void
    {
        $this->asAdmin()->post(route('admin.rental.provider.vehicle.create'), $this->createPayload([
            'meta_title' => 'ok', 'meta_description' => 'ok', 'meta_image' => UploadedFile::fake()->image('meta.gif'),
        ]))->assertSessionHasErrors('meta_image');
    }

    // ---- AC8 (row 34, F8): a vehicle keeps its flow switch while that flow is not offered -----------

    public function test_admin_update_keeps_self_switch_when_self_is_not_offered(): void
    {
        $this->platformSelf(false);
        $this->seedSelfFlowOnVehicle();

        $this->asAdmin()->post(route('admin.rental.provider.vehicle.edit', $this->vehicleId), $this->drawnPayload())
            ->assertSessionHasNoErrors()->assertRedirect();

        $this->assertSelfFlowIntact('admin');
    }

    public function test_vendor_panel_update_keeps_self_switch_when_self_is_not_offered(): void
    {
        $this->platformSelf(false);
        $this->seedSelfFlowOnVehicle();

        $this->asVendor()->post(route('vendor.vehicle.edit', $this->vehicleId), $this->drawnPayload([], false))
            ->assertSessionHasNoErrors()->assertRedirect();

        $this->assertSelfFlowIntact('vendor panel');
    }

    public function test_vendor_app_update_keeps_self_switch_when_self_is_not_offered(): void
    {
        $this->platformSelf(false);
        $this->seedSelfFlowOnVehicle();

        $this->postApiUpdate($this->apiPayload())->assertSuccessful();

        $this->assertSelfFlowIntact('vendor app');
    }

    // pin
    public function test_admin_update_obeys_a_visible_switch(): void
    {
        $this->platformSelf(true);
        $this->setStoreFlows($this->storeId, true, RentalTripTypes::SELF_TYPES);
        $this->seedSelfFlowOnVehicle();

        $this->asAdmin()->post(route('admin.rental.provider.vehicle.edit', $this->vehicleId), $this->drawnPayload([
            'self_driven_status' => 0, 'prices' => ['driver' => ['hourly' => ['status' => 1, 'price' => 20]]],
        ]))->assertSessionHasNoErrors()->assertRedirect();

        $this->assertSame(0, $this->selfSwitch(), 'a switch the admin can see and untick is saved as sent');
    }

    public function test_provider_level_self_off_also_keeps_the_switch(): void
    {
        $this->platformSelf(true);
        $this->setStoreFlows($this->storeId, false);
        $this->seedSelfFlowOnVehicle();

        $this->asAdmin()->post(route('admin.rental.provider.vehicle.edit', $this->vehicleId), $this->drawnPayload())
            ->assertSessionHasNoErrors()->assertRedirect();

        $this->assertSelfFlowIntact('provider-level off');
    }

    public function test_a_request_cannot_turn_a_not_offered_flow_on(): void
    {
        $this->platformSelf(false);
        DB::table('vehicles')->where('id', $this->vehicleId)->update(['self_driven_status' => 0]);
        $driverOnly = ['driver' => ['hourly' => ['status' => 1, 'price' => 20]]];

        $this->asAdmin()->post(route('admin.rental.provider.vehicle.edit', $this->vehicleId), $this->drawnPayload(['self_driven_status' => 1, 'prices' => $driverOnly]))
            ->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame(0, $this->selfSwitch(), 'admin');

        $this->asVendor()->post(route('vendor.vehicle.edit', $this->vehicleId), $this->drawnPayload(['self_driven_status' => 1, 'prices' => $driverOnly], false))
            ->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame(0, $this->selfSwitch(), 'vendor panel');

        $this->postApiUpdate($this->apiPayload(['self_driven_status' => 1, 'prices' => $driverOnly]))->assertSuccessful();
        $this->assertSame(0, $this->selfSwitch(), 'vendor app');
    }

    public function test_a_vehicle_whose_only_flow_is_kept_can_be_saved(): void
    {
        $this->platformSelf(false);
        $this->seedSelfFlowOnVehicle();
        DB::table('vehicles')->where('id', $this->vehicleId)->update(['driver_driven_status' => 0]);

        $this->asAdmin()->post(route('admin.rental.provider.vehicle.edit', $this->vehicleId), $this->drawnPayload([
            'driver_driven_status' => 0, 'self_driven_status' => 0,
            'prices' => ['self' => ['hourly' => ['status' => 1, 'price' => 15]]],
        ]))->assertSessionHasNoErrors()->assertRedirect();

        $this->assertSame(0, (int) DB::table('vehicles')->where('id', $this->vehicleId)->value('driver_driven_status'));
        $this->assertSame(1, $this->selfSwitch(), 'the self-only vehicle keeps its only flow');
    }

    // pin
    public function test_both_flows_off_still_needs_one_rental_option(): void
    {
        $this->platformSelf(false);
        DB::table('vehicles')->where('id', $this->vehicleId)->update(['self_driven_status' => 0]);
        $before = $this->vehicleSnapshot();

        $this->asAdmin()->post(route('admin.rental.provider.vehicle.edit', $this->vehicleId), $this->drawnPayload([
            'driver_driven_status' => 0, 'self_driven_status' => 0, 'prices' => [],
        ]))->assertSessionHasErrors('driver_driven_status');

        $this->assertStringContainsString(self::MSG_AT_LEAST_ONE_OPTION, session('errors')->first('driver_driven_status'));
        $this->assertSame($before, $this->vehicleSnapshot(), 'nothing changes in the database');
    }

    // pin
    public function test_a_changed_locked_fare_still_errors(): void
    {
        $this->platformSelf(false);
        $this->seedSelfFlowOnVehicle();
        $before = $this->vehicleSnapshot();

        $this->asAdmin()->post(route('admin.rental.provider.vehicle.edit', $this->vehicleId), $this->drawnPayload([
            'prices' => ['driver' => ['hourly' => ['status' => 1, 'price' => 20]], 'self' => ['hourly' => ['status' => 1, 'price' => 16]]],
        ]))->assertSessionHasErrors('prices.self.hourly.price');

        $this->assertSame($before, $this->vehicleSnapshot(), 'nothing is saved');
    }

    public function test_admin_provider_change_is_judged_against_the_new_provider(): void
    {
        $this->platformSelf(true);
        $this->setStoreFlows($this->storeId, true, RentalTripTypes::SELF_TYPES);
        $p2 = $this->cloneStore('Self off provider');
        $p3 = $this->cloneStore('Self on provider');
        $this->setStoreFlows($p2, false);
        $this->setStoreFlows($p3, true, RentalTripTypes::SELF_TYPES);
        $this->seedSelfFlowOnVehicle();

        // P3 offers self driven and the switch is visible: an unticked switch saves 0 (pin).
        $this->asAdmin()->post(route('admin.rental.provider.vehicle.edit', $this->vehicleId), $this->drawnPayload([
            'provider_id' => $p3, 'self_driven_status' => 0, 'prices' => ['driver' => ['hourly' => ['status' => 1, 'price' => 20]]],
        ]))->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame($p3, (int) DB::table('vehicles')->where('id', $this->vehicleId)->value('provider_id'));
        $this->assertSame(0, $this->selfSwitch(), 'judged by P3, which offers self driven');

        // Back to P with the switch on, then move to P2, which does not offer it: the switch is kept.
        DB::table('vehicles')->where('id', $this->vehicleId)->update(['provider_id' => $this->storeId]);
        DB::table('vehicle_identities')->where('vehicle_id', $this->vehicleId)->update(['provider_id' => $this->storeId]);
        $this->seedSelfFlowOnVehicle();

        $this->asAdmin()->post(route('admin.rental.provider.vehicle.edit', $this->vehicleId), $this->drawnPayload(['provider_id' => $p2]))
            ->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame($p2, (int) DB::table('vehicles')->where('id', $this->vehicleId)->value('provider_id'));
        $this->assertSame(1, $this->selfSwitch(), 'judged by P2, which does not offer self driven');
    }

    public function test_legacy_shape_update_leaves_flow_switches_alone(): void
    {
        $this->platformSelf(false);
        $this->seedSelfFlowOnVehicle();
        $legacy = $this->apiPayload();
        unset($legacy['prices'], $legacy['driver_driven_status'], $legacy['self_driven_status'], $legacy['driver_discount'],
            $legacy['driver_discount_type'], $legacy['self_discount'], $legacy['self_discount_type']);
        $legacy += ['trip_hourly' => 1, 'hourly_price' => 20, 'discount_type' => 'percent', 'discount_price' => 10];

        $this->postApiUpdate($legacy)->assertSuccessful();

        $vehicle = DB::table('vehicles')->where('id', $this->vehicleId)->first();
        $this->assertSame(1, (int) $vehicle->driver_driven_status, 'driver switch as stored');
        $this->assertSame(1, (int) $vehicle->self_driven_status, 'self switch as stored');

        $pricing = VehiclePricingInput::fromRequest(Request::create('/', 'POST', $legacy), Store::find($this->storeId), Vehicle::find($this->vehicleId));
        $this->assertSame([], $pricing['kept_flows'] ?? 'kept_flows is missing', 'a legacy-shape request keeps no flow');
    }

    // pin
    public function test_bulk_import_update_still_sets_the_sheet_switch(): void
    {
        $this->platformSelf(false);
        $row = [
            'Id' => $this->vehicleId, 'Name' => 'Sheet name', 'Description' => 'Updated by sheet', 'Thumbnail' => 'def.png', 'Images' => '[]',
            'ZoneId' => $this->zoneId, 'ProviderId' => $this->storeId, 'BrandId' => 1, 'CategoryId' => 1,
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
        $sheet = function () use ($row): UploadedFile {
            $path = tempnam(sys_get_temp_dir(), 'rental').'.csv';
            $handle = fopen($path, 'w');
            fputcsv($handle, array_keys($row));
            fputcsv($handle, array_values($row));
            fclose($handle);

            return new UploadedFile($path, 'vehicles.csv', 'text/csv', null, true);
        };

        $this->seedSelfFlowOnVehicle();
        $this->asAdmin()->post(route('admin.rental.provider.vehicle.bulk_import'), ['button' => 'update', 'products_file' => $sheet()])
            ->assertSessionHasNoErrors();
        $this->assertSame('Sheet name', DB::table('vehicles')->where('id', $this->vehicleId)->value('name'), 'the sheet row was applied');
        $this->assertSame(0, $this->selfSwitch(), 'admin sheet: the switch the sheet says');

        $this->seedSelfFlowOnVehicle();
        $this->asVendor()->post(route('vendor.vehicle.bulk_import'), ['button' => 'update', 'products_file' => $sheet()])
            ->assertSessionHasNoErrors();
        $this->assertSame(0, $this->selfSwitch(), 'provider sheet: the switch the sheet says');
    }

    // pin
    public function test_create_is_still_strict_on_every_path(): void
    {
        $this->platformSelf(false);
        $before = DB::table('vehicles')->count();

        $this->asAdmin()->post(route('admin.rental.provider.vehicle.create'), $this->createPayload(['self_driven_status' => 1]))
            ->assertSessionHasErrors('self_driven_status');
        $this->assertStringContainsString(self::MSG_AT_LEAST_ONE_TYPE, session('errors')->first('self_driven_status'));

        $this->asVendor()->post(route('vendor.vehicle.create'), $this->createPayload(['self_driven_status' => 1], false))
            ->assertSessionHasErrors('self_driven_status');
        $this->assertStringContainsString(self::MSG_AT_LEAST_ONE_TYPE, session('errors')->first('self_driven_status'));

        $response = $this->postJson('/api/v1/rental/vendor/vehicle/create', $this->apiPayload(['self_driven_status' => 1, 'prices' => ['driver' => ['hourly' => ['status' => 1, 'price' => 20]]]], false), $this->apiHeaders())
            ->assertStatus(422);
        $this->assertStringContainsString(self::MSG_AT_LEAST_ONE_TYPE, $response->getContent());

        $this->assertSame($before, DB::table('vehicles')->count(), 'no vehicle row is written on any path');
    }

    // ---- AC11-AC17: pins for rows 35, 23, 25, 40, 45, 47, 69 (no code change) --------------------

    // pin
    public function test_negative_discount_and_stay_charge_are_refused(): void
    {
        $before = DB::table('vehicles')->count();
        foreach (['driver_discount', 'self_discount', 'round_way_stay_charge'] as $field) {
            $this->asAdmin()->post(route('admin.rental.provider.vehicle.create'), $this->createPayload([$field => -5]))
                ->assertSessionHasErrors($field);
        }
        $this->assertSame($before, DB::table('vehicles')->count(), 'no vehicle row is written');

        $storedDiscount = (float) DB::table('vehicles')->where('id', $this->vehicleId)->value('driver_discount');
        $this->asAdmin()->post(route('admin.rental.provider.vehicle.edit', $this->vehicleId), $this->drawnPayload(['driver_discount' => -5]))
            ->assertSessionHasErrors('driver_discount');
        $this->assertEqualsWithDelta($storedDiscount, (float) DB::table('vehicles')->where('id', $this->vehicleId)->value('driver_discount'), 0.001);

        $response = $this->postApiUpdate($this->apiPayload(['driver_discount' => -5]))->assertStatus(422);
        $this->assertContains('driver_discount', $this->errorCodes($response));
    }

    // pin
    public function test_vendor_provider_setup_save_is_inside_its_form_and_saves(): void
    {
        $html = $this->asVendor()->get(route('vendor.business-settings.store-setup'))->assertOk()->getContent();
        $start = strpos($html, 'id="provider-setup-form"');
        $this->assertNotFalse($start, 'the provider setup form is missing');
        $this->assertSame(1, preg_match('/<button type="submit"[^>]*>\s*'.preg_quote(translate('messages.Save'), '/').'\s*<\/button>/', $html, $save, PREG_OFFSET_CAPTURE, $start),
            'the form has no Save submit button');
        $inside = substr($html, $start, $save[0][1] - $start);
        $this->assertStringNotContainsString('<form', $inside, 'a nested form pushes Save outside the real form');
        $this->assertStringNotContainsString('</form>', $inside, 'the form closes before its Save button');

        $this->asVendor()->post(route('vendor.provider-setup.update'), [
            'schedule_order' => 1, 'gst_status' => 1, 'gst' => 'GST-77',
            'minimum_delivery_time' => 30, 'maximum_delivery_time' => 55, 'delivery_time_type' => 'min',
            'pickup_zones' => [$this->zoneId],
            'driver' => ['status' => 1, 'types' => ['hourly', 'one_way']],
            'self' => ['status' => 0],
            'trip_limits' => ['status' => 1, 'min_duration' => 2, 'max_duration' => 10, 'min_distance' => 5, 'max_distance' => 300],
            'meta_title' => 'Provider meta',
        ])->assertSessionHasNoErrors();
        $this->assertSame('30-55 min', DB::table('stores')->where('id', $this->storeId)->value('delivery_time'));

        $admin = $this->asAdmin()->get(route('admin.rental.provider.details', ['id' => $this->storeId, 'tab' => 'settings']))->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/name="minimum_pickup_time"[^>]*value="30"/', $admin);
        $this->assertMatchesRegularExpression('/name="maximum_pickup_time"[^>]*value="55"/', $admin);
    }

    // pin
    public function test_pickup_time_accepts_equal_min_max_and_refuses_decimals_and_letters(): void
    {
        $save = fn (array $times) => $this->asAdmin()->post(route('admin.rental.provider.update_settings', $this->storeId), $times + ['pickup_time_type' => 'min']);
        $stored = fn () => DB::table('stores')->where('id', $this->storeId)->value('delivery_time');

        $save(['minimum_pickup_time' => 15, 'maximum_pickup_time' => 15])->assertSessionHasNoErrors();
        $this->assertSame('15-15 min', $stored());

        $save(['minimum_pickup_time' => 2.5, 'maximum_pickup_time' => 30])->assertSessionHasErrors('minimum_pickup_time');
        $this->assertStringContainsString('Pickup time must be a whole number from 1 to 99', session('errors')->first('minimum_pickup_time'));
        $this->assertSame('15-15 min', $stored());

        $save(['minimum_pickup_time' => 'abc', 'maximum_pickup_time' => 30])->assertSessionHasErrors('minimum_pickup_time');
        $this->assertSame('15-15 min', $stored());
    }

    // pin
    public function test_admin_cannot_delete_a_vehicle_with_an_open_trip(): void
    {
        $tripId = DB::table('trips')->insertGetId([
            'provider_id' => $this->storeId, 'zone_id' => $this->zoneId, 'module_id' => $this->moduleId,
            'trip_amount' => 100, 'trip_status' => 'pending', 'payment_status' => 'unpaid', 'payment_method' => 'cash_on_delivery',
            'trip_type' => 'hourly', 'driven_by' => 'driver', 'quantity' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('trip_details')->insert([
            'trip_id' => $tripId, 'vehicle_id' => $this->vehicleId, 'quantity' => 1, 'price' => 20,
            'rental_type' => 'hourly', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $list = route('admin.rental.provider.vehicle.list');

        $this->asAdmin()->from($list)->delete(route('admin.rental.provider.vehicle.delete', $this->vehicleId))->assertRedirect($list);

        $toast = collect(session('toastr::messages') ?? [])->last();
        $this->assertSame('error', $toast['type'] ?? null);
        $this->assertStringContainsString('This vehicle has pending or running trips and can not be deleted', $toast['message'] ?? '');
        $this->assertDatabaseHas('vehicles', ['id' => $this->vehicleId]);
    }

    // Row 40: the admin Status switch asks first (an admin OFF is a suspension the vendor cannot undo); New tag does not.
    public function test_admin_status_switch_asks_for_confirmation_in_list_and_details(): void
    {
        $routes = [
            route('admin.rental.provider.vehicle.list'),
            route('admin.rental.provider.vehicle.details', $this->vehicleId),
        ];

        foreach ($routes as $url) {
            $html = $this->asAdmin()->get($url)->assertOk()->getContent();
            $status = $this->xpath($html)->query('//input[@id="stocksCheckbox'.$this->vehicleId.'"]');
            $this->assertSame(1, $status->length, $url);
            $this->assertSame('Turn off this vehicle?', $status->item(0)->getAttribute('data-confirm-title'), $url);
            $this->assertSame(route('admin.rental.provider.vehicle.status', [$this->vehicleId, 0]), $status->item(0)->getAttribute('data-confirm-url'), $url);
            $this->assertStringContainsString('New bookings are stopped.', $status->item(0)->getAttribute('data-confirm-notes'), $url);

            $delete = $this->xpath($html)->query('//a[contains(@class,"js-vehicle-confirm-link")]');
            $this->assertGreaterThanOrEqual(1, $delete->length, $url);
            $this->assertSame('Delete this vehicle?', $delete->item(0)->getAttribute('data-confirm-title'), $url);
            $this->assertSame('vehicle-'.$this->vehicleId, $delete->item(0)->getAttribute('data-confirm-form'), $url);
            $this->assertStringContainsString('removed for good', $delete->item(0)->getAttribute('data-confirm-notes'), $url);

            // The dialog itself, with the two buttons asked for.
            $this->assertStringContainsString('id="vehicle-confirm-modal"', $html, $url);
            $this->assertStringContainsString('No, Cancel', $html, $url);
            $this->assertStringContainsString('Yes, Continue anyway', $html, $url);

            $tag = $this->xpath($html)->query('//input[@id="stocksCheckboxNew'.$this->vehicleId.'"]');
            $this->assertSame('', $tag->item(0)->getAttribute('data-confirm-title'), $url.': New tag stays unconfirmed');
        }
    }

    // Row 43: scrolling the thumbnail strip must not move the main image (it snapped to the strip's first
    // visible thumbnail, so the cut-off 4th thumbnail showed the 2nd image). No JS harness: pin the source.
    public function test_vehicle_gallery_strip_scroll_does_not_move_the_main_image(): void
    {
        foreach (['admin/view-pages/vehicle-details.js', 'view-pages/provider/vehicle-details.js'] as $file) {
            $js = file_get_contents(base_path('Modules/Rental/public/assets/js/'.$file));

            $this->assertStringContainsString('sync1.trigger("to.owl.carousel", [itemIndex', $js, $file);
            $this->assertStringNotContainsString('owl_slider.to(number', $js, $file.': the strip must not drive the main image');
            $this->assertStringContainsString('owl_thumbnail.maximum()', $js, $file.': the strip must not scroll past its last position');
        }
    }

    // Row 45 (QA): an end date before its start is reported and matches no trip; it must not list every trip.
    public function test_inverted_booking_range_is_reported_and_lists_no_trip(): void
    {
        $filters = TripListFilter::fromRequest(Request::create('/', 'GET', ['from_date' => '2026-10-30', 'to_date' => '2026-10-01']));

        $this->assertSame('2026-10-30', $filters['from_date']);
        $this->assertSame('2026-10-01', $filters['to_date']);
        $this->assertSame(['Booking end date must be on or after the start date'], $filters['errors']);

        $response = $this->asAdmin()->get(route('admin.rental.trip.list', ['status' => 'all', 'from_date' => '2026-10-30', 'to_date' => '2026-10-01']))->assertOk();
        $this->assertCount(0, $response->viewData('trips')->items());
        $this->assertSame(0, $response->viewData('total'));
        $this->assertNotEmpty(session('toastr::messages'));
    }

    // Row 45 (QA): All Trips opens newest booking first; a sort the admin picks replaces it.
    public function test_admin_trip_list_default_order_is_newest_booking_first(): void
    {
        $user = DB::table('users')->insertGetId([
            'f_name' => 'Order', 'l_name' => 'Check', 'phone' => '+88017'.random_int(10000000, 99999999),
            'email' => 'order-'.Str::random(6).'@example.com', 'password' => bcrypt('secret'), 'created_at' => now(), 'updated_at' => now(),
        ]);
        $make = function (string $created) use ($user) {
            // The newest booking has the earliest pickup, so the two orders disagree.
            $pickup = $created === '2026-11-03 10:00:00' ? '2027-01-01 10:00:00' : '2027-06-01 10:00:00';
            $id = DB::table('trips')->insertGetId([
                'provider_id' => $this->storeId, 'zone_id' => $this->zoneId, 'module_id' => $this->moduleId,
                'user_id' => $user, 'is_guest' => 0, 'trip_amount' => 10, 'tax_amount' => 0, 'trip_status' => 'pending',
                'payment_status' => 'unpaid', 'payment_method' => 'cash_payment', 'trip_type' => 'hourly', 'driven_by' => 'driver',
                'quantity' => 1, 'estimated_hours' => 2, 'scheduled' => 1, 'created_at' => $created, 'updated_at' => $created,
                'schedule_at' => $pickup, 'estimated_trip_end_time' => $pickup,
                'user_info' => json_encode(['contact_person_name' => 'Order', 'contact_person_number' => '1', 'contact_person_email' => 's@x.y']),
                'pickup_location' => json_encode(['location_name' => 'Garage', 'lat' => (string) $this->lat, 'lng' => (string) $this->lng]),
            ]);
            DB::table('trip_details')->insert([
                'trip_id' => $id, 'vehicle_id' => $this->vehicleId, 'quantity' => 1, 'price' => 10, 'calculated_price' => 10, 'original_price' => 10,
                'rental_type' => 'hourly', 'driven_by' => 'driver', 'tax_status' => 'excluded', 'tax_percentage' => 0,
                'vehicle_details' => json_encode(['name' => 'Test sedan', 'hourly_price' => 10]), 'created_at' => $created, 'updated_at' => $created,
            ]);

            return $id;
        };
        $oldBooking = $make('2026-11-01 10:00:00');
        $newBooking = $make('2026-11-03 10:00:00');
        $middle = $make('2026-11-02 10:00:00');

        $ids = fn (array $query) => collect($this->asAdmin()->get(route('admin.rental.trip.list', $query + ['status' => 'all', 'provider_ids' => [$this->storeId]]))->assertOk()->viewData('trips')->items())
            ->pluck('id')->intersect([$oldBooking, $newBooking, $middle])->values()->all();

        $this->assertSame([$newBooking, $middle, $oldBooking], $ids([]));
        $this->assertSame([$oldBooking, $middle, $newBooking], $ids(['sort' => 'created_at', 'direction' => 'asc']));
        $this->assertSame([$newBooking, $oldBooking, $middle], $ids(['sort' => 'schedule_at', 'direction' => 'asc']));
    }

    // Row 47 (QA): self + a distance type lists no trip (it used to be dropped and list every self trip).
    public function test_self_driven_with_a_distance_trip_type_lists_no_trip(): void
    {
        $self = $this->mkSelfAndDriverTrips();

        foreach (['one_way', 'round_way'] as $type) {
            $filters = TripListFilter::fromRequest(Request::create('/', 'GET', ['driven_by' => 'self', 'trip_type' => $type]));
            $this->assertSame($type, $filters['trip_type'], $type);
            $this->assertSame('self', $filters['driven_by'], $type);

            $response = $this->asAdmin()->get(route('admin.rental.trip.list', ['status' => 'all', 'driven_by' => 'self', 'trip_type' => $type, 'provider_ids' => [$this->storeId]]))->assertOk();
            $this->assertCount(0, $response->viewData('trips')->items(), $type);
        }

        // Self alone still lists the self trip, and the form still greys the distance types out.
        $html = $this->asAdmin()->get(route('admin.rental.trip.list', ['status' => 'all', 'driven_by' => 'self', 'provider_ids' => [$this->storeId]]))->assertOk();
        $this->assertContains($self, collect($html->viewData('trips')->items())->pluck('id')->all());
        $xp = $this->xpath($html->getContent());
        foreach (['one_way' => true, 'round_way' => true, 'hourly' => false] as $value => $disabled) {
            $option = $xp->query('//select[@id="trip_list_trip_type"]/option[@value="'.$value.'"]');
            $this->assertSame(1, $option->length, $value);
            $this->assertSame($disabled, $option->item(0)->hasAttribute('disabled'), $value.($disabled ? ' must be disabled' : ' must stay enabled'));
        }
    }

    /** One self-driven hourly trip and one driver-driven round-way trip on the fixture store; returns the self trip id. */
    private function mkSelfAndDriverTrips(): int
    {
        $user = DB::table('users')->insertGetId([
            'f_name' => 'Self', 'l_name' => 'Check', 'phone' => '+88017'.random_int(10000000, 99999999),
            'email' => 'self-'.Str::random(6).'@example.com', 'password' => bcrypt('secret'), 'created_at' => now(), 'updated_at' => now(),
        ]);
        $ids = [];
        foreach ([['self', 'hourly'], ['driver', 'round_way']] as [$flow, $type]) {
            $start = now()->addDay()->setTime(10, 0);
            $id = DB::table('trips')->insertGetId([
                'provider_id' => $this->storeId, 'zone_id' => $this->zoneId, 'module_id' => $this->moduleId,
                'user_id' => $user, 'is_guest' => 0, 'trip_amount' => 10, 'tax_amount' => 0, 'trip_status' => 'pending',
                'payment_status' => 'unpaid', 'payment_method' => 'cash_payment', 'trip_type' => $type, 'driven_by' => $flow,
                'quantity' => 1, 'estimated_hours' => 2, 'schedule_at' => $start, 'estimated_trip_end_time' => $start->copy()->addHours(2),
                'created_at' => now(), 'updated_at' => now(),
                'user_info' => json_encode(['contact_person_name' => 'Self', 'contact_person_number' => '1', 'contact_person_email' => 's@x.y']),
                'pickup_location' => json_encode(['location_name' => 'Garage', 'lat' => (string) $this->lat, 'lng' => (string) $this->lng]),
            ]);
            DB::table('trip_details')->insert([
                'trip_id' => $id, 'vehicle_id' => $this->vehicleId, 'quantity' => 1, 'price' => 10, 'calculated_price' => 10, 'original_price' => 10,
                'rental_type' => $type, 'driven_by' => $flow, 'tax_status' => 'excluded', 'tax_percentage' => 0,
                'vehicle_details' => json_encode(['name' => 'Test sedan', 'hourly_price' => 10]), 'created_at' => now(), 'updated_at' => now(),
            ]);
            $ids[$flow] = $id;
        }

        return $ids['self'];
    }

    // pin
    public function test_admin_trip_setup_card_says_the_fare_is_paid_after_the_trip(): void
    {
        $user = DB::table('users')->insertGetId([
            'f_name' => 'Setup', 'l_name' => 'Card', 'phone' => '+88017'.random_int(10000000, 99999999),
            'email' => 'setup-'.Str::random(6).'@example.com', 'password' => bcrypt('secret'), 'created_at' => now(), 'updated_at' => now(),
        ]);
        $start = now()->addDay()->setTime(10, 0);
        $tripId = DB::table('trips')->insertGetId([
            'provider_id' => $this->storeId, 'zone_id' => $this->zoneId, 'module_id' => $this->moduleId,
            'user_id' => $user, 'is_guest' => 0, 'trip_amount' => 100, 'tax_amount' => 0,
            'trip_status' => 'confirmed', 'payment_status' => 'unpaid', 'payment_method' => 'cash_payment',
            'trip_type' => 'hourly', 'driven_by' => 'driver', 'quantity' => 1, 'estimated_hours' => 2,
            'schedule_at' => $start, 'estimated_trip_end_time' => $start->copy()->addHours(2), 'created_at' => now(), 'updated_at' => now(),
            'user_info' => json_encode(['contact_person_name' => 'Setup', 'contact_person_number' => '1', 'contact_person_email' => 's@x.y']),
            'pickup_location' => json_encode(['location_name' => 'Garage', 'lat' => (string) $this->lat, 'lng' => (string) $this->lng]),
        ]);
        DB::table('trip_details')->insert([
            'trip_id' => $tripId, 'vehicle_id' => $this->vehicleId, 'quantity' => 1, 'price' => 100, 'calculated_price' => 100, 'original_price' => 100,
            'rental_type' => 'hourly', 'driven_by' => 'driver', 'tax_status' => 'excluded', 'tax_percentage' => 0,
            'vehicle_details' => json_encode(['name' => 'Test sedan', 'hourly_price' => 100]), 'created_at' => now(), 'updated_at' => now(),
        ]);

        $html = $this->asAdmin()->get(route('admin.rental.trip.details', $tripId))->assertOk()->getContent();
        $cards = $this->xpath($html)->query('//h5[normalize-space(.)="Trip setup"]/ancestor::div['.$this->hasClass('card').'][1]');
        $this->assertSame(1, $cards->length, 'the Trip setup card is missing');
        $this->assertStringContainsString('The customer pays the fare after the trip ends.', $cards->item(0)->textContent);
    }

    // ---- C1-F1 (regression): extra time charge with a kept self flow ------------------------------

    /** Platform self OFF, vehicle V self-driven with locked fares, extra time charge OFF on V. */
    private function keptSelfVehicleWithoutExtraTime(): void
    {
        $this->platformSelf(false);
        $this->seedSelfFlowOnVehicle();
        DB::table('vehicles')->where('id', $this->vehicleId)->update(['extra_time_charge_status' => 0]);
    }

    /** The admin turns extra time charge on and fills only the driver amount (the self field is locked / empty). */
    private function extraTimeOnDriverOnly(): array
    {
        return ['extra_time_charge_status' => 1, 'extra_time_charge_unit' => 'hour', 'driver_extra_time_charge' => 12, 'self_extra_time_charge' => ''];
    }

    private function assertExtraTimeSavedWithSelfKept(string $path): void
    {
        $vehicle = DB::table('vehicles')->where('id', $this->vehicleId)->first();
        $this->assertSame(1, (int) $vehicle->extra_time_charge_status, "$path: extra time charge is on");
        $this->assertEqualsWithDelta(12.0, (float) $vehicle->driver_extra_time_charge, 0.001, "$path: driver amount");
        $this->assertSame(1, (int) $vehicle->self_driven_status, "$path: the kept self switch");
    }

    public function test_admin_update_with_extra_time_on_and_a_kept_self_flow_saves(): void
    {
        $this->keptSelfVehicleWithoutExtraTime();

        $response = $this->asAdmin()->post(route('admin.rental.provider.vehicle.edit', $this->vehicleId), $this->drawnPayload($this->extraTimeOnDriverOnly()));

        $response->assertSessionHasNoErrors()->assertRedirect();
        $this->assertExtraTimeSavedWithSelfKept('admin');
    }

    public function test_vendor_panel_update_with_extra_time_on_and_a_kept_self_flow_saves(): void
    {
        $this->keptSelfVehicleWithoutExtraTime();

        $response = $this->asVendor()->post(route('vendor.vehicle.edit', $this->vehicleId), $this->drawnPayload($this->extraTimeOnDriverOnly(), false));

        $response->assertSessionHasNoErrors()->assertRedirect();
        $this->assertExtraTimeSavedWithSelfKept('vendor panel');
    }

    public function test_vendor_app_update_with_extra_time_on_and_a_kept_self_flow_saves(): void
    {
        $this->keptSelfVehicleWithoutExtraTime();

        $response = $this->postApiUpdate($this->apiPayload($this->extraTimeOnDriverOnly()));

        $response->assertSuccessful();
        $this->assertExtraTimeSavedWithSelfKept('vendor app');
    }

    // pin: a flow that IS offered still needs its extra time amount
    public function test_an_offered_flow_still_needs_its_extra_time_charge(): void
    {
        $this->platformSelf(true);
        $this->setStoreFlows($this->storeId, true, RentalTripTypes::SELF_TYPES);
        $this->seedSelfFlowOnVehicle();
        DB::table('vehicles')->where('id', $this->vehicleId)->update(['extra_time_charge_status' => 0]);

        $this->asAdmin()->post(route('admin.rental.provider.vehicle.edit', $this->vehicleId), $this->drawnPayload($this->extraTimeOnDriverOnly() + [
            'self_driven_status' => 1,
        ]))->assertSessionHasErrors();

        $this->assertStringContainsString('Enter the extra time charge for each rental option you offer', json_encode(session('errors')->getBags()));
        $this->assertSame(0, (int) DB::table('vehicles')->where('id', $this->vehicleId)->value('extra_time_charge_status'), 'nothing is saved');
    }
}
