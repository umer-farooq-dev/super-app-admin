<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Vendor;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Facades\Excel;
use Modules\Rental\Exports\VehicleExport;
use Modules\Rental\Exports\VehicleReviewExport;
use Modules\Rental\Support\RentalTripTypes;
use Modules\Rental\Support\VehicleFormInput;
use Tests\Concerns\BuildsRentalFixtures;
use Tests\TestCase;

/**
 * Round 3 QA fixes on vehicles: step 1 image / bag rules (DB-AP-028), list sort / per page / reset /
 * export (DB-AP-037), files kept for past trips on delete (DB-AP-038), review export (DB-AP-039)
 * and sortable review tables on admin and vendor Vehicle Details (DB-AP-041, DB-VP-009).
 */
class RentalVehicleRound3FixTest extends TestCase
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
            'f_name' => 'Rental', 'l_name' => 'Admin', 'email' => 'r3-admin-'.Str::random(6).'@example.com',
            'password' => bcrypt('secret'), 'role_id' => 1, 'is_logged_in' => 1, 'login_remember_token' => Str::random(20),
        ]);
        $this->vendor = Vendor::findOrFail(DB::table('stores')->where('id', $this->storeId)->value('vendor_id'));
        $this->vendor->forceFill(['login_remember_token' => Str::random(20), 'status' => 1])->save();
        if (DB::getSchemaBuilder()->hasColumn('vendors', 'approval_status')) {
            DB::table('vendors')->where('id', $this->vendor->id)->update(['approval_status' => 'approved']);
        }
        $this->categoryId = DB::table('vehicle_categories')->insertGetId(['name' => 'R3 Sedan '.Str::random(4), 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $this->brandId = DB::table('vehicle_brands')->insertGetId(['name' => 'R3 Toyota', 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('vehicles')->where('id', $this->vehicleId)->update(['model' => 'X1', 'type' => 'family', 'thumbnail' => 'thumb-live.png']);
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

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'name' => ['Round three sedan'], 'description' => ['Step one'], 'lang' => ['default'],
            'provider_id' => $this->storeId, 'brand_id' => $this->brandId, 'category_id' => $this->categoryId,
            'model' => 'X1', 'type' => 'family', 'seating_capacity' => 4, 'bag_capacity' => 2,
            'fuel_type' => 'octan', 'transmission_type' => 'automatic',
            'vehicle' => ['vin_number' => ['R3-'.Str::random(6)], 'license_plate_number' => ['R3-'.Str::random(4)]],
            'thumbnail' => UploadedFile::fake()->image('thumb.png', 400, 200),
            'driver_driven_status' => 1, 'self_driven_status' => 0,
            'prices' => ['driver' => ['hourly' => ['status' => 1, 'price' => 30]]],
        ], $overrides);
    }

    private function vehicle(array $values): int
    {
        return DB::table('vehicles')->insertGetId($values + [
            'provider_id' => $this->storeId, 'zone_id' => $this->zoneId, 'status' => 1, 'category_id' => $this->categoryId,
            'driver_driven_status' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function tripOnVehicle(int $vehicleId, string $status = 'completed', array $snapshot = []): int
    {
        $tripId = DB::table('trips')->insertGetId([
            'provider_id' => $this->storeId, 'zone_id' => $this->zoneId, 'module_id' => $this->moduleId,
            'trip_amount' => 100, 'trip_status' => $status, 'payment_status' => 'paid', 'payment_method' => 'cash_on_delivery',
            'trip_type' => 'hourly', 'driven_by' => 'driver', 'quantity' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('trip_details')->insert([
            'trip_id' => $tripId, 'vehicle_id' => $vehicleId, 'quantity' => 1, 'price' => 20, 'rental_type' => 'hourly',
            'vehicle_details' => $snapshot ? json_encode($snapshot) : null, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return $tripId;
    }

    private function review(string $firstName, int $rating, string $createdAt, ?string $reply = null): int
    {
        $userId = DB::table('users')->insertGetId([
            'f_name' => $firstName, 'l_name' => 'Tester', 'phone' => '+880'.random_int(100000000, 999999999),
            'email' => Str::lower($firstName).'-'.Str::random(6).'@example.com', 'password' => bcrypt('secret'),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $tripId = $this->tripOnVehicle($this->vehicleId);

        return DB::table('vehicle_reviews')->insertGetId([
            'provider_id' => $this->storeId, 'module_id' => $this->moduleId, 'user_id' => $userId,
            'trip_id' => $tripId, 'vehicle_id' => $this->vehicleId, 'rating' => $rating,
            'comment' => 'Comment by '.$firstName, 'status' => 1, 'review_id' => (string) $tripId,
            'reply' => $reply, 'replied_at' => $reply ? now() : null,
            'created_at' => $createdAt, 'updated_at' => $createdAt,
        ]);
    }

    private function inOrder(string $html, array $needles): bool
    {
        $positions = array_map(fn ($needle) => strpos($html, $needle), $needles);
        if (in_array(false, $positions, true)) {
            return false;
        }
        $sorted = $positions;
        sort($sorted);

        return $sorted === $positions;
    }

    // DB-AP-028 --------------------------------------------------------------------------------

    public function test_bag_capacity_is_a_required_positive_whole_number(): void
    {
        foreach (['', 0, -1, 2.5, 'abc'] as $bag) {
            $this->asAdmin()->post(route('admin.rental.provider.vehicle.create'), $this->payload(['bag_capacity' => $bag]))
                ->assertSessionHasErrors('bag_capacity');
        }
        foreach ([0, 2.5, 'abc'] as $seats) {
            $this->asAdmin()->post(route('admin.rental.provider.vehicle.create'), $this->payload(['seating_capacity' => $seats]))
                ->assertSessionHasErrors('seating_capacity');
        }
        $this->assertDatabaseMissing('vehicles', ['name' => 'Round three sedan']);

        $this->asAdmin()->post(route('admin.rental.provider.vehicle.create'), $this->payload(['bag_capacity' => 3]))
            ->assertSessionHasNoErrors();
        $this->assertSame(3, (int) DB::table('vehicles')->where('name', 'Round three sedan')->value('bag_capacity'));
    }

    public function test_images_follow_one_rule_formats_and_1_mb(): void
    {
        $tooBig = UploadedFile::fake()->create('big.jpg', 1536, 'image/jpeg');
        $svg = UploadedFile::fake()->create('logo.svg', 10, 'image/svg+xml');
        $pdf = UploadedFile::fake()->create('doc.pdf', 10, 'application/pdf');

        foreach ([$tooBig, $svg, $pdf] as $file) {
            $this->asAdmin()->post(route('admin.rental.provider.vehicle.create'), $this->payload(['thumbnail' => $file]))
                ->assertSessionHasErrors('thumbnail');
            $this->asAdmin()->post(route('admin.rental.provider.vehicle.create'), $this->payload(['images' => [$file]]))
                ->assertSessionHasErrors('images.0');
        }

        // Every format in IMAGE_FORMAT under 1 MB is accepted, gif and webp included.
        $this->asAdmin()->post(route('admin.rental.provider.vehicle.create'), $this->payload([
            'thumbnail' => UploadedFile::fake()->image('thumb.gif', 200, 200),
            'images' => [UploadedFile::fake()->image('one.webp', 400, 200), UploadedFile::fake()->image('two.jpeg', 400, 200)],
        ]))->assertSessionHasNoErrors();
        $images = json_decode(DB::table('vehicles')->where('name', 'Round three sedan')->value('images'), true);
        $this->assertCount(2, $images);
    }

    public function test_forms_show_the_same_image_rule_and_bag_asterisk(): void
    {
        $hint = strtoupper(IMAGE_FORMAT).', '.translate('messages.max').' '.VehicleFormInput::IMAGE_MAX_MB.' MB';
        $vehicle = $this->vehicleId;
        $pages = [
            ['admin', route('admin.rental.provider.vehicle.create')],
            ['admin', route('admin.rental.provider.vehicle.edit', $vehicle)],
            ['vendor', route('vendor.vehicle.create')],
            ['vendor', route('vendor.vehicle.edit', $vehicle)],
        ];

        foreach ($pages as [$who, $url]) {
            $client = $who === 'admin' ? $this->asAdmin() : $this->asVendor();
            $html = $client->get($url)->assertOk()->getContent();
            $this->assertStringContainsString('id="vehicle-image-rules"', $html, $url);
            $this->assertStringContainsString('data-formats="'.IMAGE_FORMAT_FOR_VALIDATION.'"', $html, $url);
            $this->assertStringContainsString('data-max-size="'.VehicleFormInput::IMAGE_MAX_MB.'"', $html, $url);
            $this->assertStringContainsString($hint, $html, $url);
            $this->assertStringNotContainsString('JPG, JPEG, PNG image, max', $html, $url);
            $this->assertMatchesRegularExpression('/name="images\[\]"[^>]*accept="'.preg_quote(IMAGE_EXTENSION, '/').'"/s', $html, $url);
            $this->assertMatchesRegularExpression('/name="bag_capacity"[^>]*min="1"[^>]*required/s', $html, $url);
            $this->assertStringContainsString('vehicle-image-rules.js', $html, $url);
        }
    }

    // DB-AP-037 --------------------------------------------------------------------------------

    public function test_vehicle_list_sorts_pages_and_resets(): void
    {
        $brandB = DB::table('vehicle_brands')->insertGetId(['name' => 'R3 BMW', 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $this->vehicle(['name' => 'R3 Alpha', 'brand_id' => $this->brandId, 'total_trip' => 5]);
        $this->vehicle(['name' => 'R3 Beta', 'brand_id' => $brandB, 'total_trip' => 1]);

        $base = route('admin.rental.provider.vehicle.list');
        $asc = $this->asAdmin()->get($base.'?category_id='.$this->categoryId.'&sort=brand&direction=asc')->assertOk()->getContent();
        $this->assertTrue($this->inOrder($asc, ['R3 Beta', 'R3 Alpha']), 'BMW before Toyota');
        $desc = $this->asAdmin()->get($base.'?category_id='.$this->categoryId.'&sort=total_trip&direction=desc')->assertOk()->getContent();
        $this->assertTrue($this->inOrder($desc, ['R3 Alpha', 'R3 Beta']));
        // Unknown sort keys fall back to newest first instead of reaching orderBy.
        $this->asAdmin()->get($base.'?sort=id;drop&direction=up')->assertOk();

        // Sort links keep the filter; filter / search forms keep the sort; Reset goes back to the bare list.
        $this->assertStringContainsString('sort=name', $asc);
        $this->assertStringContainsString('name="sort" value="brand"', $asc);
        $this->assertStringContainsString('href="'.$base.'" id="reset_btn"', $asc);
        $this->assertStringContainsString('name="per_page"', $asc);

        $page = $this->asAdmin()->get($base.'?per_page=20')->assertOk();
        $this->assertSame(20, $page->viewData('vehicles')->perPage());
        $this->assertSame(config('default_pagination'), $this->asAdmin()->get($base.'?per_page=7')->viewData('vehicles')->perPage());
    }

    public function test_vehicle_export_has_the_list_columns_filters_and_order(): void
    {
        $brandB = DB::table('vehicle_brands')->insertGetId(['name' => 'R3 BMW', 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $this->vehicle(['name' => 'R3 Alpha', 'brand_id' => $this->brandId, 'model' => 'A1']);
        $this->vehicle(['name' => 'R3 Beta', 'brand_id' => $brandB]);
        $this->vehicle(['name' => 'R3 Other category', 'brand_id' => $brandB, 'category_id' => null]);

        Excel::fake();
        $this->asAdmin()->get(route('admin.rental.provider.vehicle.export', ['type' => 'excel', 'category_id' => $this->categoryId, 'sort' => 'brand', 'direction' => 'desc']))->assertOk();

        Excel::assertDownloaded('Vehicles.xlsx', function (VehicleExport $export) {
            $html = $export->view()->render();
            $this->assertTrue($this->inOrder($html, ['R3 Alpha (A1)', 'R3 Beta']), 'Toyota before BMW, descending');
            $this->assertStringNotContainsString('R3 Other category', $html);
            $this->assertStringNotContainsString(translate('Vehicle ID'), $html);
            $this->assertTrue($this->inOrder($html, array_map(fn ($title) => '<th>'.$title.'</th>', [translate('SL'), translate('Vehicle information'),
                translate('messages.Vendor info'), translate('messages.Category'), translate('messages.Brand'), translate('Total trip'),
                translate('Trip fare'), translate('New tag'), translate('messages.Status')])));

            return true;
        });
    }

    // DB-AP-038 --------------------------------------------------------------------------------

    public function test_delete_keeps_images_a_past_trip_still_shows(): void
    {
        Storage::disk('public')->put('vehicle/trip-thumb.png', 'x');
        Storage::disk('public')->put('vehicle/new-gallery.png', 'x');
        Storage::disk('public')->put('vehicle/old-gallery.png', 'x');
        Storage::disk('public')->put('vehicle/doc.pdf', 'x');
        $vehicleId = $this->vehicle([
            'name' => 'R3 Booked', 'thumbnail' => 'trip-thumb.png',
            'images' => json_encode([['img' => 'old-gallery.png', 'storage' => 'public'], ['img' => 'new-gallery.png', 'storage' => 'public']]),
            'documents' => json_encode([['img' => 'doc.pdf', 'storage' => 'public']]),
        ]);
        // The trip was booked when the gallery had only old-gallery.png.
        $this->tripOnVehicle($vehicleId, 'completed', [
            'id' => $vehicleId, 'name' => 'R3 Booked', 'thumbnail' => 'trip-thumb.png',
            'images' => json_encode([['img' => 'old-gallery.png', 'storage' => 'public']]),
        ]);

        $this->asAdmin()->delete(route('admin.rental.provider.vehicle.delete', $vehicleId))->assertRedirect();

        $this->assertDatabaseMissing('vehicles', ['id' => $vehicleId]);
        $this->assertDatabaseMissing('vehicle_identities', ['vehicle_id' => $vehicleId]);
        Storage::disk('public')->assertExists(['vehicle/trip-thumb.png', 'vehicle/old-gallery.png']);
        Storage::disk('public')->assertMissing(['vehicle/new-gallery.png', 'vehicle/doc.pdf']);
        $this->assertStringEndsWith('vehicle/trip-thumb.png', \Modules\Rental\Services\Vehicle\VehicleService::snapshotThumbnailUrl(
            DB::table('trip_details')->where('vehicle_id', $vehicleId)->value('vehicle_details')
        ));
    }

    public function test_vendor_delete_without_trips_removes_every_file_and_edit_keeps_a_booked_thumbnail(): void
    {
        Storage::disk('public')->put('vehicle/lonely.png', 'x');
        $lonely = $this->vehicle(['name' => 'R3 Lonely', 'thumbnail' => 'lonely.png', 'images' => '[]']);
        $this->asVendor()->delete(route('vendor.vehicle.delete', $lonely))->assertRedirect();
        Storage::disk('public')->assertMissing('vehicle/lonely.png');

        // Replacing a thumbnail a trip shows keeps the old file.
        Storage::disk('public')->put('vehicle/thumb-live.png', 'x');
        $this->tripOnVehicle($this->vehicleId, 'completed', ['id' => $this->vehicleId, 'thumbnail' => 'thumb-live.png']);
        DB::table('vehicles')->where('id', $this->vehicleId)->update(['brand_id' => $this->brandId, 'category_id' => $this->categoryId, 'seating_capacity' => 4]);
        $identities = DB::table('vehicle_identities')->where('vehicle_id', $this->vehicleId)->get();
        $this->asAdmin()->post(route('admin.rental.provider.vehicle.edit', $this->vehicleId), $this->payload([
            'name' => ['Test sedan'],
            'vehicle' => ['vin_number' => $identities->pluck('vin_number')->all(), 'license_plate_number' => $identities->pluck('license_plate_number')->all()],
            'thumbnail' => UploadedFile::fake()->image('fresh.png', 400, 200),
        ]))->assertSessionHasNoErrors();
        Storage::disk('public')->assertExists('vehicle/thumb-live.png');
        $this->assertNotSame('thumb-live.png', DB::table('vehicles')->where('id', $this->vehicleId)->value('thumbnail'));
    }

    // DB-AP-039 --------------------------------------------------------------------------------

    public function test_review_export_matches_the_details_table_and_never_falls_back_to_all_reviews(): void
    {
        $this->review('Zed', 2, '2026-01-01 10:00:00');
        $this->review('Amy', 5, '2026-02-01 10:00:00', 'Thanks!');
        $empty = $this->vehicle(['name' => 'R3 No reviews']);

        Excel::fake();
        $this->asAdmin()->get(route('admin.rental.provider.vehicle.review.export', ['vehicle_id' => $empty, 'type' => 'excel']))->assertOk();
        Excel::assertDownloaded('Vehicle-reviews.xlsx', function (VehicleReviewExport $export) {
            $this->assertCount(0, $export->view()->getData()['data']['data']);

            return true;
        });

        Excel::fake();
        $this->asAdmin()->get(route('admin.rental.provider.vehicle.review.export', ['vehicle_id' => $this->vehicleId, 'type' => 'csv', 'sort' => 'rating', 'direction' => 'asc']))->assertOk();
        Excel::assertDownloaded('Vehicle-reviews.csv', function (VehicleReviewExport $export) {
            $html = $export->view()->render();
            $this->assertSame(VehicleReviewExport::ADMIN_VEHICLE, $export->view()->getData()['data']['columns']);
            $this->assertTrue($this->inOrder($html, array_map(fn ($title) => '<th>'.$title.'</th>', [translate('Review ID'), translate('messages.Customer'),
                translate('messages.review'), translate('messages.Date'), translate('Provider reply'), translate('messages.Status')])));
            $this->assertTrue($this->inOrder($html, ['Zed Tester', 'Amy Tester']), 'rating ascending, as the table');
            $this->assertStringContainsString('Thanks!', $html);
            $this->assertStringContainsString(translate('Not replied yet'), $html);

            return true;
        });

        // The vendor's export is limited the same way.
        Excel::fake();
        $this->asVendor()->get(route('vendor.vehicle.review.export', ['vehicle_id' => $empty, 'type' => 'excel']))->assertOk();
        Excel::assertDownloaded('Vehicle-reviews.xlsx', function (VehicleReviewExport $export) {
            $this->assertCount(0, $export->view()->getData()['data']['data']);
            $this->assertSame(VehicleReviewExport::VENDOR_VEHICLE, $export->view()->getData()['data']['columns']);

            return true;
        });
    }

    // DB-AP-041 / DB-VP-009 --------------------------------------------------------------------

    public function test_details_review_tables_sort_every_column(): void
    {
        $this->review('Zed', 2, '2026-01-01 10:00:00');
        $this->review('Amy', 5, '2026-02-01 10:00:00', 'Thanks!');

        $admin = route('admin.rental.provider.vehicle.details', $this->vehicleId);
        $vendor = route('vendor.vehicle.details', $this->vehicleId);

        $html = $this->asAdmin()->get($admin)->assertOk()->getContent();
        foreach (['review_id', 'customer', 'rating', 'date', 'reply', 'status'] as $column) {
            $this->assertStringContainsString('sort='.$column, $html);
        }
        $this->assertStringContainsString(translate('Not replied yet'), $html);
        $this->assertTrue($this->inOrder($this->asAdmin()->get($admin.'?sort=customer&direction=asc')->getContent(), ['Amy Tester', 'Zed Tester']));
        $this->assertTrue($this->inOrder($this->asAdmin()->get($admin.'?sort=customer&direction=desc')->getContent(), ['Zed Tester', 'Amy Tester']));
        $this->assertTrue($this->inOrder($this->asAdmin()->get($admin.'?sort=rating&direction=desc')->getContent(), ['Comment by Amy', 'Comment by Zed']));
        $this->assertStringContainsString('sort=rating', $this->asAdmin()->get($admin.'?sort=rating&direction=desc')->getContent());

        $html = $this->asVendor()->get($vendor)->assertOk()->getContent();
        foreach (['review_id', 'vehicle', 'customer', 'rating', 'date', 'reply'] as $column) {
            $this->assertStringContainsString('sort='.$column, $html);
        }
        $this->assertTrue($this->inOrder($this->asVendor()->get($vendor.'?sort=date&direction=asc')->getContent(), ['Comment by Zed', 'Comment by Amy']));
        $this->assertTrue($this->inOrder($this->asVendor()->get($vendor.'?sort=reply&direction=desc')->getContent(), ['Comment by Amy', 'Comment by Zed']));
    }

    public function test_other_vehicle_pages_still_render(): void
    {
        $this->review('Amy', 5, '2026-02-01 10:00:00');

        $this->asAdmin()->get(route('admin.rental.provider.vehicle.reviews', ['search' => 'Amy', 'sort' => 'rating']))->assertOk()->assertSee('Comment by Amy');
        $this->asAdmin()->get(route('admin.rental.provider.details', ['id' => $this->storeId, 'tab' => 'vehicle']))->assertOk();
        $this->asVendor()->get(route('vendor.vehicle.list', ['sort' => 'name', 'direction' => 'desc']))->assertOk();

        Excel::fake();
        $this->asAdmin()->get(route('admin.rental.provider.vehicle.review.export', ['type' => 'excel', 'search' => 'Amy']))->assertOk();
        Excel::assertDownloaded('Vehicle-reviews.xlsx', function (VehicleReviewExport $export) {
            $this->assertSame(VehicleReviewExport::ADMIN_LIST, $export->view()->getData()['data']['columns']);
            $this->assertStringContainsString('Comment by Amy', $export->view()->render());

            return true;
        });
    }
}
