<?php

namespace App\Http\Controllers\Vendor\Item;

use App\Support\Vendor\StoreContext;
use App\Exports\StoreCategoryExport;
use App\Http\Controllers\BaseController;
use App\Http\Requests\Panel\Vendor\Item\StoreCategoryPriorityRequest;
use App\Http\Requests\Panel\Vendor\Item\StoreCategoryStatusRequest;
use App\Http\Requests\StoreCategoryAddRequest;
use App\Http\Requests\StoreCategoryUpdateRequest;
use App\Services\Store\StoreCategoryService;
use Brian2694\Toastr\Facades\Toastr;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\View\View;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * The store's own category tree, and which of its items sit in each category.
 *
 * Already had `StoreCategoryService` injected before this slice; what was left behind was the
 * direct `StoreCategory` / `Item` / `Service` access — `ownedQuery()`, the select2 options and the
 * whole item-assignment drawer. Those are now on the service.
 *
 * `StoreCategoryAddRequest` / `StoreCategoryUpdateRequest` stay in `App\Http\Requests\` rather than
 * moving under `Panel/` (§6c D14): both are shared with `Admin\Item\StoreCategoryController`,
 * `Api/V1/Vendor/Item/StoreCategoryController` and the Service module's admin controller, so they
 * are not panel-only. Recorded as a known divergence.
 */
class StoreCategoryController extends BaseController
{
    public function __construct(protected StoreCategoryService $service)
    {
        $this->middleware(function ($request, $next) {
            if (! $this->service->enabledForActingStore()) {
                Toastr::warning(translate('messages.Store category feature is disabled'));

                return back();
            }

            return $next($request);
        });
    }

    public function index(?Request $request): View|Collection|LengthAwarePaginator|RedirectResponse|null
    {
        $categories = $this->service->buildQuery([
            'search' => $request['search'] ?? null,
            'priority' => $request?->query('priority'),
            'store_id' => StoreContext::id(),
        ])
            ->withStorage()
            ->latest()
            ->paginate(config('default_pagination'))
            ->appends($request?->all() ?? []);

        return view('vendor-views.store-category.index', [
            'categories' => $categories,
            'language' => getWebConfig('language'),
        ]);
    }

    public function create(Request $request): JsonResponse|RedirectResponse
    {
        if (! $request->ajax()) {
            return redirect()->route('vendor.store-category.list');
        }

        return response()->json([
            'view' => view('vendor-views.store-category._form', [
                'category' => null,
                'language' => getWebConfig('language'),
            ])->render(),
        ]);
    }

    public function store(StoreCategoryAddRequest $request): RedirectResponse
    {
        $category = $this->service->create(
            storeId: StoreContext::id(),
            name: $request->name[0],
            priority: $request->filled('priority') ? (int) $request->priority : 0,
            image: $request->file('image')
        );
        $this->service->saveFormTranslations($category, ['lang' => $request->lang, 'name' => $request->name]);

        Toastr::success(translate('Added successfully'));

        return redirect()->route('vendor.store-category.list', ['assign_items' => $category->id]);
    }

    public function getUpdateView(Request $request, string|int $id): JsonResponse|RedirectResponse
    {
        if (! $request->ajax()) {
            return redirect()->route('vendor.store-category.list');
        }

        return response()->json([
            'view' => view('vendor-views.store-category._form', [
                'category' => $this->service->findOwnedOrFail($id, StoreContext::id(), withTranslations: true),
                'language' => getWebConfig('language'),
            ])->render(),
        ]);
    }

    public function update(StoreCategoryUpdateRequest $request, string|int $id): RedirectResponse
    {
        $category = $this->service->findOwnedOrFail($id, StoreContext::id());

        $this->service->update(
            category: $category,
            name: $request->name[0],
            priority: $request->filled('priority') ? (int) $request->priority : 0,
            image: $request->file('image')
        );
        $this->service->saveFormTranslations($category, ['lang' => $request->lang, 'name' => $request->name]);

        Toastr::success(translate('Updated successfully'));

        return back();
    }

    public function updateStatus(StoreCategoryStatusRequest $request): RedirectResponse
    {
        $this->service->updateStatus(
            $this->service->findOwnedOrFail($request['id'], StoreContext::id()),
            (int) $request['status']
        );

        Toastr::success(translate('messages.Store category status updated'));

        return back();
    }

    public function updatePriority(StoreCategoryPriorityRequest $request, mixed $id): RedirectResponse
    {
        $this->service->updatePriority(
            $this->service->findOwnedOrFail($id, StoreContext::id()),
            (int) ($request->priority ?? 0)
        );

        Toastr::success(translate('messages.Store category priority updated'));

        return back();
    }

    public function delete(Request $request): RedirectResponse
    {
        $this->service->delete($this->service->findOwnedOrFail($request['id'], StoreContext::id()));

        Toastr::success(translate('Deleted successfully'));

        return back();
    }

    public function getAll(Request $request): JsonResponse
    {
        return response()->json(
            $this->service->getSelectOptionsForStore(StoreContext::id(), $request->q)
        );
    }

    public function exportList(Request $request): BinaryFileResponse
    {
        $data = [
            'data' => $this->service->buildQuery([
                'search' => $request->query('search'),
                'priority' => $request->query('priority'),
                'store_id' => StoreContext::id(),
            ])->latest()->get(),
            'search' => $request->query('search'),
            'categoryWiseTax' => false,
        ];

        return Excel::download(
            new StoreCategoryExport($data),
            'StoreCategories.'.($request->query('type') === 'csv' ? 'csv' : 'xlsx')
        );
    }

    /** The drawer that lists what this category may hold. */
    public function assignItemsView(string|int $id, Request $request): JsonResponse
    {
        $storeId = StoreContext::id();
        $category = $this->service->findOwnedOrFail($id, $storeId);

        return response()->json([
            'view' => view('vendor-views.store-category._assign_items', [
                'category' => $category,
                'items' => $this->service->getAssignableRows($category, $storeId, $request->input('search')),
                'unassignedCount' => $this->service->countUnassignedRows($category, $storeId),
                'isService' => $this->service->storeAssignsServices(),
            ])->render(),
        ]);
    }

    public function searchAssignableItems(string|int $id, Request $request): JsonResponse
    {
        $storeId = StoreContext::id();
        $category = $this->service->findOwnedOrFail($id, $storeId);

        return response()->json([
            'view' => view('vendor-views.store-category._assign_items_list', [
                'category' => $category,
                'items' => $this->service->getAssignableRows($category, $storeId, $request->input('search')),
                'isService' => $this->service->storeAssignsServices(),
            ])->render(),
        ]);
    }

    public function storeAssignedItems(string|int $id, Request $request): JsonResponse
    {
        $request->validate([
            'item_ids' => 'nullable|array',
            'item_ids.*' => 'integer',
        ]);

        $storeId = StoreContext::id();
        $category = $this->service->findOwnedOrFail($id, $storeId);

        $assignedCount = $this->service->syncAssignedRows(
            $category,
            $storeId,
            $request->input('item_ids', [])
        );

        return response()->json([
            'success' => true,
            'message' => $this->service->storeAssignsServices()
                ? translate('messages.Services assigned successfully')
                : translate('messages.Items assigned successfully'),
            'assigned_count' => $assignedCount,
        ]);
    }
}
