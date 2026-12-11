<?php

namespace App\Http\Controllers\Admin;
use App\Services\Customer\UserService;
use App\Services\Item\CategoryService;
use App\Services\Store\StoreService;
use App\Services\System\CurrencyService;
use App\Services\System\ModuleService;
use App\Services\System\PdfService;
use App\Services\Zone\ZoneService;
use App\Support\Storage\FileStorage;
use App\Support\Cache\ApiCache;
use App\Exports\DisbursementReportExport;
use App\Scopes\StoreScope;
use App\Traits\Report\ExportRowStreamTrait;
use Illuminate\Http\Request;
use App\Services\System\BusinessSettingService;
use App\Models\BusinessSetting;
use App\Exports\ExpenseReportExport;
use App\Exports\ItemReportExport;
use App\Exports\LimitedStockReportExport;
use App\Exports\OrderReportExport;
use App\Exports\ParcelReportExport;
use App\Exports\StoreOrderReportExport;
use App\Exports\StoreSalesReportExport;
use App\Exports\StoreSummaryReportExport;
use App\Exports\TransactionReportExport;
use App\Exports\ParcelTransactionReportExport;
use App\Exports\ParcelExpenseReportExport;
use App\Exports\RentalExpenseReportExport;
use App\Exports\ServiceExpenseReportExport;
use App\Exports\RideshareExpenseReportExport;
use App\Exports\OtherExpenseReportExport;
use Illuminate\Database\Query\Expression;
use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\View;
use Maatwebsite\Excel\Facades\Excel;
use App\Services\Order\OrderTransactionService;
use App\Services\Report\AdminExpenseReportQueryService;
use App\Services\Report\AdminStockReportQueryService;
use App\Services\Report\ItemOrderAggregateService;
use App\Services\Report\OrderTrendSeriesService;
use App\Services\Report\ReportFilterSubjectService;
use App\Http\Controllers\Admin\Item\PharmacyStockController;
use App\Traits\Item\PharmacyBranchTrait;
use App\Services\Report\AdminReportQueryService;
use App\Models\User;
use App\Models\Zone;
use App\Models\Category;

class ReportController extends Controller
{
    use PharmacyBranchTrait;
    use ExportRowStreamTrait;

    public function day_wise_report(Request $request)
    {
        $key = explode(' ', $request['search'] ?? '');

        $from =  null;
        $to = null;
        $filter = $request->query('filter', 'all_time');
        if($filter == 'custom'){
            $from = $request->from ?? null;
            $to = $request->to ?? null;
        }

        $zone_id = $request->query('zone_id', auth('admin')?->user()?->zone_id ?: 'all');
        $zone = app(ReportFilterSubjectService::class)->zone($zone_id);
        $store_id = $request->query('store_id', 'all');
        $store = app(ReportFilterSubjectService::class)->store($store_id);

        $module_id = request('module_id');
        $search = $request['search'] ?? null;

        $order_transactions = $this->dayWiseTransactionQuery(zone: $zone, store: $store, search: $search, key: $key, moduleId: $module_id, filter: $filter, from: $from, to: $to)
            ->with(['order' => fn ($query) => $query->withSum('details as item_discount_total', new Expression('discount_on_item * quantity')), 'order.customer', 'order.store', 'delivery_man'])
            ->orderBy('created_at', 'desc')
            ->paginate(config('default_pagination'))->withQueryString();

        // All three earnings figures from one pass. Each used to be its own aggregate over the
        // same filter, and that filter carries an EXISTS against orders which matches nearly
        // every row -- so each cost a full join across ~2M transactions. Conditional SUMs
        // carry the differing extra predicates (notRefunded() for two, a delivery man for the
        // third) inside the single scan.
        $notRefunded = "(order_transactions.status NOT IN ('refunded_with_delivery_charge','refunded_without_delivery_charge')
                         OR order_transactions.status IS NULL)";
        $netIncome = app(OrderTransactionService::class)->adminNetIncomeSql('order_transactions', 'o');

        $earnings = $this->dayWiseTransactionQuery(zone: $zone, store: $store, search: $search, key: $key, moduleId: $module_id, filter: $filter, from: $from, to: $to)
            ->join('orders as o', 'o.id', '=', 'order_transactions.order_id')
            ->toBase()
            ->selectRaw("
                COALESCE(SUM(CASE WHEN {$notRefunded} THEN ({$netIncome}) ELSE 0 END), 0) AS admin_earned,
                COALESCE(SUM(CASE WHEN {$notRefunded} THEN order_transactions.store_amount - order_transactions.tax ELSE 0 END), 0) AS store_earned,
                COALESCE(SUM(CASE WHEN {$notRefunded} THEN order_transactions.tax ELSE 0 END), 0) AS store_tax,
                COALESCE(SUM(CASE WHEN order_transactions.delivery_man_id IS NOT NULL
                                  THEN order_transactions.original_delivery_charge + order_transactions.dm_tips ELSE 0 END), 0) AS deliveryman_earned
            ")
            ->first();

        $admin_earned = (float) ($earnings->admin_earned ?? 0);
        $store_earned = (float) ($earnings->store_earned ?? 0);
        $deliveryman_earned = (float) ($earnings->deliveryman_earned ?? 0);
        // The Store earning card's subtitle: the VAT/tax the store collected, left out of the figure.
        $store_tax_note = translate('VAT/tax collected').': '.app(CurrencyService::class)->formatShort((float) ($earnings->store_tax ?? 0));

        [$total, $delivered, $canceled] = $this->dayWiseOrderStats(zone: $zone, store: $store, search: $search, key: $key, moduleId: $module_id, filter: $filter, from: $from, to: $to);

        return view('admin-views.report.day-wise-report', compact('order_transactions', 'zone', 'store', 'filter', 'admin_earned', 'store_earned', 'store_tax_note', 'deliveryman_earned', 'key', 'from', 'to', 'total', 'delivered', 'canceled'));
    }

    /**
     * Every column here is table-qualified on purpose. The earnings aggregate below reuses this
     * builder with `join('orders as o', ...)`, and `zone_id`, `module_id` and `created_at` all
     * exist on BOTH order_transactions and orders -- unqualified, MySQL rejects the query with
     * "Column ... is ambiguous" and the whole report 500s the moment a zone, module or date
     * filter is applied.
     */
    private function dayWiseTransactionQuery($zone, $store, $search, $key, $moduleId, $filter, $from, $to)
    {
        return app(AdminReportQueryService::class)->dayWiseTransactions($zone, $search, $key, $store, $moduleId, $filter, $from, $to);
    }

    private function dayWiseOrderStats($zone, $store, $search, $key, $moduleId, $filter, $from, $to): array
    {
        $baseStats = function () use ($zone, $store, $search, $key, $moduleId, $filter, $from, $to) {
            return app(AdminReportQueryService::class)->dayWiseOrders($zone, $search, $key, $moduleId, $store, $filter, $from, $to);
        };

        // Each total scans every matching order -- with no module in the URL that is every
        // non-parcel order on the platform (2.6s for the three on 2.5M orders). The table under
        // them stays live; the totals may be up to a minute old. Keyed on the exact SQL, so every
        // filter and the admin's zone scope get their own entry.
        [$total, $delivered, $canceled] = ApiCache::remember('admin_day_wise_totals', ['sql' => $baseStats()->toRawSql()], fn (): array => [
            $baseStats()->count(),
            $baseStats()
                ->whereIn('order_status', ['delivered', 'refund_requested', 'refund_request_canceled'])
                ->sum('order_amount'),
            $baseStats()
                ->where('order_status', 'refunded')
                ->sum(new Expression('order_amount - delivery_charge - dm_tips')),
        ]);

        if ($total == 0) {
            $total = 0.01;
        }

        return [$total, $delivered, $canceled];
    }

    public function day_wise_export(Request $request)
    {
        $key = explode(' ', $request['search'] ?? '');

         $from =  null;
        $to = null;
        $filter = $request->query('filter', 'all_time');
        if($filter == 'custom'){
            $from = $request->from ?? null;
            $to = $request->to ?? null;
        }
        $zone_id = $request->query('zone_id', auth('admin')?->user()?->zone_id ?: 'all');
        $zone = app(ReportFilterSubjectService::class)->zone($zone_id);
        $store_id = $request->query('store_id', 'all');
        $store = app(ReportFilterSubjectService::class)->store($store_id);

        $module_id = request('module_id');
        $search = $request['search'] ?? null;

        $transactionQuery = $this->dayWiseTransactionQuery(zone: $zone, store: $store, search: $search, key: $key, moduleId: $module_id, filter: $filter, from: $from, to: $to)
            ->with(['order' => fn ($query) => $query->withSum('details as item_discount_total', new Expression('discount_on_item * quantity')), 'order.customer', 'order.store', 'delivery_man'])
            ->orderBy('created_at', 'desc')
            ->orderBy('id', 'asc');

        $order_transactions_count = (clone $transactionQuery)->count();
        $order_transactions = $this->streamExportRows($transactionQuery);

        // One pass for all three figures -- see the note in day_wise_report(), which this
        // export mirrors.
        $notRefunded = "(order_transactions.status NOT IN ('refunded_with_delivery_charge','refunded_without_delivery_charge')
                         OR order_transactions.status IS NULL)";
        $netIncome = app(OrderTransactionService::class)->adminNetIncomeSql('order_transactions', 'o');

        $earnings = $this->dayWiseTransactionQuery(zone: $zone, store: $store, search: $search, key: $key, moduleId: $module_id, filter: $filter, from: $from, to: $to)
            ->join('orders as o', 'o.id', '=', 'order_transactions.order_id')
            ->toBase()
            ->selectRaw("
                COALESCE(SUM(CASE WHEN {$notRefunded} THEN ({$netIncome}) ELSE 0 END), 0) AS admin_earned,
                COALESCE(SUM(CASE WHEN {$notRefunded} THEN order_transactions.store_amount - order_transactions.tax ELSE 0 END), 0) AS store_earned,
                COALESCE(SUM(CASE WHEN order_transactions.delivery_man_id IS NOT NULL
                                  THEN order_transactions.original_delivery_charge + order_transactions.dm_tips ELSE 0 END), 0) AS deliveryman_earned
            ")
            ->first();

        $admin_earned = (float) ($earnings->admin_earned ?? 0);
        $store_earned = (float) ($earnings->store_earned ?? 0);
        $deliveryman_earned = (float) ($earnings->deliveryman_earned ?? 0);

        [, $delivered, $canceled] = $this->dayWiseOrderStats(zone: $zone, store: $store, search: $search, key: $key, moduleId: $module_id, filter: $filter, from: $from, to: $to);

            $data = [
                'order_transactions'=>$order_transactions,
                'order_transactions_count'=>$order_transactions_count,
                'search'=>$request->search??null,
                'from'=>(($filter == 'custom') && $from)?$from:null,
                'to'=>(($filter == 'custom') && $to)?$to:null,
                'zone'=>is_numeric($zone_id)?app(ZoneService::class)->getNamesByIds($zone_id):null,
                'store'=>is_numeric($store_id)?app(StoreService::class)->getNamesByIds($store_id):null,
                'module'=>request('module_id')?app(ModuleService::class)->nameById(request('module_id')):null,
                'admin_earned'=>$admin_earned,
                'store_earned'=>$store_earned,
                'deliveryman_earned'=>$deliveryman_earned,
                'delivered'=>$delivered,
                'canceled'=>$canceled,
                'filter'=>$filter,
            ];

        if ($request->type == 'excel') {
            return Excel::download(new TransactionReportExport($data), 'TransactionReport.xlsx');
        } else if ($request->type == 'csv') {
            return Excel::download(new TransactionReportExport($data), 'TransactionReport.csv');
        }
    }

    public function item_wise_report(Request $request)
    {

        $zone_id = $request->query('zone_id', auth('admin')?->user()?->zone_id ?: 'all');
        $store_id = $request->query('store_id', 'all');
        $category_id = $request->query('category_id', 'all');
        $filter = $request->query('filter', 'all_time');
        $zone = app(ReportFilterSubjectService::class)->zone($zone_id);
        $store = app(ReportFilterSubjectService::class)->store($store_id);
        $category = app(ReportFilterSubjectService::class)->category($category_id);
        $items = $this->get_item_data($request);
        $items =  $items->paginate(config('default_pagination'))->withQueryString();
        return view('admin-views.report.item-wise-report', compact('zone', 'store', 'category', 'items', 'filter'));
    }
    public function item_wise_export(Request $request)
    {
        if (session()->has('from_date') == false) {
            session()->put('from_date', now()->firstOfMonth()->format('Y-m-d'));
            session()->put('to_date', now()->lastOfMonth()->format('Y-m-d'));
        }
        $from = $request->from ?: session('from_date');
        $to = $request->to ?: session('to_date');

        $zone_id = $request->query('zone_id', auth('admin')?->user()?->zone_id ?: 'all');
        $store_id = $request->query('store_id', 'all');
        $category_id = $request->query('category_id', 'all');
        $filter = $request->query('filter', 'all_time');
        // Streamed rather than ->get(): hydrating every matching row with its relations at
        // once exhausted the memory limit outright on an unfiltered export. forPage() re-sorts
        // on every page, so the ordering below carries a unique tiebreaker -- without one a
        // tied row can land on both sides of a page boundary, duplicating it and dropping
        // another. The count is taken once because count() on the LazyCollection would re-run
        // every chunk query.
        $itemQuery = $this->get_item_data($request)->orderBy('items.id');
        $items_count = (clone $itemQuery)->count();

        $data = [
            'items'=>$this->streamExportRows($itemQuery),
            'items_count'=>$items_count,
            'search'=>$request->search??null,
            'from'=>(($filter == 'custom') && $from)?$from:null,
            'to'=>(($filter == 'custom') && $to)?$to:null,
            'zone'=>is_numeric($zone_id)?app(ZoneService::class)->getNamesByIds($zone_id):null,
            'store'=>is_numeric($store_id)?app(StoreService::class)->getNamesByIds($store_id):null,
            'category'=>is_numeric($category_id)?app(CategoryService::class)->nameFromJson($category_id):null,
            'module'=>request('module_id')?app(ModuleService::class)->nameById(request('module_id')):null,
            'filter'=>$filter,
        ];

        if ($request->type == 'excel') {
            return Excel::download(new ItemReportExport($data), 'ItemReport.xlsx');
        } else if ($request->type == 'csv') {
            return Excel::download(new ItemReportExport($data), 'ItemReport.csv');
        }
    }


    private static function get_item_data($request){

        $key = explode(' ', $request['search'] ?? '');
        if (session()->has('from_date') == false) {
            session()->put('from_date', now()->firstOfMonth()->format('Y-m-d'));
            session()->put('to_date', now()->lastOfMonth()->format('Y-m-d'));
        }
        $from = $request->from ?: session('from_date');
        $to = $request->to ?: session('to_date');

        $zone_id = $request->query('zone_id', auth('admin')?->user()?->zone_id ?: 'all');
        $store_id = $request->query('store_id', 'all');
        $category_id = $request->query('category_id', 'all');
        $filter = $request->query('filter', 'all_time');
        $zone = app(ReportFilterSubjectService::class)->zone($zone_id);
        $store = app(ReportFilterSubjectService::class)->store($store_id);
        $category = app(ReportFilterSubjectService::class)->category($category_id);

        // Aggregated on order_details and joined back to items, rather than joining the three
        // tables and grouping the result by items.id. That shape made MySQL build one group
        // per item across a 1M x 4M join, apply HAVING, and sort every group -- to return 25
        // rows. It exceeded the gateway timeout outright.
        //
        // The inner join replaces having('orders_count', '>', 0): only items that appear in a
        // qualifying order survive it, which is the same set.
        [$rangeStart, $rangeEnd] = self::itemReportRange($filter, $from, $to);

        $orderAggregates = app(ItemOrderAggregateService::class)->byCreatedDate($rangeStart, $rangeEnd, $zone, $store);

        $items = app(AdminReportQueryService::class)->itemWiseExportItems($orderAggregates, $request, $category, $key);

        return $items;
    }

    /**
     * The order_details.created_at window an item-report filter means. Explicit bounds rather
     * than whereYear()/whereMonth(), which wrap the column in a function and cannot be indexed.
     */
    private static function itemReportRange($filter, $from = null, $to = null): array
    {
        [$start, $end] = match (true) {
            $filter == 'custom' && $from && $to => [$from.' 00:00:00', $to.' 23:59:59'],
            $filter == 'this_year' => [now()->startOfYear(), now()->endOfYear()],
            $filter == 'this_month' => [now()->startOfMonth(), now()->endOfMonth()],
            $filter == 'previous_year' => [now()->subYear()->startOfYear(), now()->subYear()->endOfYear()],
            $filter == 'this_week' => [now()->startOfWeek(), now()->endOfWeek()],
            default => [null, null],
        };

        return [
            $start instanceof \DateTimeInterface ? $start->format('Y-m-d H:i:s') : $start,
            $end instanceof \DateTimeInterface ? $end->format('Y-m-d H:i:s') : $end,
        ];
    }

    public function parcel_transaction_report(Request $request)
    {
        $key = explode(' ', $request['search'] ?? '');

        $from = null;
        $to = null;
        $filter = $request->query('filter', 'all_time');
        if ($filter == 'custom') {
            $from = $request->from ?? null;
            $to = $request->to ?? null;
        }

        $zone_id = $request->query('zone_id', auth('admin')?->user()?->zone_id ?: 'all');
        $zone = app(ReportFilterSubjectService::class)->zone($zone_id);

        $parcelModuleIds = app(ReportFilterSubjectService::class)->parcelModuleIds();
        $module_id = app(ReportFilterSubjectService::class)->parcelModuleId($parcelModuleIds, $request->query('module_id'));

        $base = function () use ($request, $zone, $key, $module_id, $parcelModuleIds, $from, $to, $filter) {
            return app(AdminReportQueryService::class)->parcelTransactions($parcelModuleIds, $module_id, $zone, $request, $key, $filter, $from, $to);
        };

        $order_transactions = $base()
            ->with('order', 'order.details', 'order.customer', 'order.orderProDiscount', 'delivery_man')
            ->orderBy('created_at', 'desc')
            ->paginate(config('default_pagination'))
            ->withQueryString();

        $admin_earned = (clone $base())->notRefunded()->sum(new Expression('admin_commission'));
        // A parcel's VAT/tax is part of its admin_commission: the Admin earning card's subtitle shows it.
        $admin_tax_note = translate('Includes VAT/tax').': '.app(CurrencyService::class)->formatShort((float) (clone $base())->notRefunded()->sum('tax'));

        $admin_earned_delivery_commission = (clone $base())
            ->sum(new Expression('case when delivery_man_id is null then original_delivery_charge else delivery_fee_comission end'));

        $deliveryman_earned = (clone $base())
            ->whereNotNull('delivery_man_id')
            ->sum(new Expression('original_delivery_charge + dm_tips'));

        $appliedModuleIds = $module_id ? [(int) $module_id] : $parcelModuleIds;
        [$total, $delivered, $canceled] = $this->parcelOrderStats(zone: $zone, appliedModuleIds: $appliedModuleIds, search: $request['search'] ?? null, key: $key, filter: $filter, from: $from, to: $to);

        return view('admin-views.report.parcel-transaction-report', compact(
            'order_transactions', 'zone', 'filter', 'admin_earned', 'admin_tax_note',
            'admin_earned_delivery_commission', 'deliveryman_earned', 'key', 'from', 'to', 'module_id',
            'total', 'delivered', 'canceled'
        ));
    }

    private function parcelOrderStats($zone, $appliedModuleIds, $search, $key, $filter, $from, $to): array
    {
        $baseStats = function () use ($zone, $appliedModuleIds, $search, $key, $filter, $from, $to) {
            return app(AdminReportQueryService::class)->parcelOrdersStatsQuery($appliedModuleIds, $zone, $search, $key, $filter, $from, $to);
        };

        $total = $baseStats()->count();
        if ($total == 0) {
            $total = 0.01;
        }

        $delivered = $baseStats()
            ->whereIn('order_status', ['delivered', 'refund_requested', 'refund_request_canceled'])
            ->sum('order_amount');

        $canceled = $baseStats()
            ->where('order_status', 'refunded')
            ->sum(new Expression('order_amount - delivery_charge - dm_tips'));

        return [$total, $delivered, $canceled];
    }

    public function parcel_transaction_export(Request $request)
    {
        $key = explode(' ', $request['search'] ?? '');

        $from = null;
        $to = null;
        $filter = $request->query('filter', 'all_time');
        if ($filter == 'custom') {
            $from = $request->from ?? null;
            $to = $request->to ?? null;
        }

        $zone_id = $request->query('zone_id', auth('admin')?->user()?->zone_id ?: 'all');
        $zone = app(ReportFilterSubjectService::class)->zone($zone_id);

        $parcelModuleIds = app(ReportFilterSubjectService::class)->parcelModuleIds();
        $module_id = app(ReportFilterSubjectService::class)->parcelModuleId($parcelModuleIds, $request->query('module_id'));

        $parcelTransactionQuery = app(AdminReportQueryService::class)->parcelTransactionsForExport($parcelModuleIds, $module_id, $zone, $request, $key, $filter, $from, $to)
            ->with('order', 'order.details', 'order.customer', 'order.orderProDiscount', 'delivery_man')
            ->orderBy('created_at', 'desc')
            ->orderBy('id', 'asc');

        $order_transactions_count = (clone $parcelTransactionQuery)->count();
        $order_transactions = $this->streamExportRows($parcelTransactionQuery);

        $totals = app(AdminReportQueryService::class)->parcelExportTotals($parcelModuleIds, $module_id, $zone, $request, $key, $filter, $from, $to);

        $data = [
            'order_transactions' => $order_transactions,
            'order_transactions_count' => $order_transactions_count,
            'search' => $request->search ?? null,
            'from' => (($filter == 'custom') && $from) ? $from : null,
            'to' => (($filter == 'custom') && $to) ? $to : null,
            'zone' => is_numeric($zone_id) ? app(ZoneService::class)->getNamesByIds($zone_id) : null,
            'module' => $module_id ? app(ModuleService::class)->nameById($module_id) : null,
            'admin_earned' => $totals['admin_earned'],
            'deliveryman_earned' => $totals['deliveryman_earned'],
            'delivered' => $totals['delivered'],
            'canceled' => $totals['canceled'],
            'filter' => $filter,
        ];

        if ($request->type == 'excel') {
            return Excel::download(new ParcelTransactionReportExport($data), 'ParcelTransactionReport.xlsx');
        } elseif ($request->type == 'csv') {
            return Excel::download(new ParcelTransactionReportExport($data), 'ParcelTransactionReport.csv');
        }

        return redirect()->route('admin.transactions.report.parcel-transaction-report');
    }


    public function set_date(Request $request)
    {
        session()->put('from_date', date('Y-m-d', strtotime($request['from'])));
        session()->put('to_date', date('Y-m-d', strtotime($request['to'])));
        return back();
    }

    public function item_search(Request $request)
    {
        $key = explode(' ', $request['search'] ?? '');

        if (session()->has('from_date') == false) {
            session()->put('from_date', now()->firstOfMonth()->format('Y-m-d'));
            session()->put('to_date', now()->lastOfMonth()->format('Y-m-d'));
        }
        $from = session('from_date');
        $to = session('to_date');

        $zone_id = $request->query('zone_id', auth('admin')?->user()?->zone_id ?: 'all');
        $store_id = $request->query('store_id', 'all');
        $category_id = $request->query('category_id', 'all');
        $filter = $request->query('filter', 'all_time');
        $zone = app(ReportFilterSubjectService::class)->zone($zone_id);
        $store = app(ReportFilterSubjectService::class)->store($store_id);
        $category = app(ReportFilterSubjectService::class)->category($category_id);
        $items = app(AdminReportQueryService::class)->itemWiseReportItems($from, $to, $filter, $request, $zone, $store, $category, $key);

        return response()->json([
            'count' => count($items),
            'view' => view('admin-views.report.partials._item_table', compact('items'))->render()
        ]);
    }


    public function store_summary_report(Request $request)
    {

        $key = explode(' ', $request['search'] ?? '');

        $filter = $request->query('filter', 'all_time');

        // Aggregated once on the orders side and left-joined in. This was five withCount()
        // closures plus a withSum(), which is six correlated subqueries evaluated for every
        // one of the 110k stores before sorting on the alias -- and sorting on a counted alias
        // cannot terminate early, so no page could be produced without doing all of it. The
        // page exceeded the gateway timeout.
        //
        // Alias names are unchanged, so the view needs no edit. Left join keeps stores with no
        // orders in the report, coalesced to 0, exactly as the counts did.
        [$rangeStart, $rangeEnd] = self::itemReportRange($filter);

        $orderAggregates = app(AdminReportQueryService::class)->storeOrderAggregates($rangeStart, $rangeEnd);

        $stores = app(AdminReportQueryService::class)->storeSummaryRows($orderAggregates, $request, $key);


        $new_stores = app(AdminReportQueryService::class)->newStoresCount($filter);

        $order_payment_methods = app(AdminReportQueryService::class)->paymentMethodTotals($filter);


        $result = app(AdminReportQueryService::class)->summaryTotals($filter);

        $total_order_amount = $result->total_order_amount;
        $total_ongoing      = $result->total_ongoing;
        $total_canceled     = $result->total_canceled;
        $total_delivered    = $result->total_delivered;
        $total_orders       = $result->total_orders;

        $items = app(AdminReportQueryService::class)->newItemsCount($filter);

        ['monthly_order' => $monthly_order, 'label' => $label, 'data' => $data] = 
            app(OrderTrendSeriesService::class)->build(['delivered' => true], $filter, OrderTrendSeriesService::MONTHS, OrderTrendSeriesService::DAYS);

        return view('admin-views.report.store-summary-report', compact('stores', 'new_stores', 'total_orders', 'order_payment_methods', 'items', 'monthly_order', 'label', 'data', 'filter', 'total_order_amount', 'total_ongoing', 'total_canceled', 'total_delivered'));
    }

    public function store_summary_search(Request $request)
    {
        $key = explode(' ', $request['search'] ?? '');

        $filter = $request->query('filter', 'all_time');

        $stores = app(AdminReportQueryService::class)->storeSummarySearchRows($filter, $key);

        return response()->json([
            'count' => count($stores),
            'view' => view('admin-views.report.partials._store_summary_table', compact('stores'))->render()
        ]);
    }

    public function store_sales_report(Request $request)
    {

        if (session()->has('from_date') == false) {
            session()->put('from_date', now()->firstOfMonth()->format('Y-m-d'));
            session()->put('to_date', now()->lastOfMonth()->format('Y-m-d'));
        }
        $from = $request->from ?: session('from_date');
        $to = $request->to ?: session('to_date');

        $key = isset($request['search']) ? explode(' ', $request['search'] ?? '') : [];
        $zone_id = $request->query('zone_id', auth('admin')?->user()?->zone_id ?: 'all');
        $store_id = $request->query('store_id', 'all');
        $filter = $request->query('filter', 'all_time');
        $zone = app(ReportFilterSubjectService::class)->zone($zone_id);
        $store = app(ReportFilterSubjectService::class)->store($store_id);


        $data_array= $this->get_store_sales_data($request);

        $items=$data_array['items'];
        $items= $items->paginate(config('default_pagination'))->withQueryString();

        $orders=$data_array['orders'];


        $chartScope = ['delivered' => true, 'zone' => $zone, 'store' => $store];
        ['monthly_order' => $monthly_order, 'label' => $label, 'data' => $data] = $filter != 'custom'
            ? app(OrderTrendSeriesService::class)->build($chartScope, $filter, OrderTrendSeriesService::MONTHS, OrderTrendSeriesService::DAYS)
            : app(OrderTrendSeriesService::class)->buildCustomRange($chartScope, $from, $to, OrderTrendSeriesService::MONTHS);

        return view('admin-views.report.store-sales-report', compact('zone', 'store', 'items', 'orders', 'data', 'label', 'filter'));
    }


    public function store_sales_export(Request $request)
    {
        $from = $request->from ?: session('from_date');
        $to = $request->to ?: session('to_date');
        $filter = $request->query('filter', 'all_time');

        $zone_id = $request->query('zone_id', auth('admin')?->user()?->zone_id ?: 'all');
        $store_id = $request->query('store_id', 'all');


        $data= $this->get_store_sales_data($request);
        $items=$data['items'];
        $items= $items->get();
        $orders=$data['orders'];

            $data = [
                'items'=>$items,
                'orders'=>$orders,
                'search'=>$request->search??null,
                'from'=>(($filter == 'custom') && $from)?$from:null,
                'to'=>(($filter == 'custom') && $to)?$to:null,
                'zone'=>is_numeric($zone_id)?app(ZoneService::class)->getNamesByIds($zone_id):null,
                'store'=>is_numeric($store_id)?app(StoreService::class)->getNamesByIds($store_id):null,
                'filter'=>$filter,
            ];
        if ($request->type == 'excel') {
            return Excel::download(new StoreSalesReportExport($data), 'StoreSalesReport.xlsx');
        } else if ($request->type == 'csv') {
            return Excel::download(new StoreSalesReportExport($data), 'StoreSalesReport.csv');
        }
    }


    private static function get_store_sales_data($request){
        if (session()->has('from_date') == false) {
            session()->put('from_date', now()->firstOfMonth()->format('Y-m-d'));
            session()->put('to_date', now()->lastOfMonth()->format('Y-m-d'));
        }
        $from = session('from_date');
        $to = session('to_date');
        $key = isset($request['search']) ? explode(' ', $request['search'] ?? '') : [];
        $zone_id = $request->query('zone_id', auth('admin')?->user()?->zone_id ?: 'all');
        $store_id = $request->query('store_id', 'all');
        $filter = $request->query('filter', 'all_time');
        $zone = app(ReportFilterSubjectService::class)->zone($zone_id);
        $store = app(ReportFilterSubjectService::class)->store($store_id);



            // Same rewrite as get_item_data(): aggregate on order_details and join back,
            // rather than joining items x order_details x orders and grouping the result by
            // items.id. That built a group per item across a 1M x 4M join, then sorted every
            // group for one page. The inner join replaces having('orders_count', '>', 0).
            [$rangeStart, $rangeEnd] = self::itemReportRange($filter, $from, $to);

            $orderAggregates = app(ItemOrderAggregateService::class)->byScheduledDate($rangeStart, $rangeEnd);

            $items = app(AdminReportQueryService::class)->storeSalesExportItems($orderAggregates, $zone, $store, $request, $key);

        $orders = app(AdminReportQueryService::class)->storeSalesOrders($zone, $store, $from, $to, $filter);


        return ['items'=> $items , 'orders'=> $orders];
    }







    public function store_order_report(Request $request)
    {
        if (session()->has('from_date') == false) {
            session()->put('from_date', now()->firstOfMonth()->format('Y-m-d'));
            session()->put('to_date', now()->lastOfMonth()->format('Y-m-d'));
        }
        $from = $request->from ?: session('from_date');
        $to = $request->to ?: session('to_date');
        $data=[];

        $key = isset($request['search']) ? explode(' ', $request['search'] ?? '') : [];

        $zone_id = $request->query('zone_id', auth('admin')?->user()?->zone_id ?: 'all');
        $store_id = $request->query('store_id', 'all');
        $filter = $request->query('filter', 'all_time');
        $zone = app(ReportFilterSubjectService::class)->zone($zone_id);
        $store = app(ReportFilterSubjectService::class)->store($store_id);

        $orders = app(AdminReportQueryService::class)->storeOrdersPage($request, $key, $zone, $store, $filter, $from, $to);


        $orders_summary = app(AdminReportQueryService::class)->storeOrdersSummary($zone, $store, $from, $to, $filter);

        $total_order_amount      = $orders_summary->total_order_amount;
        $total_coupon_discount   = $orders_summary->total_coupon_discount;
        $total_product_discount  = $orders_summary->total_product_discount;

        $total_ongoing           = $orders_summary->total_ongoing;
        $total_canceled          = $orders_summary->total_canceled;
        $total_delivered         = $orders_summary->total_delivered;

        $total_ongoing_count     = $orders_summary->total_ongoing_count;
        $total_canceled_count    = $orders_summary->total_canceled_count;
        $total_delivered_count   = $orders_summary->total_delivered_count;
        $order_payment_methods = app(AdminReportQueryService::class)->storeOrderPaymentMethods($zone, $store, $filter, $from, $to);

        $chartScope = ['delivered' => false, 'zone' => $zone, 'store' => $store];
        ['monthly_order' => $monthly_order, 'label' => $label, 'data' => $data] = $filter != 'custom'
            ? app(OrderTrendSeriesService::class)->build($chartScope, $filter, OrderTrendSeriesService::MONTHS, OrderTrendSeriesService::DAYS)
            : app(OrderTrendSeriesService::class)->buildCustomRange($chartScope, $from, $to, OrderTrendSeriesService::MONTHS);


        return view('admin-views.report.store-order-report', compact('zone', 'store', 'orders', 'monthly_order', 'total_order_amount', 'order_payment_methods', 'total_coupon_discount', 'total_product_discount', 'label', 'data', 'filter', 'total_ongoing', 'total_canceled', 'total_delivered', 'total_ongoing_count', 'total_canceled_count', 'total_delivered_count'));
    }

    public function store_order_search(Request $request)
    {
        $key = explode(' ', $request['search'] ?? '');

        $from = session('from_date');
        $to = session('to_date');

        $zone_id = $request->query('zone_id', auth('admin')?->user()?->zone_id ?: 'all');
        $store_id = $request->query('store_id', 'all');
        $zone = app(ReportFilterSubjectService::class)->zone($zone_id);
        $store = app(ReportFilterSubjectService::class)->store($store_id);

        $orders = app(AdminReportQueryService::class)->storeOrdersSearchPage($zone, $store, $from, $to, $key);

        return response()->json([
            'count' => count($orders),
            'view' => view('admin-views.report.partials._store_order_table', compact('orders'))->render()
        ]);
    }

    public function store_order_export(Request $request)
    {
        $key = isset($request['search']) ? explode(' ', $request['search'] ?? '') : [];

        $from = $request->from ?: session('from_date');
        $to = $request->to ?: session('to_date');

        $zone_id = $request->query('zone_id', auth('admin')?->user()?->zone_id ?: 'all');
        $store_id = $request->query('store_id', 'all');
        $zone = app(ReportFilterSubjectService::class)->zone($zone_id);
        $store = app(ReportFilterSubjectService::class)->store($store_id);
        $filter = $request->query('filter', 'all_time');

        $orders = app(AdminReportQueryService::class)->storeOrdersExportBase($request, $key, $zone, $store, $filter, $from, $to);

            $orders_list = app(AdminReportQueryService::class)->storeOrdersExportList($zone, $store, $filter, $from, $to);

        $total_order_amount = $orders_list->sum('order_amount');
        $total_coupon_discount = $orders_list->sum('coupon_discount_amount');
        $total_product_discount = $orders_list->sum('store_discount_amount');

        $total_ongoing = $orders_list->whereIn('order_status', ['pending', 'accepted', 'confirmed', 'processing', 'handover', 'picked_up'])->sum('order_amount');
        $total_canceled = $orders_list->whereIn('order_status', ['failed', 'canceled'])->sum('order_amount');
        $total_delivered = $orders_list->where('order_status', 'delivered')->sum('order_amount');
        $total_ongoing_count = $orders_list->whereIn('order_status', ['pending', 'accepted', 'confirmed', 'processing', 'handover', 'picked_up'])->count();
        $total_canceled_count = $orders_list->whereIn('order_status', ['failed', 'canceled'])->count();
        $total_delivered_count = $orders_list->where('order_status', 'delivered')->count();


            // Streamed rather than ->get(): hydrating every matching row with its relations at
            // once exhausted the memory limit outright on an unfiltered export. forPage() re-sorts
            // on every page, so the ordering below carries a unique tiebreaker -- without one a
            // tied row can land on both sides of a page boundary, duplicating it and dropping
            // another. The count is taken once because count() on the LazyCollection would re-run
            // every chunk query.
            $total_orders = (clone $orders)->count();

            $data = [
                'orders'=>$this->streamExportRows($orders),
                'total_orders'=>$total_orders,
                'total_order_amount'=>$total_order_amount,
                'total_ongoing_count'=>$total_ongoing_count,
                'total_canceled_count'=>$total_canceled_count,
                'total_delivered_count'=>$total_delivered_count,
                'search'=>$request->search??null,
                'from'=>(($filter == 'custom') && $from)?$from:null,
                'to'=>(($filter == 'custom') && $to)?$to:null,
                'zone'=>is_numeric($zone_id)?app(ZoneService::class)->getNamesByIds($zone_id):null,
                'store'=>is_numeric($store_id)?app(StoreService::class)->getNamesByIds($store_id):null,
                'filter'=>$filter,
            ];
        if ($request->type == 'excel') {
            return Excel::download(new StoreOrderReportExport($data), 'StoreOrderReport.xlsx');
        } else if ($request->type == 'csv') {
            return Excel::download(new StoreOrderReportExport($data), 'StoreOrderReport.csv');
        }
    }



    public function store_summary_export(Request $request)
    {
        $key = isset($request['search']) ? explode(' ', $request['search'] ?? '') : [];

        $filter = $request->query('filter', 'all_time');

        $stores = app(AdminReportQueryService::class)->storeSummaryExportStores($filter, $key);
            $order_payment_methods = app(AdminReportQueryService::class)->storeSummaryExportPaymentMethods($filter);

            $new_stores = app(AdminReportQueryService::class)->newStoresCount($filter);
            $orders = app(AdminReportQueryService::class)->storeSummaryExportOrders($filter);
            $total_order_amount = $orders->whereIn('order_status', ['delivered'])->sum('order_amount');
            $total_ongoing = $orders->whereIn('order_status', ['pending', 'accepted', 'confirmed', 'processing', 'handover', 'picked_up'])->count();
            $total_canceled = $orders->whereIn('order_status', ['failed', 'canceled'])->count();
            $total_delivered = $orders->whereIn('order_status', ['delivered'])->count();

            $data = [
                'stores'=>$stores,
                'search'=>$request->search??null,
                'new_stores'=>$new_stores,
                'orders'=>$orders->count(),
                'total_order_amount'=>$total_order_amount,
                'total_ongoing'=>$total_ongoing,
                'total_canceled'=>$total_canceled,
                'total_delivered'=>$total_delivered,
                'cash_payments'=>count($order_payment_methods)>0?app(CurrencyService::class)->formatShort(isset($order_payment_methods[0])?$order_payment_methods[0]->total_order_amount:0):0,
                'digital_payments'=>count($order_payment_methods)>0?app(CurrencyService::class)->formatShort(isset($order_payment_methods[1])?$order_payment_methods[1]->total_order_amount:0):0,
                'wallet_payments'=>count($order_payment_methods)>0?app(CurrencyService::class)->formatShort(isset($order_payment_methods[2])?$order_payment_methods[2]->total_order_amount:0):0,
                'filter'=>$filter,
            ];
        if ($request->type == 'excel') {
            return Excel::download(new StoreSummaryReportExport($data), 'StoreSummaryReport.xlsx');
        } else if ($request->type == 'csv') {
            return Excel::download(new StoreSummaryReportExport($data), 'StoreSummaryReport.csv');
        }
    }

    public function expense_export(Request $request)
    {
        $key = explode(' ', $request['search'] ?? '');
        if (session()->has('from_date') == false) {
            session()->put('from_date', now()->firstOfMonth()->format('Y-m-d'));
            session()->put('to_date', now()->lastOfMonth()->format('Y-m-d'));
        }
        $from = $request->from ?: session('from_date');
        $to = $request->to ?: session('to_date');
        $zone_id = $request->query('zone_id', auth('admin')?->user()?->zone_id ?: 'all');
        $zone = app(ReportFilterSubjectService::class)->zone($zone_id);
        $store_id = $request->query('store_id', 'all');
        $store = app(ReportFilterSubjectService::class)->store($store_id);
        $customer_id = $request->query('customer_id', 'all');
        $customer = app(ReportFilterSubjectService::class)->customer($customer_id);
        $filter = $request->query('filter', 'all_time');
        $module = request()->module;
             $type = $request->query('type', 'all');

        $expense = app(AdminExpenseReportQueryService::class)
            ->orderExpenseExportQuery($zone, $store, $customer, $module, $type, $filter, $from, $to, $request['search'])
            ->orderBy('id');

        $expense_count = (clone $expense)->count();
        $expense = $this->streamExportRows($expense);

        $data = [
            'expenses'=>$expense,
            'expenses_count'=>$expense_count,
            'search'=>$request->search??null,
            'from'=>(($filter == 'custom') && $from)?$from:null,
            'to'=>(($filter == 'custom') && $to)?$to:null,
            'zone'=>is_numeric($zone_id)?app(ZoneService::class)->getNamesByIds($zone_id):null,
            'store'=>is_numeric($store_id)?app(StoreService::class)->getNamesByIds($store_id):null,
            'customer'=>is_numeric($customer_id)?app(UserService::class)->findFullName($customer_id):null,
            'module'=>request('module_id')?app(ModuleService::class)->nameById(request('module_id')):null,
            'filter'=>$filter,
        ];

        if ($request->export_type == 'excel') {
            return Excel::download(new ExpenseReportExport($data), 'ExpenseReport.xlsx');
        } else if ($request->export_type == 'csv') {
            return Excel::download(new ExpenseReportExport($data), 'ExpenseReport.csv');
        }
    }

    public function expense_search(Request $request)
    {
        $key = explode(' ', $request['search'] ?? '');

        if (session()->has('from_date') == false) {
            session()->put('from_date', now()->firstOfMonth()->format('Y-m-d'));
            session()->put('to_date', now()->lastOfMonth()->format('Y-m-d'));
        }
        $from = session('from_date');
        $to = session('to_date');
        $zone_id = $request->query('zone_id', auth('admin')?->user()?->zone_id ?: 'all');
        $zone = app(ReportFilterSubjectService::class)->zone($zone_id);
        $store_id = $request->query('store_id', 'all');
        $store = app(ReportFilterSubjectService::class)->store($store_id);
        $customer_id = $request->query('customer_id', 'all');
        $customer = app(ReportFilterSubjectService::class)->customer($customer_id);
        $filter = $request->query('filter', 'all_time');
             $type = $request->query('type', 'all');

        $expense = app(AdminExpenseReportQueryService::class)
            ->orderExpenseSearchQuery($zone, $store, $customer, $type, $filter, $from, $to, $key, $request['search'])
            ->limit(25)->get();

        return response()->json([
            'count' => count($expense),
            'view' => view('admin-views.report.partials._expense_table', compact('expense'))->render()
        ]);
    }

    public function order_report(Request $request)
    {
        $key = explode(' ', $request['search'] ?? '');

        if (session()->has('from_date') == false) {
            session()->put('from_date', date('Y-m-01'));
            session()->put('to_date', date('Y-m-30'));
        }
        $from = $request->from ?: session('from_date');
        $to = $request->to ?: session('to_date');
        $zone_id = $request->query('zone_id', auth('admin')?->user()?->zone_id ?: 'all');
        $zone = app(ReportFilterSubjectService::class)->zone($zone_id);
        $store_id = $request->query('store_id', 'all');
        $store = app(ReportFilterSubjectService::class)->store($store_id);
        $customer_id = $request->query('customer_id', 'all');
        $customer = app(ReportFilterSubjectService::class)->customer($customer_id);
        $filter = $request->query('filter', 'all_time');

        $orders = app(AdminReportQueryService::class)->orderReportPage($zone, $store, $customer, $filter, $from, $to, $request, $key);

        $order_stats = app(AdminReportQueryService::class)->orderReportStats($zone, $store, $customer, $filter, $from, $to, $request, $key);

        $total_canceled_count = (int) ($order_stats->canceled_count ?? 0);
        $total_delivered_count = (int) ($order_stats->delivered_count ?? 0);
        $total_progress_count = (int) ($order_stats->progress_count ?? 0);
        $total_failed_count = (int) ($order_stats->failed_count ?? 0);
        $total_refunded_count = (int) ($order_stats->refunded_count ?? 0);
        $total_on_the_way_count = (int) ($order_stats->on_the_way_count ?? 0);
        return view('admin-views.report.order-report', compact('orders', 'zone', 'store', 'filter', 'customer', 'total_on_the_way_count', 'total_refunded_count', 'total_failed_count', 'total_progress_count', 'total_canceled_count', 'total_delivered_count'));
    }



    public function order_report_export(Request $request)
    {
        $key = isset($request['search']) ? explode(' ', $request['search'] ?? '') : [];

        if (session()->has('from_date') == false) {
            session()->put('from_date', date('Y-m-01'));
            session()->put('to_date', date('Y-m-30'));
        }
        $from = $request->from ?: session('from_date');
        $to = $request->to ?: session('to_date');
        $zone_id = $request->query('zone_id', auth('admin')?->user()?->zone_id ?: 'all');
        $zone = app(ReportFilterSubjectService::class)->zone($zone_id);
        $store_id = $request->query('store_id', 'all');
        $store = app(ReportFilterSubjectService::class)->store($store_id);
        $customer_id = $request->query('customer_id', 'all');
        $customer = app(ReportFilterSubjectService::class)->customer($customer_id);
        $filter = $request->query('filter', 'all_time');

        $orders = app(AdminReportQueryService::class)->orderReportExport($zone, $store, $customer, $filter, $from, $to, $request, $key);

        $orders_count = (clone $orders)->count();
        $orders = $this->streamExportRows($orders);

        $data = [
            'orders'=>$orders,
            'orders_count'=>$orders_count,
            'search'=>$request->search??null,
            'from'=>(($filter == 'custom') && $from)?$from:null,
            'to'=>(($filter == 'custom') && $to)?$to:null,
            'zone'=>is_numeric($zone_id)?app(ZoneService::class)->getNamesByIds($zone_id):null,
            'store'=>is_numeric($store_id)?app(StoreService::class)->getNamesByIds($store_id):null,
            'customer'=>is_numeric($customer_id)?app(UserService::class)->findFullName($customer_id):null,
            'module'=>request('module_id')?app(ModuleService::class)->nameById(request('module_id')):null,
            'filter'=>$filter,
        ];

        if ($request->type == 'excel') {
            return Excel::download(new OrderReportExport($data), 'OrderReport.xlsx');
        } else if ($request->type == 'csv') {
            return Excel::download(new OrderReportExport($data), 'OrderReport.csv');
        }
    }

    public function expense_report(Request $request)
    {
        $key = explode(' ', $request['search'] ?? '');
        if (session()->has('from_date') == false) {
            session()->put('from_date', now()->firstOfMonth()->format('Y-m-d'));
            session()->put('to_date', now()->lastOfMonth()->format('Y-m-d'));
        }
        $from = $request->from ?: session('from_date');
        $to = $request->to ?: session('to_date');
        $zone_id = $request->query('zone_id', auth('admin')?->user()?->zone_id ?: 'all');
        $zone = app(ReportFilterSubjectService::class)->zone($zone_id);
        $store_id = $request->query('store_id', 'all');
        $store = app(ReportFilterSubjectService::class)->store($store_id);
        $customer_id = $request->query('customer_id', 'all');
        $module_id = $request->query('module_id', 'all');
        $customer = app(ReportFilterSubjectService::class)->customer($customer_id);
        $filter = $request->query('filter', 'all_time');
        $type = $request->query('type', 'all');

        $query = app(AdminExpenseReportQueryService::class)
            ->orderExpenseQuery($zone, $store, $customer, $module_id, $type, $filter, $from, $to, $request['search']);

        $summary = (clone $query)->toBase()->reorder()
            ->selectRaw('type, COUNT(*) as entries, SUM(amount) as amount')
            ->groupBy('type')
            ->orderByDesc('amount')
            ->get();

        $expense = $query->orderBy('created_at', 'desc')
            ->paginate(config('default_pagination'))->withQueryString();

        return view('admin-views.report.expense-report', compact('expense', 'summary', 'zone', 'store', 'filter', 'customer','type'));
    }

    public function parcel_expense_report(Request $request)
    {
        if (session()->has('from_date') == false) {
            session()->put('from_date', now()->firstOfMonth()->format('Y-m-d'));
            session()->put('to_date', now()->lastOfMonth()->format('Y-m-d'));
        }
        $from = $request->from ?: session('from_date');
        $to = $request->to ?: session('to_date');
        $zone_id = $request->query('zone_id', auth('admin')?->user()?->zone_id ?: 'all');
        $zone = app(ReportFilterSubjectService::class)->zone($zone_id);
        $customer_id = $request->query('customer_id', 'all');
        $customer = app(ReportFilterSubjectService::class)->customer($customer_id);
        $filter = $request->query('filter', 'all_time');
        $type = $request->query('type', 'all');

        $parcelModuleIds = app(ReportFilterSubjectService::class)->parcelModuleIds();
        $module_id = app(ReportFilterSubjectService::class)->parcelModuleId($parcelModuleIds, $request->query('module_id'));

        $expense = app(AdminExpenseReportQueryService::class)
            ->parcelExpenseQuery(['user', 'order', 'order.customer:id,f_name,l_name'], $parcelModuleIds, $module_id, $zone, $customer, $type, $filter, $from, $to, $request['search'])
            ->orderBy('created_at', 'desc')
            ->paginate(config('default_pagination'))->withQueryString();

        return view('admin-views.report.parcel-expense-report', compact('expense', 'zone', 'filter', 'customer', 'type', 'module_id'));
    }

    public function parcel_expense_export(Request $request)
    {
        if (session()->has('from_date') == false) {
            session()->put('from_date', now()->firstOfMonth()->format('Y-m-d'));
            session()->put('to_date', now()->lastOfMonth()->format('Y-m-d'));
        }
        $from = $request->from ?: session('from_date');
        $to = $request->to ?: session('to_date');
        $zone_id = $request->query('zone_id', auth('admin')?->user()?->zone_id ?: 'all');
        $zone = app(ReportFilterSubjectService::class)->zone($zone_id);
        $customer_id = $request->query('customer_id', 'all');
        $customer = app(ReportFilterSubjectService::class)->customer($customer_id);
        $filter = $request->query('filter', 'all_time');
        $type = $request->query('type', 'all');

        $parcelModuleIds = app(ReportFilterSubjectService::class)->parcelModuleIds();
        $module_id = app(ReportFilterSubjectService::class)->parcelModuleId($parcelModuleIds, $request->query('module_id'));

        $expenses = app(AdminExpenseReportQueryService::class)
            ->parcelExpenseQuery(['order', 'order.customer:id,f_name,l_name'], $parcelModuleIds, $module_id, $zone, $customer, $type, $filter, $from, $to, $request['search'])
            ->orderBy('id')->get();

        $data = [
            'expenses' => $expenses,
            'search' => $request->search ?? null,
            'from' => (($filter == 'custom') && $from) ? $from : null,
            'to' => (($filter == 'custom') && $to) ? $to : null,
            'zone' => is_numeric($zone_id) ? app(ZoneService::class)->getNamesByIds($zone_id) : null,
            'customer' => is_numeric($customer_id) ? app(UserService::class)->findFullName($customer_id) : null,
            'module' => $module_id ? app(ModuleService::class)->nameById($module_id) : null,
            'filter' => $filter,
        ];

        if ($request->export_type == 'excel') {
            return Excel::download(new ParcelExpenseReportExport($data), 'ParcelExpenseReport.xlsx');
        } elseif ($request->export_type == 'csv') {
            return Excel::download(new ParcelExpenseReportExport($data), 'ParcelExpenseReport.csv');
        }
    }

    public function rental_expense_report(Request $request)
    {
        if (session()->has('from_date') == false) {
            session()->put('from_date', now()->firstOfMonth()->format('Y-m-d'));
            session()->put('to_date', now()->lastOfMonth()->format('Y-m-d'));
        }
        $from = $request->from ?: session('from_date');
        $to = $request->to ?: session('to_date');
        $zone_id = $request->query('zone_id', auth('admin')?->user()?->zone_id ?: 'all');
        $zone = app(ReportFilterSubjectService::class)->zone($zone_id);
        $customer_id = $request->query('customer_id', 'all');
        $customer = app(ReportFilterSubjectService::class)->customer($customer_id);
        $filter = $request->query('filter', 'all_time');
        $type = $request->query('type', 'all');

        $expense = app(AdminExpenseReportQueryService::class)
            ->bookingExpenseQuery('rental', $zone, $customer, $type, $filter, $from, $to, $request['search'])
            ->orderBy('created_at', 'desc')
            ->paginate(config('default_pagination'))->withQueryString();

        return view('admin-views.report.rental-expense-report', compact('expense', 'zone', 'filter', 'customer', 'type'));
    }

    public function rental_expense_export(Request $request)
    {
        if (session()->has('from_date') == false) {
            session()->put('from_date', now()->firstOfMonth()->format('Y-m-d'));
            session()->put('to_date', now()->lastOfMonth()->format('Y-m-d'));
        }
        $from = $request->from ?: session('from_date');
        $to = $request->to ?: session('to_date');
        $zone_id = $request->query('zone_id', auth('admin')?->user()?->zone_id ?: 'all');
        $zone = app(ReportFilterSubjectService::class)->zone($zone_id);
        $customer_id = $request->query('customer_id', 'all');
        $customer = app(ReportFilterSubjectService::class)->customer($customer_id);
        $filter = $request->query('filter', 'all_time');
        $type = $request->query('type', 'all');

        $expenses = app(AdminExpenseReportQueryService::class)
            ->bookingExpenseQuery('rental', $zone, $customer, $type, $filter, $from, $to, $request['search'])
            ->orderBy('id')->get();

        $data = [
            'expenses' => $expenses,
            'search' => $request->search ?? null,
            'from' => (($filter == 'custom') && $from) ? $from : null,
            'to' => (($filter == 'custom') && $to) ? $to : null,
            'zone' => is_numeric($zone_id) ? app(ZoneService::class)->getNamesByIds($zone_id) : null,
            'customer' => is_numeric($customer_id) ? app(UserService::class)->findFullName($customer_id) : null,
            'filter' => $filter,
        ];

        if ($request->export_type == 'excel') {
            return Excel::download(new RentalExpenseReportExport($data), 'RentalExpenseReport.xlsx');
        } elseif ($request->export_type == 'csv') {
            return Excel::download(new RentalExpenseReportExport($data), 'RentalExpenseReport.csv');
        }
    }

    public function rideshare_expense_report(Request $request)
    {
        if (session()->has('from_date') == false) {
            session()->put('from_date', now()->firstOfMonth()->format('Y-m-d'));
            session()->put('to_date', now()->lastOfMonth()->format('Y-m-d'));
        }
        $from = $request->from ?: session('from_date');
        $to = $request->to ?: session('to_date');
        $zone_id = $request->query('zone_id', auth('admin')?->user()?->zone_id ?: 'all');
        $zone = app(ReportFilterSubjectService::class)->zone($zone_id);
        $customer_id = $request->query('customer_id', 'all');
        $customer = app(ReportFilterSubjectService::class)->customer($customer_id);
        $filter = $request->query('filter', 'all_time');
        $type = $request->query('type', 'all');

        $expense = app(AdminExpenseReportQueryService::class)
            ->bookingExpenseQuery('rideshare', $zone, $customer, $type, $filter, $from, $to, $request['search'])
            ->orderBy('created_at', 'desc')
            ->paginate(config('default_pagination'))->withQueryString();

        return view('admin-views.report.rideshare-expense-report', compact('expense', 'zone', 'filter', 'customer', 'type'));
    }

    public function rideshare_expense_export(Request $request)
    {
        if (session()->has('from_date') == false) {
            session()->put('from_date', now()->firstOfMonth()->format('Y-m-d'));
            session()->put('to_date', now()->lastOfMonth()->format('Y-m-d'));
        }
        $from = $request->from ?: session('from_date');
        $to = $request->to ?: session('to_date');
        $zone_id = $request->query('zone_id', auth('admin')?->user()?->zone_id ?: 'all');
        $zone = app(ReportFilterSubjectService::class)->zone($zone_id);
        $customer_id = $request->query('customer_id', 'all');
        $customer = app(ReportFilterSubjectService::class)->customer($customer_id);
        $filter = $request->query('filter', 'all_time');
        $type = $request->query('type', 'all');

        $expenses = app(AdminExpenseReportQueryService::class)
            ->bookingExpenseQuery('rideshare', $zone, $customer, $type, $filter, $from, $to, $request['search'])
            ->orderBy('id')->get();

        $data = [
            'expenses' => $expenses,
            'search' => $request->search ?? null,
            'from' => (($filter == 'custom') && $from) ? $from : null,
            'to' => (($filter == 'custom') && $to) ? $to : null,
            'zone' => is_numeric($zone_id) ? app(ZoneService::class)->getNamesByIds($zone_id) : null,
            'customer' => is_numeric($customer_id) ? app(UserService::class)->findFullName($customer_id) : null,
            'filter' => $filter,
        ];

        if ($request->export_type == 'excel') {
            return Excel::download(new RideshareExpenseReportExport($data), 'RideshareExpenseReport.xlsx');
        } elseif ($request->export_type == 'csv') {
            return Excel::download(new RideshareExpenseReportExport($data), 'RideshareExpenseReport.csv');
        }
    }

    public function service_expense_report(Request $request)
    {
        if (session()->has('from_date') == false) {
            session()->put('from_date', now()->firstOfMonth()->format('Y-m-d'));
            session()->put('to_date', now()->lastOfMonth()->format('Y-m-d'));
        }
        $from = $request->from ?: session('from_date');
        $to = $request->to ?: session('to_date');
        $zone_id = $request->query('zone_id', auth('admin')?->user()?->zone_id ?: 'all');
        $zone = app(ReportFilterSubjectService::class)->zone($zone_id);
        $customer_id = $request->query('customer_id', 'all');
        $customer = app(ReportFilterSubjectService::class)->customer($customer_id);
        $filter = $request->query('filter', 'all_time');
        $type = $request->query('type', 'all');

        $expense = app(AdminExpenseReportQueryService::class)
            ->bookingExpenseQuery('service', $zone, $customer, $type, $filter, $from, $to, $request['search'])
            ->orderBy('created_at', 'desc')
            ->paginate(config('default_pagination'))->withQueryString();

        return view('admin-views.report.service-expense-report', compact('expense', 'zone', 'filter', 'customer', 'type'));
    }

    public function service_expense_export(Request $request)
    {
        if (session()->has('from_date') == false) {
            session()->put('from_date', now()->firstOfMonth()->format('Y-m-d'));
            session()->put('to_date', now()->lastOfMonth()->format('Y-m-d'));
        }
        $from = $request->from ?: session('from_date');
        $to = $request->to ?: session('to_date');
        $zone_id = $request->query('zone_id', auth('admin')?->user()?->zone_id ?: 'all');
        $zone = app(ReportFilterSubjectService::class)->zone($zone_id);
        $customer_id = $request->query('customer_id', 'all');
        $customer = app(ReportFilterSubjectService::class)->customer($customer_id);
        $filter = $request->query('filter', 'all_time');
        $type = $request->query('type', 'all');

        $expenses = app(AdminExpenseReportQueryService::class)
            ->bookingExpenseQuery('service', $zone, $customer, $type, $filter, $from, $to, $request['search'])
            ->orderBy('id')->get();

        $data = [
            'expenses' => $expenses,
            'search' => $request->search ?? null,
            'from' => (($filter == 'custom') && $from) ? $from : null,
            'to' => (($filter == 'custom') && $to) ? $to : null,
            'zone' => is_numeric($zone_id) ? app(ZoneService::class)->getNamesByIds($zone_id) : null,
            'customer' => is_numeric($customer_id) ? app(UserService::class)->findFullName($customer_id) : null,
            'filter' => $filter,
        ];

        if ($request->export_type == 'excel') {
            return Excel::download(new ServiceExpenseReportExport($data), 'ServiceExpenseReport.xlsx');
        } elseif ($request->export_type == 'csv') {
            return Excel::download(new ServiceExpenseReportExport($data), 'ServiceExpenseReport.csv');
        }
    }

    public function parcel_report(Request $request)
    {
        $key = explode(' ', $request['search'] ?? '');

        if (session()->has('from_date') == false) {
            session()->put('from_date', date('Y-m-01'));
            session()->put('to_date', date('Y-m-30'));
        }
        $from = $request->from ?: session('from_date');
        $to = $request->to ?: session('to_date');
        $zone_id = $request->query('zone_id', auth('admin')?->user()?->zone_id ?: 'all');
        $zone = app(ReportFilterSubjectService::class)->zone($zone_id);
        $customer_id = $request->query('customer_id', 'all');
        $customer = app(ReportFilterSubjectService::class)->customer($customer_id);
        $filter = $request->query('filter', 'all_time');

        $parcelModuleIds = app(ReportFilterSubjectService::class)->parcelModuleIds();
        $module_id = app(ReportFilterSubjectService::class)->parcelModuleId($parcelModuleIds, $request->query('module_id'));

        $base = function () use ($key, $zone, $customer, $module_id, $parcelModuleIds, $from, $to, $filter) {
            return app(AdminReportQueryService::class)->parcelReportQuery($parcelModuleIds, $module_id, $zone, $customer, $filter, $from, $to, $key);
        };

        $orders = (clone $base())
            ->with(['customer', 'transaction', 'orderProDiscount'])
            ->withSum('transaction', 'admin_commission')
            ->withSum('transaction', 'admin_expense')
            ->withSum('transaction', 'delivery_fee_comission')
            ->orderBy('schedule_at', 'desc')
            ->paginate(config('default_pagination'))->withQueryString();

        $counts = (clone $base())->toBase()->selectRaw("
            sum(case when order_status = 'canceled' then 1 else 0 end) as canceled,
            sum(case when order_status = 'delivered' then 1 else 0 end) as delivered,
            sum(case when order_status in ('accepted','confirmed','processing','handover') then 1 else 0 end) as in_progress,
            sum(case when order_status = 'failed' then 1 else 0 end) as failed,
            sum(case when order_status = 'refunded' then 1 else 0 end) as refunded,
            sum(case when order_status = 'picked_up' then 1 else 0 end) as on_the_way
        ")->first();

        $total_canceled_count   = (int) ($counts->canceled ?? 0);
        $total_delivered_count  = (int) ($counts->delivered ?? 0);
        $total_progress_count   = (int) ($counts->in_progress ?? 0);
        $total_failed_count     = (int) ($counts->failed ?? 0);
        $total_refunded_count   = (int) ($counts->refunded ?? 0);
        $total_on_the_way_count = (int) ($counts->on_the_way ?? 0);

        return view('admin-views.report.parcel-report', compact(
            'orders', 'zone', 'filter', 'customer', 'module_id',
            'total_on_the_way_count', 'total_refunded_count', 'total_failed_count',
            'total_progress_count', 'total_canceled_count', 'total_delivered_count'
        ));
    }

    public function parcel_report_export(Request $request)
    {
        $key = isset($request['search']) ? explode(' ', $request['search'] ?? '') : [];

        if (session()->has('from_date') == false) {
            session()->put('from_date', date('Y-m-01'));
            session()->put('to_date', date('Y-m-30'));
        }
        $from = $request->from ?: session('from_date');
        $to = $request->to ?: session('to_date');
        $zone_id = $request->query('zone_id', auth('admin')?->user()?->zone_id ?: 'all');
        $zone = app(ReportFilterSubjectService::class)->zone($zone_id);
        $customer_id = $request->query('customer_id', 'all');
        $customer = app(ReportFilterSubjectService::class)->customer($customer_id);
        $filter = $request->query('filter', 'all_time');

        $parcelModuleIds = app(ReportFilterSubjectService::class)->parcelModuleIds();
        $module_id = app(ReportFilterSubjectService::class)->parcelModuleId($parcelModuleIds, $request->query('module_id'));

        $orders = app(AdminReportQueryService::class)->parcelReportExportList($parcelModuleIds, $module_id, $zone, $customer, $filter, $from, $to, $key);

        $data = [
            'orders'   => $orders,
            'search'   => $request->search ?? null,
            'from'     => (($filter == 'custom') && $from) ? $from : null,
            'to'       => (($filter == 'custom') && $to) ? $to : null,
            'zone'     => is_numeric($zone_id) ? app(ZoneService::class)->getNamesByIds($zone_id) : null,
            'customer' => is_numeric($customer_id) ? app(UserService::class)->findFullName($customer_id) : null,
            'module'   => $module_id ? app(ModuleService::class)->nameById($module_id) : null,
            'filter'   => $filter,
        ];

        if ($request->type == 'excel') {
            return Excel::download(new ParcelReportExport($data), 'ParcelReport.xlsx');
        } elseif ($request->type == 'csv') {
            return Excel::download(new ParcelReportExport($data), 'ParcelReport.csv');
        }

        return redirect()->route('admin.transactions.report.parcel-report');
    }

    public function other_expense_report(Request $request)
    {
        if (session()->has('from_date') == false) {
            session()->put('from_date', now()->firstOfMonth()->format('Y-m-d'));
            session()->put('to_date', now()->lastOfMonth()->format('Y-m-d'));
        }
        $from = $request->from ?: session('from_date');
        $to = $request->to ?: session('to_date');
        $customer_id = $request->query('customer_id', 'all');
        $customer = app(ReportFilterSubjectService::class)->customer($customer_id);
        $filter = $request->query('filter', 'all_time');
        $type = $request->query('type', 'all');

        $expense = app(AdminExpenseReportQueryService::class)
            ->otherExpenseQuery($customer, $type, $filter, $from, $to, $request['search'])
            ->orderBy('created_at', 'desc')
            ->paginate(config('default_pagination'))->withQueryString();

        return view('admin-views.report.other-expense-report', compact('expense', 'filter', 'customer', 'type'));
    }

    public function other_expense_export(Request $request)
    {
        if (session()->has('from_date') == false) {
            session()->put('from_date', now()->firstOfMonth()->format('Y-m-d'));
            session()->put('to_date', now()->lastOfMonth()->format('Y-m-d'));
        }
        $from = $request->from ?: session('from_date');
        $to = $request->to ?: session('to_date');
        $customer_id = $request->query('customer_id', 'all');
        $customer = app(ReportFilterSubjectService::class)->customer($customer_id);
        $filter = $request->query('filter', 'all_time');
        $type = $request->query('type', 'all');

        $expenses = app(AdminExpenseReportQueryService::class)
            ->otherExpenseQuery($customer, $type, $filter, $from, $to, $request['search'])
            ->orderBy('id')->get();

        $data = [
            'expenses' => $expenses,
            'search' => $request->search ?? null,
            'from' => (($filter == 'custom') && $from) ? $from : null,
            'to' => (($filter == 'custom') && $to) ? $to : null,
            'customer' => is_numeric($customer_id) ? app(UserService::class)->findFullName($customer_id) : null,
            'type' => $type,
            'filter' => $filter,
        ];

        if ($request->export_type == 'excel') {
            return Excel::download(new OtherExpenseReportExport($data), 'OtherExpenseReport.xlsx');
        } elseif ($request->export_type == 'csv') {
            return Excel::download(new OtherExpenseReportExport($data), 'OtherExpenseReport.csv');
        }
    }

    public function generate_statement($id)
    {
        $company_phone = app(BusinessSettingService::class)->value('phone', false);
        $company_email = app(BusinessSettingService::class)->value('email_address', false);
        $company_name = app(BusinessSettingService::class)->value('business_name', false);
        $company_web_logo = FileStorage::fullUrl(
            'business',
            app(BusinessSettingService::class)->value('logo', false),
            app(BusinessSettingService::class)->findStorageDisk('logo')
        );
        $footer_text = app(BusinessSettingService::class)->value('footer_text', false);

        $order_transaction = app(AdminReportQueryService::class)->statementTransaction($id);
        $data["email"] = $order_transaction->order->customer != null ? $order_transaction->order->customer["email"] : translate('email_not_found');
        $data["client_name"] = $order_transaction->order->customer != null ? $order_transaction->order->customer["f_name"] . ' ' . $order_transaction->order->customer["l_name"] : translate('No data found');
        $data["order_transaction"] = $order_transaction;
        $mpdf_view = View::make(
            'admin-views.report.order-transaction-statement',
            compact('order_transaction', 'company_phone', 'company_name', 'company_email', 'company_web_logo', 'footer_text')
        );
        app(PdfService::class)->download($mpdf_view, 'order_trans_statement', $order_transaction->id);
    }

    public function low_stock_report(Request $request)
    {
        $key = explode(' ', $request['search'] ?? '');
        $zone_id = $request->query('zone_id', auth('admin')?->user()?->zone_id ?: 'all');
        $store_id = $request->query('store_id', 'all');
        $zone = app(ReportFilterSubjectService::class)->zone($zone_id);
        $store = app(ReportFilterSubjectService::class)->store($store_id);
        $key = isset($request['search']) ? explode(' ', $request['search'] ?? '') : [];

        $items = app(AdminStockReportQueryService::class)
            ->nonFoodStockQuery($request->query('module_id', null), $zone, $store, $key)
            ->withStorage()
            ->paginate(config('default_pagination'))->withQueryString();

        return view('admin-views.report.low-stock-report', compact('zone', 'store', 'items'));
    }


    public function stock_report(Request $request)
    {
        if ($this->isPharmacyAdmin()) {
            return $this->pharmacy(PharmacyStockController::class, 'index');
        }

        $zone_id = $request->query('zone_id', auth('admin')?->user()?->zone_id ?: 'all');
        $store_id = $request->query('store_id', 'all');
        $zone = app(ReportFilterSubjectService::class)->zone($zone_id);
        $store = app(ReportFilterSubjectService::class)->store($store_id);
        $key = isset($request['search']) ? explode(' ', $request['search'] ?? '') : [];

        $items = app(AdminStockReportQueryService::class)
            ->currentModuleStockQuery($request->query('module_id', null), $zone, $store, $key)
            ->withStorage()
            ->paginate(config('default_pagination'))->withQueryString();

        return view('admin-views.report.stock-report', compact('zone', 'store', 'items'));
    }


    public function stock_wise_export(Request $request)
    {
        if ($this->isPharmacyAdmin()) {
            return $this->pharmacy(PharmacyStockController::class, 'exportList');
        }

        $zone_id = $request->query('zone_id', auth('admin')?->user()?->zone_id ?: 'all');
        $store_id = $request->query('store_id', 'all');
        $zone = app(ReportFilterSubjectService::class)->zone($zone_id);
        $store = app(ReportFilterSubjectService::class)->store($store_id);
        $module_id = $request->query('module_id', session()->get('current_module'));
        $key = isset($request['search']) ? explode(' ', $request['search'] ?? '') : [];

        $items = app(AdminStockReportQueryService::class)
            ->exportStockQuery($module_id, $zone, $store, $key)
            ->with(['module', 'unit'])
            ->get();

        $data = [
            'items'=>$items,
            'search'=>$request->search??null,
            'zone'=>is_numeric($zone_id)?app(ZoneService::class)->getNamesByIds($zone_id):null,
            'store'=>is_numeric($store_id)?app(StoreService::class)->getNamesByIds($store_id):null,
        ];

        if ($request->type == 'excel') {
            return Excel::download(new LimitedStockReportExport($data), 'StockReport.xlsx');
        } else if ($request->type == 'csv') {
            return Excel::download(new LimitedStockReportExport($data), 'StockReport.csv');
        }
    }


    public function low_stock_wise_export(Request $request)
    {
        $key = explode(' ', $request['search'] ?? '');
        $zone_id = $request->query('zone_id', auth('admin')?->user()?->zone_id ?: 'all');
        $store_id = $request->query('store_id', 'all');
        $zone = app(ReportFilterSubjectService::class)->zone($zone_id);
        $store = app(ReportFilterSubjectService::class)->store($store_id);
        $key = isset($request['search']) ? explode(' ', $request['search'] ?? '') : [];

        $items = app(AdminStockReportQueryService::class)
            ->nonFoodStockQuery($request->query('module_id', null), $zone, $store, $key)
            ->with(['module', 'unit'])
            ->get();

        $data = [
            'items'=>$items,
            'search'=>$request->search??null,
            'zone'=>is_numeric($zone_id)?app(ZoneService::class)->getNamesByIds($zone_id):null,
            'store'=>is_numeric($store_id)?app(StoreService::class)->getNamesByIds($store_id):null,
        ];

        if ($request->type == 'excel') {
            return Excel::download(new LimitedStockReportExport($data), 'StockReport.xlsx');
        } else if ($request->type == 'csv') {
            return Excel::download(new LimitedStockReportExport($data), 'StockReport.csv');
        }
    }

    public function low_stock_search(Request $request)
    {
        $key = explode(' ', $request['search'] ?? '');

        $zone_id = $request->query('zone_id', auth('admin')?->user()?->zone_id ?: 'all');
        $store_id = $request->query('store_id', 'all');
        $zone = app(ReportFilterSubjectService::class)->zone($zone_id);
        $store = app(ReportFilterSubjectService::class)->store($store_id);
        $key = isset($request['search']) ? explode(' ', $request['search'] ?? '') : [];

        $items = app(AdminStockReportQueryService::class)
            ->stockSearchQuery($request->query('module_id', null), $zone, $store, $key)
            ->limit(25)->get();

        return response()->json([
            'count' => count($items),
            'view' => view('admin-views.report.partials._stock_table', compact('items'))->render()
        ]);
    }

    public function disbursement_report(Request $request,$tab = 'store')
    {
        $from =  null;
        $to = null;
        $filter = $request->query('filter', 'all_time');
        if($filter == 'custom'){
            $from = $request->from ?? null;
            $to = $request->to ?? null;
        }
        $key = explode(' ', $request['search'] ?? '');
        $zone_id = $request->query('zone_id', auth('admin')?->user()?->zone_id ?: 'all');
        $zone = app(ReportFilterSubjectService::class)->zone($zone_id);
        $store_id = $request->query('store_id', 'all');
        $store = app(ReportFilterSubjectService::class)->store($store_id);
        $delivery_man_id = $request->query('delivery_man_id', 'all');
        $delivery_man = app(ReportFilterSubjectService::class)->deliveryMan($delivery_man_id);
        $rider_id = $request->query('rider_id', 'all');
        $rider = is_numeric($rider_id) ? app(AdminReportQueryService::class)->findRiderOrFail($rider_id) : null;
        $withdrawal_methods = app(AdminReportQueryService::class)->activeWithdrawalMethods();
        $status = $request->query('status', 'all');
        $payment_method_id = $request->query('payment_method_id', 'all');
        $module_id = $request->query('module_id', 'all');

        $dis = app(AdminReportQueryService::class)->disbursementReportQuery($tab, $zone, $store, $module_id, $delivery_man, $rider, $payment_method_id, $status, $filter, $from, $to, $request, $key);

        $totals = (clone $dis)->toBase()->selectRaw("
            sum(case when status = 'pending' then disbursement_amount else 0 end) as pending_total,
            sum(case when status = 'completed' then disbursement_amount else 0 end) as completed_total,
            sum(case when status = 'canceled' then disbursement_amount else 0 end) as canceled_total
        ")->first();

        $disbursements= $dis->paginate(config('default_pagination'))->withQueryString();

        $pending =(float) ($totals->pending_total ?? 0);
        $completed =(float) ($totals->completed_total ?? 0);
        $canceled =(float) ($totals->canceled_total ?? 0);

        return view('admin-views.report.disbursement-report', compact('disbursements','pending', 'completed','canceled','zone', 'store', 'delivery_man', 'rider', 'filter','from','to','withdrawal_methods','status','payment_method_id','tab'));

    }
    public function disbursement_report_export(Request $request,$type,$tab = 'store')
    {
        if (! in_array($tab, ['store', 'delivery_man', 'rider'], true)) {
            $tab = 'store';
        }

        $from =  null;
        $to = null;
        $filter = $request->query('filter', 'all_time');
        if($filter == 'custom'){
            $from = $request->from ?? null;
            $to = $request->to ?? null;
        }
        $key = explode(' ', $request['search'] ?? '');
        $zone_id = $request->query('zone_id', auth('admin')?->user()?->zone_id ?: 'all');
        $zone = app(ReportFilterSubjectService::class)->zone($zone_id);
        $store_id = $request->query('store_id', 'all');
        $store = app(ReportFilterSubjectService::class)->store($store_id);
        $delivery_man_id = $request->query('delivery_man_id', 'all');
        $delivery_man = app(ReportFilterSubjectService::class)->deliveryMan($delivery_man_id);
        $rider_id = $request->query('rider_id', 'all');
        $rider = is_numeric($rider_id) ? app(AdminReportQueryService::class)->findRiderOrFail($rider_id) : null;
        $withdrawal_methods = app(AdminReportQueryService::class)->activeWithdrawalMethods();
        $status = $request->query('status', 'all');
        $payment_method_id = $request->query('payment_method_id', 'all');
        $module_id = $request->query('module_id', 'all');

        $disbursements = app(AdminReportQueryService::class)->disbursementReportExportQuery($tab, $zone, $store, $module_id, $delivery_man, $rider, $payment_method_id, $status, $filter, $from, $to, $request, $key);

        $disbursements_count = (clone $disbursements)->count();
        $disbursements = $this->streamExportRows($disbursements);

        $data=[
            'type'=>$tab,
            'disbursements' =>$disbursements,
            'disbursements_count' =>$disbursements_count,
            'store'=>isset($store)?$store->name:null,
            'delivery_man'=>isset($delivery_man)?$delivery_man->f_name.' '.$delivery_man->l_name:null,
            'rider'=>isset($rider)?$rider->f_name.' '.$rider->l_name:null,
            'search'=>$request->search??null,
            'status'=>$status,
            'zone'=>isset($zone)?$zone->name:null,
            'filter'=>$filter,
            'from'=>(($filter == 'custom') && $from)?$from:null,
            'to'=>(($filter == 'custom') && $to)?$to:null,
            'pending' =>(float) $disbursements->where('status','pending')->sum('disbursement_amount'),
            'completed' =>(float) $disbursements->where('status','completed')->sum('disbursement_amount'),
            'canceled' =>(float) $disbursements->where('status','canceled')->sum('disbursement_amount'),
        ];
        if($type == 'csv'){
            return Excel::download(new DisbursementReportExport($data), 'DisbursementReport.csv');
        }
        return Excel::download(new DisbursementReportExport($data), 'DisbursementReport.xlsx');

    }
}
