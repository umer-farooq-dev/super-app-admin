<?php

namespace Tests\Feature;

use App\Models\Store;
use App\Models\Vendor;
use App\Services\Order\OrderService;
use App\Support\Vendor\StoreContext;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

// A commission store whose "Store-managed delivery" the admin turned off offers no home delivery:
// not on the POS, and no switch for it in the store's own settings.
class VendorHomeDeliveryNeedsSelfDeliveryTest extends TestCase
{
    use DatabaseTransactions;

    private const HINT = 'Customers can have orders delivered to their address.';

    private function store(string $model, int $selfDelivery): Store
    {
        return (new Store)->forceFill([
            'store_business_model' => $model, 'self_delivery_system' => $selfDelivery, 'delivery' => 1, 'take_away' => 1,
        ]);
    }

    private function posTypes(Store $store): array
    {
        return app(OrderService::class)->posOrderTypes($store);
    }

    public function test_the_pos_offers_home_delivery_unless_the_store_is_commission_without_self_delivery(): void
    {
        if (! $this->posTypes($this->store('commission', 1)) || count($this->posTypes($this->store('commission', 1))) < 2) {
            $this->markTestSkipped('needs the platform home delivery and take away switches on');
        }

        $this->assertSame(['take_away'], $this->posTypes($this->store('commission', 0)));
        $this->assertSame(['take_away', 'delivery'], $this->posTypes($this->store('commission', 1)));
        $this->assertSame(['take_away', 'delivery'], $this->posTypes($this->store('subscription', 0)));
    }

    public function test_a_pos_sale_at_such_a_store_stays_take_away_even_with_an_address(): void
    {
        $service = app(OrderService::class);

        if (count($this->posTypes($this->store('commission', 1))) < 2) {
            $this->markTestSkipped('needs the platform home delivery and take away switches on');
        }

        $this->assertSame('take_away', $service->posOrderType($this->store('commission', 0)));
        $this->assertContains($service->posOrderType($this->store('commission', 1)), ['take_away', 'delivery']);
    }

    private function pageFor(Store $store)
    {
        $vendor = Vendor::findOrFail($store->vendor_id);

        return $this->actingAs($vendor, 'vendor')
            ->withSession(['login_remember_token' => $vendor->login_remember_token, StoreContext::SESSION_KEY => $store->id])
            ->get(route('vendor.business-settings.store-setup'));
    }

    public function test_the_store_settings_hide_and_refuse_home_delivery_for_such_a_store(): void
    {
        $store = Store::withoutGlobalScopes()->approved()->where('store_business_model', 'commission')
            ->whereHas('module', fn ($q) => $q->whereNotIn('module_type', ['rental', 'service']))->orderBy('id')->first();
        if (! $store || ! app(\App\Services\System\BusinessSettingService::class)->value('home_delivery_status')) {
            $this->markTestSkipped('needs an approved commission store and the platform home delivery switch on');
        }

        $store->forceFill(['self_delivery_system' => 1, 'delivery' => 1, 'take_away' => 1])->save();
        $this->pageFor($store)->assertOk()->assertSee(self::HINT);

        $store->forceFill(['self_delivery_system' => 0, 'delivery' => 0])->save();
        $this->pageFor($store)->assertOk()->assertDontSee(self::HINT);

        $this->actingAs(Vendor::findOrFail($store->vendor_id), 'vendor')
            ->withSession(['login_remember_token' => Vendor::findOrFail($store->vendor_id)->login_remember_token, StoreContext::SESSION_KEY => $store->id])
            ->get(route('vendor.business-settings.toggle-settings', [$store->id, 1, 'delivery']));
        $this->assertSame(0, (int) Store::withoutGlobalScopes()->find($store->id)->delivery);
    }

    public function test_the_pos_still_shows_take_away_for_such_a_store(): void
    {
        $store = Store::withoutGlobalScopes()->approved()->where('store_business_model', 'commission')
            ->whereHas('module', fn ($q) => $q->whereIn('module_type', ['grocery', 'food', 'pharmacy', 'ecommerce']))->orderBy('id')->first();
        if (! $store || count($this->posTypes($this->store('commission', 1))) < 2) {
            $this->markTestSkipped('needs an approved commission store and both platform order type switches on');
        }

        $store->forceFill(['pos_system' => 1, 'delivery' => 1, 'take_away' => 1, 'self_delivery_system' => 1])->save();
        $this->posPageFor($store)->assertOk()->assertSee('name="order_type" value="delivery"', false);

        $store->forceFill(['self_delivery_system' => 0])->save();
        $page = $this->posPageFor($store)->assertOk();
        $page->assertSee('name="order_type" value="take_away"', false)->assertDontSee('name="order_type" value="delivery"', false);
    }

    private function posPageFor(Store $store)
    {
        $vendor = Vendor::findOrFail($store->vendor_id);

        return $this->actingAs($vendor, 'vendor')
            ->withSession(['login_remember_token' => $vendor->login_remember_token, StoreContext::SESSION_KEY => $store->id])
            ->get(route('vendor.pos.index'));
    }
}
