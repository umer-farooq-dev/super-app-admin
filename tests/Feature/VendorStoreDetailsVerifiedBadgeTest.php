<?php

namespace Tests\Feature;

use App\Models\Store;
use App\Models\StoreConfig;
use App\Models\Vendor;
use App\Support\Vendor\StoreContext;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class VendorStoreDetailsVerifiedBadgeTest extends TestCase
{
    use DatabaseTransactions;

    private function page(Store $store)
    {
        $vendor = Vendor::findOrFail($store->vendor_id);

        return $this->actingAs($vendor, 'vendor')
            ->withSession(['login_remember_token' => $vendor->login_remember_token, StoreContext::SESSION_KEY => StoreContext::BUSINESS])
            ->get(route('vendor.business.stores.show', $store->id));
    }

    // The store switcher draws its own badge (title "Verified"); only this page's partial titles it "Verified Store".
    public function test_the_details_page_shows_the_verified_badge_only_for_a_verified_store(): void
    {
        $config = StoreConfig::where('verified_seller', 1)->first();
        $store = $config ? Store::withoutGlobalScopes()->approved()->find($config->store_id) : null;
        if (! $store) {
            $this->markTestSkipped('dataset needs an approved verified store');
        }

        $title = translate('verified').' '.translate($store->isProvider() ? 'Provider' : 'Store').'"';

        $this->page($store)->assertOk()->assertSee($title, false);

        $config->update(['verified_seller' => 0]);

        $this->page($store->fresh())->assertOk()->assertDontSee($title, false);
    }
}
