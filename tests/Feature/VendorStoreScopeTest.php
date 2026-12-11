<?php

namespace Tests\Feature;

use App\Models\Item;
use App\Models\Vendor;
use Illuminate\Http\Request;
use App\Support\Vendor\StoreContext;
use Tests\TestCase;

/**
 * Item boots during provider boot (Item::observe in EventServiceProvider), before any session
 * exists. StoreScope used to be attached only if a vendor was logged in at boot, so it never
 * was, and the vendor dashboard listed other stores' top sellers. These pin it to the request.
 */
class VendorStoreScopeTest extends TestCase
{
    public function test_vendor_dashboard_lists_only_the_current_stores_items(): void
    {
        $vendor = Vendor::whereHas('stores', fn ($q) => $q->where('status', 1))->orderBy('id')->first();
        $store = $vendor?->stores()->where('status', 1)->orderBy('id')->first();

        if (! $store || ! Item::withoutGlobalScopes()->where('store_id', '!=', $store->id)->where('order_count', '>', 0)->exists()) {
            $this->markTestSkipped('needs an active vendor store plus sold items in another store');
        }

        $response = $this->actingAs($vendor, 'vendor')
            ->withSession(['login_remember_token' => $vendor->login_remember_token, StoreContext::SESSION_KEY => $store->id])
            ->get(route('vendor.dashboard'));

        $response->assertOk();

        $data = $response->viewData('data');
        $storeIds = collect($data['top_sell'])->merge($data['most_rated_items'] ?? [])->pluck('store_id')->unique()->values()->all();

        $this->assertContains($storeIds, [[], [$store->id]], 'the vendor dashboard lists items from another store');
    }

    /**
     * The scope is decided per query, so it needs BOTH halves of the guard to be true: a signed-in
     * vendor **and** a vendor-panel request. `StoreScope::apply()` checks the path on purpose —
     * every session guard shares one cookie, so a browser signed into the admin panel as well would
     * otherwise get the admin panel and the storefront filtered down to one store.
     *
     * That second half is why this test has to put a vendor-panel request in place; asserting on
     * `actingAs()` alone tested a contract the scope never had.
     */
    public function test_store_scope_follows_the_guard_not_boot_order(): void
    {
        $vendor = Vendor::orderBy('id')->firstOrFail();

        // Signed in, but not on a vendor-panel path: no filter.
        $this->actingAs($vendor, 'vendor');
        $this->assertStringNotContainsString('store_id', Item::query()->toSql());

        // On a vendor-panel path and signed in: filtered.
        app()->instance('request', Request::create('/vendor-panel/item/list'));
        $this->actingAs($vendor, 'vendor');
        $this->assertStringContainsString('`store_id`', Item::query()->toSql());

        // Still on the panel path but signed out: no filter, because the guard is the auth check.
        auth('vendor')->logout();
        $this->assertStringNotContainsString('store_id', Item::query()->toSql());
    }

    /**
     * The shop screen prints the subscription package name, and the relation that backs it is NOT
     * in StoreContext's eager-load list -- only `store_sub_update_application` itself is, without
     * its `package`.
     *
     * What resolves it is Helpers::shareSubscriptionPackage(), which copies `package` across from
     * `store_sub` when the two point at the same row. That runs from Helpers::get_store_data(),
     * which the vendor nav and the view composers in AppServiceProvider call on every panel
     * request -- so by the time a controller reads StoreContext::store(), the memoised Store
     * already carries it.
     *
     * The vendor controllers no longer call get_store_data() themselves (they use StoreContext
     * directly), so this screen's package name now depends on that composer still running. This
     * pins it: a real package name under a lazy-loading ban, not the no-subscription fallback.
     */
    public function test_the_shop_screen_resolves_its_subscription_package_without_lazy_loading(): void
    {
        $vendor = Vendor::whereNotNull('login_remember_token')->first();

        if (! $vendor) {
            $this->markTestSkipped('no vendor with a session token');
        }

        \Illuminate\Database\Eloquent\Model::preventLazyLoading();

        $html = $this->actingAs($vendor, 'vendor')
            ->withSession(['login_remember_token' => $vendor->login_remember_token])
            ->get(route('vendor.shop.view'))
            ->assertOk()
            ->getContent();

        $packageName = \App\Models\SubscriptionPackage::find(
            StoreContext::store()?->store_sub_update_application?->package_id
        )?->package_name;

        if (! $packageName) {
            $this->markTestSkipped('the fixture store carries no subscription package');
        }

        $this->assertStringContainsString($packageName, $html,
            'the package name must render -- the fallback here means the relation went missing');
    }
}
