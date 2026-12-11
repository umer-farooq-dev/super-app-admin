<?php

namespace App\Http\Controllers\Vendor\Report;

use App\Exports\VendorTaxExport;
use App\Http\Controllers\Controller;
use App\Http\Requests\Panel\Vendor\Report\TaxReportRequest;
use App\Services\Order\OrderService;
use App\Services\System\CurrencyService;
use App\Services\System\DateTimeFormatService;
use App\Services\Vendor\VendorEarningReportService;
use App\Support\Vendor\StoreContext;
use Carbon\CarbonInterval;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;
use Maatwebsite\Excel\Facades\Excel;
use Modules\Rental\Exports\ProviderTaxExport as RentalProviderTaxExport;
use Modules\Rental\Services\Report\ProviderTaxReportService;
use Modules\Service\Exports\ProviderTaxExport as ServiceProviderTaxExport;
use Modules\Service\Services\ServiceReportService;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * The store's VAT/tax report.
 *
 * `Api/V1/Vendor/Report/TaxReportController` already answers exactly this question, through
 * `OrderService::storeTaxSummary()`, `getStoreTaxOrderList()` and `storeTaxBreakdown()`. This
 * controller now calls the same three, so the screen, its export and the API cannot disagree —
 * the old ~55-line private `getVendortaxData()` with its three hand-built queries is gone.
 *
 * Extends `Controller`, not `BaseController`: the report has no `index()`, only its two named
 * actions. See the refactor doc §5 D1.
 */
class VendorTaxReportController extends Controller
{
    public function __construct(
        protected OrderService $orderService,
        protected CurrencyService $currencyService,
        protected DateTimeFormatService $dateTimeFormatService,
        protected VendorEarningReportService $moduleReports,
        protected ProviderTaxReportService $rentalTaxReport,
        protected ServiceReportService $serviceTaxReport,
    ) {}

    public function vendorTax(TaxReportRequest $request): View
    {
        $filters = $this->taxFilters($request);
        [$tabs, $tab] = $this->moduleScope($request->query('tab'));
        $storeIds = $this->storeIdsForTab($tab, $request->input('store_id'));
        $filters['store_id'] = $storeIds;
        ['summary' => $summary, 'orders' => $orders, 'breakdown' => $breakdown] = $this->taxData(
            $tab, $filters, $storeIds, $request->input('search'), (int) $request->input('page', 1)
        );
        $store = StoreContext::store();

        return view('vendor-views.report.tax-report.vendor-tax-detail-report', [
            'store' => $store,
            // At the Business level the report covers every store of the vendor, with a picker to
            // narrow it to one (multi-store plan, Part 1 A4).
            'vendor_stores' => $store
                ? null
                : ($tab === VendorEarningReportService::TAB_ORDER
                    ? $this->moduleReports->orderStores()
                    : $this->moduleReports->providers($tab)),
            'tabs' => $tabs,
            'tab' => $tab,
            // How many filters the drawer is holding, for the badge beside the Filter button.
            'active_filter_count' => ($request->filled('dates') ? 1 : 0) + ($request->input('store_id') ? 1 : 0),
            'orders' => $orders,
            'taxSummary' => $this->taxSummaryRows($breakdown, (float) $summary->total_tax),
            'totalOrders' => $summary->total_orders,
            'totalOrderAmount' => $summary->total_order_amount,
            'totalTax' => $summary->total_tax,
            'startDate' => $filters['start_date'],
            'endDate' => $filters['end_date'],
            'dateRange' => $request->dateRange(),
            // D11: everything the template prints is finished here.
            'display' => $this->taxRows($orders, $tab),
            'kpi_order_amount' => $this->currencyService->format($summary->total_order_amount),
            'kpi_total_tax' => $this->currencyService->format($summary->total_tax),
            'range_labels' => $this->rangeLabels(),
            'report_labels' => $this->reportLabels($tab),
        ]);
    }

    public function vendorTaxExport(TaxReportRequest $request): BinaryFileResponse|RedirectResponse
    {
        $filters = $this->taxFilters($request);
        [, $tab] = $this->moduleScope($request->query('tab'));
        $storeIds = $this->storeIdsForTab($tab, $request->input('store_id'));
        $filters['store_id'] = $storeIds;
        $store = StoreContext::store();
        $data = $this->exportData($tab, $filters, $storeIds, $request->input('search'));
        $export = match ($tab) {
            'rental' => new RentalProviderTaxExport($data),
            'service' => new ServiceProviderTaxExport($data),
            default => new VendorTaxExport($data),
        };

        // At the Business level the report covers all the vendor's stores (multi-store plan, Phase 5).
        $fileName = $store?->name ?? trim(StoreContext::vendor()?->f_name.' '.StoreContext::vendor()?->l_name);

        return Excel::download(
            $export,
            $fileName.'s TaxExport.'.($request->isCsv() ? 'csv' : 'xlsx')
        );
    }

    private function taxFilters(TaxReportRequest $request): array
    {
        return $request->filters();
    }

    /** @return array{0: array<string,string>, 1: string} */
    private function moduleScope(mixed $requested): array
    {
        if (StoreContext::store()) {
            $type = StoreContext::store()?->module?->module_type;

            return [[], array_key_exists((string) $type, VendorEarningReportService::PROVIDER_TABS)
                ? (string) $type
                : VendorEarningReportService::TAB_ORDER];
        }

        $tabs = $this->moduleReports->tabs();

        return [count($tabs) > 1 ? $tabs : [], $this->moduleReports->activeTab($tabs, $requested)];
    }

    private function storeIdsForTab(string $tab, mixed $picked): array
    {
        if (StoreContext::store()) {
            return StoreContext::reportStoreIds($picked);
        }

        return $tab === VendorEarningReportService::TAB_ORDER
            ? $this->moduleReports->orderStoreIds(StoreContext::reportStoreIds($picked))
            : $this->moduleReports->providerIds($tab, $picked);
    }

    /** @return array{summary: object, orders: mixed, breakdown: mixed} */
    private function taxData(string $tab, array $filters, array $storeIds, ?string $search, int $page): array
    {
        $terms = array_filter(explode(' ', (string) $search));

        if ($tab === 'rental') {
            $data = $this->rentalTaxReport->vendorTaxData(
                $storeIds, $filters['start_date'], $filters['end_date'], $terms
            );

            return [
                'summary' => $data['summary'],
                'orders' => $data['orders']->paginate(config('default_pagination'), ['*'], 'page', $page)->withQueryString(),
                'breakdown' => $data['taxSummary'],
            ];
        }

        if ($tab === 'service') {
            $summary = $this->serviceTaxReport->taxSummary(
                $storeIds, $filters['start_date'], $filters['end_date'], $terms
            );
            $breakdown = collect($this->serviceTaxReport->taxSummaryPayload($summary))
                ->map(fn (array $row) => (object) [
                    'tax_name' => $row['tax_name'],
                    'total_tax' => $row['total_tax'],
                ]);

            return [
                'summary' => $summary,
                'orders' => $this->serviceTaxReport
                    ->taxableBookingsQuery($storeIds, $filters['start_date'], $filters['end_date'], $terms)
                    ->paginate(config('default_pagination'), ['*'], 'page', $page)->withQueryString(),
                'breakdown' => $breakdown,
            ];
        }

        $summary = (object) $this->orderService->storeTaxSummary($filters);

        return [
            'summary' => $summary,
            'orders' => $this->orderService->getStoreTaxPanelList(
                $filters, ['per_page' => config('default_pagination'), 'page' => $page]
            )->withQueryString(),
            'breakdown' => $this->orderService->storeTaxBreakdown($filters),
        ];
    }

    private function exportData(string $tab, array $filters, array $storeIds, ?string $search): array
    {
        $terms = array_filter(explode(' ', (string) $search));

        if ($tab === 'rental') {
            $data = $this->rentalTaxReport->vendorTaxData(
                $storeIds, $filters['start_date'], $filters['end_date'], $terms, export: true
            );

            return $this->exportPayload($data['orders']->cursor(), $data['summary'], $filters, $search);
        }

        if ($tab === 'service') {
            $summary = $this->serviceTaxReport->taxSummary(
                $storeIds, $filters['start_date'], $filters['end_date'], $terms
            );
            $orders = $this->serviceTaxReport
                ->taxableBookingsQuery($storeIds, $filters['start_date'], $filters['end_date'], $terms)->cursor();

            return $this->exportPayload($orders, $summary, $filters, $search) + [
                'orders_count' => (int) ($summary->total_orders ?? 0),
            ];
        }

        return $this->exportPayload(
            $this->orderService->storeTaxPanelCursor($filters),
            (object) $this->orderService->storeTaxSummary($filters),
            $filters,
            $search
        );
    }

    private function exportPayload(mixed $orders, object $summary, array $filters, ?string $search): array
    {
        return [
            'orders' => $orders,
            'search' => $search,
            'from' => $filters['start_date']->format('Y-m-d'),
            'to' => $filters['end_date']->format('Y-m-d'),
            'summary' => $summary,
        ];
    }

    private const TAX_TYPE_LABELS = ['order_wise' => 'messages.order_wise', 'category_wise' => 'Category wise', 'product_wise' => 'messages.product_wise'];

    private const BASIC_LABELS = ['order_wise' => 'Order tax', 'category_wise' => 'messages.Category tax', 'product_wise' => 'messages.product_tax'];

    private const TAX_ON_LABELS = ['tax_on_additional_charge' => 'Additional charge', 'tax_on_packaging_charge' => 'Packaging charge', 'tax_on_delivery_charge' => 'Delivery charge'];

    private const ORDER_STATUS_LABELS = ['delivered' => ['Delivered', 'success'], 'refund_requested' => ['Refund requested', 'warning'], 'refund_request_canceled' => ['Refund request canceled', 'info']];

    private const PAYMENT_STATUS_LABELS = ['paid' => ['messages.paid', 'success'], 'partially_paid' => ['Partially paid', 'warning'], 'unpaid' => ['messages.unpaid', 'danger']];

    /**
     * One finished row per order: the inline tax lines, the formatted amounts, and the `detail`
     * array the drawer serialises. All of this used to be a 20-line `@php` block in the template.
     */
    private function taxOrderRows(iterable $orders): array
    {
        $basic = array_map('translate', self::BASIC_LABELS);
        $taxOn = array_map('translate', self::TAX_ON_LABELS);
        $taxTypes = array_map('translate', self::TAX_TYPE_LABELS);
        $rows = [];

        foreach ($orders as $order) {
            $onLabels = ['basic' => $basic[$order->tax_type] ?? $basic['order_wise']] + $taxOn;

            $lines = $order->orderTaxes
                ->groupBy(fn ($tax) => $tax->tax_on.'|'.$tax->tax_name)
                ->map(fn ($group) => [
                    'basic' => $group->first()->tax_on === 'basic',
                    'on' => $onLabels[$group->first()->tax_on] ?? ucfirst(str_replace('_', ' ', $group->first()->tax_on)),
                    'name' => $group->first()->tax_name,
                    'amount' => $this->currencyService->format($group->sum('tax_amount')),
                ])
                ->values();

            $taxTotal = $lines->isNotEmpty() ? $order->orderTaxes->sum('tax_amount') : $order->total_tax_amount;
            $orderStatus = $this->statusPair(self::ORDER_STATUS_LABELS, $order->order_status);
            $paymentStatus = $this->statusPair(self::PAYMENT_STATUS_LABELS, $order->payment_status);

            $detail = [
                'id' => '#'.$order->id,
                'date' => $this->dateTimeFormatService->date($order->created_at).' · '.$this->dateTimeFormatService->time($order->created_at),
                'order_status' => $orderStatus[0],
                'order_tone' => $orderStatus[1],
                'payment_status' => $paymentStatus[0],
                'payment_tone' => $paymentStatus[1],
                'order_amount' => $this->currencyService->format($order->order_amount),
                'tax_total' => $this->currencyService->format($taxTotal),
                'lines' => $lines,
            ];

            $rows[$order->id] = [
                'url' => route('vendor.order.details', ['id' => $order->id]),
                'detail' => $detail,
                'lines' => $lines,
                'tax_total' => $taxTotal,
                'tax_total_label' => $detail['tax_total'],
                'order_amount_label' => $detail['order_amount'],
                'date' => $this->dateTimeFormatService->date($order->created_at),
                'time' => $this->dateTimeFormatService->time($order->created_at),
                'tax_type_label' => $taxTypes[$order->tax_type] ?? $taxTypes['order_wise'],
            ];
        }

        return $rows;
    }

    private function taxRows(iterable $rows, string $tab): array
    {
        if ($tab === VendorEarningReportService::TAB_ORDER) {
            return $this->taxOrderRows($rows);
        }

        $display = [];
        foreach ($rows as $row) {
            $lines = collect($row->orderTaxes ?? [])->map(fn ($tax) => [
                'basic' => true,
                'on' => translate('Tax'),
                'name' => $tax->tax_name,
                'amount' => $this->currencyService->format($tax->tax_amount),
            ])->values();
            $taxTotal = $lines->isNotEmpty()
                ? (float) collect($row->orderTaxes)->sum('tax_amount')
                : (float) $row->tax_amount;
            $status = $tab === 'rental' ? $row->trip_status : $row->booking_status;
            $statusPair = $this->statusPair([], $status);
            $paymentPair = $this->statusPair(self::PAYMENT_STATUS_LABELS, $row->payment_status);
            $amount = $tab === 'rental' ? $row->trip_amount : $row->booking_amount;
            $url = $tab === 'rental'
                ? route('vendor.trip.details', ['id' => $row->id])
                : route('vendor.service.booking.details', ['booking' => $row->id]);

            $detail = [
                'id' => '#'.$row->id,
                'date' => $this->dateTimeFormatService->date($row->created_at).' · '.$this->dateTimeFormatService->time($row->created_at),
                'order_status' => $statusPair[0],
                'order_tone' => $statusPair[1],
                'payment_status' => $paymentPair[0],
                'payment_tone' => $paymentPair[1],
                'order_amount' => $this->currencyService->format($amount),
                'tax_total' => $this->currencyService->format($taxTotal),
                'lines' => $lines,
            ];

            $display[$row->id] = [
                'url' => $url,
                'detail' => $detail,
                'lines' => $lines,
                'tax_total' => $taxTotal,
                'tax_total_label' => $detail['tax_total'],
                'order_amount_label' => $detail['order_amount'],
                'date' => $this->dateTimeFormatService->date($row->created_at),
                'time' => $this->dateTimeFormatService->time($row->created_at),
                'tax_type_label' => $tab === 'rental' ? translate('messages.Trip wise') : translate('messages.Booking wise'),
            ];
        }

        return $display;
    }

    private function reportLabels(string $tab): array
    {
        return match ($tab) {
            'rental' => [
                'total_count' => translate('Total trips'),
                'total_amount' => translate('Total trip amount'),
                'records' => translate('All taxes'),
                'id' => translate('Trip ID'),
                'date' => translate('Trip date'),
                'amount' => translate('Trip amount'),
                'search' => translate('Search by trip ID'),
            ],
            'service' => [
                'total_count' => translate('Total bookings'),
                'total_amount' => translate('Total booking amount'),
                'records' => translate('All taxes'),
                'id' => translate('Booking ID'),
                'date' => translate('Booking date'),
                'amount' => translate('Booking amount'),
                'search' => translate('Search by booking ID'),
            ],
            default => [
                'total_count' => translate('messages.Total orders'),
                'total_amount' => translate('messages.Total order amount'),
                'records' => translate('messages.Taxed orders'),
                'id' => translate('messages.Order ID'),
                'date' => translate('Order date'),
                'amount' => translate('Order amount'),
                'search' => translate('Search by order ID'),
            ],
        };
    }

    /** Tax-by-rate rows with their formatted amount and share of the total. */
    private function taxSummaryRows(mixed $breakdown, float $totalTax): array
    {
        $rows = [];

        foreach ($breakdown as $row) {
            $rows[] = [
                'tax_name' => $row->tax_name,
                'total_tax_label' => $this->currencyService->format($row->total_tax),
                'share' => $totalTax > 0 ? min(100, round($row->total_tax / $totalTax * 100, 1)) : 0,
            ];
        }

        return $rows;
    }

    /** Date-picker copy. `CarbonInterval` is a class call, so it resolves here (D11). */
    private function rangeLabels(): array
    {
        return [
            'today' => translate('messages.today'),
            'yesterday' => translate('messages.Yesterday'),
            'last_7_days' => translate('messages.Last').' '.CarbonInterval::days(7)->forHumans(['skip' => ['week']]),
            'last_30_days' => translate('messages.Last').' '.CarbonInterval::days(30)->forHumans(['skip' => ['week']]),
            'this_month' => translate('This month'),
            'last_month' => translate('messages.Last month'),
            'custom' => translate('Custom range'),
            'apply' => translate('messages.Apply'),
            'cancel' => translate('messages.Cancel'),
        ];
    }

    private function statusPair(array $map, ?string $value): array
    {
        return isset($map[$value])
            ? [translate($map[$value][0]), $map[$value][1]]
            : [ucfirst(str_replace('_', ' ', (string) $value)), 'info'];
    }
}
