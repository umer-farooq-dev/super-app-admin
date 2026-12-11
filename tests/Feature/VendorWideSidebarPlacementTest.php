<?php

namespace Tests\Feature;

use App\Models\Store;
use App\Models\Vendor;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * Delivery man, driver and serviceman management each moved to the Business sidebar (settled
 * 2026-10-18, rules #2-#4): a courier, a driver or a serviceman is the vendor's, assigned to one
 * or more of their stores/providers (decisions #25, #33), not one store's own staff. Each section
 * must be reachable from the Business level and absent from the store/provider level it used to
 * live in.
 */
class VendorWideSidebarPlacementTest extends TestCase
{
    use DatabaseTransactions;

    private function withLogin(Vendor $vendor): self
    {
        $this->actingAs($vendor, 'vendor');
        session(['login_remember_token' => $vendor->login_remember_token]);

        return $this;
    }

    public function test_delivery_man_is_on_the_business_sidebar_and_off_the_store_sidebar(): void
    {
        // The ops section appears for a vendor whose stores run their own delivery, which is
        // Store::runsOwnDelivery() — not `self_delivery_system` alone, since a subscription store
        // defers to its package (decision #33). Picking on the flag landed on store 1, a
        // subscription grocery whose package says no, so the section was correctly absent.
        $store = Store::withoutGlobalScopes()->runsOwnDelivery()->first();

        if (! $store) {
            $this->markTestSkipped('dataset needs a store that runs its own delivery');
        }

        $vendor = Vendor::findOrFail($store->vendor_id);

        $business = $this->withLogin($vendor)->get('/vendor-panel/business')->assertOk()->getContent();
        $this->assertStringContainsString('data-section="ops"', $business);

        $this->get('/vendor-panel/switch/'.$store->id);
        $storePage = $this->get('/vendor-panel/')->assertOk()->getContent();
        $this->assertStringNotContainsString('data-panel="ops"', $storePage);
        $this->assertStringNotContainsString('data-section="ops"', $storePage);
    }

    public function test_driver_is_on_the_business_sidebar_and_off_the_rental_sidebar(): void
    {
        $store = Store::withoutGlobalScopes()->whereHas('module', fn ($q) => $q->where('module_type', 'rental'))
            ->where('approval_status', 'approved')->first();

        if (! $store) {
            $this->markTestSkipped('dataset needs an approved rental provider');
        }

        $vendor = Vendor::findOrFail($store->vendor_id);

        $business = $this->withLogin($vendor)->get('/vendor-panel/business')->assertOk()->getContent();
        $this->assertStringContainsString('data-panel="drivers"', $business);

        $this->get('/vendor-panel/switch/'.$store->id);
        $providerPage = $this->followingRedirects()->get('/vendor-panel/')->assertOk()->getContent();
        $this->assertStringNotContainsString('route="driver.create"', $providerPage);
        $this->assertStringNotContainsString('data-group-toggle="rf-drv"', $providerPage);
    }

    public function test_serviceman_is_on_the_business_sidebar_and_off_the_service_sidebar(): void
    {
        $store = Store::withoutGlobalScopes()->whereHas('module', fn ($q) => $q->where('module_type', 'service'))
            ->where('approval_status', 'approved')->first();

        if (! $store) {
            $this->markTestSkipped('dataset needs an approved service provider');
        }

        $vendor = Vendor::findOrFail($store->vendor_id);

        $business = $this->withLogin($vendor)->get('/vendor-panel/business')->assertOk()->getContent();
        $this->assertStringContainsString('data-panel="servicemen"', $business);

        $this->get('/vendor-panel/switch/'.$store->id);
        $providerPage = $this->followingRedirects()->get('/vendor-panel/')->assertOk()->getContent();
        $this->assertStringNotContainsString('data-panel="serviceman"', $providerPage);
        $this->assertStringNotContainsString('data-group-toggle="smn-all"', $providerPage);
    }

    /**
     * There is one wallet per vendor and no store wallet (decision #17), so the wallet is on the
     * Business sidebar only -- not in a store's, a rental provider's or a service provider's.
     */
    public function test_wallet_is_on_the_business_sidebar_and_off_every_store_sidebar(): void
    {
        foreach (['grocery', 'rental', 'service'] as $moduleType) {
            $store = Store::withoutGlobalScopes()->whereHas('module', fn ($q) => $q->where('module_type', $moduleType))
                ->where('approval_status', 'approved')->whereIn('store_business_model', ['commission', 'subscription'])->first();

            if (! $store || ($moduleType === 'service' && ! service_addon_active())) {
                continue;
            }

            $vendor = Vendor::findOrFail($store->vendor_id);

            $business = $this->withLogin($vendor)->get('/vendor-panel/business')->assertOk()->getContent();
            $this->assertStringContainsString(route('vendor.wallet.index'), $business);

            $this->get('/vendor-panel/switch/'.$store->id);
            $storePage = $this->followingRedirects()->get('/vendor-panel/')->assertOk()->getContent();
            $this->assertStringNotContainsString('href="'.route('vendor.wallet.index').'"', $storePage, "{$moduleType} sidebar still links the wallet");
            $this->assertStringNotContainsString('href="'.route('vendor.wallet-method.index').'"', $storePage, "{$moduleType} sidebar still links the disbursement method");
        }
    }
}
