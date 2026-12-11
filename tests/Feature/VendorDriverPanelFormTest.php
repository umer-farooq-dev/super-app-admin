<?php

namespace Tests\Feature;

use App\Models\Store;
use App\Models\Vendor;
use App\Support\Vendor\StoreContext;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Modules\Rental\Entities\VehicleDriver;
use Modules\Rental\Services\Vehicle\VehicleDriverService;
use Tests\TestCase;

/**
 * The vendor panel's add / edit driver page (rental::provider.driver.form), on the Business
 * level. It mirrors the serviceman form: it saves over AJAX, and the edit form keeps the stored
 * identity images and removes them one by one (`delete_identity_image[]`).
 */
class VendorDriverPanelFormTest extends TestCase
{
    use DatabaseTransactions;

    private Vendor $vendor;

    private Store $provider;

    protected function setUp(): void
    {
        parent::setUp();

        if (! addon_published_status('Rental')) {
            $this->markTestSkipped('the Rental addon is not published');
        }

        $provider = Store::withoutGlobalScopes()->approved()->withModuleType('rental')
            ->whereNotNull('zone_id')
            ->whereHas('vendor', fn ($vendor) => $vendor->where('status', 1))
            ->orderBy('id')->first();

        if (! $provider) {
            $this->markTestSkipped('dataset needs an approved Rental provider of an active vendor');
        }

        Storage::fake('public');
        $this->provider = $provider;
        $this->vendor = Vendor::findOrFail($provider->vendor_id);
        $this->vendor->forceFill(['login_remember_token' => Str::random(40)])->saveQuietly();
    }

    public function test_the_add_and_edit_pages_render(): void
    {
        $this->asVendor()->get(route('vendor.driver.create'))->assertOk()
            ->assertSee('name="zone_id"', false)
            ->assertSee('id="driver-form"', false);

        $driver = $this->driver();

        $this->asVendor()->get(route('vendor.driver.edit', $driver->id))->assertOk()
            ->assertSee($driver->email);
    }

    public function test_the_details_card_wraps_a_long_unbroken_driver_name(): void
    {
        $driver = $this->driver();
        $driver->forceFill([
            'first_name' => str_repeat('A', 255),
            'last_name' => str_repeat('B', 255),
        ])->saveQuietly();

        $this->asVendor()->get(route('vendor.driver.details', $driver->id))->assertOk()
            ->assertSee('driver-details-summary', false)
            ->assertSee('driver-details-summary__section', false)
            ->assertSee('driver-details-summary__name', false)
            ->assertSee('-webkit-line-clamp: 2', false)
            ->assertSee('title="'.str_repeat('A', 255).' '.str_repeat('B', 255).'"', false);
    }

    public function test_the_vendor_panel_rejects_driver_names_over_the_database_limit(): void
    {
        $this->asVendor()->postJson(route('vendor.driver.create'), [
            'first_name' => str_repeat('A', 256),
            'last_name' => 'Driver',
            'email' => 'long-driver-'.Str::random(8).'@example.test',
            'phone' => '+8801'.random_int(100000000, 999999999),
            'identity_type' => 'nid',
            'identity_number' => 'ID-'.Str::random(6),
            'zone_id' => $this->provider->zone_id,
            'image' => UploadedFile::fake()->image('driver.png'),
        ])->assertUnprocessable()->assertJsonValidationErrors('first_name');

        $driver = $this->driver();
        $this->asVendor()->postJson(route('vendor.driver.edit', $driver->id), [
            'first_name' => 'Panel',
            'last_name' => str_repeat('B', 256),
            'email' => $driver->email,
            'phone' => $driver->phone,
            'identity_type' => 'nid',
            'identity_number' => $driver->identity_number,
            'zone_id' => $this->provider->zone_id,
        ])->assertUnprocessable()->assertJsonValidationErrors('last_name');
    }

    /** The list read `completed_trips_count`, a name the service never loads, so it printed nothing. */
    public function test_the_list_shows_each_drivers_completed_and_canceled_trips(): void
    {
        $driver = VehicleDriver::whereNotNull('vendor_id')->has('completedTrips')
            ->withCount(['trips', 'completedTrips', 'canceledTrips'])->first();

        if (! $driver) {
            $this->markTestSkipped('dataset needs a driver with a completed trip');
        }

        $vendor = Vendor::findOrFail($driver->vendor_id);
        $vendor->forceFill(['login_remember_token' => Str::random(40)])->saveQuietly();

        $html = $this->actingAs($vendor, 'vendor')
            ->withSession(['login_remember_token' => $vendor->login_remember_token, StoreContext::SESSION_KEY => StoreContext::BUSINESS])
            ->get(route('vendor.driver.list', ['search' => $driver->first_name]))->assertOk()->getContent();

        $body = substr($html, strpos($html, '<tbody'));
        $row = substr($body, strpos($body, (string) $driver->first_name));
        preg_match_all('/<td[^>]*>\s*(\d+)\s*<\/td>/', substr($row, 0, strpos($row, '</tr>')), $cells);

        $this->assertSame(
            [(string) $driver->trips_count, (string) $driver->completed_trips_count, (string) $driver->canceled_trips_count],
            array_slice($cells[1], 0, 3)
        );
    }

    public function test_the_panel_adds_a_driver(): void
    {
        $email = 'panel-driver-'.Str::random(8).'@example.test';

        $this->asVendor()->post(route('vendor.driver.create'), [
            'first_name' => 'Panel', 'last_name' => 'Driver', 'email' => $email,
            'phone' => '+8801'.random_int(100000000, 999999999),
            'identity_type' => 'nid', 'identity_number' => 'ID-'.Str::random(6),
            'zone_id' => $this->provider->zone_id,
            'image' => UploadedFile::fake()->image('driver.png'),
            'identity_image' => [UploadedFile::fake()->image('id.png')],
        ])->assertOk()->assertJsonPath('redirect', route('vendor.driver.list'));

        $row = VehicleDriver::where('email', $email)->firstOrFail();
        $this->assertSame((int) $this->vendor->id, (int) $row->vendor_id);
        $this->assertSame((int) $this->provider->zone_id, (int) $row->zone_id);
    }

    public function test_a_missing_zone_is_a_validation_error(): void
    {
        $this->asVendor()->postJson(route('vendor.driver.create'), [
            'first_name' => 'No', 'last_name' => 'Zone', 'email' => 'nz-'.Str::random(8).'@example.test',
            'phone' => '+8801'.random_int(100000000, 999999999),
            'identity_type' => 'nid', 'identity_number' => 'ID-'.Str::random(6),
        ])->assertStatus(422)->assertJsonValidationErrors('zone_id');
    }

    public function test_a_new_driver_needs_a_photo(): void
    {
        $this->asVendor()->postJson(route('vendor.driver.create'), [
            'first_name' => 'No', 'last_name' => 'Photo', 'email' => 'np-'.Str::random(8).'@example.test',
            'phone' => '+8801'.random_int(100000000, 999999999),
            'identity_type' => 'nid', 'identity_number' => 'ID-'.Str::random(6),
            'zone_id' => $this->provider->zone_id,
        ])->assertStatus(422)->assertJsonValidationErrors('image');
    }

    public function test_editing_removes_only_the_chosen_identity_image_and_keeps_the_rest(): void
    {
        $driver = $this->driver();
        $driver->forceFill(['identity_image' => json_encode([
            ['img' => 'keep.png', 'storage' => 'public'],
            ['img' => 'drop.png', 'storage' => 'public'],
        ])])->saveQuietly();

        $this->asVendor()->post(route('vendor.driver.edit', $driver->id), [
            'first_name' => 'Edited', 'last_name' => 'Driver', 'email' => $driver->email, 'phone' => $driver->phone,
            'identity_type' => 'nid', 'identity_number' => 'ID-'.Str::random(6),
            'zone_id' => $this->provider->zone_id,
            'delete_identity_image' => ['drop.png'],
            'identity_image' => [UploadedFile::fake()->image('new.png')],
        ])->assertOk()->assertJsonPath('redirect', route('vendor.driver.list'));

        $images = array_column(json_decode($driver->fresh()->getRawOriginal('identity_image'), true), 'img');
        $this->assertContains('keep.png', $images);
        $this->assertNotContains('drop.png', $images);
        $this->assertCount(2, $images, 'the kept image plus the new upload');
    }

    /** The vendor app sends no delete list and still replaces the whole set, as before. */
    public function test_an_update_without_a_delete_list_still_replaces_the_set(): void
    {
        $driver = $this->driver();
        $driver->forceFill(['identity_image' => json_encode([['img' => 'old.png', 'storage' => 'public']])])->saveQuietly();

        app(VehicleDriverService::class)->update($driver->fresh(), [
            'first_name' => 'App', 'last_name' => 'Driver', 'email' => $driver->email, 'phone' => $driver->phone,
            'identity_type' => 'nid', 'identity_number' => 'ID-1', 'zone_id' => $this->provider->zone_id,
            'image_file' => null, 'identity_files' => [UploadedFile::fake()->image('fresh.png')],
        ]);

        $images = array_column(json_decode($driver->fresh()->getRawOriginal('identity_image'), true), 'img');
        $this->assertNotContains('old.png', $images);
        $this->assertCount(1, $images);
    }

    private function driver(): VehicleDriver
    {
        return app(VehicleDriverService::class)->create([
            'vendor_id' => $this->vendor->id,
            'zone_id' => $this->provider->zone_id,
            'first_name' => 'Probe', 'last_name' => 'Driver',
            'email' => 'panel-driver-'.Str::random(8).'@example.test',
            'phone' => '+8801'.random_int(100000000, 999999999),
            'identity_type' => 'nid', 'identity_number' => 'ID-'.Str::random(6),
            'image_file' => null, 'identity_files' => [],
        ]);
    }

    private function asVendor(): static
    {
        return $this->actingAs($this->vendor, 'vendor')->withSession([
            'login_remember_token' => $this->vendor->login_remember_token,
            StoreContext::SESSION_KEY => StoreContext::BUSINESS,
        ]);
    }
}
