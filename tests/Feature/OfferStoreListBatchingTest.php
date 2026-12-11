<?php

namespace Tests\Feature;

use App\Models\Store;
use App\Services\Store\StoreService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * The offers list builds its cards through StoreListResource::renderList(), which looks up the
 * offers, top categories, BOGO, bundles and coupons for the WHOLE page in one pass.
 *
 * It used to build a resource per store instead, so every one of those `store_id IN (...)`
 * lookups ran once per card — a page of fifty stores meant hundreds of round trips. The
 * lazy-load sweep cannot catch a return to that: the relations are loaded, just one store at a
 * time. So the guard here is the shape of the cost, not the shape of the payload: adding a store
 * to the page must not add queries.
 */
class OfferStoreListBatchingTest extends TestCase
{
    use DatabaseTransactions;

    private int $zoneId;

    private int $moduleId;

    protected function setUp(): void
    {
        parent::setUp();

        // A zone and module that actually has two or more stores on offer, since the point of the
        // test is the difference between one card and two.
        $group = Store::withoutGlobalScopes()
            ->whereHas('items', fn ($q) => $q->active())
            ->whereHas('discount', fn ($q) => $q->validate())
            ->get(['id', 'zone_id', 'module_id'])
            ->groupBy(fn ($store) => $store->zone_id.'/'.$store->module_id)
            ->first(fn ($stores) => $stores->count() >= 2);

        if (! $group) {
            $this->markTestSkipped('dataset needs a zone and module with two discounted stores');
        }

        $this->zoneId = (int) $group->first()->zone_id;
        $this->moduleId = (int) $group->first()->module_id;
    }

    /** Queries for a page of `$perPage` stores. */
    private function cost(int $perPage): array
    {
        $queries = 0;
        DB::listen($counter = function () use (&$queries) {
            $queries++;
        });

        $page = app(StoreService::class)->getOfferList([
            'module_id' => $this->moduleId,
            'zone_ids' => [$this->zoneId],
            'longitude' => 90.37,
            'latitude' => 23.79,
        ], ['per_page' => $perPage]);

        $rows = $page->getCollection()->count();

        // Laravel has no removeListener, so each call would otherwise keep counting into the next.
        DB::setEventDispatcher(clone DB::getEventDispatcher());
        unset($counter);

        return [$rows, $queries];
    }

    public function test_a_second_store_on_the_page_costs_no_extra_queries(): void
    {
        // The first call of the process also pays for settings and config rows that are then held
        // in memory, which would make one store look dearer than two. Warm those up first so the
        // two measurements differ only by the store count.
        $this->cost(1);

        [$oneRow, $oneCost] = $this->cost(1);
        [$twoRows, $twoCost] = $this->cost(2);

        $this->assertSame(1, $oneRow);
        $this->assertSame(2, $twoRows, 'the dataset must really put two stores on the page');

        $this->assertSame(
            $oneCost,
            $twoCost,
            "the page must batch its lookups: 1 store cost {$oneCost} queries and 2 cost {$twoCost}"
        );
    }

    /** The batching must not have changed what a card says. */
    public function test_a_card_still_carries_its_own_items_and_the_shared_lookups(): void
    {
        $rows = app(StoreService::class)->getOfferList([
            'module_id' => $this->moduleId,
            'zone_ids' => [$this->zoneId],
            'longitude' => 90.37,
            'latitude' => 23.79,
        ], ['per_page' => 2])->getCollection()->all();

        foreach (['offers', 'bogo_offers', 'bundles', 'coupons', 'category_ids'] as $key) {
            $this->assertArrayHasKey($key, $rows[0], "`{$key}` comes from the batched pass");
        }

        $this->assertArrayHasKey('current_opening_time', $rows[0], 'schedules must be eager loaded');

        // top_items is the one thing that differs per card, so the two must not be the same list.
        $this->assertNotEquals(
            array_column($rows[0]['top_items'], 'id'),
            array_column($rows[1]['top_items'], 'id'),
            'per-store options must not leak across cards'
        );
    }
}
