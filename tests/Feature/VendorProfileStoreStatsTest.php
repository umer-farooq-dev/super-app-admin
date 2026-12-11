<?php

namespace Tests\Feature;

use App\Models\Store;
use App\Models\Vendor;
use App\Services\Order\OrderTransactionService;
use App\Support\Vendor\StoreContext;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * GET api/v1/vendor/profile with a storeId header showed the same order counts and earnings for
 * every store of a multi-store vendor: the stats ran through the vendor's relations, and
 * total_earning came from the one vendor wallet. They are the header store's now (multi-store
 * plan, decision #18); the wallet balances stay vendor-wide (decision #17).
 */
class VendorProfileStoreStatsTest extends TestCase
{
    use DatabaseTransactions;

    public function test_profile_stats_follow_the_store_in_the_header(): void
    {
        $storeId = DB::table('orders')
            ->join('stores', 'stores.id', '=', 'orders.store_id')
            ->join('modules', 'modules.id', '=', 'stores.module_id')
            ->join('order_transactions', 'order_transactions.store_id', '=', 'stores.id')
            ->whereNotIn('modules.module_type', ['rental', 'service'])
            ->where('stores.status', 1)
            ->where('orders.order_type', '!=', 'pos')
            ->whereNotIn('orders.order_status', ['canceled', 'failed'])
            ->value('stores.id');

        if (! $storeId) {
            $this->markTestSkipped('dataset needs a store with orders and transactions');
        }

        $store = Store::withoutGlobalScopes()->findOrFail($storeId);
        $vendor = Vendor::findOrFail($store->vendor_id);
        $vendor->forceFill(['auth_token' => Str::random(40), 'status' => 1])->saveQuietly();
        $sibling = $this->makeSiblingStore($store);

        $withOrders = $this->profile($vendor, $store->id);
        $empty = $this->profile($vendor, $sibling->id);

        $this->assertSame($store->id, $withOrders['stores']['id']);
        $this->assertSame($sibling->id, $empty['stores']['id']);

        $this->assertGreaterThan(0, $withOrders['order_count']);
        $this->assertSame(0, $empty['order_count']);
        $this->assertEquals(
            app(OrderTransactionService::class)->storeWalletSummary($store->id)['total_earning'],
            $withOrders['total_earning']
        );
        $this->assertEquals(0, $empty['total_earning']);
        $this->assertEquals(0, $empty['this_month_earning']);

        $this->assertEquals($withOrders['balance'], $empty['balance'], 'the wallet is the vendor\'s, shared by every store');
    }

    private function profile(Vendor $vendor, int $storeId): array
    {
        return $this->getJson('/api/v1/vendor/profile', [
            'Authorization' => 'Bearer '.$vendor->auth_token,
            'vendorType' => 'owner',
            'Accept' => 'application/json',
            StoreContext::HEADER => (string) $storeId,
        ])->assertOk()->json('content');
    }

    private function makeSiblingStore(Store $from): Store
    {
        $raw = (array) DB::table('stores')->where('id', $from->id)->first();
        unset($raw['id']);
        $raw['name'] = 'Profile stats probe';
        $raw['phone'] = '+8801'.random_int(100000000, 999999999);
        $raw['slug'] = 'profile-stats-probe-'.Str::random(8);
        $raw['created_at'] = $raw['updated_at'] = now();

        return Store::withoutGlobalScopes()->findOrFail(DB::table('stores')->insertGetId($raw));
    }
}
