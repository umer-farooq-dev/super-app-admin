<?php

namespace Tests\Feature;

use App\Models\Store;
use App\Models\Vendor;
use App\Services\System\BusinessSettingService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * Two of the admin's per-store switches left their feature on show in the vendor panel:
 * with Item Setup off the vendor still saw "Add new" and the add buttons, and only learned on
 * submit that it was refused; with Prescription order off the Prescription Requests menu stayed.
 * Both are now hidden, and their pages refuse a bookmark. Runs inside a transaction.
 */
class VendorAdminDisabledFeaturesTest extends TestCase
{
    use DatabaseTransactions;

    private Store $store;

    private Vendor $vendor;

    protected function setUp(): void
    {
        parent::setUp();

        $store = Store::withoutGlobalScopes()->whereHas('module', fn ($module) => $module->where('module_type', 'pharmacy'))
            ->where('status', 1)->whereHas('vendor')->first();

        if (! $store) {
            $this->markTestSkipped('needs an active pharmacy store with a vendor');
        }

        $this->store = $store;
        $this->vendor = Vendor::find($store->vendor_id);
    }

    private function panel()
    {
        // A fresh vendor each time: the panel resolves its store through the vendor's loaded
        // `stores`, so a reused instance would keep serving the store as it was first read.
        $this->vendor = Vendor::find($this->vendor->id);

        return $this->actingAs($this->vendor, 'vendor')->withSession([
            'login_remember_token' => $this->vendor->login_remember_token,
            'vendor_store_id' => $this->store->id,
        ]);
    }

    private function switchStore(array $values): void
    {
        $this->store->forceFill($values)->saveQuietly();

        // One PHP process serves every request in a test; the panel's store is memoised per process.
        \App\Support\Vendor\StoreContext::forget();
    }

    public function test_item_setup_off_hides_every_add_item_entry_point(): void
    {
        $addNew = route('vendor.item.add-new');

        $this->switchStore(['item_section' => 1]);
        $this->assertStringContainsString('href="'.$addNew.'"', $this->panel()->get(route('vendor.item.list'))->assertStatus(200)->getContent());

        $this->switchStore(['item_section' => 0]);
        $this->assertStringNotContainsString('href="'.$addNew.'"', $this->panel()->get(route('vendor.item.list'))->assertStatus(200)->getContent());
        $this->assertStringNotContainsString('Add To My Store', $this->panel()->get(route('vendor.item.product_gallery'))->assertStatus(200)->getContent());
        $this->panel()->get($addNew)->assertRedirect(route('vendor.item.list'));
    }

    public function test_prescription_order_off_hides_the_prescription_requests(): void
    {
        $settings = app(BusinessSettingService::class);
        $original = $settings->value('prescription_order_status');
        $list = route('vendor.prescription-request.list');

        try {
            $settings->saveValue('prescription_order_status', 1);

            $this->switchStore(['prescription_order' => 1]);
            $this->assertStringContainsString('href="'.$list.'"', $this->panel()->get(route('vendor.item.list'))->getContent());
            $this->panel()->get($list)->assertStatus(200);

            $this->switchStore(['prescription_order' => 0]);
            $this->assertStringNotContainsString('href="'.$list.'"', $this->panel()->get(route('vendor.item.list'))->getContent());
            $this->panel()->get($list)->assertStatus(403);

            $this->switchStore(['prescription_order' => 1]);
            $settings->saveValue('prescription_order_status', 0);
            $this->panel()->get($list)->assertStatus(403);
        } finally {
            $settings->saveValue('prescription_order_status', $original);
        }
    }
}
