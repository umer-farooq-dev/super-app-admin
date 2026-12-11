<?php

namespace App\Http\Controllers\Vendor\Item;

use App\Http\Controllers\Controller;
use App\Http\Requests\Pharmacy\PharmacyStoreItemStockRequest;
use App\Http\Requests\Pharmacy\VendorPharmacyStoreItemRequest;
use App\Models\PharmacyStoreItem;
use App\Services\Item\PharmacyItemService;
use App\Services\Item\PharmacyStoreItemService;
use Brian2694\Toastr\Facades\Toastr;
use App\Support\Vendor\StoreContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use App\Services\Store\StoreCategoryService;

class PharmacyStoreItemController extends Controller
{
    public function __construct(
        protected PharmacyStoreItemService $pharmacyStoreItemService,
        protected PharmacyItemService $pharmacyItemService,
    ) {
    }

    public function create(string|int $itemId): JsonResponse
    {
        return $this->drawer($itemId);
    }

    public function edit(string|int $id): JsonResponse
    {
        $storeItem = $this->pharmacyStoreItemService->findForStore($this->storeId(), $id);

        abort_unless($storeItem, 404);

        return $this->drawer($storeItem->item_id, $storeItem);
    }

    public function store(VendorPharmacyStoreItemRequest $request, string|int $itemId): RedirectResponse
    {
        $item = $this->pharmacyItemService->find($this->moduleId(), $itemId);

        abort_unless($item, 404);

        if (! $item->is_approved) {
            Toastr::error(translate('messages.This medicine is waiting for admin approval and cannot be added yet'));

            return back();
        }

        if (! $item->status) {
            Toastr::error(translate('messages.This medicine is disabled by the admin and cannot be added'));

            return back();
        }

        if ($error = $this->pharmacyStoreItemService->storeLimitError(StoreContext::store(), adding: true)) {
            Toastr::warning($error);

            return back();
        }

        $this->pharmacyStoreItemService->create($item->id, $request->payload());

        Toastr::success(translate('messages.Item added to your store'));

        return back();
    }

    public function update(VendorPharmacyStoreItemRequest $request, string|int $id): RedirectResponse
    {
        $storeItem = $this->pharmacyStoreItemService->findForStore($this->storeId(), $id);

        abort_unless($storeItem, 404);

        if ($error = $this->pharmacyStoreItemService->storeLimitError(StoreContext::store(), adding: false)) {
            Toastr::warning($error);

            return back();
        }

        $this->pharmacyStoreItemService->update($storeItem, $request->payload());

        Toastr::success(translate('messages.Item updated for your store'));

        return back();
    }

    public function updateStatus(Request $request): RedirectResponse
    {
        $storeItem = $this->pharmacyStoreItemService->findByItem($this->storeId(), $request['id']);

        if (! $storeItem) {
            Toastr::error(translate('messages.No data found'));

            return back();
        }

        if ($error = $this->pharmacyStoreItemService->storeLimitError(StoreContext::store(), adding: (bool) $request['status'])) {
            Toastr::warning($error);

            return back();
        }

        $this->pharmacyStoreItemService->updateStatus($storeItem, $request['status']);

        Toastr::success(translate('messages.Item status updated'));

        return back();
    }

    public function updateRecommended(Request $request): RedirectResponse
    {
        $storeItem = $this->pharmacyStoreItemService->findByItem($this->storeId(), $request['id']);

        if (! $storeItem) {
            Toastr::error(translate('messages.No data found'));

            return back();
        }

        if ($error = $this->pharmacyStoreItemService->storeLimitError(StoreContext::store(), adding: false)) {
            Toastr::warning($error);

            return back();
        }

        $this->pharmacyStoreItemService->updateRecommended($storeItem, $request['status']);

        Toastr::success(translate('Item recommendation updated!'));

        return back();
    }

    public function lowStock(Request $request): View
    {
        return view('vendor-views.product.pharmacy-item.stock-report', [
            'storeItems' => $this->pharmacyStoreItemService->getLowStockList(
                moduleId: $this->moduleId(),
                filters: ['store_id' => $this->storeId(), 'search' => $request->input('search')],
                paginate: ['per_page' => config('default_pagination'), 'page' => $request->input('page', 1)],
            )->withQueryString(),
        ]);
    }

    public function stockEdit(Request $request): JsonResponse
    {
        $storeItem = $this->pharmacyStoreItemService->findByItem($this->storeId(), $request->query('id'));

        abort_unless($storeItem, 404);

        return response()->json([
            'view' => view('admin-views.product.pharmacy-item.partials._stock-form', [
                'storeItem' => $storeItem,
                'action' => route('vendor.item.stock-update'),
                'productId' => $storeItem->item_id,
            ])->render(),
        ]);
    }

    public function stockUpdate(PharmacyStoreItemStockRequest $request): RedirectResponse
    {
        $storeItem = $this->pharmacyStoreItemService->findByItem($this->storeId(), $request->input('product_id'));

        abort_unless($storeItem, 404);

        $this->pharmacyStoreItemService->updateStock($storeItem, (int) $request->input('stock', 0), $request->input('variation_stock', []));

        Toastr::success(translate('messages.Stock updated successfully'));

        return back();
    }

    private function drawer(int|string $itemId, ?PharmacyStoreItem $storeItem = null): JsonResponse
    {
        $item = $this->pharmacyItemService->find($this->moduleId(), $itemId);

        abort_unless($item, 404);

        return response()->json([
            'view' => view('admin-views.product.pharmacy-item.partials._store-drawer', [
                'item' => $item,
                'storeItem' => $storeItem,
                'variations' => $this->pharmacyStoreItemService->drawerVariations($item, $storeItem),
                'excludeStoreIds' => [],
                'storeCategoryEnabled' => app(StoreCategoryService::class)->featureEnabled(),
                'storeCategories' => $this->pharmacyStoreItemService->storeCategoryOptions($this->storeId()),
                'routes' => [
                    'action' => $storeItem ? route('vendor.pharmacy-item.store-item.update', [$storeItem->id]) : route('vendor.pharmacy-item.store-item.store', [$item->id]),
                    'stores' => null,
                ],
            ])->render(),
        ]);
    }

    private function storeId(): int
    {
        return (int) StoreContext::id();
    }

    private function moduleId(): int
    {
        $store = StoreContext::store();

        abort_unless($store?->module_type === 'pharmacy', 404, translate('messages.This page is only available in the pharmacy module'));

        return (int) $store->module_id;
    }
}
