<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Store;
use App\Scopes\StoreScope;
use App\Services\Store\StoreService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * Three admin screens that answered 500 on every call, and the eager loads that fix them.
 *
 * All three are the same defect: a view or a listener reaches for a relation the query never
 * loaded, and `Model::preventLazyLoading` is on outside production. None of them failed on a bad
 * id or an empty table -- they failed on every request, which is why no amount of filtering found
 * them and only driving the route did.
 *
 * Each test asserts lazy loading is actually being prevented first, because with the guard off
 * these would all pass whether the relation is loaded or not.
 */
class AdminPanelFiveHundredsTest extends TestCase
{
    use DatabaseTransactions;

    private function asAdmin()
    {
        $admin = Admin::where('role_id', 1)->first();
        if (! $admin) {
            $this->markTestSkipped('no admin to act as');
        }

        return $this->actingAs($admin, 'admin')
            ->withSession(['admin_login' => $admin->id, 'login_remember_token' => $admin->login_remember_token]);
    }

    private function assertGuardIsOn(): void
    {
        $this->assertTrue(
            Model::preventsLazyLoading(),
            'lazy loading is not being prevented, so these tests cannot detect a missing eager load'
        );
    }

    /**
     * D-96. `toggleVerifiedSeller()` dispatches StoreVerifiedBadgeChanged, whose listener pushes to
     * the store's vendor. The single-store route hands over a route-bound model, which the guard
     * exempts; this route loads a collection, which it does not.
     */
    public function test_giving_every_eligible_store_the_verified_badge_does_not_throw(): void
    {
        $this->assertGuardIsOn();

        $this->asAdmin()->get('admin/store/verified-seller-all')->assertRedirect();
    }

    /** The collection this route acts on must arrive with `vendor` loaded, not lazily. */
    public function test_the_bulk_store_finder_loads_what_it_is_asked_for(): void
    {
        $ids = Store::withoutGlobalScopes()->limit(3)->pluck('id')->all();
        if (count($ids) < 1) {
            $this->markTestSkipped('no stores');
        }

        $stores = app(StoreService::class)->adminFindMany($ids, ['vendor']);
        $this->assertCount(count($ids), $stores);
        foreach ($stores as $store) {
            $this->assertTrue($store->relationLoaded('vendor'), 'vendor was not eager-loaded');
        }

        // And without asking, it loads nothing extra -- the parameter is the whole contract.
        foreach (app(StoreService::class)->adminFindMany($ids) as $store) {
            $this->assertFalse($store->relationLoaded('vendor'));
        }
    }

    /**
     * D-97. `file-exports/store-withdraw-transaction` prints
     * `$wr->vendor->stores[0]->name`, and the export loaded only `vendor`.
     */
    public function test_the_vendor_withdraw_export_downloads(): void
    {
        $this->assertGuardIsOn();

        foreach (['excel', 'csv'] as $type) {
            $response = $this->asAdmin()->get('admin/transactions/store/withdraw_export?type='.$type);
            $response->assertOk();
        }

        $this->asAdmin()->get('admin/transactions/store/withdraw_export?type=excel&status=pending')->assertOk();
    }

    /**
     * D-98. The banner screen's search box posted to `admin.store.search`, whose action method does
     * not exist, and the route it meant was itself missing the eager loads its partial reads.
     */
    public function test_the_banner_search_returns_rows(): void
    {
        $this->assertGuardIsOn();

        $response = $this->asAdmin()->post('admin/banner/search', ['search' => 'a']);

        $response->assertOk();
        $body = $response->json();
        $this->assertArrayHasKey('view', $body);
        $this->assertArrayHasKey('count', $body);
    }

    /** A search matching nothing must answer too, not just one that matches. */
    public function test_the_banner_search_answers_when_nothing_matches(): void
    {
        $this->asAdmin()->post('admin/banner/search', ['search' => 'zzqqxxnomatch'])->assertOk();
    }

    /**
     * The banner screen must point at the banner search.
     *
     * Asserted against the view source because the bug was a wrong route name in Blade: the page
     * rendered fine and only the search box was broken, so nothing that renders the page catches it.
     */
    public function test_the_banner_screen_posts_to_the_banner_search(): void
    {
        $blade = file_get_contents(resource_path('views/admin-views/banner/view.blade.php'));

        $this->assertStringContainsString("route('admin.banner.search')", $blade);
        $this->assertStringNotContainsString("route('admin.store.search')", $blade);
    }
}
