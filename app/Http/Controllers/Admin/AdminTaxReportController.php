<?php

namespace App\Http\Controllers\Admin;

use App\Exports\AdminTaxReportDetailsExport;
use App\Exports\AdminTaxReportExport;
use App\Exports\ParcelWiseTaxExport;
use App\Http\Controllers\Controller;
use App\Services\Report\AdminTaxReportService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Facades\Excel;

/**
 * The admin tax report screens (doc section 68).
 *
 * Five of these read the same date range and four of them build the same per-source totals, so all
 * of that now lives in `AdminTaxReportService`. What is left here is the request-to-view wiring.
 *
 * Two method names keep their typos -- `getTaxDetails` is fine but the routes point at
 * `adminTaxDetailsExport` and the view names are fixed, so nothing here is renamed.
 */
class AdminTaxReportController extends Controller
{
    public function __construct(
        protected AdminTaxReportService $adminTaxReportService,
    ) {
    }

    public function getTaxReport(Request $request)
    {
        $date_range_type = $request->date_range_type;
        $calculate_tax_on = $request->calculate_tax_on;

        [$startDate, $endDate] = $this->adminTaxReportService->dateRange($date_range_type, $request->dates);

        $taxRates = $this->adminTaxReportService->taxRates($request);
        $tax_on_subscription = $taxRates['tax_on_subscription'];

        $totals = $this->adminTaxReportService->combinedTotals($taxRates, $startDate, $endDate);
        $combinedResults = $totals['combinedResults'];
        $totalBase = $totals['totalBase'];
        $totalTax = $totals['totalTax'];

        return view('admin-views.report.tax-report.admin-tax-report', compact(
            'date_range_type',
            'startDate',
            'endDate',
            'tax_on_subscription',
            'combinedResults',
            'totalBase',
            'totalTax',
            'calculate_tax_on',
        ) + ['selectedTax' => $this->selectedTax($request, $taxRates)]);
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

        return [
            'tax_on_subscription' => ! $single ? $taxRates['tax_on_subscription']?->select('id', 'tax_rate', 'name')?->toArray() : [],
            'tax_on_service_charge' => ! $single ? $taxRates['tax_on_service_charge']?->select('id', 'tax_rate', 'name')?->toArray() : [],
            'tax_on_delivery_charge_commission' => ! $single ? $taxRates['tax_on_delivery_charge_commission']?->select('id', 'tax_rate', 'name')?->toArray() : [],
            'tax_on_order_commission' => ! $single ? $taxRates['tax_on_order_commission']?->select('id', 'tax_rate', 'name')?->toArray() : [],
            'tax_rate' => $taxRates['tax_on_subscription']?->select('id', 'tax_rate', 'name')?->toArray() ?? [],
        ];
    }

    public function getTaxList(Request $request)
    {
        return response()->json(
            $this->adminTaxReportService->taxList($request->q, isset($request->all))
        );
    }

    public function getTaxDetails(Request $request)
    {
        $date_range_type = $request->date_range_type;
        $calculate_tax_on = $request->calculate_tax_on;
        $taxSource = $request->source;

        [$startDate, $endDate] = $this->adminTaxReportService->dateRange($date_range_type, $request->dates);

        $data = $this->adminTaxReportService->detailsForSource(
            $taxSource,
            $this->adminTaxReportService->taxRates($request),
            $startDate,
            $endDate,
        );

        $total_tax_amount = $data['total_tax_amount'];
        $total_amount = $data['total_amount'];
        $total_count = $data['total_count'];
        $total_tax_rate = $data['total_tax_rate'] ?? 0;
        $total_order_amount = $data['total_order_amount'] ?? 0;
        $taxData = $data['data'];

        $startDate = Carbon::parse($startDate)->format('d M, Y');
        $endDate = Carbon::parse($endDate)->format('d M, Y');

        $view = $data['is_subscription']
            ? 'admin-views.report.tax-report.admin-subscription-tax-report-details'
            : 'admin-views.report.tax-report.admin-tax-report-details';

        return view($view, compact(
            'startDate',
            'endDate',
            'date_range_type',
            'calculate_tax_on',
            'total_tax_amount',
            'total_order_amount',
            'total_amount',
            'total_count',
            'total_tax_rate',
            'taxSource',
            'taxData',
        ));
    }

    public function adminTaxDetailsExport(Request $request)
    {
        $taxSource = $request->source;

        [$startDate, $endDate] = $this->adminTaxReportService->dateRange($request->date_range_type, $request->dates);

        $rows = $this->adminTaxReportService->detailsForSource(
            $taxSource,
            $this->adminTaxReportService->taxRates($request),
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
            'total_order_amount' => $rows['total_order_amount'] ?? 0,
            'taxSource' => $taxSource,
        ];

        // Two ways, and no `export_type` at all downloads nothing -- the screen gets an empty 200.
        // That is what it did; preserved.
        if ($request->export_type == 'excel') {
            return Excel::download(new AdminTaxReportDetailsExport($data), $taxSource.' '.'TaxExport.xlsx');
        }

        if ($request->export_type == 'csv') {
            return Excel::download(new AdminTaxReportDetailsExport($data), $taxSource.' '.'TaxExport.csv');
        }
    }

    public function adminTaxReportExport(Request $request)
    {
        [$startDate, $endDate] = $this->adminTaxReportService->dateRange($request->date_range_type, $request->dates);

        $totals = $this->adminTaxReportService->combinedTotals(
            $this->adminTaxReportService->taxRates($request),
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

        if ($request->export_type == 'excel') {
            return Excel::download(new AdminTaxReportExport($data), 'AdminTaxExport.xlsx');
        }

        if ($request->export_type == 'csv') {
            return Excel::download(new AdminTaxReportExport($data), 'AdminTaxExport.csv');
        }
    }

    public function parcelWiseTaxes(Request $request)
    {
        [$startDate, $endDate] = $this->adminTaxReportService->dateRange(null, $request->dates);

        $screen = $this->adminTaxReportService->parcelScreen($startDate, $endDate);

        $totalOrders = $screen['totals']->total_orders;
        $totalOrderAmount = $screen['totals']->total_order_amount;
        $totalTax = $screen['totals']->total_tax;
        $orders = $screen['orders'];

        $dateRange = $startDate->format('m/d/Y').' - '.$endDate->format('m/d/Y');

        return view('admin-views.report.tax-report.parcel-tax-report', compact(
            'totalOrders',
            'totalOrderAmount',
            'totalTax',
            'dateRange',
            'orders',
        ) + [
            'startDate' => $startDate->toIso8601String(),
            'endDate' => $endDate->toIso8601String(),
        ]);
    }

    public function parcelWiseTaxExport(Request $request)
    {
        [$startDate, $endDate] = $this->adminTaxReportService->dateRange(null, $request->dates);

        $orders = $this->adminTaxReportService->parcelExportRows($startDate, $endDate);

        $data = [
            'orders' => $orders,
            'from' => Carbon::parse($startDate)->toIso8601String(),
            'to' => Carbon::parse($endDate)->toIso8601String(),
            'summary' => [
                'total_orders' => $orders->count(),
                'total_order_amount' => $orders->sum('order_amount'),
                'total_tax' => $orders->sum('total_tax_amount'),
            ],
        ];

        if ($request->export_type == 'excel') {
            return Excel::download(new ParcelWiseTaxExport($data), 'ParcelWiseTaxExport.xlsx');
        }

        if ($request->export_type == 'csv') {
            return Excel::download(new ParcelWiseTaxExport($data), 'ParcelWiseTaxExport.csv');
        }
    }
}
