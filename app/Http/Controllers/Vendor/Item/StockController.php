<?php

namespace App\Http\Controllers\Vendor\Item;

use App\Http\Controllers\BaseController;
use App\Services\Item\CategoryService;
use App\Services\Item\ItemService;
use App\Services\System\CurrencyService;
use App\Support\Vendor\StoreContext;
use Brian2694\Toastr\Facades\Toastr;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use App\Traits\Item\PharmacyBranchTrait;

/**
 * The store's low-stock screen: which items are near running out, and editing their counts.
 *
 * Split out of the 2,374-line Vendor/ItemController (Phase 3, doc section 26.2). The list query it
 * used to run inline was already in ItemService::getLowStockList() for the vendor API -- the same
 * `withStorage`, category filter, `type()` scope, `stock <= warning` and ordering -- so this is a
 * de-duplication rather than new code. The warning level comes from
 * StoreConfigService::findLowStockWarningLevel(), which already answers null unless the store
 * switched `show_low_stock_count` on, matching the old inline check exactly.
 */
class StockController extends BaseController
{
    use PharmacyBranchTrait;

    public function __construct(
        protected ItemService $itemService,
        protected CategoryService $categoryService,
        protected CurrencyService $currencyService,
    ) {
    }

    public function index(?Request $request): View|RedirectResponse
    {
        if ($this->isPharmacyStore()) {
            return $this->pharmacy(PharmacyStoreItemController::class, 'lowStock');
        }

        $categoryId = $request?->query('category_id', 'all') ?? 'all';
        $type = $request?->query('type', 'all') ?? 'all';

        $items = $this->lowStock($categoryId, $type, (int) ($request?->query('page') ?: 1));

        $category = is_numeric($categoryId)
            ? ($this->categoryService->findBasicById($categoryId) ?? abort(404))
            : null;

        return view('vendor-views.product.stock_limit_list', [
            'items' => $items,
            'category' => $category,
            'type' => $type,
            'priceLabels' => $this->priceLabels($items),
        ]);
    }

    /**
     * The same rows, for the list's ajax search box.
     *
     * This endpoint was registered but had no method behind it, so the search box answered 500 (doc
     * section 26.5). The shape is the one the form already expects: `{view: "<rows>"}`.
     */
    public function search(Request $request): JsonResponse
    {
        if ($this->isPharmacyStore()) {
            return response()->json(['message' => translate('messages.Pharmacy stores search low stock from the stock list page')], 422);
        }

        $items = $this->lowStock(
            $request->input('category_id', 'all'),
            $request->input('type', 'all'),
            page: 1,
            search: $request->input('search'),
        );

        return response()->json([
            'view' => view('vendor-views.product.partials._stock_limit_rows', [
                'items' => $items,
                'priceLabels' => $this->priceLabels($items),
            ])->render(),
        ]);
    }

    /** The stock form for one item, opened in a modal. */
    public function getStock(Request $request): JsonResponse
    {
        if ($this->isPharmacyStore()) {
            return $this->pharmacy(PharmacyStoreItemController::class, 'stockEdit');
        }

        $item = $this->itemService->findForStore($request['id'], StoreContext::id()) ?? abort(404);

        return response()->json([
            'view' => view('admin-views.product.partials._get_stock_data', ['product' => $item])->render(),
        ]);
    }

    public function stockUpdate(Request $request): RedirectResponse
    {
        if ($this->isPharmacyStore()) {
            return $this->pharmacy(PharmacyStoreItemController::class, 'stockUpdate');
        }

        $result = $this->itemService->updateStockForStore($request->all(), StoreContext::requireStore());

        if (($result['status_code'] ?? 200) >= 400) {
            Toastr::error($result['message']);

            return back();
        }

        Toastr::success($result['message']);

        return back();
    }

    private function lowStock(mixed $categoryId, mixed $type, int $page, ?string $search = null)
    {
        $items = $this->itemService->getLowStockList(
            filters: [
                'store_id' => StoreContext::id(),
                'category_id' => $categoryId,
                'type' => $type,
                'search' => $search,
            ],
            paginate: ['per_page' => (int) config('default_pagination'), 'page' => $page],
        );

        // The rows print the category name, and `category` is not in the service's payload relation
        // set -- it is loaded here rather than added there, because the only other caller is the
        // vendor API's stock list and ProductListResource does not read the relation.
        // A store with no low-stock warning level gets an empty plain-collection page, which has
        // no loadMissing(); there is nothing to load then.
        if ($items->isNotEmpty()) {
            $items->getCollection()->loadMissing('category');
        }

        return $items;
    }

    /** Finished currency strings, keyed by item id, so the row partial prints no class calls (D11). */
    private function priceLabels($items): array
    {
        $labels = [];

        foreach ($items as $item) {
            $labels[$item->id] = $this->currencyService->format($item->price);
        }

        return $labels;
    }
}
