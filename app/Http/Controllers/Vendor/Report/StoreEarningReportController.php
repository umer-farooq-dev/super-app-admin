<?php

namespace App\Http\Controllers\Vendor\Report;

use App\Exports\StoreEarningTransactionExport;
use App\Http\Controllers\BaseController;
use App\Http\Requests\Panel\Vendor\Report\StoreEarningReportRequest;
use App\Services\Vendor\VendorEarningReportService;
use App\Support\Vendor\StoreContext;
use App\Traits\Report\ReportGeneratorTrait;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Route;
use Illuminate\View\View;
use Maatwebsite\Excel\Excel as ExcelFormat;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * The store's earning report — one page plus five ajax panels and an export.
 *
 * The data generation lives in `ReportGeneratorTrait`, which four controllers and
 * `Order\OrderTransactionService` already share. That is left exactly as it is (R2): it is genuinely
 * reused report logic, and replacing it with a service would reach across the admin side too.
 *
 * What this slice removed is the repetition: all seven actions opened with the same four lines
 * resolving the store, its id and the date filter. That is now `reportContext()`.
 *
 * `index()` keeps `?Request` because `App\Contracts\ControllerInterface` fixes that signature;
 * see the refactor doc §5 D1.
 */
class StoreEarningReportController extends BaseController
{
    use ReportGeneratorTrait {
        getStoreEarningTransactions as generateStoreEarningTransactions;
    }

    private const PARTIALS = [
        'summary' => 'admin-views.report.partials._store-earning-summary',
        'breakdown' => 'admin-views.report.partials._store-earning-breakdown',
        'expense' => 'admin-views.report.partials._store-expense-breakdown',
    ];

    public function __construct(private readonly VendorEarningReportService $tabs) {}

    public function index(?Request $request): View|Collection|LengthAwarePaginator|RedirectResponse|null
    {
        $store = StoreContext::store();

        // At the store level the store's module decides the report: a rental or service provider
        // has its own, built on trips or bookings rather than orders.
        $providerRoute = VendorEarningReportService::PROVIDER_REPORT_ROUTES[$store?->module_type] ?? null;
        if ($providerRoute && Route::has($providerRoute)) {
            return redirect()->route($providerRoute, $request?->query() ?? []);
        }

        // At the Business level the report is split into tabs, as the admin's is.
        $tabs = $store ? [] : $this->tabs->tabs();
        $tab = $store ? VendorEarningReportService::TAB_ORDER : $this->tabs->activeTab($tabs, $request?->query('tab'));

        return view('vendor-views.report.store-earning-report', [
            'store' => $store,
            'store_id' => StoreContext::reportStoreIds($request?->input('store_id')),
            'tabs' => count($tabs) > 1 ? $tabs : [],
            'tab' => $tab,
            // At the Business level the report covers the vendor's stores, with a picker to narrow it.
            'vendor_stores' => $store ? null : $this->tabs->orderStores(),
            // The rental and service tabs pick among the vendor's providers of that kind.
            'vendor_providers' => $store || $tab === VendorEarningReportService::TAB_ORDER ? null : $this->tabs->providers($tab),
            // D11: the template worked this out from request() itself.
            'earning_filter_count' => ($request?->query('filter') && $request->query('filter') !== 'all_time' ? 1 : 0)
                + (! $store && StoreContext::canAccess($request?->query('store_id')) ? 1 : 0),
        ]);
    }

    public function getStoreEarningSummary(StoreEarningReportRequest $request): JsonResponse
    {
        return $this->summaryPanel($request, self::PARTIALS['summary']);
    }

    public function getStoreEarningBreakdown(StoreEarningReportRequest $request): JsonResponse
    {
        return $this->summaryPanel($request, self::PARTIALS['breakdown']);
    }

    public function getStoreExpenseBreakdown(StoreEarningReportRequest $request): JsonResponse
    {
        return $this->summaryPanel($request, self::PARTIALS['expense']);
    }

    public function getStoreEarningTrend(StoreEarningReportRequest $request): JsonResponse
    {
        ['store_id' => $storeId, 'filter' => $filter, 'from' => $from, 'to' => $to] = $this->reportContext($request);

        return response()->json($this->getStoreEarningTrendData(
            store_id: $storeId, filter: $filter, from: $from, to: $to
        ));
    }

    public function getStoreEarningTransactions(StoreEarningReportRequest $request): JsonResponse
    {
        $type = $request->transactionType();
        $transactions = $this->transactionsFor($request, $type);
        $hide_source_column = true;

        return response()->json([
            'transactions' => $transactions,
            'view' => view(
                'admin-views.report.partials._transaction_table',
                compact('transactions', 'type', 'hide_source_column')
            )->render(),
        ]);
    }

    public function exportStoreEarningTransactions(StoreEarningReportRequest $request): BinaryFileResponse
    {
        $context = $this->reportContext($request);
        $type = $request->transactionType();
        $title = match ($type) {
            'expense' => 'Store_Expense_Report',
            'subscription' => 'Store_Subscription_Report',
            default => 'Store_Earning_Report',
        };

        $export = new StoreEarningTransactionExport([
            'transactions' => $this->transactionsFor($request, $type, nopaginate: true),
            'filter' => $context['filter'],
            'from' => $context['from'],
            'to' => $context['to'],
            'search' => $request->input('search'),
            'title' => $title,
            'store_name' => $context['store']?->name ?? 'All',
            'type' => $type,
        ]);

        return $request->isCsv()
            ? Excel::download($export, $title.'.csv', ExcelFormat::CSV)
            : Excel::download($export, $title.'.xlsx', ExcelFormat::XLSX);
    }

    /** The three summary panels differ only in which partial they render. */
    private function summaryPanel(StoreEarningReportRequest $request, string $partial): JsonResponse
    {
        ['store_id' => $storeId, 'filter' => $filter, 'from' => $from, 'to' => $to] = $this->reportContext($request);

        $summary = $this->getStoreEarningSummaryData(
            store_id: $storeId, filter: $filter, from: $from, to: $to
        );

        return response()->json(['view' => view($partial, compact('summary'))->render()]);
    }

    /** Order, expense and subscription rows come from three different trait methods. */
    private function transactionsFor(StoreEarningReportRequest $request, string $type, bool $nopaginate = false): mixed
    {
        ['store' => $store, 'store_id' => $storeId, 'filter' => $filter, 'from' => $from, 'to' => $to]
            = $this->reportContext($request);

        $args = [
            'request' => $request,
            'store_id' => $storeId,
            'filter' => $filter,
            'from' => $from,
            'to' => $to,
        ] + ($nopaginate ? ['nopaginate' => true] : []);

        return match ($type) {
            'expense' => $this->getStoreExpenseTransactions(...$args),
            'subscription' => $this->getStoreSubscriptionTransactions(...$args),
            default => $this->generateStoreEarningTransactions(...$args + ['store' => $store]),
        };
    }

    /** The four lines every action used to repeat. */
    private function reportContext(StoreEarningReportRequest $request): array
    {
        $store = StoreContext::store();
        [$filter, $from, $to] = $this->resolveDateFilter($request);

        return [
            'store' => $store,
            // Never 'all' — to the shared report queries that means every store on the platform
            // (multi-store plan, Phase 5). At the Business level rental and service providers have
            // tabs of their own, so the order report leaves them out.
            'store_id' => $store
                ? StoreContext::reportStoreIds($request->input('store_id'))
                : $this->tabs->orderStoreIds(StoreContext::reportStoreIds($request->input('store_id'))),
            'filter' => $filter,
            'from' => $from,
            'to' => $to,
        ];
    }
}
