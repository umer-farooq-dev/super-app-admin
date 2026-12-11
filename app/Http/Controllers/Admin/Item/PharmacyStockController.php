<?php

namespace App\Http\Controllers\Admin\Item;

use App\Exports\ListExport;
use App\Http\Controllers\BaseController;
use App\Http\Requests\Pharmacy\PharmacyStoreItemStockRequest;
use App\Services\Item\PharmacyStoreItemService;
use App\Services\Store\StoreService;
use App\Services\Zone\ZoneService;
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

class PharmacyStockController extends BaseController
{
    public function __construct(
        protected PharmacyStoreItemService $pharmacyStoreItemService,
        protected ZoneService $zoneService,
        protected StoreService $storeService,
    ) {
    }

    public function index(?Request $request): View|Collection|LengthAwarePaginator|null
    {
        $filters = $this->filters($request);

        return view('admin-views.product.pharmacy-item.stock-report', [
            'storeItems' => $this->pharmacyStoreItemService->getLowStockList(
                moduleId: $this->moduleId(),
                filters: $filters,
                paginate: ['per_page' => config('default_pagination'), 'page' => $request?->input('page', 1)],
            )->withQueryString(),
            'zones' => app(ZoneService::class)->getDropdown(),
            'zone' => is_numeric($filters['zone_id']) ? $this->zoneService->find($filters['zone_id']) : null,
            'store' => is_numeric($filters['store_id']) ? $this->storeService->find($filters['store_id']) : null,
        ]);
    }

    public function exportList(Request $request): BinaryFileResponse
    {
        $type = $request->query('type');

        $filters = $this->filters($request);

        $data = [
            'title' => translate('Low Stock List'),
            'data' => $this->pharmacyStoreItemService->getLowStockExportRows($this->moduleId(), $filters),
            'search' => $filters['search'],
        ];

        return Excel::download(new ListExport($data), $type === 'csv' ? 'LowStockList.csv' : 'LowStockList.xlsx');
    }

    public function edit(Request $request): JsonResponse
    {
        $storeItem = $this->pharmacyStoreItemService->find($this->moduleId(), $request->query('id'));

        abort_unless($storeItem, 404);

        return response()->json([
            'view' => view('admin-views.product.pharmacy-item.partials._stock-form', compact('storeItem'))->render(),
        ]);
    }

    public function update(PharmacyStoreItemStockRequest $request): RedirectResponse
    {
        $storeItem = $this->pharmacyStoreItemService->find($this->moduleId(), $request->input('product_id'));

        if (! $storeItem) {
            Toastr::error(translate('messages.No data found'));

            return back();
        }

        $this->pharmacyStoreItemService->updateStock($storeItem, (int) $request->input('stock', 0), $request->input('variation_stock', []));

        Toastr::success(translate('messages.Stock updated successfully'));

        return back();
    }

    private function filters(?Request $request): array
    {
        return [
            'zone_id' => $request?->query('zone_id', auth('admin')->user()?->zone_id ?: 'all'),
            'store_id' => $request?->query('store_id', 'all'),
            'search' => $request?->query('search'),
        ];
    }

    private function moduleId(): int
    {
        abort_unless(Config::get('module.current_module_type') === 'pharmacy', 404, translate('messages.This page is only available in the pharmacy module'));

        return (int) Config::get('module.current_module_id');
    }
}
