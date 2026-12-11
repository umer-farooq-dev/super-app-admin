<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Item;
use App\Models\Store;
use App\Models\Zone;
use App\Scopes\StoreScope;
use App\Services\Report\AdminStockReportQueryService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * The admin stock and low-stock report screens, their exports, and the search box above them.
 *
 * Five near-copy queries became four service methods. The two risks that creates are a module
 * condition applied to the wrong screen and a low-stock condition applied to the wrong one, and
 * neither shows on the page -- both just change which rows appear. These tests count rows.
 */
class AdminStockReportScreensTest extends TestCase
{
    use DatabaseTransactions;

    private function service(): AdminStockReportQueryService
    {
        return app(AdminStockReportQueryService::class);
    }

    private function asAdmin()
    {
        $admin = Admin::where('role_id', 1)->first();
        if (! $admin) {
            $this->markTestSkipped('no admin to act as');
        }

        return $this->actingAs($admin, 'admin')
            ->withSession(['admin_login' => $admin->id, 'login_remember_token' => $admin->login_remember_token]);
    }

    /** The low-stock condition, written out here so the test does not borrow the service's copy. */
    private function lowStockCount($query): int
    {
        return $query->whereHas('store.StoreConfig', function ($q) {
            $q->whereColumn('items.stock', '<=', 'store_configs.minimum_stock_for_warning')->orwhere('items.stock', 0);
        })->count();
    }

    private function items()
    {
        return Item::withoutGlobalScope(StoreScope::class);
    }

    private function nonFood($query)
    {
        return $query->whereHas('store.module', fn ($q) => $q->where('module_type', '!=', 'food'));
    }

    public function test_the_low_stock_screens_list_only_low_stock_items(): void
    {
        $expected = $this->lowStockCount($this->nonFood($this->items()));
        $this->assertGreaterThan(0, $expected, 'no low-stock non-food items, so this asserts nothing');

        $this->assertSame($expected, $this->service()->nonFoodStockQuery(null, null, null, [])->count());
    }

    /** Worst stock first is the point of the screen, and counting rows does not notice losing it. */
    public function test_every_stock_query_puts_the_lowest_stock_first(): void
    {
        config(['module.current_module_type' => 'food']);

        $queries = [
            'low stock' => fn () => $this->service()->nonFoodStockQuery(null, null, null, []),
            'stock report' => fn () => $this->service()->currentModuleStockQuery(null, null, null, []),
            'export' => fn () => $this->service()->exportStockQuery(null, null, null, []),
            'search box' => fn () => $this->service()->stockSearchQuery(null, null, null, []),
        ];

        foreach ($queries as $label => $build) {
            $stocks = $build()->limit(30)->pluck('stock')->all();
            if (count($stocks) < 2) {
                continue;
            }

            $sorted = $stocks;
            sort($sorted, SORT_NUMERIC);
            $this->assertSame($sorted, $stocks, "the {$label} query is not ordered by stock");
        }
    }

    /**
     * The export's module filter replaces the non-food condition; the screen's narrows it.
     *
     * A food module id is the case that tells them apart: the screen must answer with nothing,
     * because a food module is not a non-food one, while the export must answer with the food
     * module's low-stock items.
     */
    public function test_the_export_module_filter_replaces_the_non_food_condition(): void
    {
        $foodModuleId = Item::withoutGlobalScope(StoreScope::class)
            ->whereHas('store.module', fn ($q) => $q->where('module_type', 'food'))
            ->value('module_id');

        if (! $foodModuleId) {
            $this->markTestSkipped('no food module with items');
        }

        $foodLowStock = $this->lowStockCount($this->items()->where('module_id', $foodModuleId));
        $this->assertGreaterThan(0, $foodLowStock, 'no low-stock food items, so this asserts nothing');

        $this->assertSame(
            0,
            $this->service()->nonFoodStockQuery($foodModuleId, null, null, [])->count(),
            'the screen must apply both the non-food condition and the module filter'
        );
        $this->assertSame(
            $foodLowStock,
            $this->service()->exportStockQuery($foodModuleId, null, null, [])->count(),
            'the export must apply the module filter instead of the non-food condition'
        );
        $this->assertSame(
            $this->lowStockCount($this->nonFood($this->items())),
            $this->service()->exportStockQuery(null, null, null, [])->count(),
            'with no module id the export falls back to the non-food condition'
        );
    }

    public function test_the_stock_report_follows_the_module_type_the_admin_is_on(): void
    {
        config(['module.current_module_type' => 'food']);
        $onFood = $this->service()->currentModuleStockQuery(null, null, null, [])->count();

        config(['module.current_module_type' => 'grocery']);
        $onGrocery = $this->service()->currentModuleStockQuery(null, null, null, [])->count();

        $expectedFood = $this->lowStockCount(
            $this->items()->whereHas('store.module', fn ($q) => $q->where('module_type', 'food'))
        );
        $this->assertSame($expectedFood, $onFood);
        $this->assertNotSame($onFood, $onGrocery, 'the screen ignored the module type it is on');
    }

    /**
     * D-94, fixed: the search box answers with the same rows as the screen it sits on.
     *
     * It used to omit the low-stock condition, so it returned up to 220 items where the screen
     * listed 37 -- and rendered them in the report's own table, with its "edit quantity" action.
     * An item with 5,000 in stock was reachable through a search on the Limited Stock Report.
     */
    public function test_the_search_box_answers_with_the_same_rows_as_its_screen(): void
    {
        $screen = $this->service()->nonFoodStockQuery(null, null, null, []);
        $box = $this->service()->stockSearchQuery(null, null, null, []);

        $this->assertSame($screen->count(), $box->count(), 'the box and its screen must agree');
        $this->assertSame(
            $screen->pluck('id')->all(),
            $box->pluck('id')->all(),
            'the box and its screen must return the same rows in the same order'
        );
    }

    /** No row the box returns may be above its store's warning level. */
    public function test_the_search_box_returns_only_low_stock_items(): void
    {
        $rows = $this->service()->stockSearchQuery(null, null, null, [])->with('store.storeConfig')->get();

        if ($rows->isEmpty()) {
            $this->markTestSkipped('no low-stock items to check');
        }

        foreach ($rows as $item) {
            $warn = $item->store?->storeConfig?->minimum_stock_for_warning;
            if ($warn === null) {
                continue;
            }

            $this->assertTrue(
                $item->stock <= $warn || (int) $item->stock === 0,
                "item {$item->id} has stock {$item->stock} against a warning level of {$warn}, so it is not low on stock"
            );
        }
    }

    public function test_a_zone_or_store_filter_reaches_every_stock_query(): void
    {
        $zone = Zone::first();
        $store = Store::withoutGlobalScopes()->first();

        if (! $zone || ! $store) {
            $this->markTestSkipped('no zone or store to filter by');
        }

        $byStore = $this->service()->nonFoodStockQuery(null, null, $store, [])->count();
        $this->assertSame(
            $this->lowStockCount($this->nonFood($this->items())->where('store_id', $store->id)),
            $byStore,
            'the store filter did not reach the query'
        );

        // Asserting the filtered count matches is not enough on its own: the biggest zone here
        // holds every low-stock store, so dropping the filter would give the same number. Find a
        // zone whose count actually differs from the unfiltered one and assert against that.
        //
        // The candidate zones are searched by id and the chosen one re-read with findOrFail,
        // because that is how the controller gets it. A zone taken out of a collection would make
        // the service's `$zone->stores` a lazy load, and the guard only exempts a model fetched on
        // its own -- a test that iterated `Zone::all()` would fail on a path production never takes.
        $unfiltered = $this->lowStockCount($this->nonFood($this->items()));
        $narrowing = null;
        foreach (Zone::pluck('id') as $candidateId) {
            $storeIds = Store::withoutGlobalScopes()->where('zone_id', $candidateId)->pluck('id');
            $expected = $this->lowStockCount($this->nonFood($this->items())->whereIn('store_id', $storeIds));
            if ($expected !== $unfiltered) {
                $narrowing = [Zone::findOrFail($candidateId), $expected];
                break;
            }
        }

        if ($narrowing === null) {
            $this->markTestSkipped('every zone holds every low-stock store, so a zone filter cannot be told apart');
        }

        [$narrowingZone, $expectedInZone] = $narrowing;
        $actual = $this->service()->nonFoodStockQuery(null, $narrowingZone, null, [])->count();
        $this->assertSame($expectedInZone, $actual, 'the zone filter did not reach the query');
        $this->assertNotSame($unfiltered, $actual, 'the zone filter was ignored');
    }

    public function test_a_name_search_narrows_every_stock_query(): void
    {
        $this->assertSame(0, $this->service()->nonFoodStockQuery(null, null, null, ['zzqqxx'])->count());
        $this->assertSame(0, $this->service()->exportStockQuery(null, null, null, ['zzqqxx'])->count());
        $this->assertSame(0, $this->service()->stockSearchQuery(null, null, null, ['zzqqxx'])->count());

        config(['module.current_module_type' => 'food']);
        $this->assertSame(0, $this->service()->currentModuleStockQuery(null, null, null, ['zzqqxx'])->count());
    }

    /**
     * D-95: both exports read `$item->module->module_name` and `$item?->unit?->unit` in
     * `file-exports/limited-stock-report.blade.php` while loading neither relation. With lazy
     * loading disabled every call threw, so both exports were a 500 on every request.
     */
    public function test_both_stock_exports_download(): void
    {
        foreach ([
            'admin/transactions/report/low-stock-wise-report-search',
            'admin/transactions/report/stock-wise-report-search',
        ] as $export) {
            $response = $this->asAdmin()->get($export.'?type=excel');
            $response->assertOk();
            $this->assertNotSame('', $response->streamedContent(), "{$export} produced an empty file");
        }
    }

    public function test_every_stock_screen_opens(): void
    {
        foreach ([
            'admin/report/stock-report',
            'admin/transactions/report/low-stock-report',
        ] as $screen) {
            $this->asAdmin()->get($screen)->assertOk();
            $this->asAdmin()->get($screen.'?zone_id=1&search=a')->assertOk();
        }

        $this->asAdmin()->post('admin/transactions/report/low-stock-report', ['search' => 'a'])->assertOk();
    }
}
