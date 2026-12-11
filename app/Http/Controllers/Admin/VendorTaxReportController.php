<?php

namespace App\Http\Controllers\Admin;

use App\Exports\VendorTaxExport;
use App\Exports\VendorWiseTaxExport;
use App\Http\Controllers\Controller;
use App\Services\Order\OrderService;
use App\Services\Store\StoreService;
use Brian2694\Toastr\Facades\Toastr;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * The admin tax reports — vendor-wise, and one store's detail (Phase 4 slice 11, doc section 52).
 *
 * **These four screens have a vendor-panel twin that is deliberately not shared.**
 * `OrderService::storeTaxSummary()` / `getStoreTaxPanelList()` answer the same question for a
 * vendor, and they differ in real ways: they take a list of store ids where these take one, search
 * on the order id where these search the store name, and select two fewer columns. Section 52
 * records the deltas; §35 is why they are not reconciled in a refactor.
 *
 * The `dates` box is parsed in one place now — `OrderService::adminTaxDateRange()`. Each method
 * used to repeat the parse, and each therefore answered 500 for a value that was not exactly
 * `m/d/Y - m/d/Y` (§52.1).
 */
class VendorTaxReportController extends Controller
{
    public function __construct(
        protected OrderService $orderService,
        protected StoreService $storeService,
    ) {
    }

    public function vendorWiseTaxes(Request $request): View
    {
        [$startDate, $endDate] = $this->orderService->adminTaxDateRange($request->dates);
        $store = $this->requestedStore($request->query('store_id', 'all'));

        $data = $this->orderService->adminVendorWiseTax(
            $store, $startDate, $endDate, explode(' ', $request['search'] ?? '')
        );
        $result = $data['result'];

        $storeQuery = $data['storeQuery']->paginate(config('default_pagination'))->withQueryString();
        $taxLines = $this->orderService->adminStoreTaxLines(
            $startDate, $endDate, $storeQuery->pluck('store_id')->toArray()
        );

        return view('admin-views.report.tax-report.vendor-tax-report', [
            'totalOrders' => $result->total_orders,
            'totalOrderAmount' => $result->total_order_amount,
            'totalTax' => $result->total_tax,
            'store' => $store,
            'stores' => $storeQuery->setCollection(
                $storeQuery->getCollection()->map(fn ($row) => $this->storeRow($row, $taxLines))
            ),
            'dateRange' => $startDate->format('m/d/Y').' - '.$endDate->format('m/d/Y'),
            'startDate' => $startDate->toIso8601String(),
            'endDate' => $endDate->toIso8601String(),
        ]);
    }

    public function vendorWiseTaxExport(Request $request): ?BinaryFileResponse
    {
        [$startDate, $endDate] = $this->orderService->adminTaxDateRange($request->dates);
        $store = $this->requestedStore($request->query('store_id', 'all'));

        $data = $this->orderService->adminVendorWiseTax(
            $store, $startDate, $endDate, explode(' ', $request['search'] ?? '')
        );

        // A cursor, not a page: the file carries every matching store.
        $rows = $data['storeQuery']->cursor();
        $taxLines = $this->orderService->adminStoreTaxLines(
            $startDate, $endDate, $rows->pluck('store_id')->toArray()
        );

        return $this->download(
            new VendorWiseTaxExport([
                'stores' => $rows->map(fn ($row) => $this->storeRow($row, $taxLines)),
                'search' => $request->search ?? null,
                'from' => $startDate->toIso8601String(),
                'to' => $endDate->toIso8601String(),
                'summary' => $data['result'],
            ]),
            $request->export_type,
            'VendorWiseTaxExport'
        );
    }

    public function vendorTax(Request $request): View|RedirectResponse
    {
        [$startDate, $endDate] = $this->orderService->adminTaxDateRange($request->dates);
        $store = $this->requestedStore($request->id, ['id', 'name', 'phone']);

        if (! $store) {
            Toastr::warning(translate('No data found'));

            return back();
        }

        $detail = $this->orderService->adminStoreTaxDetail($store->id, $startDate, $endDate);
        $summary = $detail['summary'];

        return view('admin-views.report.tax-report.vendor-tax-detail-report', [
            'totalOrders' => $summary->total_orders,
            'totalOrderAmount' => $summary->total_order_amount,
            'totalTax' => $summary->total_tax,
            'store' => $store,
            'orders' => $detail['orders']->paginate(config('default_pagination'))->withQueryString(),
            'startDate' => $startDate->format('d M, Y'),
            'endDate' => $endDate->format('d M, Y'),
        ]);
    }

    public function vendorTaxExport(Request $request): BinaryFileResponse|RedirectResponse|null
    {
        [$startDate, $endDate] = $this->orderService->adminTaxDateRange($request->dates);
        $store = $this->requestedStore($request->id, ['id', 'name', 'phone']);

        if (! $store) {
            Toastr::warning(translate('No data found'));

            return back();
        }

        $detail = $this->orderService->adminStoreTaxDetail($store->id, $startDate, $endDate);

        return $this->download(
            new VendorTaxExport([
                'orders' => $detail['orders']->cursor(),
                'search' => $request->search ?? null,
                'from' => $startDate->format('Y-m-d'),
                'to' => $endDate->format('Y-m-d'),
                'summary' => $detail['summary'],
            ]),
            $request->export_type,
            $store->name.'s TaxExport'
        );
    }

    /**
     * `is_numeric` and not `filled`: `store_id` defaults to the string `'all'`, which means every
     * store and must not be looked up. A numeric id that does not exist still 404s, as before.
     */
    private function requestedStore(mixed $storeId, array $columns = ['*']): mixed
    {
        return is_numeric($storeId)
            ? $this->storeService->findOrFailWithColumns($storeId, $columns)
            : null;
    }

    /** One table row: the store's own totals plus its per-tax breakdown. */
    private function storeRow(mixed $row, array $taxLines): object
    {
        return (object) [
            'store_id' => $row->store_id,
            'store_name' => $row->store_name,
            'store_phone' => $row->store_phone,
            'total_orders' => (int) $row->total_orders,
            'store_total_tax_amount' => $row->total_tax_amount,
            'total_order_amount' => (float) $row->total_order_amount,
            'tax_data' => $taxLines[$row->store_id] ?? [],
        ];
    }

    /** Neither branch is taken for any other `export_type` — the originals answered null too. */
    private function download(mixed $export, mixed $type, string $name): ?BinaryFileResponse
    {
        if ($type == 'excel') {
            return Excel::download($export, $name.'.xlsx');
        }

        if ($type == 'csv') {
            return Excel::download($export, $name.'.csv');
        }

        return null;
    }
}
