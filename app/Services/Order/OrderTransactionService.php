<?php

namespace App\Services\Order;

use App\Models\OrderTransaction;
use App\Services\BaseService;
use App\Traits\Order\OrderCommissionTrait;
use App\Traits\Order\OrderRefundTrait;
use App\Traits\Order\OrderTransactionsTrait;
use App\Traits\Report\ReportGeneratorTrait;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Fluent;
use App\Services\System\CurrencyService;

class OrderTransactionService extends BaseService
{
    use OrderCommissionTrait;
    use OrderRefundTrait;
    use OrderTransactionsTrait;
    use ReportGeneratorTrait;

    private const EARNING_COLUMNS = [
        'id', 'order_id', 'delivery_man_id', 'dm_tips', 'original_delivery_charge', 'delivery_fee_comission', 'created_at',
    ];

    public function deliveryManEarningTotals(mixed $deliveryManId): array
    {
        $row = OrderTransaction::where('delivery_man_id', $deliveryManId)
            ->toBase()
            ->selectRaw('SUM(original_delivery_charge) as total_charge, SUM(dm_tips) as total_tips')
            ->selectRaw('SUM(CASE WHEN DATE(created_at) = ? THEN original_delivery_charge ELSE 0 END) as today_charge', [Carbon::now()->toDateString()])
            ->selectRaw('SUM(CASE WHEN DATE(created_at) = ? THEN dm_tips ELSE 0 END) as today_tips', [Carbon::now()->toDateString()])
            ->selectRaw('SUM(CASE WHEN created_at BETWEEN ? AND ? THEN original_delivery_charge ELSE 0 END) as week_charge', [Carbon::now()->startOfWeek(), Carbon::now()->endOfWeek()])
            ->selectRaw('SUM(CASE WHEN created_at BETWEEN ? AND ? THEN dm_tips ELSE 0 END) as week_tips', [Carbon::now()->startOfWeek(), Carbon::now()->endOfWeek()])
            ->selectRaw('SUM(CASE WHEN MONTH(created_at) = ? AND YEAR(created_at) = ? THEN original_delivery_charge ELSE 0 END) as month_charge', [date('m'), date('Y')])
            ->selectRaw('SUM(CASE WHEN MONTH(created_at) = ? AND YEAR(created_at) = ? THEN dm_tips ELSE 0 END) as month_tips', [date('m'), date('Y')])
            ->first();

        return array_map(fn ($value) => (float) $value, (array) $row);
    }

    public function earningSummaryForVendor(mixed $vendorId): array
    {
        return [
            'monthely_earning' => (float) OrderTransaction::whereMonth('created_at', date('m'))->NotRefunded()->where('vendor_id', $vendorId)->sum('store_amount'),
            'weekly_earning' => (float) OrderTransaction::whereBetween('created_at', [now()->startOfWeek(), now()->endOfWeek()])->NotRefunded()->where('vendor_id', $vendorId)->sum('store_amount'),
            'daily_earning' => (float) OrderTransaction::whereDate('created_at', now())->NotRefunded()->where('vendor_id', $vendorId)->sum('store_amount'),
        ];
    }

    /**
     * The commission the admin took from this vendor, and what the vendor earned this month.
     *
     * The twin of `storeWalletSummary()` below, scoped by `vendor_id` so it covers every store
     * and provider they own. The vendor page's other wallet figures come off `store_wallets`,
     * which carries no commission or per-month column — these two are summed from the
     * transactions instead, with the same expressions the per-store summary uses.
     */
    public function vendorWalletSummary(mixed $vendorId): array
    {
        $row = OrderTransaction::NotRefunded()->where('vendor_id', $vendorId)
            ->toBase()
            ->selectRaw('IFNULL(SUM(admin_commission + admin_expense - delivery_fee_comission), 0) as admin_commission')
            ->selectRaw('IFNULL(SUM(CASE WHEN MONTH(created_at) = ? AND YEAR(created_at) = ? THEN store_amount ELSE 0 END), 0) as this_month_earning', [date('m'), date('Y')])
            ->first();

        return array_map(fn ($value) => (float) $value, (array) $row);
    }

    /**
     * One store's side of the vendor wallet: what its orders earned the vendor and what the admin
     * took (multi-store plan, decision #18). Read-only — cash in hand, withdrawals and payouts stay
     * on the vendor's one wallet.
     */
    public function storeWalletSummary(mixed $storeId): array
    {
        $row = OrderTransaction::NotRefunded()->where('store_id', $storeId)
            ->toBase()
            ->selectRaw('IFNULL(SUM(store_amount), 0) as total_earning')
            ->selectRaw('IFNULL(SUM(admin_commission + admin_expense - delivery_fee_comission), 0) as admin_commission')
            ->selectRaw('IFNULL(SUM(CASE WHEN DATE(created_at) = ? THEN store_amount ELSE 0 END), 0) as todays_earning', [Carbon::now()->toDateString()])
            ->selectRaw('IFNULL(SUM(CASE WHEN created_at BETWEEN ? AND ? THEN store_amount ELSE 0 END), 0) as this_week_earning', [Carbon::now()->startOfWeek(), Carbon::now()->endOfWeek()])
            ->selectRaw('IFNULL(SUM(CASE WHEN MONTH(created_at) = ? AND YEAR(created_at) = ? THEN store_amount ELSE 0 END), 0) as this_month_earning', [date('m'), date('Y')])
            ->first();

        return array_map(fn ($value) => (float) $value, (array) $row);
    }

    /**
     * One store's earning and commission per calendar month, for the dashboard's yearly chart.
     *
     * Returns the raw grouped rows — `year`, `month`, `earning`, `commission`. Filling the months
     * a store had no transactions in is the caller's job, because the gaps only matter to the
     * chart.
     */
    public function storeMonthlyEarningRows(mixed $storeId, string $from, string $to): array
    {
        // By store, not vendor: a vendor with several stores sees the selected one's chart, like
        // the order tiles beside it (multi-store plan, decision #18).
        // "Commission given" is the admin report's "Admin commission": nothing for a subscription
        // store's orders, the commission rate on the item amount otherwise. It used to sum the stored
        // `admin_commission + admin_expense - delivery_fee_comission`, which carries the customer's
        // additional charge, so a subscription store showed the ৳20 platform fee as commission.
        // The orders join is for the rate's inputs, so every column here is qualified. A LEFT join: a
        // transaction whose order row is gone still counts toward earning (it has no commission, as in
        // adminItemCommission()).
        $commission = $this->adminItemCommissionSql('order_transactions', 'o');

        return OrderTransaction::query()
            ->leftJoin('orders as o', 'o.id', '=', 'order_transactions.order_id')
            ->where('order_transactions.store_id', $storeId)
            ->whereRaw("(order_transactions.status NOT IN ('refunded_with_delivery_charge', 'refunded_without_delivery_charge') OR order_transactions.status IS NULL)")
            ->select(
                DB::raw('IFNULL(sum(order_transactions.store_amount),0) as earning'),
                DB::raw("IFNULL(sum({$commission}),0) as commission"),
                DB::raw('YEAR(order_transactions.created_at) year, MONTH(order_transactions.created_at) month')
            )
            ->whereBetween('order_transactions.created_at', [$from, $to])
            ->groupby('year', 'month')
            ->get()
            ->toArray();
    }

    public function deliveryManTotals(array $filters = []): array
    {
        $row = $this->deliveryManEarningQuery($filters)
            ->toBase()
            ->selectRaw('SUM(dm_tips) as tips, SUM(original_delivery_charge) as delivery_charge, SUM(delivery_fee_comission) as admin_commission')
            ->first();

        return [
            'total_dm_tips' => (float) $row->tips,
            'total_delivery_charge' => (float) $row->delivery_charge,
            'total_admin_commission' => (float) $row->admin_commission,
        ];
    }

    public function getDeliveryManEarningList(array $filters = [], array $paginate = []): LengthAwarePaginator
    {
        return $this->deliveryManEarningQuery($filters)
            ->select(self::EARNING_COLUMNS)
            ->latest()
            ->paginate($this->pageSize($paginate), ['*'], 'page', $this->pageNumber($paginate));
    }

    public function getIncomeStatement(array $filters = [], array $paginate = []): LengthAwarePaginator
    {
        return OrderTransaction::where('delivery_man_id', $filters['delivery_man_id'] ?? null)
            ->paginate($this->pageSize($paginate), ['*'], 'page', $this->pageNumber($paginate));
    }

    public function deliveryManEarningSummary(array $filters = []): array
    {
        $summary = $this->getDeliveryManEarningSummaryData(...$this->deliveryManReportArgs($filters));

        unset($summary['breakdown']['admin_commission']);

        return $summary;
    }

    public function deliveryManEarningTrend(array $filters = []): mixed
    {
        return $this->getDeliveryManEarningTrendData(...$this->deliveryManReportArgs($filters));
    }

    public function storeEarningSummary(array $filters = []): array
    {
        return $this->getStoreEarningSummaryData(...$this->storeReportArgs($filters));
    }

    public function storeEarningTrend(array $filters = []): mixed
    {
        return $this->getStoreEarningTrendData(...$this->storeReportArgs($filters));
    }

    public function storeEarningTransactions(array $filters = [], array $paginate = []): LengthAwarePaginator
    {
        return $this->getStoreEarningTransactions(...$this->storeTransactionArgs($filters, $paginate));
    }

    public function storeExpenseTransactions(array $filters = [], array $paginate = []): LengthAwarePaginator
    {
        return $this->getStoreExpenseTransactions(...$this->storeTransactionArgs($filters, $paginate));
    }

    public function storeSubscriptionTransactions(array $filters = [], array $paginate = []): LengthAwarePaginator
    {
        return $this->getStoreSubscriptionTransactions(...$this->storeTransactionArgs($filters, $paginate, withOrderTypes: false));
    }

    public function deliveryManEarningTransactions(array $filters = [], array $paginate = []): LengthAwarePaginator
    {
        $perPage = $this->pageSize($paginate);
        $page = $this->pageNumber($paginate);

        $result = $this->getDeliveryManEarningTransactions(
            request: new Fluent(['search' => $filters['search'] ?? null, 'limit' => $perPage, 'offset' => $page]),
            delivery_man_id: $filters['delivery_man_id'] ?? null,
            filter: $filters['filter'] ?? 'all_time',
            from: $filters['from'] ?? null,
            to: $filters['to'] ?? null,
            order_types: $filters['order_types'] ?? null
        );

        return new LengthAwarePaginator($result['data'], $result['total_size'], $perPage, $page);
    }

    /** One delivery man's transactions, for the panel's profile tab. */
    public function getDeliveryManPanelList(mixed $deliveryManId, array $paginate = []): LengthAwarePaginator
    {
        return OrderTransaction::where('delivery_man_id', $deliveryManId)
            ->paginate($this->pageSize($paginate), ['*'], 'page', $this->pageNumber($paginate));
    }

    /**
     * The same transactions filtered by order id, rendered into the tab without pagination.
     *
     * Not `array_filter()`ed and the `when` takes the raw value, for the reason recorded in §10:
     * `array_filter` drops the string "0" and "0" is itself falsy.
     */
    public function searchDeliveryManPanelList(mixed $deliveryManId, ?string $search = null): mixed
    {
        $terms = explode(' ', (string) $search);

        return OrderTransaction::where(function ($group) use ($terms) {
            foreach ($terms as $term) {
                $group->orWhere('order_id', 'like', "%{$term}%");
            }
        })
            ->where('delivery_man_id', $deliveryManId)
            ->get();
    }

    public function insertMany(array $rows): void
    {
        OrderTransaction::insert($rows);
    }

    public function query(): mixed
    {
        return OrderTransaction::query();
    }

    private function reportRequest(array $filters, array $paginate): object
    {
        return new class($filters, $this->pageNumber($paginate))
        {
            public function __construct(private array $filters, private int $page) {}

            public function __get(string $key): mixed
            {
                return $this->filters[$key] ?? null;
            }

            public function query(string $key, mixed $default = null): mixed
            {
                return $this->filters[$key] ?? $default;
            }

            public function input(string $key, mixed $default = null): mixed
            {
                return $key === 'page' ? $this->page : ($this->filters[$key] ?? $default);
            }
        };
    }

    private function reportWindow(array $filters, bool $withOrderTypes = true): array
    {
        $window = [
            'filter' => $filters['filter'] ?? 'all_time',
            'from' => $filters['from'] ?? null,
            'to' => $filters['to'] ?? null,
        ];

        return $withOrderTypes ? $window + ['order_types' => $filters['order_types'] ?? null] : $window;
    }

    private function deliveryManReportArgs(array $filters): array
    {
        return ['delivery_man_id' => $filters['delivery_man_id'] ?? null] + $this->reportWindow($filters);
    }

    private function storeReportArgs(array $filters): array
    {
        return ['store_id' => $filters['store_id'] ?? null] + $this->reportWindow($filters);
    }

    private function storeTransactionArgs(array $filters, array $paginate, bool $withOrderTypes = true): array
    {
        return [
            'request' => $this->reportRequest($filters, $paginate),
            'store_id' => $filters['store_id'] ?? null,
            'nopaginate' => false,
            'limit' => $this->pageSize($paginate),
            'offset' => $this->pageNumber($paginate),
        ] + $this->reportWindow($filters, $withOrderTypes);
    }

    private function deliveryManEarningQuery(array $filters): Builder
    {
        $type = $filters['type'] ?? 'all';

        return OrderTransaction::with(['order:id,payment_method', 'order.module'])
            ->where('delivery_man_id', $filters['delivery_man_id'] ?? null)
            ->where(fn ($query) => $query->where('original_delivery_charge', '>', 0)->orWhere('dm_tips', '>', 0))
            ->applyDateFilter($filters['date_range'] ?? null, $filters['start_date'] ?? null, $filters['end_date'] ?? null)
            ->when($type === 'delivery_fee', fn ($query) => $query->where('original_delivery_charge', '>', 0))
            ->when($type === 'delivery_tips', fn ($query) => $query->where('dm_tips', '>', 0));
    }

    /**
     * The three figures the admin store overview prints, formatted.
     *
     * `storeWalletSummary()` answers five raw floats; this screen shows three and shows them as
     * currency, so the selection and the formatting both happen here rather than in the view or
     * the controller.
     *
     * @return array<string, string>
     */
    public function storeBusinessOverview(mixed $storeId): array
    {
        $earning = $this->storeWalletSummary($storeId);

        return app(CurrencyService::class)->formatMap([
            'total_earning' => $earning['total_earning'],
            'admin_commission' => $earning['admin_commission'],
            'this_month_earning' => $earning['this_month_earning'],
        ]);
    }

    /** The delivery man's earning lines for the earning-statement PDF. */
    public function earningStatementRows(mixed $deliveryManId, $dateRange, $start, $end, string $type)
    {
        $query = OrderTransaction::where('delivery_man_id', $deliveryManId)
            // the blade prints $earning?->order?->payment_method, which lazy-loads without this
            ->with('order:id,payment_method')
            ->select(['id','order_id', 'delivery_man_id', 'dm_tips', 'original_delivery_charge', 'delivery_fee_comission', 'created_at']);
        $query = $query->applyDateFilter($dateRange, $start, $end);

        if ($type === 'delivery_fee') {
            $query->where('original_delivery_charge', '>', 0);
        } elseif ($type === 'delivery_tips') {
            $query->where('dm_tips', '>', 0);
        }

        return $query->get();
    }
}
