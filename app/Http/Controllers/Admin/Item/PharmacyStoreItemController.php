<?php

namespace App\Http\Controllers\Admin\Item;

use App\Exports\ListExport;
use App\Http\Controllers\BaseController;
use App\Http\Requests\Pharmacy\PharmacyStoreItemRequest;
use App\Models\PharmacyStoreItem;
use App\Services\Item\PharmacyItemService;
use App\Services\Item\PharmacyStoreItemService;
use Brian2694\Toastr\Facades\Toastr;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Config;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use App\Services\Store\StoreCategoryService;

class PharmacyStoreItemController extends BaseController
{
    public function __construct(
        protected PharmacyStoreItemService $pharmacyStoreItemService,
        protected PharmacyItemService $pharmacyItemService,
    ) {
    }

    public function index(?Request $request): RedirectResponse
    {
        return redirect()->route('admin.item.list');
    }

    public function create(string|int $itemId): JsonResponse
    {
        return $this->drawer($itemId);
    }

    public function edit(string|int $id): JsonResponse
    {
        $storeItem = $this->pharmacyStoreItemService->find($this->moduleId(), $id);

        abort_unless($storeItem, 404);

        return $this->drawer($storeItem->item_id, $storeItem);
    }

    public function store(PharmacyStoreItemRequest $request, string|int $itemId): RedirectResponse
    {
        $item = $this->pharmacyItemService->find($this->moduleId(), $itemId);

        abort_unless($item, 404);

        if (! $item->is_approved) {
            Toastr::error(translate('messages.Approve this item before adding stores'));

            return back();
        }

        $this->pharmacyStoreItemService->create((int) $itemId, $request->payload());

        Toastr::success(translate('messages.Store added to this item'));

        return back();
    }

    public function update(PharmacyStoreItemRequest $request, string|int $id): RedirectResponse
    {
        $storeItem = $this->pharmacyStoreItemService->find($this->moduleId(), $id);

        if (! $storeItem) {
            Toastr::error(translate('messages.No data found'));

            return back();
        }

        $this->pharmacyStoreItemService->update($storeItem, $request->payload());

        Toastr::success(translate('messages.Item updated for this store'));

        return back();
    }

    public function exportList(Request $request, string|int $itemId, string $type): BinaryFileResponse
    {
        $item = $this->pharmacyItemService->find($this->moduleId(), $itemId);

        abort_unless($item, 404);

        $data = [
            'title' => translate('Store List'),
            'info' => [
                translate('messages.Item') => $item->name,
                translate('Short Description') => $item->short_description,
            ],
            'data' => $this->pharmacyStoreItemService->getItemStoreExportRows((int) $itemId, $request->only(['search', 'sort', 'direction'])),
            'search' => $request->input('search'),
        ];

        return Excel::download(new ListExport($data), $type === 'csv' ? 'ItemStores.csv' : 'ItemStores.xlsx');
    }

    public function delete(string|int $id): RedirectResponse
    {
        $storeItem = $this->pharmacyStoreItemService->find($this->moduleId(), $id);

        if (! $storeItem) {
            Toastr::error(translate('messages.No data found'));

            return back();
        }

        if (! $storeItem->item?->is_approved) {
            Toastr::error(translate('messages.The requesting store cannot be removed from a pending item'));

            return back();
        }

        $storeItem->delete();

        Toastr::success(translate('messages.Store removed from this item'));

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
                'excludeStoreIds' => $this->pharmacyStoreItemService->storeIdsForItem($item->id),
                'routes' => [
                    'action' => $storeItem ? route('admin.pharmacy-item.store-item.update', [$storeItem->id]) : route('admin.pharmacy-item.store-item.store', [$item->id]),
                    'stores' => $storeItem ? null : route('admin.store.get-stores'),
                    'storeCategories' => route('admin.store-category.by-store'),
                ],
                'storeCategoryEnabled' => app(StoreCategoryService::class)->featureEnabled(),
                'storeCategories' => $storeItem ? $this->pharmacyStoreItemService->storeCategoryOptions($storeItem->store_id) : collect(),
            ])->render(),
        ]);
    }

    private function moduleId(): int
    {
        abort_unless(Config::get('module.current_module_type') === 'pharmacy', 404, translate('messages.This page is only available in the pharmacy module'));

        return (int) Config::get('module.current_module_id');
    }
}
