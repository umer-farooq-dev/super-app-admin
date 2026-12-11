<?php

namespace Tests\Feature;

use App\Models\Store;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class StoreSubscriptionOrderLimitTest extends TestCase
{
    use DatabaseTransactions;

    public function test_an_order_uses_one_order_from_a_limited_subscription(): void
    {
        $store = $this->subscribedStore(maxOrder: '5');

        $store->consumeSubscriptionOrder();

        $this->assertSame('4', (string) $store->store_sub->refresh()->max_order);
    }

    public function test_an_unlimited_or_exhausted_subscription_is_left_alone(): void
    {
        foreach (['unlimited', '0'] as $maxOrder) {
            $store = $this->subscribedStore(maxOrder: $maxOrder);

            $store->consumeSubscriptionOrder();

            $this->assertSame($maxOrder, (string) $store->store_sub->refresh()->max_order, "max_order {$maxOrder}");
        }
    }

    public function test_a_commission_store_keeps_its_subscription_count(): void
    {
        $store = $this->subscribedStore(maxOrder: '5');
        $store->forceFill(['store_business_model' => 'commission'])->save();

        $store->refresh()->consumeSubscriptionOrder();

        $this->assertSame('5', (string) $store->store_sub->refresh()->max_order);
    }

    private function subscribedStore(string $maxOrder): Store
    {
        $store = Store::whereHas('store_sub')->with('store_sub')->first();

        if (! $store) {
            $this->markTestSkipped('dataset has no store with an active subscription');
        }

        $store->store_sub->forceFill(['max_order' => $maxOrder])->save();
        $store->forceFill(['store_business_model' => 'subscription'])->save();

        return Store::with('store_sub')->findOrFail($store->id);
    }
}
