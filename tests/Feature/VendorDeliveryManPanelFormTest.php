<?php

namespace Tests\Feature;

use App\Models\DeliveryMan;
use App\Models\Store;
use App\Models\Vendor;
use App\Services\DeliveryMan\DeliveryManService;
use App\Support\Vendor\StoreContext;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * The vendor panel's delivery-man pages, on the Business level: the add / edit form
 * (vendor-views/delivery-man/form.blade.php) and the list's export. The edit form keeps the
 * stored identity images and removes them one by one (`delete_identity_image[]`), like the
 * serviceman form it mirrors.
 */
class VendorDeliveryManPanelFormTest extends TestCase
{
    use DatabaseTransactions;

    private Vendor $vendor;

    private Store $store;

    protected function setUp(): void
    {
        parent::setUp();

        $store = Store::withoutGlobalScopes()->approved()->runsOwnDelivery()
            ->whereNotNull('zone_id')
            ->whereHas('vendor', fn ($vendor) => $vendor->where('status', 1))
            ->orderBy('id')->first();

        if (! $store) {
            $this->markTestSkipped('dataset needs an approved self-delivery store of an active vendor');
        }

        Storage::fake('public');
        $this->store = $store;
        $this->vendor = Vendor::findOrFail($store->vendor_id);
        $this->vendor->forceFill(['login_remember_token' => Str::random(40)])->saveQuietly();
    }

    public function test_the_add_and_edit_pages_render(): void
    {
        $this->asVendor()->get(route('vendor.delivery-man.add'))->assertOk()
            ->assertSee('name="zone_id"', false)
            ->assertSee('id="deliveryman-form"', false);

        $courier = $this->courier();

        $this->asVendor()->get(route('vendor.delivery-man.edit', $courier->id))->assertOk()
            ->assertSee($courier->email);
    }

    public function test_the_panel_adds_a_courier(): void
    {
        $email = 'panel-dm-'.Str::random(8).'@example.test';

        $this->asVendor()->post(route('vendor.delivery-man.store'), [
            'f_name' => 'Panel', 'l_name' => 'Courier', 'email' => $email,
            'phone' => '+8801'.random_int(100000000, 999999999),
            'identity_type' => 'nid', 'identity_number' => 'ID-'.Str::random(6),
            'password' => 'Secret#12345', 'confirmPassword' => 'Secret#12345',
            'zone_id' => $this->store->zone_id,
            'image' => UploadedFile::fake()->image('dm.png'),
            'identity_image' => [UploadedFile::fake()->image('id.png')],
        ])->assertOk()->assertJsonPath('redirect', route('vendor.delivery-man.list'));

        $row = DeliveryMan::withoutGlobalScopes()->where('email', $email)->firstOrFail();
        $this->assertSame((int) $this->vendor->id, (int) $row->vendor_id);
        $this->assertSame((int) $this->store->zone_id, (int) $row->zone_id);
        $this->assertCount(1, json_decode($row->identity_image, true));
    }

    public function test_editing_removes_only_the_chosen_identity_image_and_keeps_the_rest(): void
    {
        $courier = $this->courier();
        $courier->forceFill(['identity_image' => json_encode([
            ['img' => 'keep.png', 'storage' => 'public'],
            ['img' => 'drop.png', 'storage' => 'public'],
        ])])->saveQuietly();

        $this->asVendor()->post(route('vendor.delivery-man.update', $courier->id), [
            'f_name' => 'Edited', 'email' => $courier->email, 'phone' => $courier->phone,
            'identity_type' => 'nid', 'identity_number' => 'ID-'.Str::random(6),
            'zone_id' => $this->store->zone_id,
            'delete_identity_image' => ['drop.png'],
            'identity_image' => [UploadedFile::fake()->image('new.png')],
        ])->assertOk()->assertJsonPath('redirect', route('vendor.delivery-man.list'));

        $images = array_column(json_decode($courier->fresh()->identity_image, true), 'img');
        $this->assertContains('keep.png', $images);
        $this->assertNotContains('drop.png', $images);
        $this->assertCount(2, $images, 'the kept image plus the new upload');
    }

    /** The vendor app sends no delete list and still replaces the whole set, as before. */
    public function test_an_update_without_a_delete_list_still_replaces_the_set(): void
    {
        $courier = $this->courier();
        $courier->forceFill(['identity_image' => json_encode([['img' => 'old.png', 'storage' => 'public']])])->saveQuietly();

        app(DeliveryManService::class)->update($courier->id, [
            'f_name' => 'App', 'zone_id' => $this->store->zone_id,
            'identity_image' => [UploadedFile::fake()->image('fresh.png')],
        ], ['vendor_id' => $this->vendor->id]);

        $images = array_column(json_decode($courier->fresh()->identity_image, true), 'img');
        $this->assertNotContains('old.png', $images);
        $this->assertCount(1, $images);
    }

    /**
     * The list downloads as a sheet (Vendor-48), holding this vendor's couriers and nobody
     * else's -- the same scoping the list itself uses.
     */
    public function test_the_list_exports_only_this_vendors_couriers(): void
    {
        $courier = $this->courier();

        $foreign = DeliveryMan::whereNotNull('vendor_id')->where('vendor_id', '!=', $this->vendor->id)->first();

        $rows = app(DeliveryManService::class)->getPanelExportRows(['vendor_id' => $this->vendor->id]);

        $this->assertContains($courier->id, $rows->pluck('id')->all());

        if ($foreign) {
            $this->assertNotContains($foreign->id, $rows->pluck('id')->all());
        }

        foreach (['excel', 'csv'] as $type) {
            $this->asVendor()->get(route('vendor.delivery-man.export', ['type' => $type]))
                ->assertOk()
                ->assertDownload();
        }
    }

    /** The search box carries into the download, so the sheet matches what is on screen. */
    public function test_the_export_honours_the_list_search(): void
    {
        $courier = $this->courier();

        $rows = app(DeliveryManService::class)->getPanelExportRows([
            'vendor_id' => $this->vendor->id,
            'search' => $courier->email,
        ]);

        $this->assertSame([$courier->id], $rows->pluck('id')->all());
    }

    private function courier(): DeliveryMan
    {
        return app(DeliveryManService::class)->create([
            'f_name' => 'Probe', 'l_name' => 'Courier',
            'email' => 'panel-dm-'.Str::random(8).'@example.test',
            'phone' => '+8801'.random_int(100000000, 999999999),
            'identity_number' => 'ID-'.Str::random(6), 'identity_type' => 'nid',
            'password' => 'Secret#12345',
            'vendor_id' => $this->vendor->id,
            'zone_id' => $this->store->zone_id,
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
