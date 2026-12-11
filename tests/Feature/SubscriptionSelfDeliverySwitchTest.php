<?php

namespace Tests\Feature;

use App\Models\Store;
use App\Models\StoreSubscription;
use App\Models\Vendor;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * A subscription store's self delivery was read from its plan alone, so an admin turning the
 * store's "Store-managed delivery" switch off changed nothing: the vendor's Store setup page kept
 * Free delivery and the delivery charges, and checkout still treated the store as self-delivery.
 * The plan now only permits it; the switch decides. Runs inside a transaction on the shared DB.
 */
class SubscriptionSelfDeliverySwitchTest extends TestCase
{
    use DatabaseTransactions;

    private function subscriptionStore(): Store
    {
        $store = Store::withoutGlobalScopes()->where('store_business_model', 'subscription')
            ->whereHas('store_sub')->where('status', 1)->first();

        if (! $store) {
            $this->markTestSkipped('needs an active subscription store');
        }

        return $store;
    }

    private function set(Store $store, int $planSelfDelivery, int $switch): Store
    {
        StoreSubscription::whereKey($store->store_sub->id)->update(['self_delivery' => $planSelfDelivery]);
        $store->forceFill(['self_delivery_system' => $switch])->saveQuietly();

        return Store::withoutGlobalScopes()->with('store_sub')->findOrFail($store->id);
    }

    public function test_the_store_switch_decides_within_what_the_plan_permits(): void
    {
        $store = $this->subscriptionStore();

        $this->assertSame(1, $this->set($store, 1, 1)->sub_self_delivery);
        $this->assertSame(0, $this->set($store, 1, 0)->sub_self_delivery, 'switch off: no self delivery even though the plan allows it');
        $this->assertSame(0, $this->set($store, 0, 1)->sub_self_delivery, 'the plan does not allow it');
    }

    public function test_store_setup_hides_the_delivery_charges_when_the_switch_is_off(): void
    {
        $store = $this->subscriptionStore();
        $vendor = Vendor::find($store->vendor_id) ?? $this->markTestSkipped('the store needs a vendor');
        $page = fn () => $this->actingAs($vendor, 'vendor')
            ->withSession(['login_remember_token' => $vendor->login_remember_token, 'vendor_store_id' => $store->id])
            ->get(route('vendor.business-settings.store-setup'))->assertStatus(200);

        $this->set($store, 1, 1);
        $page()->assertSee('id="minimum_shipping_charge"', false);

        $this->set($store, 1, 0);
        $page()->assertDontSee('id="minimum_shipping_charge"', false);
    }
}
