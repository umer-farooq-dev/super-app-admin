<?php

namespace App\Http\Controllers\Vendor\Report;

use App\Exports\ExpenseReportExport;
use App\Http\Controllers\BaseController;
use App\Http\Requests\Panel\Vendor\Report\ExpenseReportRequest;
use App\Services\Order\ExpenseService;
use App\Services\Store\StoreService;
use App\Services\System\CurrencyService;
use App\Services\System\DateTimeFormatService;
use App\Services\Vendor\VendorEarningReportService;
use App\Services\Zone\ZoneService;
use App\Support\Vendor\StoreContext;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\View\View;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * What the store spent out of its own margin — discounts it funded, free deliveries, coupons.
 *
 * Split out of the old `Vendor/ReportController`, which held the expense report and the payout
 * report side by side. The API already separates them (`Api/V1/Vendor/Report/ExpenseReportController`
 * and `DisbursementReportController`), and so does this file's own route group, which gates the two
 * behind different `module:` middleware. See the refactor doc §6a D12.
 *
 * The ~50-line filter that used to be copied between the page and the export now lives once on
 * `ExpenseService`.
 */
class ExpenseReportController extends BaseController
{
    public function __construct(
        protected ExpenseService $expenseService,
        protected ZoneService $zoneService,
        protected StoreService $storeService,
        protected CurrencyService $currencyService,
        protected DateTimeFormatService $dateTimeFormatService,
        protected VendorEarningReportService $moduleReports,
    ) {}

    /** Expense `type` column value => translation key for it. */
    private const TYPE_LABELS = [
        'discount_on_product' => 'messages.discount_on_product',
        'discount_on_trip' => 'Discount on trip',
        'discount_on_booking' => 'Discount on booking',
        'free_delivery' => 'Free delivery',
        'coupon_discount' => 'Coupon discount',
        'flash_sale_discount' => 'messages.flash_sale_discount',
        'bogo_discount' => 'BOGO discount',
        'happy_hour_discount' => 'Happy hour discount',
        'bundle_discount' => 'Bundle discount',
        'extra_discount' => 'Extra discount',
    ];

    public function index(?Request $request): View|Collection|LengthAwarePaginator|RedirectResponse|null
    {
        // `ControllerInterface` fixes `index()` to `?Request`, so the form request cannot be
        // type-hinted here (§5 D1). Resolving it from the container validates it just the same —
        // `FormRequest` implements `ValidatesWhenResolved` — so the page gets the same checks as
        // the export rather than none.
        $form = app(ExpenseReportRequest::class);
        $filters = $form->filters();
        [$tabs, $tab] = $this->moduleScope($request?->query('tab'));
        $filters['store_id'] = $this->storeIdsForTab($tab, $request?->input('store_id'));

        $expense = $this->expenseService->getStorePanelList($filters, [
            'per_page' => config('default_pagination'),
            'page' => $request?->input('page', 1),
        ]);
        $summary = $this->expenseService->storePanelTypeSummary($filters);
        // No store at the Business level: the report covers every store, of whatever module.
        $moduleType = StoreContext::store()?->module?->module_type ?? ($tab === VendorEarningReportService::TAB_ORDER ? null : $tab);
        $labels = $this->typeLabels();

        return view('vendor-views.report.expense-report', [
            'expense' => $expense,
            // At the Business level the report covers every store of the vendor, with a picker to
            // narrow it to one (multi-store plan, Part 1 A4).
            'vendor_stores' => StoreContext::store()
                ? null
                : ($tab === VendorEarningReportService::TAB_ORDER
                    ? $this->moduleReports->orderStores()
                    : $this->moduleReports->providers($tab)),
            'tabs' => $tabs,
            'tab' => $tab,
            'summary' => $summary,
            'from' => $filters['from'],
            'to' => $filters['to'],
            'filter' => $filters['filter'],
            'module_type' => $moduleType,
            'is_custom' => $filters['filter'] === 'custom',
            'active_filter_count' => ($filters['filter'] && $filters['filter'] !== 'all_time' ? 1 : 0)
                + ($request?->input('store_id') ? 1 : 0),
            'is_rental' => $moduleType == 'rental',
            'is_service' => $moduleType == 'service' && service_addon_active(),
            'summary_total' => $this->currencyService->format($summary->sum('amount')),
            'summary_entries' => number_format((int) $summary->sum('entries')),
            'summary_chips' => $this->summaryChips($summary, $labels),
            'display' => $this->expenseDisplay($expense, $labels),
        ]);
    }

    public function export(ExpenseReportRequest $request): BinaryFileResponse|RedirectResponse|null
    {
        $filters = $request->filters();
        [, $tab] = $this->moduleScope($request->query('tab'));
        $filters['store_id'] = $this->storeIdsForTab($tab, $request->input('store_id'));
        $store = StoreContext::store();

        $data = [
            'expenses' => $this->expenseService->getStorePanelExportList($filters),
            'search' => $filters['search'],
            'from' => $filters['from'],
            'to' => $filters['to'],
            'zone' => $store ? $this->zoneService->getNamesByIds($store->zone_id) : null,
            'store' => $store ? $this->storeService->getNamesByIds($store->id) : trim(StoreContext::vendor()?->f_name.' '.StoreContext::vendor()?->l_name),
            'module_type' => $store?->module?->module_type
                ?? ($tab === VendorEarningReportService::TAB_ORDER ? null : $tab),
            'filter' => $filters['filter'],
            'type' => 'store',
        ];

        // An unrecognised `type` has always produced an empty 200 rather than an error. Left as it
        // is (R2); flagged in the refactor doc.
        return match ($request->query('type')) {
            'excel' => Excel::download(new ExpenseReportExport($data), 'ExpenseReport.xlsx'),
            'csv' => Excel::download(new ExpenseReportExport($data), 'ExpenseReport.csv'),
            default => null,
        };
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

    /**
     * Stores a date range in the session.
     *
     * **This endpoint appears to be dead on the vendor panel.** Nothing posts to
     * `vendor.report.set-date`, and no vendor controller, service, trait or Blade reads
     * `session('from_date')` or `session('to_date')` — only `Admin\ReportController` does, and the
     * admin panel has its own `set-date` routes. Kept because deletions are proposed, not
     * performed; see the refactor doc for the proposal.
     */
    public function setDate(Request $request): RedirectResponse
    {
        session()->put('from_date', date('Y-m-d', strtotime($request['from'])));
        session()->put('to_date', date('Y-m-d', strtotime($request['to'])));

        return back();
    }

    /** @return array<string,string> */
    private function typeLabels(): array
    {
        return array_map(fn (string $key) => translate($key), self::TYPE_LABELS);
    }

    private function typeLabel(array $labels, ?string $type): string
    {
        return $labels[$type] ?? ucfirst(str_replace('_', ' ', (string) $type));
    }

    /** @return array<int,array{label:string,amount:string}> */
    private function summaryChips(iterable $summary, array $labels): array
    {
        $chips = [];

        foreach ($summary as $row) {
            $chips[] = [
                'label' => $this->typeLabel($labels, $row->type),
                'amount' => $this->currencyService->format($row->amount),
            ];
        }

        return $chips;
    }

    /**
     * Per-row values the table used to work out in the Blade, keyed by expense id.
     *
     * The customer is the awkward part: an expense can hang off an order, a rental trip or a
     * service booking, and each of those keeps a guest's contact details in its own JSON column
     * while a registered customer comes from the relation. That was about thirty-five lines of
     * `@php` inside the row loop.
     */
    private function expenseDisplay(iterable $rows, array $labels): array
    {
        $display = [];

        foreach ($rows as $row) {
            $display[$row->id] = $this->customerOf($row) + [
                'type_label' => $this->typeLabel($labels, $row->type),
                'date' => $this->dateTimeFormatService->date($row->created_at),
                'time' => $this->dateTimeFormatService->time($row->created_at),
                'amount' => $this->currencyService->format($row->amount),
                'order_amount' => $row->order && $row->order->order_amount
                    ? $this->currencyService->format($row->order->order_amount)
                    : null,
            ];
        }

        return $display;
    }

    /** @return array{customer_name:?string,customer_phone:?string,customer_invalid:bool} */
    private function customerOf(mixed $expense): array
    {
        $none = ['customer_name' => null, 'customer_phone' => null, 'customer_invalid' => true];
        $person = fn (?string $name, mixed $phone) => [
            'customer_name' => $name,
            'customer_phone' => $phone,
            'customer_invalid' => false,
        ];
        $guest = fn (array $info, string $phoneKey) => $person(
            $info['contact_person_name'] ?? translate('messages.Guest user'),
            $info[$phoneKey] ?? null
        );

        if ($expense->order) {
            if ($expense->order->is_guest) {
                return $guest($this->jsonColumn($expense->order->delivery_address), 'contact_person_number');
            }

            return $expense->order->customer
                ? $person(
                    trim($expense->order->customer->f_name.' '.$expense->order->customer->l_name),
                    $expense->order->customer->phone
                )
                : $none;
        }

        if ($expense->trip) {
            $info = $this->jsonColumn($expense->trip->user_info);

            if ($expense->trip->customer) {
                return $person($expense->trip->customer->fullName, $expense->trip->customer->phone);
            }

            return $person(
                $info['contact_person_name'] ?? translate('messages.Guest user'),
                $info['contact_person_phone'] ?? ($info['contact_person_number'] ?? null)
            );
        }

        if ($expense->serviceBooking) {
            $info = $this->jsonColumn($expense->serviceBooking->user_info);

            if (! $expense->serviceBooking->is_guest && $expense->serviceBooking->customer) {
                return $person(
                    trim($expense->serviceBooking->customer->f_name.' '.$expense->serviceBooking->customer->l_name),
                    $expense->serviceBooking->customer->phone
                );
            }

            return $guest($info, 'contact_person_number');
        }

        return $none;
    }

    /** These columns are sometimes already cast to an array and sometimes still raw JSON. */
    private function jsonColumn(mixed $value): array
    {
        if (is_array($value)) {
            return $value;
        }

        return json_decode($value ?? '', true) ?: [];
    }
}
