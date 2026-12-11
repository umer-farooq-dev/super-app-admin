<?php

namespace Tests\Feature;

use App\Models\PharmacyStoreItem;
use App\Models\Store;
use App\Support\Vendor\StoreContext;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class VendorPharmacyLowStockSettingTest extends TestCase
{
    use DatabaseTransactions;

    private Store $store;

    private PharmacyStoreItem $storeItem;

    protected function setUp(): void
    {
        parent::setUp();

        $this->store = Store::withoutGlobalScopes()
            ->with(['vendor', 'module'])
            ->whereHas('module', fn ($query) => $query->where('module_type', 'pharmacy'))
            ->whereHas('pharmacyStoreItems.item', fn ($query) => $query->where('is_approved', 1))
            ->whereHas('vendor')
            ->first() ?? $this->markTestSkipped('dataset needs a pharmacy store with an approved listed medicine');

        $this->store->forceFill([
            'store_business_model' => 'commission',
            'approval_status' => Store::APPROVAL_APPROVED,
            'status' => 1,
        ])->save();

        $this->store->vendor->forceFill([
            'approval_status' => 'approved',
            'status' => 1,
        ])->save();

        $this->storeItem = PharmacyStoreItem::where('store_id', $this->store->id)
            ->whereHas('item', fn ($query) => $query->where('is_approved', 1))
            ->firstOrFail();
        $this->storeItem->update(['stock' => 10]);
    }

    public function test_stock_setup_is_aligned_and_marks_low_stock_in_the_pharmacy_item_list(): void
    {
        $this->vendor()->get(route('vendor.business-settings.store-setup'))
            ->assertOk()
            ->assertSee('row g-3 align-items-end', false);

        $this->vendor()->post(route('vendor.business-settings.update-stock-setup', $this->store), [
            'minimum_stock_for_warning' => 10,
            'show_low_stock_count' => 1,
        ])->assertRedirect();

        $this->assertDatabaseHas('store_configs', [
            'store_id' => $this->store->id,
            'minimum_stock_for_warning' => 10,
            'show_low_stock_count' => 1,
        ]);

        $this->vendor()->get(route('vendor.item.list'))
            ->assertOk()
            ->assertSee('data-low-stock-indicator="true" data-item-id="'.$this->storeItem->item_id.'"', false);
    }

    public function test_disabling_low_stock_count_removes_the_item_list_indicator(): void
    {
        $this->vendor()->post(route('vendor.business-settings.update-stock-setup', $this->store), [
            'minimum_stock_for_warning' => 10,
        ])->assertRedirect();

        $this->assertDatabaseHas('store_configs', [
            'store_id' => $this->store->id,
            'minimum_stock_for_warning' => 10,
            'show_low_stock_count' => 0,
        ]);

        $this->vendor()->get(route('vendor.item.list'))
            ->assertOk()
            ->assertDontSee('data-low-stock-indicator="true" data-item-id="'.$this->storeItem->item_id.'"', false);
    }

    private function vendor(): self
    {
        return $this->actingAs($this->store->vendor, 'vendor')->withSession([
            'login_remember_token' => $this->store->vendor->login_remember_token,
            StoreContext::SESSION_KEY => $this->store->id,
        ]);
    }
}
