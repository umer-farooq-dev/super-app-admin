<?php

namespace Modules\Rental\Http\Controllers\Web\Admin;

use App\Http\Controllers\Controller;
use Brian2694\Toastr\Facades\Toastr;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Facades\Excel;
use Modules\Rental\Exports\ProviderTaxExport;
use Modules\Rental\Exports\ProviderWiseTaxExport;
use Modules\Rental\Services\Report\ProviderTaxReportService;

/**
 * The admin provider-wise tax report for rental trips (doc section 78).
 *
 * `ProviderTaxReportService` holds the window, the two queries and the tax breakdown. What is left
 * here is reading the request, resolving the provider, and the view/export wiring.
 *
 * Both the screen and its export read **`provider_id`**, which is the parameter the screen sends.
 * The export used to read `store_id` and so ignored the filter -- exporting a list narrowed to one
 * provider produced every provider (defect D-33, fixed; the Service module's twin always read
 * `provider_id` on both).
 */
class ProviderTaxReportController extends Controller
{
    public function __construct(
        protected ProviderTaxReportService $taxReportService,
    ) {
    }

    public function providerWiseTaxes(Request $request)
    {
        [$startDate, $endDate, $dateRange] = $this->taxReportService->dateRange($request->dates);
        $key = explode(' ', $request['search'] ?? '');

        $store = $this->taxReportService->findProvider($request->query('provider_id', 'all'));

        $data = $this->taxReportService->providerWiseTaxData($store, $startDate, $endDate, $key);
        $result = $data['result'];

        // Page first, then ask for the breakdown: it is one grouped query over the page's ids.
        $storeQuery = $data['storeQuery']->paginate(config('default_pagination'))->withQueryString();

        return view('rental::admin.report.tax-report.provider-tax-report', [
            'totalOrders' => $result->total_orders,
            'totalOrderAmount' => $result->total_order_amount,
            'totalTax' => $result->total_tax,
            'store' => $store,
            'stores' => $this->taxReportService->attachTaxBreakdown(
                $startDate, $endDate, $storeQuery->pluck('store_id')->toArray(), $storeQuery
            ),
            'dateRange' => $dateRange,
            'startDate' => Carbon::parse($startDate)->toIso8601String(),
            'endDate' => Carbon::parse($endDate)->toIso8601String(),
        ]);
    }

    public function providerWiseTaxExport(Request $request)
    {
        [$startDate, $endDate] = $this->taxReportService->dateRange($request->dates);
        $key = explode(' ', $request['search'] ?? '');

        $store = $this->taxReportService->findProvider($request->query('provider_id', 'all'));

        $data = $this->taxReportService->providerWiseTaxData($store, $startDate, $endDate, $key);
        $storeQuery = $data['storeQuery']->cursor();

        $stores = $this->taxReportService->attachTaxBreakdown(
            $startDate, $endDate, $storeQuery->pluck('store_id')->toArray(), $storeQuery, export: true
        );

        $payload = [
            'stores' => $stores,
            'search' => $request->search ?? null,
            'from' => Carbon::parse($startDate)->toIso8601String(),
            'to' => Carbon::parse($endDate)->toIso8601String(),
            'summary' => $data['result'],
        ];

        return $this->download($request, new ProviderWiseTaxExport($payload), 'ProviderWiseTaxExport');
    }

    public function providerTax(Request $request)
    {
        [$startDate, $endDate] = $this->taxReportService->dateRange($request->dates);

        $store = $this->taxReportService->findProviderBasic($request->id);

        if (! $store) {
            Toastr::warning(translate('No data found'));

            return back();
        }

        $data = $this->taxReportService->providerTaxData($store->id, $startDate, $endDate);
        $summary = $data['summary'];

        return view('rental::admin.report.tax-report.provider-tax-detail-report', [
            'totalOrders' => $summary->total_orders,
            'totalOrderAmount' => $summary->total_order_amount,
            'totalTax' => $summary->total_tax,
            'store' => $store,
            'orders' => $data['orders']->paginate(config('default_pagination'))->withQueryString(),
            'startDate' => Carbon::parse($startDate)->format('d M, Y'),
            'endDate' => Carbon::parse($endDate)->format('d M, Y'),
        ]);
    }

    public function providerTaxExport(Request $request)
    {
        [$startDate, $endDate] = $this->taxReportService->dateRange($request->dates);

        $store = $this->taxReportService->findProviderBasic($request->id);

        if (! $store) {
            Toastr::warning(translate('No data found'));

            return back();
        }

        $data = $this->taxReportService->providerTaxData($store->id, $startDate, $endDate);

        $payload = [
            'orders' => $data['orders']->cursor(),
            'search' => $request->search ?? null,
            'from' => Carbon::parse($startDate)->format('Y-m-d'),
            'to' => Carbon::parse($endDate)->format('Y-m-d'),
            'summary' => $data['summary'],
        ];

        return $this->download($request, new ProviderTaxExport($payload), $store->name.'s TaxExport');
    }



    /**
     * Two ways, and with no `export_type` at all these endpoints download nothing -- the screen
     * gets an empty 200. Preserved.
     */
    private function download(Request $request, $export, string $name)
    {
        if ($request->export_type == 'excel') {
            return Excel::download($export, $name.'.xlsx');
        }

        if ($request->export_type == 'csv') {
            return Excel::download($export, $name.'.csv');
        }
    }
}
