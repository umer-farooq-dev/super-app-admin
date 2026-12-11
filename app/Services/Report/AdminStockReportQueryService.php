<?php

namespace App\Services\Report;

use App\Models\Item;
use App\Scopes\StoreScope;
use App\Services\BaseService;

/**
 * The queries behind the admin stock and low-stock report screens.
 *
 * Two screens, two exports and a search box built the same chain by hand five times -- the store
 * scope lifted, the store and its zone eager-loaded, then a module filter, a zone filter, a store
 * filter, a name search and `orderBy('stock')` (doc section 101). The filters were identical in all
 * five; only the module condition and the low-stock condition differed, which is why there are four
 * methods here rather than one with flags.
 *
 * Each returns the query, not rows. `withStorage()` stays with the caller: the two screens apply it
 * because they render item images, the exports and the search box did not, and a scope added after
 * `orderBy` reaches the same SQL.
 *
 * `StoreScope` is lifted on all five because these are admin screens: they report across every
 * store, not the one a vendor session is pinned to.
 */
class AdminStockReportQueryService extends BaseService
{
    /** The low-stock screen and its export: every stocked module except food. */
    public function nonFoodStockQuery(mixed $moduleId, mixed $zone, mixed $store, array $key)
    {
        return $this->lowStockOnly($this->nonFoodBase($moduleId, $zone, $store, $key));
    }

    /** The stock report: the module type the admin is currently looking at, not every non-food one. */
    public function currentModuleStockQuery(mixed $moduleId, mixed $zone, mixed $store, array $key)
    {
        $query = $this->base()
            ->whereHas('store.module', function ($query) {
                $query->where('module_type', config('module.current_module_type'));
            });

        return $this->lowStockOnly($this->filters($query, $moduleId, $zone, $store, $key));
    }

    /**
     * The stock export, whose module filter is an either/or rather than an and.
     *
     * A module id -- from the request, else the one the session is on -- replaces the non-food
     * condition instead of narrowing it. The other four apply both, so this cannot share their
     * shape without changing which rows it exports.
     */
    public function exportStockQuery(mixed $moduleId, mixed $zone, mixed $store, array $key)
    {
        $query = $this->base()
            ->when($moduleId, function ($query) use ($moduleId) {
                return $query->module($moduleId);
            }, function ($query) {
                return $query->whereHas('store.module', function ($q) {
                    $q->where('module_type', '!=', 'food');
                });
            });

        return $this->lowStockOnly($this->filters($query, null, $zone, $store, $key));
    }

    /**
     * The search box above the low-stock screen.
     *
     * The same query as the screen it sits on. It used to omit the low-stock condition, so it
     * answered with up to 220 items where the screen listed 37 -- 183 rows the report excludes,
     * rendered in the report's own table complete with its "edit quantity" action (D-94).
     *
     * Every other search box in this controller narrows its own screen's query; this one escaped
     * its report. Note the method is currently unreachable: the only thing that posts to it is a
     * handler in `low-stock-report.blade.php` bound to `#search-form`, an id no element on that
     * page carries, so the box submits as a plain GET to the screen instead. The fix is here
     * rather than in the view because the query being wrong is the defect -- wiring the handler up
     * is a separate decision.
     */
    public function stockSearchQuery(mixed $moduleId, mixed $zone, mixed $store, array $key)
    {
        return $this->lowStockOnly($this->nonFoodBase($moduleId, $zone, $store, $key));
    }

    private function nonFoodBase(mixed $moduleId, mixed $zone, mixed $store, array $key)
    {
        $query = $this->base()
            ->whereHas('store.module', function ($query) {
                $query->where('module_type', '!=', 'food');
            });

        return $this->filters($query, $moduleId, $zone, $store, $key);
    }

    /**
     * The store and its zone, eager-loaded.
     *
     * Three of the five spelled this `with(['store', 'store.zone'])` and two
     * `with(['store' => fn ($q) => $q->with('zone')])`. Both load the store and then its zone, in
     * the same two queries, so one spelling serves all five.
     */
    private function base()
    {
        return Item::withoutGlobalScope(StoreScope::class)->with(['store', 'store.zone']);
    }

    /** The four filters every one of the five screens applies, in the order they applied them. */
    private function filters($query, mixed $moduleId, mixed $zone, mixed $store, array $key)
    {
        return $query
            ->when($moduleId, function ($query) use ($moduleId) {
                return $query->module($moduleId);
            })
            ->when(isset($zone), function ($query) use ($zone) {
                return $query->whereIn('store_id', $zone->stores->pluck('id'));
            })
            ->when(isset($store), function ($query) use ($store) {
                return $query->where('store_id', $store->id);
            })
            ->when(count($key), function ($query) use ($key) {
                return $query->where(function ($q) use ($key) {
                    foreach ($key as $value) {
                        $q->orWhere('name', 'like', "%{$value}%");
                    }
                });
            })
            ->orderBy('stock');
    }

    /**
     * At or below the store's own warning threshold, or out of stock entirely.
     *
     * `orwhere` rather than a nested group, as it was: the column comparison and the zero check sit
     * at the same level inside this relation's existence subquery.
     */
    private function lowStockOnly($query)
    {
        return $query->whereHas('store.StoreConfig', function ($query) {
            $query->whereColumn('items.stock', '<=', 'store_configs.minimum_stock_for_warning')->orwhere('items.stock', 0);
        });
    }
}
