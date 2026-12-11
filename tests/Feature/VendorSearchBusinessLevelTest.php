<?php

namespace Tests\Feature;

use App\Http\Controllers\Vendor\Search\SearchRoutingController;
use App\Models\Store;
use App\Models\Vendor;
use App\Support\Vendor\StoreContext;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Http\Request;
use ReflectionClass;
use Tests\TestCase;

/**
 * The panel's global search must work at BOTH its levels (multi-store plan, decision #28): the
 * Business level, where no store is selected, and a store's own level.
 *
 * `Helpers::get_store_data()` returns null at the Business level by design -- that is what "no
 * store selected" means. `SearchRoutingController::index()` handed that straight to
 * `VendorSearchRegistry::all()` and `context()`, both written assuming a real store, so searching
 * anything from the Business Overview page threw a TypeError. Page and shortcut search (the part
 * that does not depend on one store's rows) must keep working there; record search answers empty
 * rather than fatal.
 */
class VendorSearchBusinessLevelTest extends TestCase
{
    use DatabaseTransactions;

    /** Puts the panel at the given level, the way a request would, without a real HTTP round trip. */
    private function onStore(?Store $store): void
    {
        $memo = (new ReflectionClass(StoreContext::class))->getProperty('memo');
        $memo->setAccessible(true);
        $memo->setValue(null, ['store' => $store]);
    }

    public function test_search_does_not_crash_at_the_business_level(): void
    {
        $vendor = Vendor::whereHas('stores')->first();

        if (! $vendor) {
            $this->markTestSkipped('dataset needs a vendor with a store');
        }

        auth('vendor')->setUser($vendor);
        $this->onStore(null);

        $request = Request::create('/vendor-panel/search-routing', 'POST', ['search' => 'item']);
        app()->instance('request', $request);

        $result = app(SearchRoutingController::class)->index($request);

        $this->assertIsArray($result, 'the Business level must answer, not throw');
    }

    public function test_search_still_works_at_the_store_level(): void
    {
        $store = Store::withoutGlobalScopes()->whereNotNull('module_id')->whereNotNull('vendor_id')->first();

        if (! $store) {
            $this->markTestSkipped('dataset needs a store');
        }

        auth('vendor')->setUser(Vendor::findOrFail($store->vendor_id));
        $this->onStore($store);

        $request = Request::create('/vendor-panel/search-routing', 'POST', ['search' => 'item']);
        app()->instance('request', $request);

        $result = app(SearchRoutingController::class)->index($request);

        $this->assertIsArray($result);
        $this->assertNotEmpty($result, 'a store with items must still find them');
    }

    /**
     * QA Vendor-7. The drawer's recent list is scoped to where the panel is standing.
     *
     * It used to show every row the vendor owned, so a store-level page clicked on one store was
     * still offered at the Business level and on a store of another module type -- where the link
     * leads to a page that module does not have. The rows have always carried the module they were
     * clicked in; the list now reads it.
     */
    public function test_the_recent_list_only_offers_rows_from_this_level(): void
    {
        $store = Store::withoutGlobalScopes()->whereNotNull('module_id')->whereNotNull('vendor_id')->first();
        $otherModuleId = $store ? DB::table('modules')->where('id', '!=', $store->module_id)->value('id') : null;

        if (! $store || ! $otherModuleId) {
            $this->markTestSkipped('dataset needs a store with a module and a second module');
        }

        $vendor = Vendor::findOrFail($store->vendor_id);
        $vendor->forceFill(['login_remember_token' => Str::random(40)])->saveQuietly();

        $rows = [
            'vendor-level' => null,
            'this-module' => $store->module_id,
            'other-module' => $otherModuleId,
        ];

        foreach ($rows as $label => $moduleId) {
            DB::table('recent_searches')->insert([
                'user_id' => $vendor->id, 'user_type' => 'vendor',
                'route_name' => 'probe', 'route_uri' => 'vendor-panel/probe-'.$label,
                'route_full_url' => 'http://localhost/vendor-panel/probe-'.$label,
                'keyword' => $label, 'module_id' => $moduleId,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        $asVendor = fn () => $this->actingAs(Vendor::findOrFail($vendor->id), 'vendor')
            ->withSession(['login_remember_token' => $vendor->login_remember_token]);

        // On the store: its own module's rows and the vendor-level ones, not the other module's.
        StoreContext::forget();
        $uris = collect($asVendor()->withSession([StoreContext::SESSION_KEY => $store->id])
            ->getJson(route('vendor.recent.search'))->assertOk()->json())->pluck('route_uri');

        $this->assertContains('vendor-panel/probe-this-module', $uris->all());
        $this->assertContains('vendor-panel/probe-vendor-level', $uris->all());
        $this->assertNotContains('vendor-panel/probe-other-module', $uris->all());

        // At the Business level no module is selected, so only the rows that belong to none.
        StoreContext::forget();
        $uris = collect($asVendor()->withSession([StoreContext::SESSION_KEY => StoreContext::BUSINESS])
            ->getJson(route('vendor.recent.search'))->assertOk()->json())->pluck('route_uri');

        $this->assertContains('vendor-panel/probe-vendor-level', $uris->all());
        $this->assertNotContains('vendor-panel/probe-this-module', $uris->all());
        $this->assertNotContains('vendor-panel/probe-other-module', $uris->all());
    }
}
