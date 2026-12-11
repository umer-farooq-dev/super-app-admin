<?php

namespace Tests\Feature;

use App\CentralLogics\Helpers;
use App\Models\Bundle;
use App\Models\BundleItem;
use App\Models\Item;
use App\Models\PharmacyStoreItem;
use App\Models\Store;
use App\Models\Vendor;
use App\Support\Promotion\BundleSettings;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * A pharmacy bundle's lines point at master catalog items (items.store_id NULL). StoreScope
 * filters items to the vendor's store on vendor-panel requests, so the line's item came back null
 * and the drawer lost the member's category (and its live image and price).
 */
class VendorBundlePharmacyItemTest extends TestCase
{
    use DatabaseTransactions;

    protected function tearDown(): void
    {
        Helpers::clearBusinessSettingsCache();
        parent::tearDown();
    }

    public function test_the_vendor_drawer_resolves_a_pharmacy_master_item(): void
    {
        $listing = PharmacyStoreItem::withoutGlobalScopes()
            ->where('status', 1)
            ->whereHas('store', fn ($q) => $q->withoutGlobalScopes()->whereNotNull('vendor_id')->where('status', 1))
            ->whereIn('item_id', Item::withoutGlobalScopes()->whereNull('store_id')->whereNotNull('category_id')->select('id'))
            ->first();

        if (! $listing) {
            $this->markTestSkipped('dataset has no active pharmacy store listing a master item with a category');
        }

        $store = Store::withoutGlobalScopes()->find($listing->store_id);
        $vendor = Vendor::find($store->vendor_id);
        $item = Item::withoutGlobalScopes()->find($listing->item_id);
        $category = DB::table('categories')->where('id', $item->category_id)->value('name');

        $map = [];
        foreach (BundleSettings::moduleTypes() as $type) {
            $map[$type] = $type === 'pharmacy' ? 1 : 0;
        }
        Helpers::businessUpdateOrInsert(['key' => BundleSettings::STATUS_KEY], ['value' => 1]);
        Helpers::businessUpdateOrInsert(['key' => BundleSettings::MODULES_KEY], ['value' => json_encode($map)]);
        Helpers::clearBusinessSettingsCache();

        $bundle = Bundle::create([
            'store_id' => $store->id,
            'module_id' => $store->module_id,
            'name' => 'pharmacy master item regression',
            'start_date' => now()->subHour(),
            'end_date' => now()->addWeek(),
            'discount_percentage' => 10,
        ]);

        BundleItem::create([
            'bundle_id' => $bundle->id,
            'item_id' => $item->id,
            'item_name' => $item->getRawOriginal('name'),
            'unit_price' => $listing->price,
        ]);

        $this->actingAs($vendor, 'vendor')
            ->withSession(['login_remember_token' => $vendor->login_remember_token, 'vendor_store_id' => $store->id])
            ->get(route('vendor.bundle.view', $bundle->id), ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk()
            ->assertSee($category);
    }
}
