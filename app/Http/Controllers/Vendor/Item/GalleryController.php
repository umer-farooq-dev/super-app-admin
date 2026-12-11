<?php

namespace App\Http\Controllers\Vendor\Item;

use App\Http\Controllers\BaseController;
use App\Services\Item\CategoryService;
use App\Services\Item\ItemService;
use App\Services\System\BusinessSettingService;
use App\Support\Vendor\StoreContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use App\Traits\Item\PharmacyBranchTrait;
use Brian2694\Toastr\Facades\Toastr;

/**
 * The product gallery: browse approved items in the store's module and copy one into your own menu.
 *
 * Split out of Vendor/ItemController (Phase 3, doc section 26.2). How wide the browsing goes is the
 * admin's `access_all_products` setting, read here and handed to the service as a plain answer so
 * the service stays an item question rather than a settings one.
 */
class GalleryController extends BaseController
{
    use PharmacyBranchTrait;

    public function __construct(
        protected ItemService $itemService,
        protected CategoryService $categoryService,
        protected BusinessSettingService $businessSettingService,
    ) {
    }

    public function index(?Request $request): View|RedirectResponse
    {
        if (! StoreContext::store()?->item_section) {
            Toastr::warning(translate('messages.Permission denied'));

            return redirect()->route('vendor.item.list');
        }

        if ($this->isPharmacyStore()) {
            return $this->pharmacy(PharmacyItemController::class, 'gallery');
        }

        $store = StoreContext::requireStore();
        $categoryId = $request?->query('category_id', 'all') ?? 'all';
        $type = $request?->query('type', 'all') ?? 'all';

        $items = $this->itemService->getGalleryList(
            filters: [
                'search' => $request?->input('search'),
                'category_id' => $categoryId,
                'type' => $type,
                'module_id' => $store->module_id,
            ],
            paginate: ['per_page' => 15, 'page' => (int) ($request?->query('page') ?: 1)],
            allStores: $this->allStores(),
        );

        // Every row is in this store's module, which the layout has already hydrated, so the
        // relation is attached from there instead of being queried per row. Done after pagination
        // so a later read cannot re-hydrate it either.
        $store->loadMissing('module');
        $items->getCollection()->each(fn ($item) => $item->setRelation('module', $store->module));

        return view('vendor-views.product.product_gallery', [
            'items' => $items,
            'category' => is_numeric($categoryId)
                ? ($this->categoryService->findBasicById($categoryId) ?? abort(404))
                : null,
            'type' => $type,
        ]);
    }

    public function itemView(Request $request, string $id): JsonResponse
    {
        if (! StoreContext::store()?->item_section) {
            return response()->json(['errors' => [['code' => 'item_section', 'message' => translate('messages.Permission denied')]]], 403);
        }

        $item = $this->itemService->findGalleryDetail($id, $this->allStores(), StoreContext::id());

        return response()->json([
            'view' => view('vendor-views.product.partials._view_gallery_item', ['item' => $item])->render(),
        ]);
    }

    /** The admin's `access_all_products` switch: may this vendor browse beyond their own catalogue? */
    private function allStores(): bool
    {
        return (int) $this->businessSettingService->value('access_all_products') === 1;
    }
}
