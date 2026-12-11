<?php

namespace App\Http\Controllers\Admin\Item;

use App\Exports\ListExport;
use App\Http\Controllers\BaseController;
use App\Http\Requests\Pharmacy\PharmacyItemRequest;
use App\Models\Item;
use App\Services\Item\CategoryService;
use App\Services\Item\PharmacyItemService;
use App\Services\Item\PharmacyStoreItemService;
use Brian2694\Toastr\Facades\Toastr;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Config;
use Illuminate\View\View;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class PharmacyItemController extends BaseController
{
    public function __construct(
        protected PharmacyItemService $pharmacyItemService,
        protected PharmacyStoreItemService $pharmacyStoreItemService,
        protected CategoryService $categoryService,
    ) {
    }

    public function index(?Request $request): View|Collection|LengthAwarePaginator|null
    {
        $filters = $request?->only(['search', 'category_id', 'status', 'sort', 'direction', 'store_id']) ?? [];

        return view('admin-views.product.pharmacy-item.list', [
            'filters' => $filters,
            'filterCount' => count(array_filter(array_intersect_key($filters, array_flip(['category_id', 'status'])), fn ($value) => $value !== null && $value !== '')),
            'categories' => $this->categoryService->getRootBasicForModule($this->moduleId()),
            'items' => $this->pharmacyItemService->getList(
                moduleId: $this->moduleId(),
                filters: $filters,
                paginate: ['per_page' => config('default_pagination'), 'page' => $request?->input('page', 1)],
            )->withQueryString(),
        ]);
    }

    public function requestList(Request $request): View
    {
        $approval = $request->input('approval') === 'rejected' ? 'rejected' : 'pending';

        return view('admin-views.product.pharmacy-item.request-list', [
            'approval' => $approval,
            'items' => $this->pharmacyItemService->getRequestList(
                moduleId: $this->moduleId(),
                filters: ['search' => $request->input('search'), 'approval' => $approval],
                paginate: ['per_page' => config('default_pagination'), 'page' => $request->input('page', 1)],
            )->withQueryString(),
        ]);
    }

    public function approve(Request $request): RedirectResponse
    {
        if ($this->soldOutsideZone($request->input('id'))) {
            return back();
        }

        if (! $this->pharmacyItemService->approve($this->moduleId(), $request->input('id'))) {
            Toastr::error(translate('messages.This item request was already reviewed or no longer exists'));

            return back();
        }

        Toastr::success(translate('messages.Item request approved'));

        return back();
    }

    public function deny(Request $request): RedirectResponse
    {
        $request->validate(['note' => 'nullable|string|max:1000']);

        if ($this->soldOutsideZone($request->input('id'))) {
            return back();
        }

        if (! $this->pharmacyItemService->deny($this->moduleId(), $request->input('id'), $request->input('note'))) {
            Toastr::error(translate('messages.This item request was already reviewed or no longer exists'));

            return back();
        }

        Toastr::success(translate('messages.Item request denied'));

        return back();
    }

    /**
     * The request preview, which is a different question from the item page.
     *
     * `view()` below answers "what is this item": it leads with Delete, Status and Edit Item, and
     * the approval card sits above all of it as an afterthought. Reached from the request list
     * that is the wrong way round, and it did not look like the request page every other module
     * shows. Same item and the same two partials, laid out as a decision -- see
     * `admin-views/product/pharmacy-item/request-view.blade.php`.
     */
    public function requestView(Request $request, string|int $id): View
    {
        $item = $this->pharmacyItemService->find($this->moduleId(), $id);

        abort_unless($item, 404);

        // The preview names who asked and which module it belongs to; neither is in detailData().
        $item->loadMissing(['module', 'requesterPharmacyStoreItem.store.zone']);

        $filters = $request->only(['search', 'sort', 'direction']);

        // The alternatives and the store list are the same two the item page shows, and they are
        // as much a part of judging a request as the item's own fields: what it can stand in for,
        // and who is already carrying it. `find()` eager-loads `alternatives.unit` already; the
        // store list needs its own paginated query, exactly as `view()` builds it.
        return view('admin-views.product.pharmacy-item.request-view', array_merge($this->pharmacyItemService->detailData($item), [
            'filters' => $filters,
            'storeItems' => $this->pharmacyStoreItemService->getItemStoreList(
                itemId: $item->id,
                filters: $filters,
                paginate: ['per_page' => config('default_pagination'), 'page' => $request->input('page', 1)],
            )->withQueryString(),
        ]));
    }

    public function view(Request $request, string|int $id): View
    {
        $item = $this->pharmacyItemService->find($this->moduleId(), $id);

        abort_unless($item, 404);

        if (! $item->is_approved) {
            return $this->requestView($request, $id);
        }

        $filters = $request->only(['search', 'sort', 'direction']);

        return view('admin-views.product.pharmacy-item.view', array_merge($this->pharmacyItemService->detailData($item), [
            'filters' => $filters,
            'storeItems' => $this->pharmacyStoreItemService->getItemStoreList(
                itemId: $item->id,
                filters: $filters,
                paginate: ['per_page' => config('default_pagination'), 'page' => $request->input('page', 1)],
            )->withQueryString(),
        ]));
    }

    public function create(): View
    {
        return view('admin-views.product.pharmacy-item.form', $this->formData());
    }

    public function store(PharmacyItemRequest $request): RedirectResponse
    {
        $this->pharmacyItemService->create($this->moduleId(), $request->payload());

        Toastr::success(translate('messages.Item added successfully'));

        return redirect()->route('admin.item.list');
    }

    public function edit(string|int $id): View|RedirectResponse
    {
        $item = $this->pharmacyItemService->find($this->moduleId(), $id);

        abort_unless($item, 404);

        if ($this->soldOutsideZone($item->id)) {
            return back();
        }

        return view('admin-views.product.pharmacy-item.form', $this->formData($item));
    }

    public function update(PharmacyItemRequest $request, string|int $id): RedirectResponse
    {
        $item = $this->pharmacyItemService->find($this->moduleId(), $id);

        abort_unless($item, 404);

        if ($this->soldOutsideZone($item->id)) {
            return back();
        }

        $this->pharmacyItemService->update($item, $request->payload());

        Toastr::success(translate('messages.Item updated successfully'));

        return redirect()->route('admin.item.list');
    }

    public function updateStatus(Request $request): RedirectResponse
    {
        if ($this->soldOutsideZone($request['id'])) {
            return back();
        }

        if (! $this->pharmacyItemService->updateStatus($this->moduleId(), $request['id'], $request['status'])) {
            Toastr::error(translate('messages.No data found'));

            return back();
        }

        Toastr::success(translate('messages.Item status updated'));

        return back();
    }

    public function delete(Request $request): RedirectResponse
    {
        if ($this->soldOutsideZone($request['id'])) {
            return back();
        }

        if (! $this->pharmacyItemService->delete($this->moduleId(), $request['id'])) {
            Toastr::error(translate('messages.No data found'));

            return back();
        }

        Toastr::success(translate('messages.Item deleted successfully'));

        return $request->boolean('from_detail') ? redirect()->route('admin.item.list') : back();
    }

    public function exportList(Request $request): BinaryFileResponse
    {
        $type = $request->query('type');

        $data = [
            'title' => translate('Item List'),
            'data' => $this->pharmacyItemService->getExportRows($this->moduleId(), $request->only(['search', 'category_id', 'status', 'sort', 'direction', 'store_id'])),
            'search' => $request->input('search'),
        ];

        return Excel::download(new ListExport($data), $type === 'csv' ? 'PharmacyItems.csv' : 'PharmacyItems.xlsx');
    }

    public function searchAlternatives(Request $request): JsonResponse
    {
        $items = $this->pharmacyItemService->searchAlternatives(
            moduleId: $this->moduleId(),
            search: $request->input('search'),
            exceptId: $request->input('except_id'),
        );

        return response()->json([
            'view' => view('admin-views.product.pharmacy-item.partials._alternative-results', compact('items'))->render(),
        ]);
    }

    private function moduleId(): int
    {
        abort_unless(Config::get('module.current_module_type') === 'pharmacy', 404, translate('messages.This page is only available in the pharmacy module'));

        return (int) Config::get('module.current_module_id');
    }

    private function formData(?Item $item = null): array
    {
        return array_merge($this->pharmacyItemService->formData($item), [
            'moduleId' => $this->moduleId(),
            'page' => [
                'layout' => 'layouts.admin.app',
                'title' => $item ? translate('Edit Item') : translate('Add New Item'),
                'subtitle' => translate('messages.Add something for customers to buy, with its price, images and any variations.'),
                'requestType' => 'admin',
                'submit' => $item ? translate('messages.Update') : translate('messages.Create'),
            ],
            'routes' => [
                'action' => $item ? route('admin.item.update', [$item->id]) : route('admin.item.store'),
                'categories' => route('admin.item.get-categories'),
                'conditions' => route('admin.common-condition.get-all'),
                'combination' => route('admin.item.variant-combination'),
                'searchAlternatives' => route('admin.pharmacy-item.search-alternatives'),
            ],
        ]);
    }

    private function soldOutsideZone(mixed $id): bool
    {
        if (! $this->pharmacyItemService->soldOutsideAdminZone($id)) {
            return false;
        }

        Toastr::error(translate('messages.This medicine is also sold in other zones. Only an admin for all zones can change it.'));

        return true;
    }
}
