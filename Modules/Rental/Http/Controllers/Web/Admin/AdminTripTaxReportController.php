<?php

namespace Modules\Rental\Http\Controllers\Web\Admin;

use App\Exports\AdminTaxReportExport;
use App\Http\Controllers\Controller;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Facades\Excel;
use Modules\Rental\Exports\AdminTripTaxReportDetailsExport;
use Modules\Rental\Services\Report\AdminTripTaxReportService;

/**
 * The admin tax report for rental trips (doc section 77).
 *
 * `AdminTripTaxReportService` holds the window, the rate selection and the SQL; the date range and
 * the rate picker come from the core report's service, which does both identically.
 *
 * Three tax rates are resolved and two are summed -- `tax_on_subscription` is handed to the view
 * for the filter form only.
 */
class AdminTripTaxReportController extends Controller
{
    public function __construct(
        protected AdminTripTaxReportService $taxReportService,
    ) {
    }

    public function getTaxReport(Request $request)
    {
        $date_range_type = $request->date_range_type;
        $calculate_tax_on = $request->calculate_tax_on;

        [$startDate, $endDate] = $this->taxReportService->dateRange($date_range_type, $request->dates);

        $taxRates = $this->taxReportService->taxRates($request);
        $tax_on_subscription = $taxRates['tax_on_subscription'];

        $totals = $this->taxReportService->combinedTotals($taxRates, $startDate, $endDate);

        return view('rental::admin.report.tax-report.admin-tax-report', [
            'date_range_type' => $date_range_type,
            'calculate_tax_on' => $calculate_tax_on,
            'startDate' => $startDate,
            'endDate' => $endDate,
            'tax_on_subscription' => $tax_on_subscription,
            'combinedResults' => $totals['combinedResults'],
            'totalBase' => $totals['totalBase'],
            'totalTax' => $totals['totalTax'],
            'selectedTax' => $this->selectedTax($request, $taxRates),
        ]);
    }

    /**
     * What the filter form shows as already chosen.
     *
     * With a `tax_rate` in the request the per-source selects are blanked -- that is the
     * "all sources share one rate" mode, where only the single select is on screen. `tax_rate`
     * itself always echoes the subscription selection, which is what the original did.
     */
    private function selectedTax(Request $request, array $taxRates): array
    {
        $single = isset($request->tax_rate);

        // No `tax_on_subscription` key: the original's array has only these three, and the view
        // renders a block per key it finds.
        return [
            'tax_on_service_charge' => ! $single ? $taxRates['tax_on_service_charge']?->select('id', 'tax_rate', 'name')?->toArray() : [],
            'tax_on_order_commission' => ! $single ? $taxRates['tax_on_order_commission']?->select('id', 'tax_rate', 'name')?->toArray() : [],
            'tax_rate' => $taxRates['tax_on_subscription']?->select('id', 'tax_rate', 'name')?->toArray() ?? [],
        ];
    }

    public function getTaxList(Request $request)
    {
        return response()->json(
            $this->taxReportService->taxList($request->q, isset($request->all))
        );
    }

    public function getTaxDetails(Request $request)
    {
        $date_range_type = $request->date_range_type;
        $calculate_tax_on = $request->calculate_tax_on;
        $taxSource = $request->source;

        [$startDate, $endDate] = $this->taxReportService->dateRange($date_range_type, $request->dates);

        $data = $this->taxReportService->detailsForSource(
            $taxSource,
            $this->taxReportService->taxRates($request),
            $startDate,
            $endDate,
        );

        return view('rental::admin.report.tax-report.admin-tax-report-details', [
            'startDate' => Carbon::parse($startDate)->format('d M, Y'),
            'endDate' => Carbon::parse($endDate)->format('d M, Y'),
            'date_range_type' => $date_range_type,
            'calculate_tax_on' => $calculate_tax_on,
            'taxSource' => $taxSource,
            'taxData' => $data['data'],
            'total_tax_amount' => $data['total_tax_amount'],
            'total_amount' => $data['total_amount'],
            'total_count' => $data['total_count'],
            'total_order_amount' => $data['total_order_amount'],
            // Never set by either live source; the view reads it, so it is passed as 0.
            'total_tax_rate' => $data['total_tax_rate'] ?? 0,
        ]);
    }

    public function adminTaxDetailsExport(Request $request)
    {
        $taxSource = $request->source;

        [$startDate, $endDate] = $this->taxReportService->dateRange($request->date_range_type, $request->dates);

        $rows = $this->taxReportService->detailsForSource(
            $taxSource,
            $this->taxReportService->taxRates($request),
            $startDate,
            $endDate,
            true,
        );

        $data = [
            'taxData' => $rows['data'],
            'search' => $request->search ?? null,
            'from' => Carbon::parse($startDate)->toIso8601String(),
            'to' => Carbon::parse($endDate)->toIso8601String(),
            'total_tax_amount' => $rows['total_tax_amount'],
            'total_amount' => $rows['total_amount'],
            'total_count' => $rows['total_count'],
            'total_tax_rate' => $rows['total_tax_rate'] ?? 0,
            'total_order_amount' => $rows['total_order_amount'],
            'taxSource' => $taxSource,
        ];

        return $this->download($request, new AdminTripTaxReportDetailsExport($data), $taxSource.' '.'TaxExport');
    }

    public function adminTaxReportExport(Request $request)
    {
        [$startDate, $endDate] = $this->taxReportService->dateRange($request->date_range_type, $request->dates);

        $totals = $this->taxReportService->combinedTotals(
            $this->taxReportService->taxRates($request),
            $startDate,
            $endDate,
        );

        $data = [
            'taxData' => $totals['combinedResults'],
            'search' => $request->search ?? null,
            'from' => Carbon::parse($startDate)->toIso8601String(),
            'to' => Carbon::parse($endDate)->toIso8601String(),
            'total_tax_amount' => $totals['totalTax'],
            'total_amount' => $totals['totalBase'],
        ];

        return $this->download($request, new AdminTaxReportExport($data), 'AdminTripTaxExport');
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
