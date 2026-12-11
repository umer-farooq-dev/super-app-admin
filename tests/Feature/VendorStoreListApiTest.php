<?php

namespace Tests\Feature;

use App\Models\Store;
use App\Models\Vendor;
use App\Support\Cache\ApiCache;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * "More from same Vendor" — the storefront panel that shows who runs a store and what else they
 * run. One endpoint, `stores/vendor-stores`, scoped the same way every other customer listing is
 * plus two rules of its own: the module in play, and approval.
 */
class VendorStoreListApiTest extends TestCase
{
    use DatabaseTransactions;

    private const URL = '/api/v1/stores/vendor-stores';

    private Store $store;

    protected function setUp(): void
    {
        parent::setUp();

        $usable = Store::withoutGlobalScopes()
            ->where('approval_status', Store::APPROVAL_APPROVED)
            ->where('status', 1)
            ->whereNotNull('zone_id')
            ->whereNotNull('module_id')
            ->whereNotNull('vendor_id');

        // Prefer a vendor who runs more than one store in one module and zone: that is the case
        // the panel exists for, and the only one in which the module and approval rules show.
        // Counted over ALL of that vendor's stores, whatever their approval -- the sibling is
        // what the approval test needs, and a pending one is exactly what it wants to find.
        $crowded = Store::withoutGlobalScopes()
            ->selectRaw('vendor_id, module_id, zone_id')
            ->whereNotNull('zone_id')
            ->whereNotNull('module_id')
            ->whereNotNull('vendor_id')
            ->groupBy('vendor_id', 'module_id', 'zone_id')
            ->havingRaw('count(*) > 1')
            ->get()
            ->first(fn ($row) => (clone $usable)
                ->where('vendor_id', $row->vendor_id)
                ->where('module_id', $row->module_id)
                ->where('zone_id', $row->zone_id)
                ->exists());

        $store = $crowded
            ? (clone $usable)
                ->where('vendor_id', $crowded->vendor_id)
                ->where('module_id', $crowded->module_id)
                ->where('zone_id', $crowded->zone_id)
                ->first()
            : $usable->first();

        if (! $store) {
            $this->markTestSkipped('dataset needs an approved store with a vendor, zone and module');
        }

        $this->store = $store;
    }

    /** The headers a storefront request carries: where the customer is, and what they are browsing. */
    private function headers(?int $moduleId = null): array
    {
        return [
            'Accept' => 'application/json',
            'moduleId' => (string) ($moduleId ?? $this->store->module_id),
            'zoneId' => json_encode([$this->store->zone_id]),
            'latitude' => (string) $this->store->latitude,
            'longitude' => (string) $this->store->longitude,
        ];
    }

    /**
     * The endpoint caches its payload, and two calls in a test look identical to that cache.
     * Production wants the cache; a test that changes a store between two calls has to see the
     * second one, so the group is dropped first.
     */
    private function fetch(array $query, ?int $moduleId = null)
    {
        ApiCache::bust(...ApiCache::tagsFor('api.vendor_stores'));

        return $this->getJson(self::URL.'?'.http_build_query($query), $this->headers($moduleId));
    }

    public function test_it_returns_the_vendor_and_their_stores(): void
    {
        $response = $this->fetch(['vendor_id' => $this->store->vendor_id])->assertOk();

        $vendor = Vendor::findOrFail($this->store->vendor_id);

        $response
            ->assertJsonPath('content.vendor.id', (int) $vendor->id)
            ->assertJsonPath('content.vendor.name', trim($vendor->f_name.' '.$vendor->l_name))
            ->assertJsonPath('content.vendor.phone', $vendor->phone)
            ->assertJsonPath('content.vendor.email', $vendor->email);

        $this->assertContains(
            (int) $this->store->id,
            array_column($response->json('content.stores'), 'id'),
            'the store the panel was opened from belongs in the list'
        );
    }

    /** Every field the off-canvas draws has to be in the payload, or the panel renders blanks. */
    public function test_each_store_carries_what_the_panel_draws(): void
    {
        $store = $this->fetch(['vendor_id' => $this->store->vendor_id])->assertOk()->json('content.stores.0');

        foreach ([
            'id', 'name', 'logo_full_url', 'category_names', 'avg_rating', 'reviews_count',
            'delivery_time', 'min_delivery_time', 'max_delivery_time',
            'distance', 'distance_km', 'distance_label', 'open', 'module_id',
        ] as $key) {
            $this->assertArrayHasKey($key, $store, "the panel needs `{$key}`");
        }
    }

    public function test_the_count_is_the_whole_list_not_the_page(): void
    {
        $response = $this->fetch(['vendor_id' => $this->store->vendor_id])->assertOk();

        $this->assertSame(
            (int) $response->json('content.pagination.total'),
            (int) $response->json('content.total_stores'),
            'the heading count and the pagination total describe the same list'
        );
    }

    public function test_it_returns_only_stores_of_the_module_in_play(): void
    {
        $modules = array_column(
            $this->fetch(['vendor_id' => $this->store->vendor_id])->assertOk()->json('content.stores'),
            'module_id'
        );

        $this->assertNotEmpty($modules);
        $this->assertSame(
            [(int) $this->store->module_id],
            array_values(array_unique($modules)),
            'a customer browsing one module cannot act on this vendor’s stores in another'
        );
    }

    public function test_a_store_waiting_on_the_admin_is_not_listed(): void
    {
        $pending = Store::withoutGlobalScopes()
            ->where('vendor_id', $this->store->vendor_id)
            ->where('module_id', $this->store->module_id)
            ->where('zone_id', $this->store->zone_id)
            ->where('id', '!=', $this->store->id)
            ->first();

        if (! $pending) {
            $this->markTestSkipped('dataset needs a second store for this vendor in the same module');
        }

        // Make it sellable first and prove it IS listed, so the absence below is the approval
        // rule doing its job rather than the store being unreachable for some other reason --
        // `Active()` also wants a business model, and a store that never chose a plan has none.
        $pending->forceFill([
            'approval_status' => Store::APPROVAL_APPROVED,
            'status' => 1,
            'store_business_model' => 'commission',
        ])->saveQuietly();

        $before = array_column($this->fetch(['vendor_id' => $this->store->vendor_id])->json('content.stores'), 'id');

        $this->assertContains(
            (int) $pending->id,
            $before,
            'the sibling store has to be listed while approved for this test to mean anything'
        );

        // Now change the ONE thing under test. Everything else stays as it was above.
        $pending->forceFill(['approval_status' => Store::APPROVAL_PENDING])->saveQuietly();

        $ids = array_column($this->fetch(['vendor_id' => $this->store->vendor_id])->assertOk()->json('content.stores'), 'id');

        $this->assertNotContains(
            (int) $pending->id,
            $ids,
            'this listing reaches stores through their owner, which a pending store would otherwise walk through'
        );
    }

    /**
     * No manual cache bust here, on purpose: an edited store name has to reach the list through
     * the cache's own invalidation. The group used to be missing from config/api_cache.php, so
     * it was cached forever and the old name stayed.
     */
    public function test_an_edited_store_name_shows_without_clearing_the_cache_by_hand(): void
    {
        $query = self::URL.'?'.http_build_query(['vendor_id' => $this->store->vendor_id]);
        $nameOf = fn ($response) => collect($response->json('content.stores'))->firstWhere('id', $this->store->id)['name'] ?? null;

        ApiCache::bust(...ApiCache::tagsFor('api.vendor_stores'));
        $this->assertNotNull($nameOf($this->getJson($query, $this->headers())->assertOk()));

        $newName = 'Renamed '.uniqid();
        $this->store->forceFill(['name' => $newName])->save();
        DB::table('translations')
            ->where('translationable_type', Store::class)
            ->where('translationable_id', $this->store->id)
            ->where('key', 'name')
            ->update(['value' => $newName]);

        $this->assertSame($newName, $nameOf($this->getJson($query, $this->headers())->assertOk()));
    }

    public function test_an_unknown_vendor_is_refused_rather_than_answered_with_an_empty_list(): void
    {
        $this->fetch(['vendor_id' => PHP_INT_MAX])
            ->assertStatus(422)
            ->assertJsonPath('errors.0.code', 'vendor_id');
    }

    public function test_the_vendor_id_is_required(): void
    {
        $this->fetch([])->assertStatus(422)->assertJsonPath('errors.0.code', 'vendor_id');
    }

    /** The panel is for customers; nothing about the account itself belongs in it. */
    public function test_the_vendor_block_leaks_nothing_about_the_account(): void
    {
        $vendor = $this->fetch(['vendor_id' => $this->store->vendor_id])->assertOk()->json('content.vendor');

        foreach (['password', 'auth_token', 'status', 'approval_status', 'firebase_token', 'rejection_note'] as $key) {
            $this->assertArrayNotHasKey($key, $vendor);
        }
    }
}
