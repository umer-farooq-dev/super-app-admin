<?php

namespace Tests\Feature;

use App\CentralLogics\Helpers;
use App\Models\Store;
use App\Models\Vendor;
use App\Models\VendorEmployee;
use App\Services\Vendor\PanelStoreService;
use App\Support\JsonArray;
use App\Support\Vendor\StoreContext;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * `Helpers::get_store_data()` and `decodeJsonToArray()` moved out of CentralLogics (doc section 121).
 *
 * `get_store_data()` is not `StoreContext::store()`. It returns the same store but first runs a
 * relation copy, and that copy saves a query without changing any value a view can read. A page test
 * is a weak detector for it: `VendorStoreScopeTest` renders the shop screen's package name and still
 * passes with the copy deleted, because its single-store fixture is exempt from the lazy-load ban and
 * the missing relation just runs one silent query. So this asserts the side effect directly instead.
 *
 * Every test resets `StoreContext`'s static memo first. It caches the resolved store for the whole
 * PHPUnit process, so without that, the second actor in a run would silently get the first one's store.
 */
class PanelStoreServiceTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        StoreContext::forget();
    }

    protected function tearDown(): void
    {
        StoreContext::forget();
        parent::tearDown();
    }

    /**
     * An owner whose panel store has `store_sub` and `store_sub_update_application` pointing at the
     * same row -- the only case in which the copy has anything to do.
     */
    private function ownerWhereTheCopyApplies(): Vendor
    {
        $vendorIds = DB::table('stores')
            ->whereExists(fn ($q) => $q->selectRaw('1')->from('store_subscriptions')->whereColumn('store_subscriptions.store_id', 'stores.id'))
            ->pluck('vendor_id')->unique()->take(40);

        foreach ($vendorIds as $id) {
            $vendor = Vendor::find($id);
            if (! $vendor) {
                continue;
            }
            StoreContext::forget();
            $this->actingAs($vendor, 'vendor');

            $store = StoreContext::store();
            $sub = $store?->store_sub;
            $application = $store?->store_sub_update_application;

            if ($sub && $application && $sub->getKey() === $application->getKey() && $sub->relationLoaded('package')) {
                StoreContext::forget();

                return $vendor;
            }
        }

        $this->markTestSkipped('no owner whose panel store shares one subscription row between store_sub and the application');
    }

    public function test_an_owner_gets_the_package_copied_onto_the_application(): void
    {
        $vendor = $this->ownerWhereTheCopyApplies();
        $this->actingAs($vendor, 'vendor');

        // The control: StoreContext alone leaves the application's package unloaded. If this were
        // already loaded, the assertion below would prove nothing about the service.
        $raw = StoreContext::store();
        $this->assertFalse($raw->store_sub_update_application->relationLoaded('package'),
            'the panel loads store_sub.package but not store_sub_update_application.package');

        $store = app(PanelStoreService::class)->storeData();

        $this->assertSame($raw->id, $store->id);
        $this->assertTrue($store->store_sub_update_application->relationLoaded('package'),
            'the service copies the already-loaded package across to save a query');
        $this->assertSame($store->store_sub->package, $store->store_sub_update_application->package,
            'it is the same object, not a second load');
    }

    /**
     * The trap the swap sites are most likely to fall into.
     *
     * `storeId()` and `StoreContext::id()` return the same number, so an assertion on the number
     * cannot tell them apart -- the first version of this file compared exactly those and passed
     * with `storeId()` replaced by `StoreContext::id()`. What differs is the side effect, so it is
     * asserted: with a fresh context and `storeId()` as the *only* call, the memoised store must
     * come out with the package already copied.
     */
    public function test_store_id_runs_the_copy_and_is_not_just_the_context_id(): void
    {
        $vendor = $this->ownerWhereTheCopyApplies();
        $this->actingAs($vendor, 'vendor');
        StoreContext::forget();

        app(PanelStoreService::class)->storeId();

        $this->assertTrue(StoreContext::store()->store_sub_update_application->relationLoaded('package'),
            'get_store_id() has always gone through get_store_data(); StoreContext::id() would skip the copy');
    }

    /**
     * A newer *inactive* subscription row leaves `store_sub` null, and the copy must tolerate that.
     *
     * `store_sub` is `hasOne(...)->where('status', 1)->latestOfMany()`. Laravel builds the
     * `MAX(id)` subquery without that `where`, so the newest row wins first and the status filter
     * is applied afterwards: if the newest row is inactive, `store_sub` is **null** rather than "the
     * older active row". Measured: store 12 goes from `store_sub = 2, application = 2` to
     * `store_sub = NULL, application = <new row>` after inserting one inactive row.
     *
     * Two consequences, one tested and one not:
     *
     * - tested: the early return on a missing `store_sub` is what keeps this from being a null
     *   dereference. Removing it errors here.
     * - not testable: the `getKey() === getKey()` comparison further down guards against
     *   `store_sub` and the application being two *different non-null* rows, and the relation
     *   definitions make that state unreachable -- a non-null `store_sub` is always the latest row
     *   overall, which is exactly what the application is. It is an equivalent mutant, kept
     *   because it states the invariant the copy relies on.
     *
     * Rolled back with the test.
     */
    public function test_a_newer_inactive_subscription_leaves_nothing_to_copy_and_does_not_error(): void
    {
        $vendor = $this->ownerWhereTheCopyApplies();
        $this->actingAs($vendor, 'vendor');

        $storeId = StoreContext::store()->id;
        $latest = (array) DB::table('store_subscriptions')->where('store_id', $storeId)->orderByDesc('id')->first();
        unset($latest['id']);
        $latest['status'] = 0;
        DB::table('store_subscriptions')->insert($latest);

        // A fresh actor, not just a reset context: `resolveStore()` reuses the `stores` relation
        // already loaded on the vendor instance, so the same object would still hold the
        // pre-insert subscriptions and the fixture would silently change nothing.
        StoreContext::forget();
        $this->actingAs(Vendor::find($vendor->id), 'vendor');
        $store = app(PanelStoreService::class)->storeData();

        $this->assertNull($store->store_sub,
            'the fixture must really leave store_sub null, or this proves nothing');
        $this->assertNotNull($store->store_sub_update_application);
        $this->assertFalse($store->store_sub_update_application->relationLoaded('package'),
            'with no store_sub there is no package to copy');
    }

    /** The copy exists to save a query, so the measurable promise is: reading it costs none. */
    public function test_reading_the_copied_package_costs_no_query(): void
    {
        $vendor = $this->ownerWhereTheCopyApplies();
        $this->actingAs($vendor, 'vendor');

        $store = app(PanelStoreService::class)->storeData();

        DB::enableQueryLog();
        DB::flushQueryLog();
        $name = $store->store_sub_update_application->package?->package_name;
        $queries = count(DB::getQueryLog());
        DB::disableQueryLog();

        $this->assertSame(0, $queries, 'the package was already copied, so reading it must not query');
        $this->assertNotNull($name ?? 'n/a');
    }

    public function test_an_employee_skips_the_copy_and_costs_no_extra_query(): void
    {
        $employee = VendorEmployee::query()->first();
        if (! $employee) {
            $this->markTestSkipped('no vendor employee');
        }
        $this->actingAs($employee, 'vendor_employee');

        // resolve the store first, so only the service's own work is measured
        $raw = StoreContext::store();
        $this->assertTrue(StoreContext::isEmployee());
        $this->assertNotNull($raw, 'the employee must resolve to a store for this to mean anything');

        DB::enableQueryLog();
        DB::flushQueryLog();
        $store = app(PanelStoreService::class)->storeData();
        $queries = count(DB::getQueryLog());
        DB::disableQueryLog();

        $this->assertSame($raw->id, $store->id);
        $this->assertSame(0, $queries,
            'an employee has no subscription screens, so the copy -- which would lazy-load the '
            .'application on a store that never loaded it -- must be skipped');
    }

    public function test_the_store_id_goes_through_the_same_path_for_every_actor_state(): void
    {
        // owner
        $owner = $this->ownerWhereTheCopyApplies();
        $this->actingAs($owner, 'vendor');
        $this->assertSame(StoreContext::id(), app(PanelStoreService::class)->storeId());
        $this->assertSame(Helpers::get_store_id(), app(PanelStoreService::class)->storeId(),
            'the helper must remain a pure delegate');

        // employee
        StoreContext::forget();
        $employee = VendorEmployee::query()->first();
        if ($employee) {
            $this->actingAs($employee, 'vendor_employee');
            $this->assertSame(StoreContext::id(), app(PanelStoreService::class)->storeId());
        }
    }

    public function test_no_one_logged_in_gives_no_store(): void
    {
        StoreContext::forget();
        auth('vendor')->logout();
        auth('vendor_employee')->logout();

        $this->assertNull(app(PanelStoreService::class)->storeData());
        $this->assertNull(app(PanelStoreService::class)->storeId());
        $this->assertNull(Helpers::get_store_data(), 'and the helper agrees');
    }

    /** A multi-store owner works on the store they chose, not on their first. */
    public function test_a_multi_store_owner_with_a_chosen_store_gets_that_store(): void
    {
        $row = DB::table('stores')->select('vendor_id', DB::raw('count(*) n'))
            ->groupBy('vendor_id')->having('n', '>', 1)->first();
        if (! $row) {
            $this->markTestSkipped('no owner with more than one store');
        }

        $vendor = Vendor::find($row->vendor_id);
        $this->actingAs($vendor, 'vendor');

        StoreContext::forget();
        $accessible = StoreContext::accessibleStoreIds();
        $this->assertGreaterThan(1, count($accessible), 'the fixture must be a genuine multi-store owner');

        $first = app(PanelStoreService::class)->storeId();

        StoreContext::forget();
        $other = collect($accessible)->first(fn ($id) => (int) $id !== (int) $first);
        $this->withSession([StoreContext::SESSION_KEY => (int) $other]);

        $this->assertSame((int) $other, (int) app(PanelStoreService::class)->storeId(),
            'the chosen store, not the first');
        $this->assertNotSame((int) $first, (int) $other);
    }

    /**
     * `Vendor\System\SystemController` now calls `StoreContext::vendorId()` where it called
     * `Helpers::get_vendor_id()`. That is only safe because they agree in every actor state on a
     * web route -- the API actor is set solely by `VendorTokenIsValid`. This pins the agreement.
     */
    public function test_the_vendor_id_agrees_with_the_helper_it_replaced_in_every_web_state(): void
    {
        // owner
        $vendor = Vendor::first();
        $this->actingAs($vendor, 'vendor');
        StoreContext::forget();
        $this->assertSame((int) Helpers::get_vendor_id(), StoreContext::vendorId());
        $this->assertSame((int) $vendor->id, StoreContext::vendorId());

        // employee -- reports the OWNER's id, off the employee's own column
        $employee = VendorEmployee::first();
        if ($employee) {
            auth('vendor')->logout();
            $this->actingAs($employee, 'vendor_employee');
            StoreContext::forget();
            $this->assertSame((int) Helpers::get_vendor_id(), StoreContext::vendorId());
            $this->assertSame((int) $employee->vendor_id, StoreContext::vendorId());
        }

        // nobody -- 0, never null, so an ownership filter matches nothing instead of IS NULL
        auth('vendor')->logout();
        auth('vendor_employee')->logout();
        StoreContext::forget();
        $this->assertSame(0, (int) Helpers::get_vendor_id());
        $this->assertSame(0, StoreContext::vendorId());
    }

    public function test_json_array_decodes_every_shape_the_helper_did(): void
    {
        $this->assertSame(['a' => 1], JsonArray::decode(['a' => 1]), 'an array passes straight through');
        $this->assertSame(['a' => 1], JsonArray::decode((object) ['a' => 1]), 'an object round-trips through JSON');
        $this->assertSame(['a' => 1], JsonArray::decode('{"a":1}'), 'a JSON string decodes');
        $this->assertSame([1, 2], JsonArray::decode('[1,2]'));

        $this->assertSame([], JsonArray::decode(''), 'empty string gives the default');
        $this->assertSame([], JsonArray::decode(null));
        $this->assertSame([], JsonArray::decode(42), 'a non-string scalar gives the default');
        $this->assertSame([], JsonArray::decode('not json'), 'undecodable gives the default');
        $this->assertSame([], JsonArray::decode('"just a string"'), 'valid JSON that is not an array gives the default');
        $this->assertSame([], JsonArray::decode('5'));

        $this->assertSame(['d'], JsonArray::decode('nope', ['d']), 'the caller\'s default is honoured');
        $this->assertSame(['d'], JsonArray::decode(null, ['d']));
    }

    public function test_the_json_helper_remains_a_pure_delegate(): void
    {
        foreach ([['a' => 1], '{"a":1}', '', null, 'bad', (object) ['x' => 2]] as $value) {
            $this->assertSame(JsonArray::decode($value), Helpers::decodeJsonToArray($value));
            $this->assertSame(JsonArray::decode($value, ['z']), Helpers::decodeJsonToArray($value, ['z']));
        }
    }

    public function test_the_store_data_helper_remains_a_pure_delegate(): void
    {
        $vendor = $this->ownerWhereTheCopyApplies();
        $this->actingAs($vendor, 'vendor');

        $this->assertSame(
            app(PanelStoreService::class)->storeData()->id,
            Helpers::get_store_data()->id
        );

        $this->assertInstanceOf(Store::class, Helpers::get_store_data());
    }
}
