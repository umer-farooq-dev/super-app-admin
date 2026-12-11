<?php

namespace App\Http\Controllers\Vendor\Item;

use App\Exports\ListExport;
use App\Http\Controllers\BaseController;
use App\Http\Requests\Pharmacy\VendorPharmacyItemRequest;
use App\Models\Item;
use App\Services\Item\PharmacyItemService;
use App\Services\Item\PharmacyStoreItemService;
use App\Services\Store\StoreConfigService;
use Brian2694\Toastr\Facades\Toastr;
use App\Support\Vendor\StoreContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class PharmacyItemController extends BaseController
{
    public function __construct(
        protected PharmacyItemService $pharmacyItemService,
        protected PharmacyStoreItemService $pharmacyStoreItemService,
        protected StoreConfigService $storeConfigService,
    ) {
    }

    public function index(?Request $request): View
    {
        $filters = $request->only(['search', 'sort', 'direction']);

        return view('vendor-views.product.pharmacy-item.list', [
            'filters' => $filters,
            'storeItems' => $this->pharmacyStoreItemService->getStoreList(
                storeId: $this->storeId(),
                filters: $filters,
                paginate: ['per_page' => config('default_pagination'), 'page' => $request->input('page', 1)],
            )->withQueryString(),
            'stockWarningLevel' => $this->storeConfigService->findLowStockWarningLevel($this->storeId()),
        ]);
    }

    public function exportList(Request $request, string $type): BinaryFileResponse
    {
        $data = [
            'title' => translate('Item List'),
            'data' => $this->pharmacyStoreItemService->getStoreExportRows($this->storeId(), $request->only(['search', 'sort', 'direction'])),
            'search' => $request->input('search'),
        ];

        return Excel::download(new ListExport($data), $type === 'csv' ? 'MyItems.csv' : 'MyItems.xlsx');
    }

    public function create(): View|RedirectResponse
    {
        // With Item Setup off the request could only be refused on submit, after the vendor had
        // filled the whole form in; refuse it before the form instead.
        if (! StoreContext::store()?->item_section) {
            Toastr::warning(translate('messages.Permission denied'));

            return redirect()->route('vendor.item.list');
        }

        return view('admin-views.product.pharmacy-item.form', $this->formData());
    }

    public function store(VendorPharmacyItemRequest $request): RedirectResponse
    {
        if ($error = $this->pharmacyStoreItemService->storeLimitError(StoreContext::store(), adding: true)) {
            Toastr::warning($error);

            return back();
        }

        $this->pharmacyItemService->createRequest($this->moduleId(), $this->storeId(), $request->payload(), $request->storePayload());

        return redirect()->route('vendor.item.pending_item_list')->with('pharmacy_request_submitted', true);
    }

    public function view(string|int $id): View
    {
        $storeItem = $this->pharmacyStoreItemService->findByItem($this->storeId(), $id);

        abort_unless($storeItem, 404);

        $item = $this->pharmacyItemService->find($this->moduleId(), $storeItem->item_id);

        abort_unless($item, 404);

        return view('vendor-views.product.pharmacy-item.view', array_merge($this->pharmacyItemService->detailData($item), [
            'storeItem' => $storeItem,
        ]));
    }

    public function requestList(Request $request): View
    {
        $approval = $request->input('approval') === 'rejected' ? 'rejected' : 'pending';

        return view('vendor-views.product.pharmacy-item.request-list', [
            'approval' => $approval,
            'items' => $this->pharmacyItemService->getStoreRequestList(
                moduleId: $this->moduleId(),
                storeId: $this->storeId(),
                filters: ['search' => $request->input('search'), 'approval' => $approval],
                paginate: ['per_page' => config('default_pagination'), 'page' => $request->input('page', 1)],
            )->withQueryString(),
        ]);
    }

    public function editRequest(string|int $id): View|RedirectResponse
    {
        $item = $this->pharmacyItemService->findStoreRequest($this->moduleId(), $this->storeId(), $id);

        if (! $item) {
            return redirect()->route('vendor.item.view', [$id]);
        }

        return view('admin-views.product.pharmacy-item.form', $this->formData($item));
    }

    public function updateRequest(VendorPharmacyItemRequest $request, string|int $id): RedirectResponse
    {
        $item = $this->pharmacyItemService->findStoreRequest($this->moduleId(), $this->storeId(), $id);

        if (! $item) {
            Toastr::error(translate('messages.Only your own pending or rejected request can be edited. Approved items are edited from your listing.'));

            return redirect()->route('vendor.item.view', [$id]);
        }

        if ($error = $this->pharmacyStoreItemService->storeLimitError(StoreContext::store(), adding: false)) {
            Toastr::warning($error);

            return back();
        }

        $this->pharmacyItemService->updateRequest($item, $this->storeId(), $request->payload(), $request->storePayload());

        Toastr::success(translate('messages.Item request updated and sent for approval'));

        return redirect()->route('vendor.item.pending_item_list');
    }

    public function delete(string|int $id): RedirectResponse
    {
        if ($error = $this->pharmacyStoreItemService->storeLimitError(StoreContext::store(), adding: false)) {
            Toastr::warning($error);

            return back();
        }

        if ($this->pharmacyItemService->findStoreRequest($this->moduleId(), $this->storeId(), $id)) {
            $this->pharmacyItemService->delete($this->moduleId(), $id);

            Toastr::success(translate('messages.Item request deleted'));

            return back();
        }

        $storeItem = $this->pharmacyStoreItemService->findByItem($this->storeId(), $id);

        if (! $storeItem) {
            Toastr::error(translate('messages.No data found'));

            return back();
        }

        $storeItem->delete();

        Toastr::success(translate('messages.Item removed from your store'));

        return back();
    }

    public function gallery(Request $request): View
    {
        return view('vendor-views.product.pharmacy-item.gallery', [
            'items' => $this->pharmacyItemService->getGalleryList(
                moduleId: $this->moduleId(),
                storeId: $this->storeId(),
                filters: $request->only(['search', 'category_id']),
                paginate: ['per_page' => 12, 'page' => $request->input('page', 1)],
            )->withQueryString(),
        ]);
    }

    public function searchAlternatives(Request $request): JsonResponse
    {
        $items = $this->pharmacyItemService->searchAlternatives($this->moduleId(), $request->input('search'), $request->input('except_id'), $this->storeId());

        return response()->json([
            'view' => view('admin-views.product.pharmacy-item.partials._alternative-results', compact('items'))->render(),
        ]);
    }

    public function categories(Request $request): JsonResponse
    {
        return response()->json($this->pharmacyItemService->categoryOptions(
            $this->moduleId(), (int) $request->input('parent_id', 0), $request->input('q'), $request->boolean('sub_category'),
        ));
    }

    public function conditions(Request $request): JsonResponse
    {
        return response()->json($this->pharmacyItemService->conditionOptions($request->input('q')));
    }

    private function formData(?Item $item = null): array
    {
        $storeItem = $item?->pharmacyStoreItems()->where('store_id', $this->storeId())->first();

        return array_merge($this->pharmacyItemService->formData($item), [
            'storeItem' => $storeItem,
            'moduleId' => $this->moduleId(),
            'variantStock' => true,
            'storePricing' => true,
            'page' => [
                'layout' => 'layouts.vendor.app',
                'title' => $item ? translate('Edit Item Request') : translate('New Item Request'),
                'subtitle' => translate('messages.Items you have submitted that are still waiting on the admin team.'),
                'requestType' => 'vendor',
                'submit' => translate('Submit Request'),
            ],
            'routes' => [
                'action' => $item ? route('vendor.item.update', [$item->id]) : route('vendor.item.store'),
                'categories' => route('vendor.pharmacy-item.categories'),
                'conditions' => route('vendor.pharmacy-item.conditions'),
                'combination' => route('vendor.item.variant-combination'),
                'searchAlternatives' => route('vendor.pharmacy-item.search-alternatives'),
            ],
            'variations' => $this->formVariations($item, $storeItem),
            'storeCategories' => $this->pharmacyStoreItemService->storeCategoryOptions($this->storeId()),
        ]);
    }

    private function formVariations(?Item $item, $storeItem): array
    {
        $storeStock = collect($storeItem?->variations ?? [])->pluck('stock', 'type');

        return collect(json_decode($item?->variations ?? '[]', true) ?: [])
            ->map(fn (array $variation) => array_merge($variation, ['stock' => $storeStock[$variation['type']] ?? 0]))
            ->all();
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
