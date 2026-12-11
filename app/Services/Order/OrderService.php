<?php

namespace App\Services\Order;

use App\Support\Settings\BusinessRules;
use App\Support\Vendor\StoreContext;
use App\CentralLogics\Helpers;
use App\Models\DeliveryMan;
use App\Models\DMVehicle;
use App\Models\Item;
use App\Models\ModuleZoneDeliveryOption;
use App\Models\OrderCancelReason;
use App\Models\ItemCampaign;
use App\Scopes\ZoneScope;
use App\Scopes\StoreScope;
use App\Models\Order;
use App\Models\OrderPayment;
use Illuminate\Support\LazyCollection;
use App\Models\OrderDetail;
use App\Models\User;
use App\Services\BaseService;
use App\Services\Customer\UserService;
use App\Services\Item\ItemService;
use App\Services\Item\PharmacyStoreItemService;
use App\Services\Marketing\CouponService;
use App\Services\Promotion\BogoOrderService;
use App\Services\Promotion\BundleOrderService;
use App\Services\Marketing\ItemCampaignService;
use App\Services\Zone\AdditionalDeliveryChargeService;
use App\Services\System\ModuleService;
use App\Services\Zone\ModuleZoneDeliveryOptionService;
use App\Services\Zone\ZoneService;
use App\Traits\DeliveryMan\DeliverymanLoyaltyPointTrait;
use App\Traits\Item\ItemStockTrait;
use App\Traits\Marketing\CouponDiscountTrait;
use App\Traits\Order\DeliveryFeeTrait;
use Illuminate\Support\Facades\Config;
use App\Traits\Api\OrderListTrait;
use App\Traits\Order\OrderPaymentsTrait;
use App\Traits\Order\OrderTransactionsTrait;
use App\Traits\Order\PlaceNewOrderTrait;
use App\Traits\Order\POSDeliveryTypeTrait;
use App\Traits\Parcel\ParcelOrderCancellationTrait;
use App\Traits\Payment\CustomerTransactionsTrait;
use App\Traits\Payment\ProCustomerSubscriptionTrait;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Fluent;
use Modules\Rental\Services\Trip\TripsService;
use Modules\RideShare\Entities\RideRequest;
use Modules\TaxModule\Services\CalculateTaxService;
use App\Events\Order\OrderAcceptedByDeliveryMan;
use App\Events\Order\OrderDeliveryOtpRequested;
use App\Events\Order\OrderStatusChanged;
use App\Services\System\BusinessSettingService;
use App\Services\Zone\FreeDeliveryService;
use App\Support\Storage\FileStorage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use App\Services\Zone\EtaConfigurationService;
use App\Models\Store;

class OrderService extends BaseService
{
    use OrderListTrait;
    use CouponDiscountTrait;
    use DeliverymanLoyaltyPointTrait;
    use CustomerTransactionsTrait;
    use DeliveryFeeTrait;
    use ItemStockTrait;
    use OrderPaymentsTrait;
    use OrderTransactionsTrait;
    use ParcelOrderCancellationTrait;
    use PlaceNewOrderTrait;
    // Both added with placePosOrder(): applySaverToOrder() comes from the first and the three
    // applyProCustomer*/recordOrderProDiscount steps from the second. Neither clashes with a
    // method already on this class or on its other traits (checked, doc section 42.2).
    use POSDeliveryTypeTrait;
    use ProCustomerSubscriptionTrait;

    private const TAXABLE_STATUSES = ['delivered', 'refund_requested', 'refund_request_canceled'];

    private const UNPAID_STATUSES = ['pending', 'failed'];

    private const SETTLED_METHODS = ['cash_on_delivery', 'wallet'];

    private const UNPAID_WINDOW_MONTHS = 1;

    public const CLOSED_STATUSES = [
        'delivered', 'canceled', 'refund_requested',
        'refund_request_canceled', 'refunded', 'failed', 'returned',
    ];

    private const DM_CURRENT_STATUSES = ['accepted', 'confirmed', 'pending', 'processing', 'picked_up', 'handover'];

    private const DM_HISTORY_STATUSES = ['delivered', 'canceled', 'returned', 'refund_requested', 'refunded', 'failed'];

    private const RIDE_CLOSED_STATUSES = ['completed', 'cancelled'];

    private const TRIP_CLOSED_STATUSES = ['completed', 'canceled'];

    private const LIST_COLUMNS = [
        'id', 'user_id', 'store_id', 'module_id', 'zone_id', 'parcel_category_id', 'delivery_man_id',
        'order_amount', 'coupon_discount_amount', 'store_discount_amount', 'total_tax_amount',
        'delivery_charge', 'delivery_type', 'delivery_type_charge', 'dm_tips', 'additional_charge',
        'flash_admin_discount_amount', 'flash_store_discount_amount', 'extra_packaging_amount',
        'ref_bonus_amount', 'bring_change_amount',
        'payment_status', 'order_status', 'payment_method', 'order_note', 'order_type',
        'schedule_at', 'otp', 'scheduled', 'repeat_type', 'parent_order_id', 'display_id', 'prescription_order', 'tax_status', 'charge_payer',
        'cancellation_reason', 'cancellation_note', 'processing_time', 'unavailable_item_note',
        'cutlery', 'delivery_instruction', 'delivery_address', 'receiver_details',
        'order_attachment', 'order_proof',
        'pending', 'accepted', 'confirmed', 'processing', 'handover', 'picked_up', 'delivered',
        'canceled', 'refund_requested', 'refunded', 'failed',
        'created_at', 'updated_at',
    ];

    public function findPendingReview(mixed $userId): mixed
    {
        return Order::has('details')
            ->whereHas('OrderReference', fn ($query) => $query->where('is_reviewed', 0)->where('is_review_canceled', 0))
            ->where('user_id', $userId)
            ->where('order_status', 'delivered')
            ->where('is_guest', 0)
            ->latest()
            ->with('details:id,order_id,item_details')
            ->first();
    }

    public function idsForUserQuery(mixed $userId): mixed
    {
        return Order::where('user_id', $userId)->select('id');
    }

    public function findRefundable(mixed $userId, mixed $orderId): mixed
    {
        return $this->customerOrderQuery($userId, $orderId)->where('is_guest', 0)->Notpos()->first();
    }

    public function countByStatuses(array $filters, array $statuses): int
    {
        return Order::when($filters['user_id'] ?? null, fn ($q, $v) => $q->where('user_id', $v))
            ->when($filters['store_id'] ?? null, fn ($q, $v) => $q->where('store_id', $v))
            ->when($filters['delivery_man_id'] ?? null, fn ($q, $v) => $q->where('delivery_man_id', $v))
            ->whereIn('order_status', $statuses)
            ->count();
    }

    /**
     * The three order counts on the business-level store card.
     *
     * Global scopes are dropped on purpose, and that is the whole reason this is not
     * countByStatuses(): the card is opened from the vendor's own store list, and a store of theirs
     * may sit outside the zone the request resolved to. With ZoneScope applied the totals read
     * zero for exactly the stores the vendor most wants to look at.
     *
     * @param  string[]  $runningStatuses
     * @return array{total: int, ongoing: int, delivered: int}
     */
    public function storeCardCounts(mixed $storeId, array $runningStatuses): array
    {
        $base = Order::withoutGlobalScopes()->withoutRepeatContainer()->where('store_id', $storeId);

        return [
            'total' => (clone $base)->count(),
            'ongoing' => (clone $base)->whereIn('order_status', $runningStatuses)->count(),
            'delivered' => (clone $base)->where('order_status', 'delivered')->count(),
        ];
    }

    /** A store's latest orders by last activity, with the customer for the row's avatar and name. */
    public function latestForStore(mixed $storeId, int $limit): \Illuminate\Support\Collection
    {
        return Order::withoutGlobalScopes()->withoutRepeatContainer()->whereIn('store_id', (array) $storeId)
            ->with(['customer:id,f_name,l_name,image', 'customer.storage'])
            ->latest('updated_at')->take($limit)
            ->get(['id', 'user_id', 'order_status', 'delivery_address', 'updated_at']);
    }

    public function hasOngoingForUser(mixed $userId, array $statuses): bool
    {
        return Order::where('user_id', $userId)->where('is_guest', 0)->whereIn('order_status', $statuses)->exists();
    }

    public function countForUser(mixed $userId): int
    {
        return Order::where(['user_id' => $userId])->count();
    }

    public function countForUserWithCoupon(mixed $userId, mixed $code): int
    {
        return Order::withoutGlobalScope('repeat_container')->where(['user_id' => $userId, 'coupon_code' => $code])->whereNull('parent_order_id')->count();
    }

    public function hasNoPastOrders(mixed $userId): bool
    {
        return Order::where('user_id', $userId)->where('is_guest', '0')->doesntExist();
    }

    /**
     * Parse the admin tax reports' `dates` box into a day-bounded range.
     *
     * The four admin endpoints each repeated these six lines, and each one therefore answered
     * **500** for a `dates` value that is not exactly `m/d/Y - m/d/Y`: a malformed string, a single
     * date with no ` - `, or an ISO range all threw out of `Carbon::createFromFormat()`
     * (doc section 52.1). One parser, and anything unparseable falls back to the same default
     * window the box shows when it is empty -- the last seven days.
     */
    public function adminTaxDateRange(?string $dates): array
    {
        $default = [now()->subDays(6)->startOfDay(), now()->endOfDay()];

        if (! $dates || ! str_contains($dates, ' - ')) {
            return $default;
        }

        [$from, $to] = explode(' - ', $dates, 2);

        try {
            return [
                Carbon::createFromFormat('m/d/Y', trim($from))->startOfDay(),
                Carbon::createFromFormat('m/d/Y', trim($to))->endOfDay(),
            ];
        } catch (\Throwable) {
            return $default;
        }
    }

    /**
     * The ADMIN vendor-wise tax report: one aggregate row for the whole range, plus a per-store
     * builder the caller paginates or streams.
     *
     * **Not `storeTaxSummary()` above.** That one is the vendor panel's and the API's: it takes a
     * list of store ids, searches on the order id, and returns a cast array. This one takes a
     * single optional store, searches on the **store name** through a `whereExists`, and returns the
     * raw row the admin blades read. Doc section 52 records the deltas; they are not reconciled
     * here, per §35.
     */
    public function adminVendorWiseTax(?Store $store, mixed $startDate, mixed $endDate, array $search): array
    {
        $summary = DB::table('orders')
            ->where(fn ($orders) => $orders->whereNull('repeat_type')->orWhereNotNull('parent_order_id'))
            ->selectRaw('COUNT(*) as total_orders,
                        SUM(order_amount) as total_order_amount,
                        SUM(total_tax_amount) as total_tax')
            ->whereIn('order_status', self::TAXABLE_STATUSES)
            ->when($store, fn ($query) => $query->where('store_id', $store->id))
            ->when($startDate && $endDate, fn ($query) => $query->whereBetween('created_at', [$startDate, $endDate]))
            // Always applied, as before: `$search` is an explode() result and so never unset, and
            // an empty box gives `['']`, whose `like %%` matches every store.
            ->whereExists(fn ($subQuery) => $subQuery->select(DB::raw(1))
                ->from('stores')
                ->whereRaw('stores.id = orders.store_id')
                ->where(fn ($inner) => $this->orLikeAny($inner, 'stores.name', $search)))
            ->first();

        $storeQuery = DB::table('stores as stores')
            ->selectRaw(' stores.id as store_id,
                            stores.name as store_name,
                            stores.phone as store_phone,
                            COUNT(DISTINCT orders.id) as total_orders,
                            SUM(orders.order_amount) as total_order_amount,
                            SUM(orders.total_tax_amount) as total_tax_amount ')
            ->join('orders as orders', function ($join) use ($startDate, $endDate) {
                $join->on('orders.store_id', '=', 'stores.id')
                    ->whereIn('orders.order_status', self::TAXABLE_STATUSES);

                if ($startDate && $endDate) {
                    $join->whereBetween('orders.created_at', [$startDate, $endDate]);
                }
            })
            ->when($store, fn ($query) => $query->where('stores.id', $store->id))
            ->when(! empty($search), fn ($query) => $query
                ->where(fn ($inner) => $this->orLikeAny($inner, 'stores.name', $search)))
            ->groupBy('stores.id');

        return ['result' => $summary, 'storeQuery' => $storeQuery];
    }

    /** Each store's tax lines for the range, keyed by store id. */
    public function adminStoreTaxLines(mixed $startDate, mixed $endDate, array $storeIds): array
    {
        $grouped = [];

        $rows = DB::table('order_taxes as order_taxes')
            ->selectRaw('orders.store_id, order_taxes.tax_name, SUM(order_taxes.tax_amount) as total_tax_amount')
            ->join('orders', 'order_taxes.order_id', '=', 'orders.id')
            ->where('order_taxes.order_type', Order::class)
            ->whereIn('orders.order_status', self::TAXABLE_STATUSES)
            ->when($startDate && $endDate, fn ($query) => $query
                ->whereBetween('orders.created_at', [$startDate, $endDate]))
            ->whereIn('orders.store_id', $storeIds)
            ->groupBy('orders.store_id', 'order_taxes.tax_name')
            ->get();

        foreach ($rows as $row) {
            $grouped[$row->store_id][] = [
                'tax_name' => $row->tax_name,
                'total_tax_amount' => (float) $row->total_tax_amount,
            ];
        }

        return $grouped;
    }

    /**
     * One store's tax detail: the aggregate row plus the order builder.
     *
     * The order select carries `order_type` and the tax lines carry `taxable_type`, neither of
     * which the vendor panel's `storeTaxPanelQuery()` selects — see section 52.
     */
    public function adminStoreTaxDetail(mixed $storeId, mixed $startDate, mixed $endDate): array
    {
        $summary = DB::table('orders')
            ->where(fn ($orders) => $orders->whereNull('repeat_type')->orWhereNotNull('parent_order_id'))
            ->where('store_id', $storeId)
            ->whereIn('order_status', self::TAXABLE_STATUSES)
            ->when($startDate && $endDate, fn ($query) => $query->whereBetween('created_at', [$startDate, $endDate]))
            ->selectRaw('COUNT(*) as total_orders, SUM(order_amount) as total_order_amount, SUM(total_tax_amount) as total_tax')
            ->first();

        $orders = Order::with([
            'orderTaxes' => fn (MorphMany $query) => $query
                ->where('order_type', Order::class)
                ->select('id', 'order_id', 'tax_name', 'tax_amount', 'tax_on', 'tax_type', 'taxable_type'),
        ])
            ->where('store_id', $storeId)
            ->whereIn('order_status', self::TAXABLE_STATUSES)
            ->when($startDate && $endDate, fn ($query) => $query->whereBetween('created_at', [$startDate, $endDate]))
            ->select(['id', 'order_amount', 'total_tax_amount', 'order_type', 'tax_type', 'created_at'])
            ->latest('created_at');

        return ['summary' => $summary, 'orders' => $orders];
    }

    public function storeTaxSummary(array $filters = []): array
    {
        $terms = $this->searchTerms($filters);
        [$startDate, $endDate] = [$filters['start_date'] ?? null, $filters['end_date'] ?? null];

        $summary = DB::table('orders')
            ->where(fn ($orders) => $orders->whereNull('repeat_type')->orWhereNotNull('parent_order_id'))
            ->whereIn('store_id', (array) ($filters['store_id'] ?? []))
            ->whereIn('order_status', self::TAXABLE_STATUSES)
            ->when($startDate && $endDate, fn ($query) => $this->deliveredBetween($query, $startDate, $endDate))
            ->when($terms !== [], fn ($query) => $query->where(fn ($inner) => $this->orLikeAny($inner, 'id', $terms)))
            ->selectRaw('COUNT(*) as total_orders, SUM(order_amount) as total_order_amount, SUM(total_tax_amount) as total_tax')
            ->first();

        return [
            'total_orders' => (int) ($summary->total_orders ?? 0),
            'total_order_amount' => (float) ($summary->total_order_amount ?? 0),
            'total_tax' => (float) ($summary->total_tax ?? 0),
        ];
    }

    public function getStoreTaxOrderList(array $filters = [], array $paginate = []): LengthAwarePaginator
    {
        return $this->storeTaxOrderQuery($filters)
            ->paginate($this->pageSize($paginate), ['*'], 'page', $this->pageNumber($paginate));
    }

    /**
     * The vendor PANEL's tax rows — same filters as the API list, two extra columns.
     *
     * The panel groups each order's tax lines by `tax_on` and prints the order's `tax_type`,
     * neither of which the API selects. Those are added HERE rather than in the shared
     * storeTaxOrderQuery(), because `TaxOrderResource` emits `orderTaxes` and
     * `attributesToArray()` wholesale — widening the shared select would have put two new keys
     * into the API's payload.
     */
    public function getStoreTaxPanelList(array $filters = [], array $paginate = []): LengthAwarePaginator
    {
        return $this->storeTaxPanelQuery($filters)
            ->paginate($this->pageSize($paginate), ['*'], 'page', $this->pageNumber($paginate));
    }

    /**
     * The same rows, unpaginated and streamed, for the export. One builder for the screen and the
     * file, so a search cannot return one set on screen and a different set in the download.
     */
    public function storeTaxPanelCursor(array $filters = []): mixed
    {
        return $this->storeTaxPanelQuery($filters)->cursor();
    }

    private function storeTaxPanelQuery(array $filters): Builder
    {
        return $this->storeTaxOrderQuery($filters)
            // Re-declaring the relation replaces the base closure; addSelect appends.
            ->with(['orderTaxes' => fn (MorphMany $query) => $query
                ->where('order_type', Order::class)
                ->select('id', 'order_id', 'tax_name', 'tax_amount', 'tax_type', 'tax_on')])
            ->addSelect('tax_type');
    }

    public function storeTaxBreakdown(array $filters = []): mixed
    {
        $terms = $this->searchTerms($filters);

        return DB::table('order_taxes')
            ->select('tax_name', DB::raw('SUM(tax_amount) as total_tax'), DB::raw('CONCAT(tax_rate) as tax_label'))
            ->where('order_type', Order::class)
            ->when($terms !== [], fn ($query) => $query->where(fn ($inner) => $this->orLikeAny($inner, 'order_id', $terms)))
            // The order ids already carry the period; a date filter here would drop orders placed
            // before the window and delivered inside it.
            ->whereIn('order_id', $this->storeTaxOrderQuery($filters)->pluck('id')->toArray())
            ->whereIn('store_id', (array) ($filters['store_id'] ?? []))
            ->groupBy('tax_name', 'tax_rate')
            ->get();
    }

    public function markReviewed(mixed $orderId): ?int
    {
        $order = $this->findWithRelations($orderId);
        $order?->OrderReference?->update(['is_reviewed' => 1]);

        return $order?->module_id;
    }

    public function hasRunningOrdersInZone(mixed $zoneId): bool
    {
        return Order::where('zone_id', $zoneId)
            ->whereIn('order_status', ['pending', 'accepted', 'confirmed', 'processing', 'handover', 'picked_up'])
            ->exists();
    }

    public function findUnpaid(array $filters = []): ?Order
    {
        $order = $filters['order_id']
            ? $this->byIdQuery($filters['order_id'])->where('user_id', $filters['user_id'] ?? null)->first()
            : $this->findLatestUnpaid($filters['user_id'] ?? null);

        return $order ? $this->loadPaymentContext($order) : null;
    }

    public function getList(array $filters = [], array $paginate = []): LengthAwarePaginator
    {
        return $this->withRepeatTotals($this->ownedQuery($filters)
            ->seriesCurrent()
            ->with($this->listRelations())
            ->withCount('details')
            ->withExists($this->reviewFlags())
            ->when(($filters['type'] ?? null) === 'previous', fn ($query) => $query->whereIn('order_status', self::CLOSED_STATUSES))
            ->when(($filters['type'] ?? null) === 'running', fn ($query) => $query->whereNotIn('order_status', self::CLOSED_STATUSES))
            ->latest()
            ->paginate($this->pageSize($paginate), self::LIST_COLUMNS, 'page', $this->pageNumber($paginate)));
    }

    public function statusCounts(array $filters = []): array
    {
        return $this->moduleStatusCounts($this->ownedQuery($filters)->seriesCurrent(), 'order_status', self::CLOSED_STATUSES);
    }

    public function getRunningList(array $filters = [], array $paginate = []): LengthAwarePaginator
    {
        return $this->withRepeatTotals($this->ownedQuery($filters)
            ->seriesCurrent()
            ->with($this->listRelations(fullList: false))
            ->withCount('details')
            ->withExists($this->reviewFlags())
            ->whereNotIn('order_status', self::CLOSED_STATUSES)
            ->latest()
            ->paginate($this->pageSize($paginate), self::LIST_COLUMNS, 'page', $this->pageNumber($paginate)));
    }

    public function withRepeatTotals(LengthAwarePaginator $page, bool $asParentRows = true): LengthAwarePaginator
    {
        $this->attachSeries($page->getCollection(), $asParentRows);

        return $page;
    }

    public function attachSeriesParent(Order $order, mixed $requestedId): void
    {
        if ($order->parent_order_id && (int) $requestedId === (int) $order->parent_order_id) {
            $this->attachSeries(collect([$order]));
        }
    }

    private function attachSeries(mixed $orders, bool $asParentRows = true): void
    {
        $repeats = $orders->filter(fn (Order $order) => $order->repeat_type);
        $rootIds = $repeats->map(fn (Order $order) => $order->repeatRootId())->unique()->values();

        if ($rootIds->isEmpty()) {
            return;
        }

        $sums = collect(Order::SERIES_SUM_COLUMNS)->map(fn (string $column) => "sum(case when order_status in ('canceled', 'failed') then 0 else {$column} end) as {$column}")->implode(', ');
        $totals = Order::withoutGlobalScopes()
            ->whereIn('parent_order_id', $rootIds)
            ->selectRaw("parent_order_id as root_id, count(*) as total_orders, {$sums}")
            ->groupBy('root_id')
            ->get()
            ->keyBy('root_id');
        $proTotals = Order::withoutGlobalScopes()
            ->join('order_pro_discounts', 'order_pro_discounts.order_id', '=', 'orders.id')
            ->whereIn('orders.parent_order_id', $rootIds)
            ->whereNotIn('orders.order_status', ['canceled', 'failed'])
            ->selectRaw('orders.parent_order_id as root_id, sum(order_pro_discounts.amount_saved) as pro_discount, sum(order_pro_discounts.delivery_fee_reduction_amount) as delivery_fee_reduction_amount')
            ->groupBy('root_id')
            ->get()
            ->keyBy('root_id');
        $overdue = Order::withoutGlobalScopes()
            ->whereIn('parent_order_id', $rootIds)
            ->whereNotIn('order_status', Order::REPEAT_DONE)
            ->where('schedule_at', '<', now())
            ->pluck('parent_order_id')
            ->flip();
        $parents = Order::withoutGlobalScopes()->whereIn('id', $rootIds)->get(['id', 'display_id', 'order_status', 'schedule_at', ...Order::SERIES_PARENT_COLUMNS])->keyBy('id');
        $money = fn (mixed $amount) => round((float) $amount, config('round_up_to_digit'));

        $repeats->each(function (Order $order) use ($totals, $proTotals, $parents, $overdue, $asParentRows, $money) {
            $rootId = $order->repeatRootId();
            $total = $totals[$rootId] ?? null;
            $order->setAttribute('repeat_overdue', $asParentRows ? $overdue->has($rootId) : $order->isRepeatOverdue());
            $order->seriesParent = $asParentRows ? ($parents[$rootId] ?? null) : null;
            $order->setAttribute('repeat_total_orders', (int) $total?->total_orders);
            $order->setAttribute('repeat_total_amount', $money($total?->order_amount));

            if ($order->seriesParent) {
                $order->seriesSummary = collect(Order::SERIES_SUM_COLUMNS)->mapWithKeys(fn (string $column) => [$column => $money($total?->{$column})])->all()
                    + $order->seriesParent->only(Order::SERIES_PARENT_COLUMNS)
                    + [
                        'pro_discount' => $money($proTotals[$rootId]?->pro_discount ?? 0),
                        'delivery_fee_reduction_amount' => $money($proTotals[$rootId]?->delivery_fee_reduction_amount ?? 0),
                    ];
            }
        });
    }

    public function getActivityFeed(array $filters = [], array $paginate = []): LengthAwarePaginator
    {
        $feed = Order::seriesCurrent()
            ->when(($filters['is_guest'] ?? 1) === 0, fn ($query) => $query->where('is_guest', 0))
            ->where('user_id', $filters['user_id'] ?? null)
            ->whereNotIn('order_status', array_diff(self::CLOSED_STATUSES, ['returned']))
            ->NotHiddenForCustomer()
            ->Notpos()
            ->selectRaw("id, 'order' as order_type, order_status as status, created_at");

        if (addon_published_status('RideShare')) {
            $feed->union($this->runningRideQuery($filters['user_id'] ?? null));
        }

        if (addon_published_status('Rental')) {
            $feed->union($this->runningTripQuery($filters['user_id'] ?? null));
        }

        $page = DB::query()
            ->fromSub($feed, 'activity')
            ->orderByDesc('created_at')
            ->paginate($this->pageSize($paginate), ['*'], 'page', $this->pageNumber($paginate));

        $orderRows = $page->getCollection()->where('order_type', 'order');
        $parents = Order::withoutGlobalScopes()->whereIn('id', $orderRows->pluck('id'))->whereNotNull('parent_order_id')->pluck('parent_order_id', 'id');
        $parentStatuses = Order::withoutGlobalScopes()->whereIn('id', $parents->values())->pluck('order_status', 'id');
        $overdue = Order::withoutGlobalScopes()
            ->whereIn('parent_order_id', $parents->values())
            ->whereNotIn('order_status', Order::REPEAT_DONE)
            ->where('schedule_at', '<', now())
            ->pluck('parent_order_id')
            ->flip();
        $orderRows->each(function ($row) use ($parents, $parentStatuses, $overdue) {
            $row->is_repeat = $parents->has($row->id) ? 1 : 0;
            $row->is_overdue = $overdue->has($parents[$row->id] ?? null);
            $row->active_order_id = $row->id;
            $row->active_status = $row->status;
            $row->status = $parentStatuses[$parents[$row->id] ?? null] ?? $row->status;
            $row->id = $parents[$row->id] ?? $row->id;
        });

        return $page;
    }

    public function getOrderType(?int $moduleId): string
    {
        $moduleType = $moduleId ? app(ModuleService::class)->findTypeById($moduleId) : null;

        if ($moduleType === 'ride-share' && addon_published_status('RideShare')) {
            return 'ride';
        }

        return $moduleType === 'rental' && addon_published_status('Rental') ? 'trip' : 'order';
    }

    public function getRideList(array $filters = [], array $paginate = []): LengthAwarePaginator
    {
        return $this->moduleFeedQuery(
            RideRequest::where('customer_id', $filters['user_id'] ?? null)->where('module_id', $filters['module_id'] ?? null),
            'current_status',
            self::RIDE_CLOSED_STATUSES,
            $filters['type'] ?? null
        )
            ->with(['driver.storage', 'vehicle.model.storage', 'vehicleCategory.storage'])
            ->latest()
            ->paginate($this->pageSize($paginate), ['*'], 'page', $this->pageNumber($paginate));
    }

    public function rideStatusCounts(array $filters = []): array
    {
        return $this->moduleStatusCounts(
            RideRequest::where('customer_id', $filters['user_id'] ?? null)->where('module_id', $filters['module_id'] ?? null),
            'current_status',
            self::RIDE_CLOSED_STATUSES
        );
    }

    public function getTripList(array $filters = [], array $paginate = []): LengthAwarePaginator
    {
        return $this->moduleFeedQuery(
            $this->tripBaseQuery($filters),
            'trip_status',
            self::TRIP_CLOSED_STATUSES,
            $filters['type'] ?? null
        )
            ->with('provider:id,name,logo,cover_photo,phone')
            ->latest()
            ->paginate($this->pageSize($paginate), ['*'], 'page', $this->pageNumber($paginate));
    }

    public function tripStatusCounts(array $filters = []): array
    {
        return $this->moduleStatusCounts($this->tripBaseQuery($filters), 'trip_status', self::TRIP_CLOSED_STATUSES);
    }

    public function findForTracking(array $filters = []): ?Order
    {
        return Order::with([
            'store' => fn ($query) => $query->with(['store_sub', 'storage', 'discount', 'module.storage']),
            'module',
            'delivery_man' => fn ($query) => $query->with(['rating', 'last_location', 'storage']),
            'parcel_category' => fn ($query) => $query->with('storage'),
            // The other two parcel tiers order details reports. Cheap — one row each, and only
            // for parcel orders, which is where the FK is set.
            'weight',
            'dimension',
            'refund',
            'payments',
            'parcelCancellation',
            'reviews',
            'orderProDiscount',
            'offline_payments',
        ])
            ->withCount(['details', 'reviews as review_count'])
            ->withExists($this->reviewFlags())
            ->where('id', Order::seriesOrderId($filters['order_id'] ?? null))
            ->when($filters['user_id'] ?? null, fn ($query) => $query->where('user_id', $filters['user_id'])->where('is_guest', 0))
            ->when(! ($filters['user_id'] ?? null), fn ($query) => $query
                ->whereJsonContains('delivery_address->contact_person_number', $filters['contact_number'] ?? null)
                ->where('is_guest', 1))
            ->NotHiddenForCustomer()
            ->Notpos()
            ->first();
    }

    public function isRegisteredCustomerOrder(mixed $orderId, ?string $contactNumber): bool
    {
        return $contactNumber !== null && Order::where('id', Order::seriesOrderId($orderId))
            ->where('is_guest', 0)
            ->whereJsonContains('delivery_address->contact_person_number', $contactNumber)
            ->NotHiddenForCustomer()
            ->Notpos()
            ->exists();
    }

    public function findDetail(array $filters = []): ?Order
    {
        return Order::with([
            'details',
            'offline_payments',
            'parcel_category' => fn ($query) => $query->with('storage'),
            'weight',
            'dimension',
            'parcelCancellation',
            'orderProDiscount',
            'reviews:id,order_id,item_id',
            'store' => fn ($query) => $query->select('id', 'delivery_time', 'module_id'),
        ])
            ->when(($filters['is_guest'] ?? 1) === 0, fn ($query) => $query->where('is_guest', 0))
            ->when($filters['user_id'] ?? null, fn ($query) => $query->where('user_id', $filters['user_id']), fn ($query) => $query->whereRaw('1 = 0'))
            ->NotHiddenForCustomer()
            ->where('id', Order::seriesOrderId($filters['order_id'] ?? null))
            ->first();
    }

    public function attachmentFiles(mixed $order): array
    {
        return collect(Helpers::decodeJsonToArray($order->order_attachment))
            ->map(fn ($item) => is_array($item) ? $item : ['img' => $item, 'storage' => 'public'])
            ->map(fn (array $item) => [
                'name' => $item['img'],
                'url' => Helpers::get_full_url('order', $item['img'], $item['storage'] ?? 'public'),
                'storage' => $item['storage'] ?? 'public',
                'file' => base64_encode((($item['storage'] ?? 'public') === 's3' ? '' : 'public/').'order/'.$item['img']),
            ])
            ->values()
            ->all();
    }

    public function detailImages(mixed $details): array
    {
        $itemIds = [];
        $campaignIds = [];
        $sources = [];

        foreach ($details as $detail) {
            $stored = $detail->item_details;
            $stored = is_array($stored) ? $stored : json_decode((string) $stored, true);
            // item_details is a TEXT column: a long snapshot is cut off and no longer decodes, so
            // fall back to the line's own item/campaign id rather than lose the image.
            $sourceId = $stored['id'] ?? ($detail->item_id ?: $detail->item_campaign_id);

            if (! $sourceId) {
                continue;
            }

            $sources[$detail->id] = [$detail->item_id ? 'item' : 'campaign', $sourceId];
            $detail->item_id ? $itemIds[] = $sourceId : $campaignIds[] = $sourceId;
        }

        $items = app(ItemService::class)->getByIdsWithStorage(array_unique($itemIds));
        $campaigns = app(ItemCampaignService::class)->getByIdsWithStorage(array_unique($campaignIds));

        $images = [];

        foreach ($sources as $detailId => [$type, $sourceId]) {
            $source = $type === 'item' ? $items->get($sourceId) : $campaigns->get($sourceId);

            $images[$detailId] = [
                'image_full_url' => $source?->image_full_url,
                'images_full_url' => $type === 'item' ? $source?->images_full_url : [],
            ];
        }

        return $images;
    }

    public function getRecentDeliveredList(array $filters = [], array $paginate = []): LengthAwarePaginator
    {
        return Order::where('user_id', $filters['user_id'] ?? null)
            ->where('is_guest', 0)
            ->where('order_status', 'delivered')
            ->when($filters['module_id'] ?? null, fn ($query) => $query->where('module_id', $filters['module_id']))
            ->when($filters['store_id'] ?? null, fn ($query) => $query->where('store_id', $filters['store_id']))
            ->with([
                // store_business_model is in the order payload's store card, so it has to be
                // selected here too -- an unselected column reads back as null rather than erroring.
                'store:id,name,logo,module_id,zone_id,slug,store_business_model',
                'store.storage',
                // The promo group ids sit alongside item_campaign_id because Order::can_reorder
                // reads all three off the details: a BOGO or bundle order cannot be reordered.
                // Unselected they come back null, so the check found nothing and every such
                // order reported can_reorder true.
                'details:id,order_id,item_id,quantity,item_campaign_id,bogo_group_id,bundle_group_id',
                'details.item:id,name,image,store_id',
                'details.item.storage',
            ])
            ->orderByDesc('delivered')
            ->latest()
            ->paginate($this->pageSize($paginate), ['*'], 'page', $this->pageNumber($paginate));
    }

    public function hide(array $filters = []): int
    {
        $ids = Order::where(fn ($orders) => $orders->whereIn('id', $filters['order_ids'] ?? [])->orWhereIn('parent_order_id', $filters['order_ids'] ?? []))
            ->where('user_id', $filters['user_id'] ?? null)
            ->where('is_guest', $filters['is_guest'] ?? 1)
            ->whereIn('order_status', self::CLOSED_STATUSES)
            ->Notpos()
            ->pluck('id')
            ->all();

        if (empty($ids)) {
            return 0;
        }

        return Order::whereIn('id', $ids)->update(['is_hidden' => 1]);
    }

    public function findReorderable(array $filters = []): ?Order
    {
        return Order::with(['details.item'])
            ->where('id', $filters['order_id'] ?? null)
            ->when($filters['user_id'] ?? null, fn ($query) => $query->where('user_id', $filters['user_id'])->where('is_guest', 0))
            ->first();
    }

    public function findCancellable(array $filters = []): ?Order
    {
        return $this->customerOrderQuery($filters['user_id'] ?? null, $filters['order_id'] ?? null)
            ->with(['module', 'details.item', 'details.campaign', 'store'])
            ->when(($filters['is_guest'] ?? 1) === 0, fn ($query) => $query->where('is_guest', 0))
            ->Notpos()
            ->first();
    }

    public function cancelParcel(Order $order, array $data = []): array
    {
        return (array) $this->cancelParcelOrder($order, 'customer', new Fluent([
            'note' => $data['note'] ?? null,
            'reason' => $data['reason'] ?? null,
        ]));
    }

    public function cancel(Order $order, array $data = []): bool
    {
        $this->restoreStock($order);

        if ($order->is_guest == 0) {
            $this->refundBeforeDelivered($order);
        }

        $order->order_status = 'canceled';
        $order->canceled = now();
        $order->cancellation_reason = $data['reason'] ?? null;
        $order->cancellation_note = $data['note'] ?? null;
        $order->canceled_by = $data['canceled_by'] ?? 'customer';
        $order->save();

        if ($order->store) {
            Helpers::increment_order_count($order->store);
        }

        OrderStatusChanged::dispatch($order, $data['canceled_by'] ?? null, $data['notify_customer'] ?? true);

        return true;
    }

    public function findForPayment(array $filters = []): ?Order
    {
        return $this->customerOrderQuery($filters['user_id'] ?? null, $filters['order_id'] ?? null)
            ->Notpos()
            ->first();
    }

    public function switchToCashOnDelivery(Order $order): Order
    {
        if ($order->payment_method !== 'partial_payment') {
            $order->forceFill(['payment_method' => 'cash_on_delivery', 'order_status' => 'pending', 'pending' => now()])->save();
        } else {
            $order->forceFill(['order_status' => 'pending', 'pending' => now()])->save();

            app(OrderPaymentService::class)->markUnpaidAsCashOnDelivery($order->id);
        }

        return $order->fresh(['customer']);
    }

    public function payFromWallet(Order $order): bool
    {
        if (! $this->recordWalletTransaction($order->user_id, $order->order_amount, 'order_place', $order->id)) {
            return false;
        }

        $order->order_status = 'confirmed';
        $order->payment_status = 'paid';
        $order->payment_method = 'wallet';
        $order->update();

        return true;
    }

    public function findReturnableParcel(mixed $orderId, array $filters = []): ?Order
    {
        return $this->byIdQuery($orderId)
            ->when(isset($filters['delivery_man_id']), fn ($query) => $query->where('delivery_man_id', $filters['delivery_man_id']))
            ->with('parcelCancellation')
            ->first();
    }

    public function validateParcelReturn(?Order $order, array $data = []): ?array
    {
        return $this->validateParcelReturnRequest(new Fluent(['return_otp' => $data['return_otp'] ?? null]), $order);
    }

    public function returnParcel(Order $order): bool
    {
        if (in_array($order->parcelCancellation->cancel_by, ['deliveryman', 'admin_for_deliveryman'], true)) {
            $this->settleDeliveryManParcelCancellation($order);

            return true;
        }

        $this->createParcelCancelTransaction($order, $order->payment_status === 'paid' ? 'admin' : 'deliveryman');

        return true;
    }

    public function setParcelReturnDate(mixed $orderId, array $filters = [], mixed $returnDate = null): bool
    {
        $cancellation = $this->findReturnableParcel($orderId, $filters)?->parcelCancellation;

        if (! $cancellation) {
            return false;
        }

        $cancellation->return_date = $returnDate;
        $cancellation->set_return_date = 1;

        return $cancellation->save();
    }

    public function mostTippedAmount(): mixed
    {
        return Order::whereNot('dm_tips', 0)
            ->groupBy('dm_tips')
            ->orderByDesc(DB::raw('COUNT(*)'))
            ->orderBy('dm_tips')
            ->first(['dm_tips'])?->dm_tips;
    }

    public function saverDeliveryWindow(?Order $order): ?string
    {
        $type = $order?->delivery_type;

        if (! in_array($type, ['express', 'slightly_delay'], true)) {
            return null;
        }

        if ((int) ($order->store?->sub_self_delivery ?? 0) === 1) {
            return null;
        }

        if (! $order->store?->delivery_time || $order->order_type !== 'delivery') {
            return null;
        }

        $option = app(ModuleZoneDeliveryOptionService::class)->findForModuleZoneType($order->module_id, $order->zone_id, $type);

        if (! $option) {
            return null;
        }

        $raw = (string) $order->store->delivery_time;
        $parts = preg_split('/[-\s]+/', trim($raw));
        $numeric = array_values(array_filter($parts, 'is_numeric'));

        if (count($numeric) < 2 || str_contains(strtolower(end($parts) ?: 'min'), 'hour')) {
            return $raw;
        }

        $floorMin = app(EtaConfigurationService::class)->minimumDeliveryTimeFloor($order->zone_id, $order->module_id);

        $shift = $type === 'express'
            ? -(int) ($option->getRawOriginal('reduce_delivery_time') ?? 0)
            : (int) ($option->getRawOriginal('add_delivery_time') ?? 0);

        return max($floorMin, (int) $numeric[0] + $shift).'-'.max($floorMin, (int) $numeric[1] + $shift).' min';
    }

    public function resolveDeliveryType(mixed $value): ?string
    {
        if ($value === null || $value === '' || ! is_numeric($value)) {
            return null;
        }

        return app(ModuleZoneDeliveryOptionService::class)->findDeliveryType($value);
    }

    public function getDeliveryManList(array $filters = [], array $paginate = []): LengthAwarePaginator
    {
        return $this->deliveryManQuery($filters, self::DM_CURRENT_STATUSES)
            ->orderBy('accepted')
            ->orderBy('schedule_at', 'desc')
            ->paginate($this->pageSize($paginate), ['*'], 'page', $this->pageNumber($paginate));
    }

    public function getDeliveryManHistoryList(array $filters = [], array $paginate = []): LengthAwarePaginator
    {
        return $this->deliveryManQuery($filters, self::DM_HISTORY_STATUSES)
            ->orderBy('schedule_at', 'desc')
            ->paginate($this->pageSize($paginate), ['*'], 'page', $this->pageNumber($paginate));
    }

    public function deliveryManStatusCounts(array $filters = []): array
    {
        $statuses = ($filters['type'] ?? 'current') === 'history' ? self::DM_HISTORY_STATUSES : self::DM_CURRENT_STATUSES;

        $counts = Order::where('delivery_man_id', $filters['delivery_man_id'] ?? null)
            ->whereIn('order_status', $statuses)
            ->selectRaw('order_status, COUNT(*) as total')
            ->groupBy('order_status')
            ->pluck('total', 'order_status');

        $rows = [['key' => 'all', 'count' => $counts->sum()]];

        foreach ($statuses as $status) {
            $rows[] = ['key' => $status, 'count' => $counts[$status] ?? 0];
        }

        return $rows;
    }

    public function getDeliveryManAssignableList(DeliveryMan $deliveryMan, array $paginate = []): LengthAwarePaginator
    {
        $query = Order::withStorage()->with($this->deliveryManRelations())->notRepeatLocked();

        if ($deliveryMan->type === 'zone_wise') {
            $query->where('zone_id', $deliveryMan->zone_id)
                ->where(fn ($outer) => $outer->whereNull('store_id')
                    ->orWhere(fn ($inner) => $inner
                        ->whereHas('store', fn ($store) => $store->where('store_business_model', 'subscription')
                            ->whereHas('store_sub', fn ($sub) => $sub->where('self_delivery', 0)))
                        ->orWhereHas('store', fn ($store) => $store->where('store_business_model', 'commission')->where('self_delivery_system', 0))));
        } else {
            $this->vendorCourierOrders($query, $deliveryMan);
        }

        if (BusinessRules::deliverymanConfirmsOrder() && $deliveryMan->type === 'zone_wise') {
            $query->whereIn('order_status', ['pending', 'confirmed', 'processing', 'handover']);
        } else {
            $query->where(fn ($outer) => $outer->whereIn('order_status', ['confirmed', 'processing', 'handover'])
                ->orWhere(fn ($inner) => $inner->where('order_type', 'parcel')
                    ->whereIn('order_status', ['pending', 'confirmed', 'processing', 'handover'])));
        }

        if (isset($deliveryMan->vehicle_id)) {
            $query->where('dm_vehicle_id', $deliveryMan->vehicle_id);
        }

        // The express vehicle filter (decided 2026-09-08). A setup may name the vehicle categories
        // allowed to take its express orders; naming none means everyone may. Where it does name
        // some and this deliveryman's vehicle is not among them, that pair's EXPRESS orders are
        // hidden from them — standard and slightly-delayed orders are untouched.
        //
        // Express is still offered at checkout regardless, so an order nobody is eligible for
        // simply waits unassigned rather than the option disappearing for the customer.
        $barred = app(AdditionalDeliveryChargeService::class)->pairsBarredForExpress($deliveryMan->vehicle_id);

        if ($barred !== []) {
            $query->where(function ($outer) use ($barred) {
                $outer->where('delivery_type', '!=', ModuleZoneDeliveryOption::TYPE_EXPRESS)
                    ->orWhereNull('delivery_type')
                    ->orWhere(function ($inner) use ($barred) {
                        foreach ($barred as $pair) {
                            $inner->where(fn ($q) => $q->where('zone_id', '!=', $pair['zone_id'])
                                ->orWhere('module_id', '!=', $pair['module_id']));
                        }
                    });
            });
        }

        return $query->dmOrder()
            ->Notpos()
            ->NotDigitalOrder()
            ->OrderScheduledIn(30)
            ->whereNull('delivery_man_id')
            ->orderBy('schedule_at', 'desc')
            ->paginate($this->pageSize($paginate), ['*'], 'page', $this->pageNumber($paginate));
    }

    public function findForDeliveryMan(array $filters = []): ?Order
    {
        return $this->deliveryManOrderQuery($filters)
            ->with($this->deliveryManRelations(true))
            ->Notpos()
            ->first();
    }

    public function findDetailForDeliveryMan(array $filters = []): ?Order
    {
        // `weight` / `dimension` because a parcel order falls through to ParcelOrderResource,
        // which reports the tiers the fee was built from.
        return Order::with(['details', 'store:id,vendor_id', 'module', 'weight', 'dimension'])
            ->where('id', $filters['order_id'] ?? null)
            ->where(fn ($query) => $query->whereNull('delivery_man_id')->orWhere('delivery_man_id', $filters['delivery_man_id'] ?? null))
            ->Notpos()
            ->first();
    }

    public function findForOtp(array $filters = [], bool $deliveryManConfirms = false): ?Order
    {
        return $this->deliveryManOrderQuery($filters)
            ->when(
                $deliveryManConfirms,
                fn ($query) => $query->whereIn('order_status', ['pending', 'confirmed', 'processing', 'handover', 'picked_up']),
                fn ($query) => $query->where(fn ($inner) => $inner
                    ->whereIn('order_status', ['confirmed', 'processing', 'handover', 'picked_up'])
                    ->orWhere('order_type', 'parcel'))
            )
            ->dmOrder()
            ->first();
    }

    public function sendOtpToCustomer(Order $order): void
    {
        OrderDeliveryOtpRequested::dispatch($order);
    }

    public function findStatusChangeable(array $filters = []): ?Order
    {
        return $this->deliveryManOrderQuery($filters)->dmOrder()->first();
    }

    public function markPaymentPaid(array $filters = [], mixed $status = 'paid'): bool
    {
        $scope = Order::where(['delivery_man_id' => $filters['delivery_man_id'] ?? null, 'id' => $filters['order_id'] ?? null]);

        if (! (clone $scope)->dmOrder()->exists()) {
            return false;
        }

        return (bool) $scope->update(['payment_status' => $status]);
    }

    public function acceptForDeliveryMan(DeliveryMan $deliveryMan, array $data = []): array
    {
        if (addon_published_status('RideShare') && $deliveryMan->is_ride == 1
            && RideRequest::whereIn('current_status', ['accepted', 'ongoing'])->where('driver_id', $deliveryMan->id)->exists()) {
            return $this->failure(409, 'running_trip', translate('You already have a ongoing ride. Please complete it before accepting a new order.'));
        }

        $order = $this->findAssignableForDeliveryMan($data['order_id'] ?? null);

        if (! $order) {
            return $this->failure(404, 'order', translate('messages.Can not accept'));
        }

        if ($order->hasOpenEarlierRepeat()) {
            return $this->failure(403, 'repeat_order', $order->repeatLockMessage());
        }

        if ($deliveryMan->type === 'zone_wise' && $order->store?->sub_self_delivery) {
            return $this->failure(403, 'order', translate('messages.This store delivers its own orders'));
        }

        // A vendor's courier takes only what their own list offers them; the order id came from
        // the request and reached any store's order.
        if ($deliveryMan->type !== 'zone_wise'
            && ! $this->vendorCourierOrders(Order::whereKey($order->id), $deliveryMan)->exists()) {
            return $this->failure(404, 'order', translate('messages.Can not accept'));
        }

        if (isset($data['lat'], $data['lng']) && $deliveryMan->earning && $order->order_type !== 'parcel') {
            try {
                $zoneIds = app(ZoneService::class)->findIdsByCoordinates($data['lat'], $data['lng']);

                if ($deliveryMan->zone_id && ! in_array($deliveryMan->zone_id, $zoneIds)) {
                    return $this->failure(403, 'dm_out_of_zone', translate('messages.You are outside the service area. Move closer to accept this order.'));
                }
            } catch (\Throwable $throwable) {
                Log::warning('order.order_service.accept_for_delivery_man_failed', [
                    'error' => $throwable->getMessage(),
                    'file' => $throwable->getFile().':'.$throwable->getLine(),
                ]);
            }
        }

        if ($deliveryMan->active != 1) {
            return $this->failure(404, 'active_status', translate('messages.You can not accept order on offline'));
        }

        if ($deliveryMan->current_orders >= BusinessRules::dmMaximumOrders()) {
            return $this->failure(405, 'dm_maximum_order_exceed', translate('messages.Dm maximum order exceed warning'));
        }

        $maxCash = app(BusinessSettingService::class)->value('dm_max_cash_in_hand');
        $isCashOrder = $order->payment_method === 'cash_on_delivery'
            || $order->payments()->where('payment_method', 'cash_on_delivery')->exists();

        if (app(BusinessSettingService::class)->value('cash_in_hand_overflow_delivery_man') == 1 && $isCashOrder
            && (($deliveryMan?->wallet?->collected_cash ?? 0) + $order->order_amount) >= $maxCash) {
            return $this->failure(405, 'dm_maximum_hand_in_cash', Helpers::format_currency($maxCash).' '.translate('Max cash in hand exceeds'));
        }

        if ($order->order_type === 'parcel' && $order->order_status === 'confirmed') {
            $order->order_status = 'handover';
            $order->handover = now();
            $order->processing = now();
        } else {
            $order->order_status = in_array($order->order_status, ['pending', 'confirmed'], true) ? 'accepted' : $order->order_status;
        }

        $order->delivery_man_id = $deliveryMan->id;
        $order->accepted = now();
        $order->save();

        $deliveryMan->current_orders = $deliveryMan->current_orders + 1;
        $deliveryMan->save();
        $deliveryMan->increment('assigned_order_count');

        OrderAcceptedByDeliveryMan::dispatch($order);

        return ['status_code' => 200];
    }

    public function updateStatusForDeliveryMan(DeliveryMan $deliveryMan, Order $order, array $data = []): array
    {
        $status = $data['status'] ?? null;

        if ($order->order_type === 'parcel' && $status === 'canceled') {
            $result = (array) $this->cancelParcelOrder($order, 'deliveryman', new Fluent([
                'reason' => $data['reason'] ?? null,
                'note' => $data['note'] ?? null,
            ]));

            return data_get($result, 'status_code') == 200
                ? ['status_code' => 200, 'message' => translate('messages.Parcel canceled successfully')]
                : $result;
        }

        if ($guard = $this->statusChangeGuard($order, $data)) {
            return $guard;
        }

        if ($status === 'delivered') {
            if ($failure = $this->completeDelivery($deliveryMan, $order, $data)) {
                return $failure;
            }
        } elseif ($status === 'canceled') {
            $this->cancelForDeliveryMan($order, $data);
        } elseif ($order->order_type === 'parcel' && $status === 'handover') {
            $order->confirmed = now();
            $order->processing = now();
        } elseif ($order->order_type !== 'parcel' && $status === 'picked_up') {
            Helpers::sendOrderDeliveryVerificationOtp($order);
        }

        $order->order_status = $status;
        $order[$status] = now();
        $order->save();

        OrderStatusChanged::dispatch($order);

        return ['status_code' => 200];
    }

    public function updateFromCart(Order $order, array $payload, string $editedBy): array
    {
        $carts = $payload['carts'] ?? null;
        $request = $this->cartRequest($payload);
        if (! is_array($carts) || count($carts) === 0) {
            return ['status' => 403, 'code' => 'cart', 'message' => translate('messages.cart_is_empty')];
        }

        $store = $order->store;
        $originalDetailQtys = $order->details->pluck('quantity', 'id')->all();
        $originalIds = array_map('intval', array_keys($originalDetailQtys));

        $cart = collect([]);
        $keptIds = [];
        $preservedIds = [];

        foreach ($carts as $line) {
            $detailId = isset($line['order_details_id']) ? (int) $line['order_details_id'] : null;
            $isKept = $detailId && in_array($detailId, $originalIds, true);
            if ($isKept) {
                $keptIds[] = $detailId;
            }
            if ($isKept && ! empty($line['unavailable'])) {
                $preservedIds[] = $detailId;

                continue;
            }

            $detail = app(OrderDetailService::class)->make();
            if ($isKept) {
                $detail->id = $detailId;
            }
            $detail->item_id = $line['item_id'] ?? null;
            $detail->item_campaign_id = null;
            $detail->item_type = 'App\Models\Item';
            $detail->order_id = $order->id;
            $detail->quantity = max(1, (int) ($line['quantity'] ?? 1));
            $detail->variation = json_encode($line['variation'] ?? []);
            $detail->variant = json_encode($line['variant'] ?? []);
            $detail->add_ons = json_encode($line['add_on_ids'] ?? []);
            $detail->add_on_qtys = $line['add_on_qtys'] ?? [];
            $detail->status = true;

            $storedLine = $isKept ? $order->details->firstWhere('id', $detailId) : null;
            $detail->bogo_offer_id = $storedLine?->bogo_offer_id;
            $detail->bogo_group_id = $storedLine?->bogo_group_id;
            $detail->is_free_item = $storedLine?->is_free_item ?? 0;
            $detail->bundle_id = $storedLine?->bundle_id;
            $detail->bundle_group_id = $storedLine?->bundle_group_id;

            $cart->push($detail);
        }

        $deletedIds = array_values(array_diff($originalIds, $keptIds));

        foreach ($order->details as $existing) {
            if (in_array((int) $existing->id, $keptIds, true)) {
                continue;
            }
            $removed = app(OrderDetailService::class)->make();
            $removed->id = $existing->id;
            $removed->item_id = $existing->item_id;
            $removed->item_campaign_id = $existing->item_campaign_id;
            $removed->variation = $existing->variation;
            $removed->quantity = $existing->quantity;
            $removed->status = false;
            $cart->push($removed);
        }

        $editLogs = $this->collectEditLogs($cart, $originalDetailQtys);

        $bundlesBefore = app(BogoOrderService::class)->bundlesFor($order->details, (int) $store->id);
        $bundleCopiesBefore = app(BundleOrderService::class)->copiesFor($order->details);

        $computed = $this->makeEditOrderDetails($cart, $request, $store, $originalDetailQtys);
        if (data_get($computed, 'status_code') === 403) {
            return ['status' => 403, 'code' => data_get($computed, 'code', 'cart'), 'message' => data_get($computed, 'message')];
        }

        DB::beginTransaction();
        try {
            $coupon = $order->coupon_code ? app(CouponService::class)->findByCode($order->coupon_code) : null;

            $order_details = $computed['order_details'];
            $total_addon_price = $computed['total_addon_price'];
            $product_price = $computed['product_price'];
            $store_discount_amount = $computed['store_discount_amount'];
            $flash_sale_admin_discount_amount = $computed['flash_sale_admin_discount_amount'];
            $flash_sale_vendor_discount_amount = $computed['flash_sale_vendor_discount_amount'];

            foreach ($order->details->whereIn('id', $preservedIds) as $pd) {
                $order_details[] = app(OrderDetailService::class)->buildPreservedRow($pd);
                $product_price += (float) $pd->price * (int) $pd->quantity;
                $total_addon_price += (float) ($pd->total_add_on_price ?? 0);
                if (($pd->discount_type ?? null) != 'flash_sale') {
                    $store_discount_amount += (float) ($pd->discount_on_item ?? 0) * (int) $pd->quantity;
                }
            }

            if ($bogoRefusal = app(BogoOrderService::class)->editRefusalReason($order, $order_details, $bundlesBefore, (int) $store->id)) {
                DB::rollBack();

                return ['status' => 403, 'code' => 'bogo_offer', 'message' => $bogoRefusal];
            }

            if ($bundleRefusal = app(BundleOrderService::class)
                ->editRefusalReason($order, $order_details, $bundleCopiesBefore, (int) $store->id)) {
                DB::rollBack();

                return ['status' => 403, 'code' => 'bundle', 'message' => $bundleRefusal];
            }

            $store_discount = Helpers::get_store_discount($store);
            if (isset($store_discount)) {
                if ($product_price + $total_addon_price < $store_discount['min_purchase']) {
                    $store_discount_amount = 0;
                }

                if ($store_discount['max_discount'] !== null && $store_discount_amount > $store_discount['max_discount']) {
                    $store_discount_amount = $store_discount['max_discount'];
                }
            }

            $order->delivery_charge = $order->original_delivery_charge;
            if ($coupon && $coupon->coupon_type == 'free_delivery') {
                $order->delivery_charge = 0;
                $coupon = null;
            }
            if ($order->store->free_delivery || $order->order_type == 'take_away') {
                $order->delivery_charge = 0;
            }

            $additionalCharges = [];
            $settings = app(BusinessSettingService::class)->valuesFor(['additional_charge_status', 'additional_charge']);
            $order->additional_charge = 0;
            if (($settings['additional_charge_status'] ?? null) == 1) {
                $order->additional_charge = $settings['additional_charge'] ?? 0;
            }

            $coupon_discount_amount = $order->repeat_type ? $order->keptCouponDiscount($product_price + $total_addon_price - $store_discount_amount) : ($coupon ? $this->calculateDiscount($coupon, $product_price + $total_addon_price - $store_discount_amount) : 0);
            $total_price = $product_price + $total_addon_price - $store_discount_amount - $flash_sale_admin_discount_amount - $flash_sale_vendor_discount_amount - $coupon_discount_amount;
            $totalDiscount = $store_discount_amount + $flash_sale_admin_discount_amount + $flash_sale_vendor_discount_amount + $coupon_discount_amount + $order->ref_bonus_amount;

            $isProCustomer = $order->user_id && app(UserService::class)->isProCustomer($order->user_id);
            if ($isProCustomer) {
                if (app(FreeDeliveryService::class)->frees(
                    [$store?->zone_id],
                    $store?->module_id,
                    $product_price + $total_addon_price - $coupon_discount_amount - $store_discount_amount,
                )) {
                    $order->delivery_charge = 0;
                    $order->free_delivery_by = 'admin';
                }
                $proRecompute = $this->recomputeOrderProDiscountOnEdit(
                    order: $order,
                    subtotal: $product_price + $total_addon_price,
                    totalPrice: $total_price,
                    moduleType: $store?->module?->module_type,
                    deliveryCharge: (float) $order->delivery_charge,
                );
                $total_price = (float) $proRecompute['total_price'];
                $order->delivery_charge = (float) $proRecompute['delivery_charge'];
                if ($proRecompute['delivery_savings'] > 0) {
                    $order->free_delivery_by = $proRecompute['free_delivery_by'];
                }
                $totalDiscount += (float) $proRecompute['discount'];
            }

            $finalCalculatedTax = Helpers::getFinalCalculatedTax($order_details, $additionalCharges, $totalDiscount, $total_price, $store->id);
            $tax_amount = $finalCalculatedTax['tax_amount'];
            $tax_status = $finalCalculatedTax['tax_status'];
            $taxMap = $finalCalculatedTax['taxMap'];
            $orderTaxIds = data_get($finalCalculatedTax, 'taxData.orderTaxIds', []);
            $taxType = data_get($finalCalculatedTax, 'taxType');
            $order->tax_type = $taxType;
            $order->tax_status = $tax_status;
            $total_tax_amount = $order->tax_status == 'included' ? 0 : $tax_amount;

            if ($store->minimum_order > $product_price + $total_addon_price) {
                DB::rollBack();

                return ['status' => 403, 'code' => 'minimum_order', 'message' => translate('Your order is below the store minimum of :amount.', ['amount' => Helpers::format_currency($store->minimum_order)])];
            }

            if (! $isProCustomer) {
                if (app(FreeDeliveryService::class)->frees(
                    [$store?->zone_id],
                    $store?->module_id,
                    $product_price + $total_addon_price - $coupon_discount_amount - $store_discount_amount,
                )) {
                    $order->delivery_charge = 0;
                    $order->free_delivery_by = 'admin';
                }
            }

            $total_order_ammount = $total_price + $total_tax_amount + $order->delivery_charge + $order->additional_charge;
            $total_order_ammount = $this->applyDeliveryTypeToAmount($order, (float) $total_order_ammount);
            $adjustment = $order->order_amount - $total_order_ammount;

            $order->coupon_discount_amount = $coupon_discount_amount;
            $order->store_discount_amount = $store_discount_amount;
            $order->total_tax_amount = $total_tax_amount;
            $order->order_amount = $total_order_ammount;
            $order->adjusment = $adjustment;

            $order->bogo_discount_amount = round(
                collect($order_details)->sum(fn ($line) => (float) ($line['bogo_free_value'] ?? 0) * (int) ($line['quantity'] ?? 0)),
                config('round_up_to_digit')
            );
            $order->bundle_discount_amount = round(
                collect($order_details)->sum(
                    fn ($line) => data_get($line, 'bundle_group_id')
                        ? (float) ($line['discount_on_item'] ?? 0) * (int) ($line['quantity'] ?? 0)
                        : 0
                ),
                config('round_up_to_digit')
            );
            $order->happy_hour_id = $computed['happy_hour_id'] ?? null;
            $order->discount_on_product_by = $computed['discount_on_product_by'] ?? $order->discount_on_product_by;
            $order->edited = true;
            $order->save();

            foreach ($editLogs as $log) {
                $this->makeEditOrderLogs($order->id, $log, $editedBy);
            }

            if (! empty($deletedIds)) {
                app(OrderDetailService::class)->deleteByIds($deletedIds, $order->id);
            }

            if ($order->order_type !== 'parcel') {
                $taxMapCollection = collect($taxMap);
                foreach ($order_details as $key => $item) {
                    $item_id = $item['item_id'] ?: $item['item_campaign_id'];
                    $index = $taxMapCollection->search(fn ($tax) => $tax['product_id'] == $item_id);
                    if ($index !== false) {
                        $matchedTax = $taxMapCollection->pull($index);
                        $order_details[$key]['tax_status'] = $matchedTax['include'] == 1 ? 'included' : 'excluded';
                        $order_details[$key]['tax_amount'] = $matchedTax['totalTaxamount'];
                    }
                }

                foreach ($order_details as $detail) {
                    $cartId = $detail['cart_id'] ?? null;
                    unset($detail['cart_id']);
                    $detail['order_id'] = $order->id;
                    if ($cartId && isset($originalDetailQtys[$cartId])) {
                        unset($detail['created_at']);
                        $order->details()->where('id', $cartId)->update($detail);
                    } else {
                        $order->details()->insert($detail);
                    }
                }

                $order?->orderTaxes()?->delete();
                if (count($orderTaxIds)) {
                    CalculateTaxService::updateOrderTaxData(
                        orderId: $order->id,
                        orderTaxIds: $orderTaxIds,
                    );
                }

                app(BogoOrderService::class)->syncUsage($order, $order_details);

                $this->adjustEditedStockFromCart($cart, $originalDetailQtys, (int) $order->store_id);
            }

            DB::commit();
        } catch (\Throwable $th) {
            DB::rollBack();
            Log::error($th->getMessage());

            return ['status' => 403, 'code' => 'order_update', 'message' => translate('messages.order_update_failed')];
        }

        return ['status' => 200, 'message' => translate('Updated successfully')];
    }

    public function findVendorEditable(mixed $orderId, array $filters = [], bool $withDetails = false): ?Order
    {
        return $this->findForVendor(
            $orderId,
            $filters,
            $withDetails ? ['details', 'store.module', 'store.vendor', 'payments'] : [],
            true
        );
    }

    public function findForEditResponse(mixed $orderId): ?Order
    {
        return $this->findWithRelations($orderId, [
            'customer', 'details', 'delivery_man', 'payments', 'orderProDiscount',
            'storage', 'store.storage', 'store.store_sub', 'module.storage',
        ]);
    }

    /** Running Orders' status chips (the app's store home), and which statuses each holds. */
    public const VENDOR_RUNNING_TABS = [
        'pending' => ['pending'],
        'confirmed' => ['confirmed', 'accepted'],
        'processing' => ['processing'],
        'ready_for_delivery' => ['handover'],
        'on_the_way' => ['picked_up'],
    ];

    public function getVendorCurrentList(array $filters = [], array $paginate = []): LengthAwarePaginator
    {
        return $this->withRepeatTotals($this->vendorRunningQuery($filters)
            ->when(self::VENDOR_RUNNING_TABS[$filters['status'] ?? ''] ?? null, fn ($query, $statuses) => $query->whereIn('order_status', $statuses))
            ->orderBy('schedule_at', 'desc')
            ->paginate($this->pageSize($paginate), ['*'], 'page', $this->pageNumber($paginate)));
    }

    /** Counts for every Running Orders chip, under the same rules and filters as the list. */
    public function vendorRunningCounts(array $filters = []): array
    {
        $base = $this->vendorRunningQuery($filters)->toBase();

        return ['all' => (clone $base)->count()] + collect(self::VENDOR_RUNNING_TABS)
            ->map(fn ($statuses) => (clone $base)->whereIn('order_status', $statuses)->count())->all();
    }

    private function vendorRunningQuery(array $filters): Builder
    {
        return $this->vendorOrderQuery($filters)
            ->seriesCurrent()
            ->where(fn ($query) => $this->constrainVendorRunning($query, $filters))
            // "Campaign Orders Only": orders with an item from a campaign.
            ->when($filters['campaign_only'] ?? false, fn ($query) => $query->whereHas('details', fn ($detail) => $detail->whereNotNull('item_campaign_id')))
            ->notPos()
            ->notDigitalOrder();
    }

    public function getVendorAllList(array $filters = [], array $paginate = []): LengthAwarePaginator
    {
        return $this->withRepeatTotals($this->vendorOrderQuery($filters)
            ->seriesCurrent()
            ->notPos()
            ->notDigitalOrder()
            ->orderBy('schedule_at', 'desc')
            ->paginate($this->pageSize($paginate), ['*'], 'page', $this->pageNumber($paginate)));
    }

    public function getVendorCompletedList(array $filters = [], array $paginate = []): LengthAwarePaginator
    {
        $status = $filters['status'] ?? 'all';

        return $this->withRepeatTotals($this->vendorOrderQuery($filters)
            ->when(! in_array($status, Order::REPEAT_REFUND_STATUSES, true), fn ($query) => $query->seriesCurrent())
            ->when($status === 'all', fn ($query) => $query->whereIn('order_status', ['refunded', 'delivered']))
            ->when($status !== 'all', fn ($query) => $query->where('order_status', $status))
            ->notPos()
            ->latest()
            ->paginate($this->pageSize($paginate), ['*'], 'page', $this->pageNumber($paginate)), ! in_array($status, Order::REPEAT_REFUND_STATUSES, true));
    }

    public function getVendorCanceledList(array $filters = [], array $paginate = []): LengthAwarePaginator
    {
        return $this->withRepeatTotals($this->vendorOrderQuery($filters)
            ->seriesCurrent()
            ->where('order_status', 'canceled')
            ->notPos()
            ->latest()
            ->paginate($this->pageSize($paginate), ['*'], 'page', $this->pageNumber($paginate)));
    }

    /**
     * One order by id, scopes as the model defines them.
     *
     * Deliberately not findForVendor(): the POS screen reads the id out of its own session, right
     * after placing it, and findForVendor's store filter would be a tightening this refactor has no
     * way to verify (doc section 40).
     */
    public function find(mixed $orderId): ?Order
    {
        return Order::find($orderId);
    }

    public function findForVendor(mixed $orderId, array $filters = [], array $with = [], bool $notPos = false): ?Order
    {
        return Order::whereHas('store.vendor', fn ($query) => $query->where('id', $filters['vendor_id'] ?? null))
            // An employee reaches only the stores they are assigned to; the owner all of theirs.
            ->when(StoreContext::actor() !== null, fn ($query) => $query->whereIn('store_id', StoreContext::accessibleStoreIds()))
            ->with($with)
            ->where('id', Order::seriesOrderId($orderId))
            ->when($notPos, fn ($query) => $query->notPos())
            ->first();
    }

    public function findVendorOrderDetails(mixed $orderId, array $filters = []): array
    {
        $order = $this->findForVendor($orderId, $filters, [
            'customer', 'details', 'orderProDiscount', 'store.storage', 'store.store_sub', 'payments', 'module',
            // A parcel order answers through ParcelOrderResource, which reports both tiers.
            'weight', 'dimension',
        ], notPos: true);

        if (! $order) {
            return ['status_code' => 404, 'code' => 'order_id', 'message' => translate('No data found')];
        }

        if ($order->details?->count()) {
            return ['status_code' => 200, 'order' => $order, 'details' => $order->details];
        }

        if ($order->order_type === 'parcel' || $order->prescription_order == 1) {
            return ['status_code' => 200, 'order' => $order, 'details' => null];
        }

        return ['status_code' => 404, 'code' => 'order', 'message' => translate('No data found')];
    }

    public function updateStatusForVendor(array $data, mixed $vendor): array
    {
        $order = $this->findForVendor($data['order_id'], ['vendor_id' => $vendor->id], ['details.item', 'customer', 'delivery_man', 'store'], notPos: true);

        if (! $order) {
            return ['status_code' => 404, 'code' => 'order_id', 'message' => translate('No data found')];
        }

        // Judged by the order's own store (self-delivery, confirmation rules), not by whichever
        // store the vendor happens to be looking at.
        $store = $order->store;

        $rejection = $this->vendorStatusRejection($order, $store, $data);

        if ($rejection) {
            return $rejection;
        }

        if ($data['status'] === 'delivered' && $order->transaction === null) {
            $this->settleVendorDeliveredOrder($order);
        }

        if ($data['status'] === 'delivered') {
            $this->countVendorDeliveredOrder($order);
            $proof = $this->uploadOrderProof($data['order_proof'] ?? []);

            if ($proof !== []) {
                $order->order_proof = json_encode($proof);
            }
        }

        if (in_array($data['status'], ['canceled', 'delivered'], true)) {
            if ($order->delivery_man) {
                $order->delivery_man->current_orders = $order->delivery_man->current_orders > 1 ? $order->delivery_man->current_orders - 1 : 0;
                $order->delivery_man->save();
            }

            $order->cancellation_reason = $data['reason'] ?? null;
            $order->canceled_by = 'store';

            if ($data['status'] === 'canceled' && $order->order_status !== 'canceled') {
                $this->restoreStock($order);
            }
        } elseif ($order->order_type !== 'parcel' && $data['status'] === 'picked_up') {
            Helpers::sendOrderDeliveryVerificationOtp($order);
        }

        $order->order_status = $data['status'];

        if ($order->order_status === 'processing') {
            $order->processing_time = $data['processing_time'] ?? explode('-', $order['store']['delivery_time'])[0];
        }

        $order[$data['status']] = now();
        $order->save();
        OrderStatusChanged::dispatch($order);

        return ['status_code' => 200, 'message' => 'Status updated'];
    }

    public function sendOtpForVendor(mixed $orderId, mixed $vendor): array
    {
        // Which statuses allow an OTP depends on the order's own store, so find that first.
        $store = $this->findForVendor($orderId, ['vendor_id' => $vendor->id], ['store'], notPos: true)?->store;

        if (! $store) {
            return ['status_code' => 404, 'code' => 'order', 'message' => translate('No data found')];
        }

        $order = $this->byIdQuery($orderId)
            ->whereHas('store.vendor', fn ($query) => $query->where('id', $vendor->id))
            ->with(['customer.storage', 'guest'])
            ->where(fn ($query) => $this->constrainVendorOtp($query, $store))
            ->notPos()
            ->notDigitalOrder()
            ->first();

        if (! $order) {
            return ['status_code' => 404, 'code' => 'order', 'message' => translate('No data found')];
        }

        if ($order->hasOpenEarlierRepeat()) {
            return ['status_code' => 403, 'code' => 'repeat_order', 'message' => $order->repeatLockMessage()];
        }

        OrderDeliveryOtpRequested::dispatch($order);

        return ['status_code' => 200];
    }

    public function findWithDetails(mixed $orderId): mixed
    {
        return $this->findWithRelations($orderId, ['details']);
    }

    public function findWithRelations(mixed $orderId, array $relations = []): ?Order
    {
        return Order::with($relations)->find($orderId);
    }

    /**
     * Place a POS order from the session cart.
     *
     * Moved verbatim out of the 1,278-line Vendor/POSController (Phase 3, doc section 42); it lives
     * here because this service already carries both traits it needs -- PlaceNewOrderTrait for
     * makePosOrderDetails/calculatePosDeliveryFee/the Pro-customer steps, ItemStockTrait for the
     * stock writes.
     *
     * Answers a result rather than a response, so the panel controller keeps the Toastr wording:
     *
     *   ['refusal' => 'no_payment_method'|'cart_empty'|'no_customer'|'max_orders'|'unsubscribed']
     *   ['status_code' => 403, 'code' => ..., 'message' => ...]   makePosOrderDetails' own refusal
     *   ['order' => Order]                                        placed
     *   ['failed' => true]                                        the catch
     */
    public function placePosOrder(array $input): array
    {
        $type      = $input['type'] ?? null;
        $userId    = $input['user_id'] ?? null;
        $amount    = $input['amount'] ?? null;
        $orderType = $input['order_type'] ?? null;

        if(!$type){
            return ['refusal' => 'no_payment_method'];
        }

        if(session()->has('cart') && isset(session()->get('cart')[0]))
        {
            if(count(session()->get('cart')) < 1)
            {
                return ['refusal' => 'cart_empty'];
            }
        }
        else
        {
            return ['refusal' => 'cart_empty'];
        }
        if (session()->has('address')) {
            if(!$userId){
                return ['refusal' => 'no_customer'];
            }
            $address = session()->get('address');
        }

        $hasDeliveryAddress = isset($address)
            && !empty($address['latitude'])
            && !empty($address['longitude']);

        $distance_data = $hasDeliveryAddress ? $address['distance'] : 0;

        $store = Helpers::get_store_data();

        // Home delivery or take away as picked on the POS screen. A home delivery with no
        // customer or no map pin is refused, not quietly saved as a take away. null (the store
        // allows neither) keeps the old rule: customer + pinned address = delivery.
        $posOrderType = $this->posOrderType($store);

        if ($posOrderType === 'take_away') {
            $hasDeliveryAddress = false;
            $distance_data = 0;
        } elseif ($posOrderType === 'delivery' && ! ($userId && $hasDeliveryAddress)) {
            return ['refusal' => 'no_delivery_address'];
        }

        $self_delivery_status = $store->self_delivery_system;
        $store_sub=$store?->store_sub;
        if ($store->is_valid_subscription) {

            $self_delivery_status = $store_sub->self_delivery;

            if($store_sub->max_order != "unlimited" && $store_sub->max_order <= 0){
                return ['refusal' => 'max_orders'];
            }
        } elseif($store->store_business_model == 'unsubscribed'){
            return ['refusal' => 'unsubscribed'];
        }


        $extra_charges = 0;
        $vehicle_id = null;


        if($self_delivery_status != 1){

            $data =  DMVehicle::where(function ($query) use ($distance_data) {
                $query->where('starting_coverage_area', '<=', $distance_data)->where('maximum_coverage_area', '>=', $distance_data)
                ->orWhere(function ($query) use ($distance_data) {
                    $query->where('starting_coverage_area', '>=', $distance_data);
                });
            })
            ->active()
                ->orderBy('starting_coverage_area')->first();

            $extra_charges = (float) (isset($data) ? $data->extra_charges  : 0);
            $vehicle_id = (isset($data) ? $data->id  : null);
        }


        $cart = session()->get('cart');

        $total_addon_price = 0;
        $product_price = 0;
        $store_discount_amount = 0;

        $order_details = [];
        $product_data = [];

        $order = new Order();
        $order->payment_status = $hasDeliveryAddress?'unpaid':'paid';
        if($userId && $hasDeliveryAddress){

            $order->order_status = 'confirmed';
            $order->order_type = 'delivery';
        }else{
            $order->order_status = 'delivered';
            $order->order_type = 'take_away';
        }
        $order->is_pos = 1;
        if($order->order_type == 'take_away'){
            $order->delivered = now();
        }
        $order->distance = $hasDeliveryAddress ? $address['distance'] : 0;
        $order->payment_method = $type;
        $order->store_id = $store->id;
        $order->module_id = Helpers::get_store_data()->module_id;
        $order->user_id = $userId;

        $order->delivery_charge          = 0;
        $order->original_delivery_charge = 0;
        $order->delivery_address = isset($address)?json_encode($address):null;
        $order->dm_vehicle_id = $vehicle_id;
        $order->checked = 1;
        $order->created_at = now();
        $order->schedule_at = now();
        $order->updated_at = now();
        $order->zone_id = $store->zone_id;
        $order->otp = rand(1000, 9999);

        $additionalCharges = [];
        $settings = Helpers::get_business_settings_many([
            'additional_charge_status',
            'additional_charge',
            'extra_packaging_data',
        ]);

        $additional_charge_status  = $settings['additional_charge_status'] ?? null;
        $additional_charge         = $settings['additional_charge'] ?? null;


        $order_details = $this->makePosOrderDetails($cart, null, $store);

        if (data_get($order_details, 'status_code') === 403) {
            // The DB::rollBack() that used to be here had no matching beginTransaction() -- this
            // method never opened one. Laravel's rollBack() returns silently at transaction level
            // 0, so it was a no-op; dropped rather than carried over (doc section 42.3).
            return [
                'status_code' => 403,
                'code' => data_get($order_details, 'code'),
                'message' => data_get($order_details, 'message'),
            ];
        }

        $total_addon_price = $order_details['total_addon_price'];
        $product_price = $order_details['product_price'];
        $store_discount_amount = $order_details['store_discount_amount'];
        $flash_sale_admin_discount_amount = $order_details['flash_sale_admin_discount_amount'];
        $flash_sale_vendor_discount_amount = $order_details['flash_sale_vendor_discount_amount'];
        $product_data = $order_details['product_data'];
        $order_details = $order_details['order_details'];

        $extra_discount_amount=session()->get('extra_discount_amount') ?? 0;



        $total_price = $product_price + $total_addon_price - $store_discount_amount - $flash_sale_admin_discount_amount - $flash_sale_vendor_discount_amount - $extra_discount_amount;
        $totalDiscount = $store_discount_amount + $flash_sale_admin_discount_amount + $flash_sale_vendor_discount_amount + $extra_discount_amount;

        $order->extra_discount_amount = $extra_discount_amount;


        $posCustomer         = $userId ? User::find($userId) : null;
        $isProCustomer       = $posCustomer && (int) $posCustomer->pro_status === 1;
        $pro_discount_amount = 0.0;
        $pro_offer           = ['status' => false, 'benefit' => null];
        if ($isProCustomer) {
            $proApply            = $this->applyProCustomerDiscount(
                $posCustomer->id,
                $product_price + $total_addon_price,
                $total_price,
                $store?->module?->module_type,
            );
            $pro_offer           = $proApply['offer'];
            $pro_discount_amount = (float) $proApply['discount'];
            $total_price         = (float) $proApply['total_price'];
            $totalDiscount      += $pro_discount_amount;
        }


        // Undiscounted base+surge -- a Pro customer's delivery-fee benefit is applied later,
        // after applySaverToOrder(), as the last step against whatever the charge has become by
        // then. See calculatePosDeliveryFee()'s own docblock for why: applying it here, before
        // Express/Slightly Delay's own adjustment, composed the two in the wrong order.
        $pro_delivery_savings = 0.0;
        if ($hasDeliveryAddress) {
            $pos_delivery_calc = $this->calculatePosDeliveryFee(
                $store,
                $order->distance,
                $address['area_id'] ?? null,
                $address['zip_code_id'] ?? null,
            );
            $order->delivery_charge          = $pos_delivery_calc['original_delivery_charge'];
            $order->original_delivery_charge = $pos_delivery_calc['original_delivery_charge'];
            $order->surge_amount             = round((float) $pos_delivery_calc['surge_amount'], config('round_up_to_digit'));
        } else {
            $order->delivery_charge          = 0;
            $order->original_delivery_charge = 0;
            $order->surge_amount             = 0;
        }

        $finalCalculatedTax =  Helpers::getFinalCalculatedTax($order_details, $additionalCharges, $totalDiscount, $total_price, $store->id);
        $order->flash_admin_discount_amount = round($flash_sale_admin_discount_amount, config('round_up_to_digit'));
        $order->flash_store_discount_amount = round($flash_sale_vendor_discount_amount, config('round_up_to_digit'));

        $tax_amount = $finalCalculatedTax['tax_amount'];
        $tax_status = $finalCalculatedTax['tax_status'];
        $taxMap = $finalCalculatedTax['taxMap'];
        $orderTaxIds = data_get($finalCalculatedTax ,'taxData.orderTaxIds',[] );
        $taxType=  data_get($finalCalculatedTax ,'taxType');
        $order->tax_type = $taxType;
        $order->tax_status = $tax_status;

        try {
            $order->store_discount_amount= $store_discount_amount;
            $order->tax_percentage = 0;
            $order->total_tax_amount = $tax_amount;
            if ($hasDeliveryAddress) {
                $pos_eligible_amount = max(0, $product_price + $total_addon_price - $store_discount_amount - ($flash_sale_admin_discount_amount ?? 0) - ($flash_sale_vendor_discount_amount ?? 0) - $extra_discount_amount);
                $pos_effective_delivery = $this->effectiveFee(
                    (float) $order->delivery_charge,
                    $store,
                    $pos_eligible_amount,
                    $this->resolveCouponCodeFromSession(),
                );
                if ($pos_effective_delivery['is_free']) {

                    $order->delivery_charge  = 0;
                    $order->surge_amount     = 0;
                    $order->free_delivery_by = $pos_effective_delivery['free_by'];
                    $pro_delivery_savings    = 0.0;
                }
            }

            $order->order_amount = $total_price + $tax_amount + $order->delivery_charge;
            $this->applySaverToOrder($order, (int) $order->module_id, (int) $order->zone_id, (float) $order->delivery_charge, (bool) $self_delivery_status);

            // Pro customer's delivery-fee benefit, applied last: against the delivery fee as the
            // vendor actually set it up -- Express premium or Slightly Delay reduction already
            // folded in, not the pre-saver base -- so a Slightly Delay order isn't discounted as
            // if the customer were still being charged the undiscounted fee, matching what the
            // address modal and delivery-type picker showed the vendor. applyProCustomerDeliveryFee()
            // itself no-ops when the benefit type isn't 'delivery_fee' or the charge is already 0.
            if ($isProCustomer) {
                $netDeliveryFee = (float) $order->delivery_charge + match ($order->delivery_type) {
                    \App\Models\ModuleZoneDeliveryOption::TYPE_EXPRESS => (float) $order->delivery_type_charge,
                    \App\Models\ModuleZoneDeliveryOption::TYPE_SLIGHTLY_DELAY => -(float) $order->delivery_type_charge,
                    default => 0.0,
                };
                $proDeliveryApply = $this->applyProCustomerDeliveryFee(
                    $pro_offer,
                    $netDeliveryFee,
                    $total_price,
                    $order->free_delivery_by,
                    $store?->module?->module_type,
                );
                $pro_delivery_savings = (float) ($proDeliveryApply['savings'] ?? 0);
                if ($pro_delivery_savings > 0) {
                    // Savings taken off the pre-saver base, NOT off $netDeliveryFee's own
                    // returned figure -- delivery_type_charge stays a separate, untouched amount
                    // that applySaverToOrder() has already folded into order_amount above, so
                    // subtracting the discount from the net fee here would double-count it.
                    $order->delivery_charge  = (float) $order->delivery_charge - $pro_delivery_savings;
                    $order->free_delivery_by = $proDeliveryApply['free_delivery_by'] ?? $order->free_delivery_by;
                    $order->order_amount    -= $pro_delivery_savings;
                }
            }

            if($type == 'card'){

                $order->adjusment = 0;
            }else{
                $order->adjusment = $amount - ((float) $order->order_amount);

            }
            $order->payment_method = $type;
            $order->save();


            if ($isProCustomer && ($pro_offer['status'] ?? false)) {
                $amountSaved = $pro_discount_amount > 0 ? $pro_discount_amount : $pro_delivery_savings;
                if ($amountSaved > 0) {
                    $this->recordOrderProDiscount(
                        orderId: (int) $order->id,
                        userId: (int) $posCustomer->id,
                        proOffer: $pro_offer,
                        amountSaved: (float) $amountSaved,
                        originalDeliveryCharge: $order->original_delivery_charge ?? null,
                        moduleType: $store?->module?->module_type,
                    );
                }
            }

            if ($orderType !== 'parcel') {
                $taxMapCollection = collect($taxMap);
                foreach ($order_details as $key => $item) {
                    $order_details[$key]['order_id'] = $order->id;

                    if ($item['item_id']) {
                        $item_id = $item['item_id'];
                    } else {
                        $item_id = $item['item_campaign_id'];
                    }
                    $index = $taxMapCollection->search(function ($tax) use ($item_id) {
                        return $tax['product_id'] == $item_id;
                    });
                    if ($index !== false) {
                        $matchedTax = $taxMapCollection->pull($index);
                        $order_details[$key]['tax_status'] = $matchedTax['include'] == 1 ? 'included' : 'excluded';
                        $order_details[$key]['tax_amount'] = $matchedTax['totalTaxamount'];
                    }
                }

                OrderDetail::insert($order_details);
                if (count($orderTaxIds)) {
                    \Modules\TaxModule\Services\CalculateTaxService::updateOrderTaxData(
                        orderId: $order->id,
                        orderTaxIds: $orderTaxIds,
                    );
                }
                if (count($product_data) > 0) {
                    foreach ($product_data as $item) {
                        self::updateItemStock($item['item'], $item['quantity'], $item['variant'])->save();
                        if ($item['item'] instanceof Item) {
                            self::updateFlashSaleStock($item['item'], $item['quantity'])?->save();
                        }
                    }
                }
                $store->increment('total_order');
            }

            session()->forget([
                'cart',
                'tax_amount',
                'tax_included',
                'tax_include',
                'extra_discount_amount',
                'extra_discount_type',
                'extra_discount',
                'address',
                'cart_product_ids',
                'customer_id',
                'delivery_type',
                'delivery_type_charge',
                'pos_pro_discount',
                'pos_pro_benefit_type',
                'pos_pro_delivery_offer_type',
                'pos_pro_delivery_percentage',
                'pos_pro_min_order_amount',
                'pos_pro_min_order_status',
            ]);
            session(['last_order' => $order->id]);
            try {
                if ($order->order_status == 'confirmed' && $order->user) {
                    OrderStatusChanged::dispatch($order);
                }

                $store?->consumeSubscriptionOrder();
            } catch (\Throwable $e) {
                report($e);
            }

            return ['order' => $order];
        } catch (\Exception $e) {
            Log::error('vendor.pos_controller.place_order_failed', [
                'error' => $e->getMessage(),
                'file' => $e->getFile().':'.$e->getLine(),
            ]);
        }
        return ['failed' => true];
    }

    public function moduleOrderCounts(bool $isParcel, mixed $moduleId, array $select, array $bindings, bool $seriesCurrent = false): mixed
    {
        return $this->rawCounts(
            Order::when($isParcel, fn ($query) => $query->ParcelOrder(), fn ($query) => $query->StoreOrder())
                ->module($moduleId)
                ->when($seriesCurrent, fn ($query) => $query->seriesCurrent()),
            implode(', ', $select),
            $bindings
        );
    }

    /**
     * Conditional aggregates over one store's orders.
     *
     * `$filters` optionally narrows the window: `today` or `this_month`. The vendor sidebar passes
     * neither, so its query is unchanged; the dashboard's period switch passes one of them.
     */
    public function storeOrderCounts(mixed $storeId, string $select, array $bindings, array $filters = []): mixed
    {
        $query = Order::where('store_id', $storeId)->StoreOrder()->NotDigitalOrder();

        if ($filters['today'] ?? false) {
            $query->whereDate('created_at', Carbon::today());
        }

        if ($filters['this_month'] ?? false) {
            $query->whereMonth('created_at', Carbon::now());
        }

        if ($filters['series_current'] ?? false) {
            $query->seriesCurrent();
        }

        return $this->rawCounts($query, $select, $bindings);
    }

    /**
     * The two badge counts the vendor dashboard polls for: orders the store has not looked at yet.
     *
     * `$takeAwayOnly` reflects the installation's own rule — when the store neither confirms its
     * own orders nor self-delivers, only take-away orders are its to act on.
     */
    public function unseenStoreOrderCounts(mixed $storeId, bool $takeAwayOnly): array
    {
        $pending = Order::seriesCurrent()->where(['checked' => 0, 'store_id' => $storeId])->where('order_status', 'pending');

        if ($takeAwayOnly) {
            $pending->where('order_type', 'take_away');
        }

        return [
            'pending' => $pending->count(),
            'confirmed' => Order::seriesCurrent()->where(['checked' => 0, 'store_id' => $storeId])
                ->whereIn('order_status', ['confirmed', 'accepted'])
                ->whereNotNull('confirmed')
                ->count(),
        ];
    }

    public function countScheduledForStore(mixed $storeId, string $activeRaw): int
    {
        return Order::where('store_id', $storeId)
            ->StoreOrder()
            ->Scheduled()
            ->seriesCurrent()
            ->whereRaw($activeRaw)
            ->count();
    }

    private function customerOrderQuery(mixed $userId, mixed $orderId): Builder
    {
        return Order::where('user_id', $userId)->where('id', Order::seriesOrderId($orderId));
    }

    private function byIdQuery(mixed $orderId): Builder
    {
        return Order::where('id', $orderId);
    }

    private function deliveryManOrderQuery(array $filters): Builder
    {
        return Order::where(['id' => $filters['order_id'] ?? null, 'delivery_man_id' => $filters['delivery_man_id'] ?? null]);
    }

    private function rawCounts(mixed $query, string $select, array $bindings): mixed
    {
        return $query->toBase()->selectRaw($select, $bindings)->first();
    }

    /**
     * The orders a vendor's own courier may carry (decision #33, revised 2026-10-18): from any
     * store of their vendor that sits in their zone and runs its own delivery. No per-store
     * assignment -- the zone decides.
     */
    private function vendorCourierOrders(Builder $query, DeliveryMan $deliveryMan): Builder
    {
        return $query->whereHas('store', fn ($store) => $store->runsOwnDelivery()
            ->where('stores.vendor_id', $deliveryMan->vendor_id)
            ->where('stores.zone_id', $deliveryMan->zone_id));
    }

    private function findAssignableForDeliveryMan(mixed $orderId): ?Order
    {
        return $this->byIdQuery($orderId)->whereNull('delivery_man_id')->dmOrder()->first();
    }

    private function storeTaxOrderQuery(array $filters): Builder
    {
        $terms = $this->searchTerms($filters);
        [$startDate, $endDate] = [$filters['start_date'] ?? null, $filters['end_date'] ?? null];

        return Order::with([
            'orderTaxes' => fn (MorphMany $query) => $query
                ->where('order_type', Order::class)
                ->select('id', 'order_id', 'tax_name', 'tax_amount', 'tax_type'),
            'module:id,module_type',
            'storage',
        ])
            ->whereIn('store_id', (array) ($filters['store_id'] ?? []))
            ->when($terms !== [], fn ($query) => $query->where(fn ($inner) => $this->orLikeAny($inner, 'id', $terms)))
            ->whereIn('order_status', self::TAXABLE_STATUSES)
            ->when($startDate && $endDate, fn ($query) => $this->deliveredBetween($query, $startDate, $endDate))
            ->select(['id', 'module_id', 'order_amount', 'total_tax_amount', 'order_type', 'created_at', 'order_status', 'payment_status'])
            ->latest('created_at');
    }

    /**
     * The VAT report dates an order by its delivery -- its transaction -- as the earning report
     * does, so both show the same tax for the same period (QA vendor panel row 34).
     */
    private function deliveredBetween(mixed $query, mixed $startDate, mixed $endDate): mixed
    {
        return $query->whereExists(fn ($transaction) => $transaction->select(DB::raw(1))
            ->from('order_transactions')
            ->whereColumn('order_transactions.order_id', 'orders.id')
            ->whereBetween('order_transactions.created_at', [$startDate, $endDate]));
    }

    private function searchTerms(array $filters): array
    {
        return array_filter(explode(' ', $filters['search'] ?? ''));
    }

    private function orLikeAny(mixed $query, string $column, array $terms): mixed
    {
        foreach ($terms as $term) {
            $query->orWhere($column, 'like', "%{$term}%");
        }

        return $query;
    }

    private function deliveryManQuery(array $filters, array $allowedStatuses): Builder
    {
        $requested = $filters['order_status'] ?? null;

        return Order::with($this->deliveryManRelations())
            ->where('delivery_man_id', $filters['delivery_man_id'] ?? null)
            ->dmOrder()
            ->when(
                $requested && $requested !== 'all',
                fn ($query) => $query->when(
                    in_array($requested, $allowedStatuses, true),
                    fn ($inner) => $inner->where('order_status', $requested)
                ),
                fn ($query) => $query->whereIn('order_status', $allowedStatuses)
            );
    }

    private function statusChangeGuard(Order $order, array $data): ?array
    {
        $status = $data['status'] ?? null;

        if ($order->hasOpenEarlierRepeat()) {
            return $this->failure(403, 'repeat_order', $order->repeatLockMessage());
        }

        if ($status === 'confirmed' && BusinessRules::storeConfirmsOrder()) {
            return $this->failure(403, 'order-confirmation-model', translate('messages.Order confirmation warning'));
        }

        if ($status === 'canceled' && ! BusinessRules::canceledByDeliveryman()) {
            return $this->failure(403, 'status', translate('messages.You can not cancel a order'));
        }

        if ($order->confirmed && $status === 'canceled') {
            return $this->failure(403, 'delivery-man', translate('messages.Order can not cancle after confirm'));
        }

        if (BusinessRules::deliveryVerificationEnabled() && $status === 'delivered' && $order->otp != ($data['otp'] ?? null)) {
            return $this->failure(406, 'otp', translate('Otp Not matched'));
        }

        return null;
    }

    private function completeDelivery(DeliveryMan $deliveryMan, Order $order, array $data): ?array
    {
        if ($order->transaction === null) {
            $unpaid = app(OrderPaymentService::class)->findUnpaidForOrder($order->id);
            $isCash = $order->payment_method === 'cash_on_delivery' || $unpaid?->payment_method === 'cash_on_delivery';
            $receivedBy = $isCash ? ($deliveryMan->type !== 'zone_wise' ? 'store' : 'deliveryman') : 'admin';

            if (! $this->createOrderTransaction($order, $receivedBy, null)) {
                return $this->failure(406, 'error', translate('messages.Faield to create order transaction'));
            }

            $order->payment_status = 'paid';
            $this->recordDeliverymanLoyaltyPoint(
                deliveryManId: $deliveryMan->id,
                amount: $order->order_amount,
                transactionType: 'earn_on_order_completion',
                pointConversionType: 'credit',
                reference: $order->id
            );
        }

        $order->transaction?->update(['delivery_man_id' => $deliveryMan->id]);

        $order->details->each(fn ($detail) => $detail->food?->increment('order_count'));
        $order?->customer?->increment('order_count');

        $deliveryMan->current_orders = $deliveryMan->current_orders > 1 ? $deliveryMan->current_orders - 1 : 0;
        $deliveryMan->save();
        $deliveryMan->increment('order_count');

        $order->store?->increment('order_count');
        $order->parcel_category?->increment('orders_count');

        if (! empty($data['order_proof'])) {
            $order->order_proof = json_encode(array_map(
                fn ($image) => ['img' => FileStorage::upload('order/', $image), 'storage' => FileStorage::getDisk()],
                $data['order_proof']
            ));
        }

        $this->markUnpaidOrderPaymentPaid(orderId: $order->id, paymentMethod: $order->payment_method);

        return null;
    }

    private function cancelForDeliveryMan(Order $order, array $data): void
    {
        if ($order->delivery_man) {
            $order->delivery_man->current_orders = $order->delivery_man->current_orders > 1 ? $order->delivery_man->current_orders - 1 : 0;
            $order->delivery_man->save();
        }

        $hasStock = config('module.'.$order->module->module_type)['stock'];
        $hasFlashDiscount = $order->flash_admin_discount_amount > 0 && $order->flash_store_discount_amount > 0;

        if ($hasStock || $hasFlashDiscount) {
            foreach ($order->details as $detail) {
                if ($hasStock) {
                    $variation = json_decode($detail->variation, true);
                    self::updateItemStock($detail->stockItem($order), -$detail->quantity, $variation[0]['type'] ?? null)?->save();
                }

                if ($hasFlashDiscount) {
                    self::updateFlashSaleStock($detail->item, $detail->quantity, true)?->save();
                }
            }
        }

        if ($order->is_guest == 0) {
            $this->refundBeforeDelivered($order);
        }

        $order->cancellation_reason = $data['reason'] ?? null;
        $order->canceled_by = 'deliveryman';
    }

    private function failure(int $statusCode, string $code, mixed $message): array
    {
        return ['status_code' => $statusCode, 'code' => $code, 'message' => $message];
    }

    private function deliveryManRelations(bool $detail = false): array
    {
        $relations = [
            'customer.storage',
            'store.storage',
            'store.store_sub',
            'parcel_category.storage',
            'weight',
            'dimension',
            'storage',
            'details',
            'orderProDiscount',
            'module.storage',
        ];

        return $detail ? array_merge($relations, ['payments', 'parcelCancellation']) : $relations;
    }

    private function ownedQuery(array $filters = []): Builder
    {
        return Order::where('user_id', $filters['user_id'] ?? null)
            ->NotHiddenForCustomer()
            ->when(is_numeric($filters['module_id'] ?? null), fn ($query) => $query->where('module_id', $filters['module_id']))
            ->when(($filters['is_guest'] ?? 1) === 0, fn ($query) => $query->where('is_guest', 0))
            ->Notpos();
    }

    /**
     * What the customer has already reviewed on an order, so the app can keep its Review button
     * until everything is done. A pharmacy store review is the one with no item_id; the
     * deliveryman flag is false when the order has no deliveryman.
     */
    private function reviewFlags(): array
    {
        return [
            'reviews as is_store_reviewed' => fn ($query) => $query->whereNull('item_id'),
            'dmReviews as is_dm_reviewed' => fn ($query) => $query->whereColumn($query->qualifyColumn('delivery_man_id'), 'orders.delivery_man_id'),
        ];
    }

    private function listRelations(bool $fullList = true): array
    {
        $relations = [
            // store_business_model: see the note on the same column in lastOrders() above.
            'store:id,name,slug,logo,phone,module_id,store_business_model',
            'store.storage',
            'module:id,module_type',
            'delivery_man:id,f_name,l_name,phone,image',
            'delivery_man.rating',
            'delivery_man.last_location',
            'delivery_man.storage',
            'parcel_category',
            'parcel_category.storage',
            'weight',
            'dimension',
            'orderProDiscount',
        ];

        if (! $fullList) {
            return $relations;
        }

        return array_merge($relations, [
            'refund:order_id,admin_note,customer_note,image,customer_reason',
            // bogo_group_id/bundle_group_id: see the note on the same select in
            // getRecentDeliveredList() -- Order::can_reorder reads them off the details.
            'details:id,order_id,item_id,quantity,item_campaign_id,bogo_group_id,bundle_group_id',
            'details.item:id,name,image,store_id,unit_id',
            'details.item.storage',
        ]);
    }

    private function moduleFeedQuery(Builder $base, string $column, array $closed, ?string $type): Builder
    {
        return $base
            ->NotHiddenForCustomer()
            ->when($type === 'previous', fn ($query) => $query->whereIn($column, $closed))
            ->when($type === 'running', fn ($query) => $query->whereNotIn($column, $closed));
    }

    private function moduleStatusCounts(Builder $base, string $column, array $closed): array
    {
        $placeholders = implode(',', array_fill(0, count($closed), '?'));

        $row = $base->NotHiddenForCustomer()
            ->selectRaw('COUNT(*) as all_count')
            ->selectRaw("SUM(CASE WHEN $column IN ($placeholders) THEN 1 ELSE 0 END) as previous_count", $closed)
            ->selectRaw("SUM(CASE WHEN $column NOT IN ($placeholders) THEN 1 ELSE 0 END) as running_count", $closed)
            ->first();

        return [
            'all_count' => (int) ($row->all_count ?? 0),
            'previous_count' => (int) ($row->previous_count ?? 0),
            'running_count' => (int) ($row->running_count ?? 0),
        ];
    }

    private function tripBaseQuery(array $filters = []): Builder
    {
        return app(TripsService::class)->baseQuery($filters);
    }

    private function runningRideQuery(mixed $userId): Builder
    {
        return RideRequest::where('customer_id', $userId)
            ->where(fn ($query) => $query
                ->whereNotIn('current_status', self::RIDE_CLOSED_STATUSES)
                ->orWhere(fn ($unpaid) => $unpaid
                    ->whereNotNull('driver_id')
                    ->where(fn ($cancelled) => $cancelled->where('cancelled_by', '!=', 'driver')->orWhereNull('cancelled_by'))
                    ->whereIn('current_status', self::RIDE_CLOSED_STATUSES)
                    ->where('payment_status', 'unpaid')))
            ->selectRaw("id, 'ride' as order_type, current_status as status, created_at");
    }

    private function runningTripQuery(mixed $userId): Builder
    {
        return app(TripsService::class)->runningQuery($userId, self::TRIP_CLOSED_STATUSES);
    }

    private function restoreStock(Order $order): void
    {
        $hasStock = config('module.'.$order->module->module_type)['stock'] ?? false;
        $hasFlashDiscount = $order->flash_admin_discount_amount > 0 && $order->flash_store_discount_amount > 0;

        if (! $hasStock && ! $hasFlashDiscount) {
            return;
        }

        foreach ($order->details as $detail) {
            if ($hasStock) {
                $variation = json_decode($detail->variation, true);
                self::updateItemStock(
                    $detail->stockItem($order),
                    -$detail->quantity,
                    empty($variation) ? null : $variation[0]['type']
                )?->save();
            }

            if ($hasFlashDiscount) {
                self::updateFlashSaleStock($detail->item, $detail->quantity, true)?->save();
            }
        }
    }

    private function findLatestUnpaid(mixed $userId): ?Order
    {
        return Order::where('user_id', $userId)
            ->where('created_at', '>=', now()->subMonths(self::UNPAID_WINDOW_MONTHS))
            ->whereIn('order_status', self::UNPAID_STATUSES)
            ->whereNotIn('payment_method', self::SETTLED_METHODS)
            ->where(function ($query) {
                $query->where(function ($partial) {
                    $partial->where('payment_method', 'partial_payment')
                        ->whereHas('payments', fn ($payment) => $payment->where('payment_status', 'unpaid')
                            ->whereNotIn('payment_method', self::SETTLED_METHODS));
                })
                    ->orWhere(function ($offline) {
                        $offline->where('payment_method', 'offline_payment')->whereDoesntHave('offline_payments');
                    })
                    ->orWhere(function ($digital) {
                        $digital->whereNotIn('payment_method', [...self::SETTLED_METHODS, 'partial_payment', 'offline_payment']);
                    });
            })
            ->first();
    }

    private function loadPaymentContext(Order $order): Order
    {
        $order->load([
            'zone' => fn ($query) => $query->select('id', 'cash_on_delivery', 'digital_payment', 'offline_payment'),
            'module' => fn ($query) => $query->withoutGlobalScope('translate')->select('id', 'module_type')
                ->with(['zones' => fn ($zone) => $zone->select('zones.id')->where('zones.id', $order->zone_id)]),
        ]);

        return $order;
    }

    private function adjustEditedStockFromCart($cart, array $originalDetailQtys, int $storeId): void
    {
        $stockProducts = app(ItemService::class)->getStockProductsByIds(collect($cart)->pluck('item_id')->filter()->unique()->values()->all());

        foreach ($cart as $c) {
            if (empty($c['item_id'])) {
                continue;
            }

            $stockProduct = $stockProducts[$c['item_id']] ?? null;
            if (! $stockProduct || ! $stockProduct->module) {
                continue;
            }
            if (! data_get(config('module.'.$stockProduct->module->module_type), 'stock', false)) {
                continue;
            }

            $variationDecoded = is_string($c['variation']) ? (json_decode($c['variation'], true) ?: []) : (is_array($c['variation']) ? $c['variation'] : []);
            $variantType = (isset($variationDecoded[0]['type']) && $variationDecoded[0]['type'] !== '') ? $variationDecoded[0]['type'] : null;

            $wasKept = ! empty($c['status']);
            $originalQty = (isset($c->id) && isset($originalDetailQtys[$c->id])) ? (int) $originalDetailQtys[$c->id] : 0;

            $delta = $wasKept ? (int) $c['quantity'] - $originalQty : -$originalQty;
            if ($delta === 0) {
                continue;
            }

            if ($stockProduct->module->module_type === 'pharmacy') {
                app(PharmacyStoreItemService::class)->adjustStock($storeId, $c['item_id'], $variantType, $delta);
            } else {
                self::updateItemStock($stockProduct, $delta, $variantType)?->save();
            }
            if ($delta > 0) {
                self::updateFlashSaleStock($stockProduct, $delta)?->save();
            } else {
                self::updateFlashSaleStock($stockProduct, abs($delta), true)?->save();
            }
        }
    }

    private function vendorOrderQuery(array $filters): Builder
    {
        // With a store (the app's storeId header) its orders; without, every store of the vendor.
        return Order::whereHas('store.vendor', fn ($query) => $query->where('id', $filters['vendor_id'] ?? null))
            ->when($filters['store_id'] ?? null, fn ($query, $storeId) => $query->where('store_id', $storeId))
            ->with([
                'customer.storage', 'storage', 'module.storage', 'store.storage', 'store.store_sub', 'orderProDiscount',
                'details' => fn ($query) => $query->select('id', 'order_id', 'item_campaign_id'),
            ]);
    }

    private function constrainVendorRunning($query, array $filters): void
    {
        if (BusinessRules::storeConfirmsOrder() || ($filters['sub_self_delivery'] ?? false)) {
            $query->whereIn('order_status', ['accepted', 'pending', 'confirmed', 'processing', 'handover', 'picked_up']);

            return;
        }

        $query->whereIn('order_status', ['confirmed', 'processing', 'handover', 'picked_up'])
            ->orWhere(fn ($inner) => $inner->whereNotNull('confirmed')->where('order_status', 'accepted'))
            ->orWhere(fn ($inner) => $inner->where('payment_status', 'paid')->where('order_status', 'accepted'))
            ->orWhere(fn ($inner) => $inner->where('order_status', 'pending')->where('order_type', 'take_away'));
    }

    private function vendorStatusRejection(Order $order, mixed $store, array $data): ?array
    {
        if ($order->repeatLockBlocks($data['status'] ?? null)) {
            return ['status_code' => 403, 'code' => 'repeat_order', 'message' => $order->repeatLockMessage()];
        }

        if ($order->delivered !== null) {
            return ['status_code' => 403, 'code' => 'status', 'message' => translate('messages.Cannot change status after delivered')];
        }

        if (($data['status'] ?? null) === 'canceled') {
            if (! BusinessRules::canceledByStore()) {
                return ['status_code' => 403, 'code' => 'status', 'message' => translate('messages.You can not cancel a order')];
            }

            if ($order->confirmed) {
                return ['status_code' => 403, 'code' => 'status', 'message' => translate('messages.You can not cancel after confirm')];
            }
        }

        if ($data['status'] === 'confirmed' && ! $store->sub_self_delivery
            && BusinessRules::deliverymanConfirmsOrder()
            && $order->order_type !== 'take_away' && ! $order->is_pos) {
            return ['status_code' => 403, 'code' => 'order-confirmation-model', 'message' => translate('messages.Order confirmation warning')];
        }

        if ($order->picked_up !== null) {
            return ['status_code' => 403, 'code' => 'status', 'message' => translate('messages.You can not change status after picked up by delivery man')];
        }

        if ($data['status'] === 'delivered' && $order->order_type !== 'take_away' && ! $order->is_pos && ! $store->sub_self_delivery) {
            return ['status_code' => 403, 'code' => 'status', 'message' => translate('messages.You can not delivered delivery order')];
        }

        if (BusinessRules::deliveryVerificationEnabled() && $data['status'] === 'delivered' && $order->otp != ($data['otp'] ?? null)) {
            return ['status_code' => 403, 'code' => 'otp', 'message' => 'Not matched'];
        }

        return null;
    }

    private function settleVendorDeliveredOrder(Order $order): void
    {
        $unpaidMethod = app(OrderPaymentService::class)->findUnpaidForOrder($order->id)?->payment_method ?? 'digital_payment';
        $receiver = $order->payment_method === 'cash_on_delivery' || $unpaidMethod === 'cash_on_delivery' ? 'store' : 'admin';

        $this->createOrderTransaction($order, $receiver, null);

        if ($order->delivery_man_id) {
            $this->recordDeliverymanLoyaltyPoint(
                deliveryManId: $order->delivery_man_id,
                amount: $order->order_amount,
                transactionType: 'earn_on_order_completion',
                pointConversionType: 'credit',
                reference: $order->id
            );
        }

        $order->payment_status = 'paid';
        $this->markUnpaidOrderPaymentPaid(orderId: $order->id, paymentMethod: $order->payment_method);
    }

    private function countVendorDeliveredOrder(Order $order): void
    {
        $order->details->each(fn ($detail) => $detail->item?->increment('order_count'));

        if ($order->is_guest == 0) {
            $order->customer?->increment('order_count');
        }

        $order->store?->increment('order_count');
    }

    private function uploadOrderProof(array $files): array
    {
        $images = [];

        foreach ($files as $file) {
            $images[] = ['img' => FileStorage::upload('order/', $file), 'storage' => FileStorage::getDisk()];
        }

        return $images;
    }

    private function constrainVendorOtp($query, mixed $store): void
    {
        if (BusinessRules::storeConfirmsOrder() || $store->sub_self_delivery) {
            $query->whereIn('order_status', ['accepted', 'pending', 'confirmed', 'processing', 'handover', 'picked_up']);

            return;
        }

        $query->whereIn('order_status', ['confirmed', 'processing', 'handover', 'picked_up'])
            ->orWhere(fn ($inner) => $inner->where('payment_status', 'paid')->where('order_status', 'accepted'))
            ->orWhere(fn ($inner) => $inner->where('order_status', 'pending')->where('order_type', 'take_away'));
    }

    private function cartRequest(array $payload): object
    {
        return new class($payload)
        {
            public function __construct(private array $payload) {}

            public function input(string $key, mixed $default = null): mixed
            {
                return $this->payload[$key] ?? $default;
            }

            public function file(string $key): mixed
            {
                return $this->payload[$key] ?? null;
            }
        };
    }

    public function promotionLockedRefusal(Request $request): ?JsonResponse
    {
        if (! isset($request->cart_item_key)) {
            return null;
        }

        $existing = $request->session()->get('order_cart', collect([]))[$request->cart_item_key] ?? null;

        if (! $existing) {
            return null;
        }

        if (data_get($existing, 'bogo_group_id')) {
            return response()->json([
                'data' => 'bogo_locked',
                'message' => translate('A BOGO offer can only have its quantity changed'),
            ]);
        }

        if (data_get($existing, 'bundle_group_id')) {
            return response()->json([
                'data' => 'bundle_locked',
                'message' => translate('messages.a bundle can only have its quantity changed'),
            ]);
        }

        return null;
    }

    /**
     * The vendor **panel**'s order list filter, shared by the list screen and its export.
     *
     * Not `getVendorCurrentList()` / `vendorRunningQuery()`: those are the vendor *API*'s Running
     * Orders tabs, keyed by `VENDOR_RUNNING_TABS`. The panel's tabs are different names over
     * different rules (`cooking`, `item_on_the_way`, `ready_for_delivery`, `searching_for_
     * deliverymen`, ...), so the two are kept apart under D15.
     *
     * `$allExclusions` is the one place the list screen and the export genuinely disagree: on the
     * `all` tab the screen also hides `accepted` orders and the export shows them. That was true
     * before this was shared and is preserved rather than settled, so neither surface changes.
     *
     * @param  array<int, string>  $allExclusions
     */
    private function applyVendorPanelOrderFilter(mixed $query, ?string $status, ?string $search, array $allExclusions): mixed
    {
        $key = explode(' ', (string) $search);

        return $query->when($status == 'repeat', fn ($query) => $query->whereNotNull('repeat_type'))
            ->when($status == 'searching_for_deliverymen', function($query){
                return $query->SearchingForDeliveryman();
            })
            ->when($status == 'confirmed', function($query){
                return $query->whereIn('order_status',['confirmed', 'accepted'])->whereNotNull('confirmed');
            })
            ->when($status == 'pending', function($query){
                if(BusinessRules::storeConfirmsOrder() || Helpers::get_store_data()->sub_self_delivery)
                {
                    return $query->where('order_status','pending');
                }
                else
                {
                    return $query->where('order_status','pending')->where('order_type', 'take_away');
                }
            })
            ->when($status == 'cooking', function($query){
                return $query->where('order_status','processing');
            })
            ->when($status == 'item_on_the_way', function($query){
                return $query->where('order_status','picked_up');
            })
            ->when($status == 'delivered', function($query){
                return $query->Delivered();
            })
            ->when($status == 'ready_for_delivery', function($query){
                return $query->where('order_status','handover');
            })
            ->when($status == 'refund_requested', function($query){
                return $query->Refund_requested();
            })
            ->when($status == 'refunded', function($query){
                return $query->Refunded();
            })
            ->when($status == 'scheduled', function($query){
                return $query->Scheduled()->where(function($q){
                    if(BusinessRules::storeConfirmsOrder() || Helpers::get_store_data()->sub_self_delivery)
                    {
                        $q->whereNotIn('order_status',['failed','canceled', 'refund_requested', 'refunded']);
                    }
                    else
                    {
                        $q->whereNotIn('order_status',['pending','failed','canceled', 'refund_requested', 'refunded'])->orWhere(function($query){
                            $query->where('order_status','pending')->where('order_type', 'take_away');
                        });
                    }

                });
            })
            ->when($status == 'all', function($query) use ($allExclusions){
                return $query->where(function($query) use ($allExclusions){
                    $query->whereNotIn('order_status',(BusinessRules::storeConfirmsOrder()|| Helpers::get_store_data()->sub_self_delivery)?['failed','canceled', 'refund_requested', 'refunded']:$allExclusions)
                    ->orWhere(function($query){
                        return $query->where('order_status','pending')->where('order_type', 'take_away');
                    });
                });
            })
            ->when(in_array($status, ['pending','confirmed']), function($query){
                return $query->OrderScheduledIn(30);
            })
            ->when(request()?->search, function ($query) use ($key) {
                return $query->where(function ($q) use ($key) {
                    foreach ($key as $value) {
                        $q->orWhere('id', 'like', "%{$value}%")
                            ->orWhere('display_id', 'like', "%{$value}%")
                            ->orWhere('parent_order_id', 'like', "%{$value}%")
                            ->orWhere('order_status', 'like', "%{$value}%")
                            ->orWhere('transaction_reference', 'like', "%{$value}%");
                    }
                });
            })
            ->StoreOrder()->NotDigitalOrder()
            ->where('store_id', Helpers::get_store_id())
            ->orderBy('schedule_at', 'desc');
    }

    /** The panel list screen's own `all` exclusions -- see applyVendorPanelOrderFilter(). */
    private const VENDOR_PANEL_LIST_ALL_EXCLUSIONS = ['accepted', 'pending', 'failed', 'canceled', 'refund_requested', 'refunded'];

    /** The export's, which keep `accepted` visible. */
    private const VENDOR_PANEL_EXPORT_ALL_EXCLUSIONS = ['pending', 'failed', 'canceled', 'refund_requested', 'refunded'];

    /** Every unchecked order of this store is marked seen when either surface is opened. */
    public function markVendorPanelOrdersChecked(): void
    {
        Order::where(['checked' => 0])->where('store_id', Helpers::get_store_id())->update(['checked' => 1]);
    }

    /**
     * One page of the panel's order list.
     *
     * `store.storeConfig` is deliberately not eager-loaded: every row is filtered to the
     * authenticated store, so it would hydrate a second Store instance for a row the request
     * already holds and re-fire the translate/storage scopes. The caller attaches the store the
     * auth user carries instead.
     */
    public function vendorPanelList(?string $status, ?string $search, array $paginate = []): LengthAwarePaginator
    {
        return $this->withRepeatTotals($this->applyVendorPanelOrderFilter(
            Order::with(['customer', 'payments', 'details', 'delivery_man'])
                ->when(! in_array($status, Order::REPEAT_REFUND_STATUSES, true), fn ($query) => $query->seriesCurrent()),
            $status,
            $search,
            self::VENDOR_PANEL_LIST_ALL_EXCLUSIONS
        )->paginate($this->pageSize($paginate), ['*'], 'page', $this->pageNumber($paginate)), ! in_array($status, Order::REPEAT_REFUND_STATUSES, true));
    }

    /**
     * The export's query, selecting only what the export view reads.
     *
     * `orders` has 81 columns; the view reads 15 of them plus the 4 the adjusted-fee helper pulls
     * off the model. Selecting only those cut hydration of the whole result set from 84 MB to 54 MB.
     * **Anything added to file-exports/order-export.blade.php must be added here too.**
     *
     * The `id asc` tiebreaker is load-bearing: `schedule_at` is not unique, and paging re-sorts on
     * every page, so without a total order MySQL could place a tied row on both sides of a page
     * boundary -- duplicating one row and dropping another.
     */
    public function vendorPanelExportQuery(?string $status, ?string $search): mixed
    {
        return $this->applyVendorPanelOrderFilter(
            Order::select([
                'id', 'display_id', 'user_id', 'store_id', 'created_at', 'schedule_at',
                'order_status', 'order_type', 'payment_status', 'delivery_address',
                'coupon_discount_amount', 'dm_tips', 'order_amount', 'ref_bonus_amount',
                'store_discount_amount', 'total_tax_amount',
                // read by the adjusted-fee helper
                'delivery_charge', 'delivery_type', 'delivery_type_charge', 'free_delivery_by',
            ])->with([
                'customer',
                'orderProDiscount',
                'details:id,order_id,discount_on_item',
            ]),
            $status,
            $search,
            self::VENDOR_PANEL_EXPORT_ALL_EXCLUSIONS
        )->orderBy('id', 'asc');
    }

    /**
     * The export's rows, materialised a chunk at a time so a large export does not hold the whole
     * result set, with the auth store shared onto each row.
     */
    public function vendorPanelExportRows(mixed $query, mixed $authStore, int $chunk): LazyCollection
    {
        return LazyCollection::make(function () use ($query, $authStore, $chunk) {
            $page = 1;
            do {
                $rows = (clone $query)->forPage($page, $chunk)->get();
                foreach ($rows as $order) {
                    if ($authStore) {
                        $order->setRelation('store', $authStore);
                    }
                    yield $order;
                }
                $page++;
            } while ($rows->count() === $chunk);
        });
    }

    /**
     * `Vendor/OrderController::status`'s body, moved verbatim (doc section 57, slice B).
     *
     * Not the API's status path (`statusChange*`) and not `Admin/OrderController::status`: the
     * vendor panel's guards are its own -- who may cancel, who confirms a delivery order, the
     * delivery-verification OTP -- and the admin twin's differ. Kept apart under D15.
     *
     * The ten `Toastr::*` + `back()` pairs became the ten results below; the caller re-emits them
     * so the screen behaves exactly as before. The `$request->validate()` block stays in the
     * controller, where a failure still redirects with the field errors rather than a message.
     *
     * @return array{type: string, message: string}
     */
    public function vendorPanelUpdateStatus(Request $request): array
    {

        $order = Order::where(['id' => $request->id, 'store_id' => Helpers::get_store_id()])->first();

        // Without this the next line dereferences null: an id that does not exist, or one that
        // belongs to another store, returned a 500 instead of a refusal. The admin twin
        // (Admin/OrderController::status) has always carried this guard; the vendor side did not.
        if (! $order) {
            return ['type' => 'warning', 'message' => translate('messages.You can not change the status of this order')];
        }

        if ($order->repeatLockBlocks($request->order_status)) {
            return ['type' => 'warning', 'message' => $order->repeatLockMessage()];
        }

        if($order->delivered != null)
        {
            return ['type' => 'warning', 'message' => translate('messages.Cannot change status after delivered')];
        }

        if($request['order_status']=='canceled' && !BusinessRules::canceledByStore())
        {
            return ['type' => 'warning', 'message' => translate('messages.You can not cancel a order')];
        }

        if($request['order_status']=='canceled' && $order->confirmed)
        {
            return ['type' => 'warning', 'message' => translate('messages.You can not cancel after confirm')];
        }



        if($request['order_status']=='delivered' && $order->order_type != 'take_away' && !$order->is_pos && !Helpers::get_store_data()->sub_self_delivery)
        {
            return ['type' => 'warning', 'message' => translate('messages.You can not delivered delivery order')];
        }

        if($request['order_status'] =="confirmed")
        {
            if(!Helpers::get_store_data()->sub_self_delivery && BusinessRules::deliverymanConfirmsOrder() && $order->order_type != 'take_away' && !$order->is_pos)
            {
                return ['type' => 'warning', 'message' => translate('messages.Order confirmation warning')];
            }
        }

        if (in_array($request->order_status, ['delivered', 'canceled'])) {
            $order->loadMissing(['details.item', 'details.campaign']);
        }

        if ($request->order_status == 'delivered') {
            $order_delivery_verification = (boolean)Helpers::get_business_settings('order_delivery_verification', false);
            if($order_delivery_verification)
            {
                if($request->otp)
                {
                    if($request->otp != $order->otp)
                    {
                        return ['type' => 'warning', 'message' => translate('messages.Order varification code not matched')];
                    }
                }
                else
                {
                    return ['type' => 'warning', 'message' => translate('messages.Order varification code is required')];
                }
            }

            if($order->transaction  == null)
            {
                $unpaid_payment = OrderPayment::where('payment_status','unpaid')->where('order_id',$order->id)->first()?->payment_method;
                $unpaid_pay_method = 'digital_payment';
                if($unpaid_payment){
                    $unpaid_pay_method = $unpaid_payment;
                }
                if($order->payment_method == 'cash_on_delivery' || $unpaid_pay_method == 'cash_on_delivery')
                {
                    $ol = app(OrderTransactionService::class)->createOrderTransaction($order, 'store', null);
                }
                else{
                    $ol = app(OrderTransactionService::class)->createOrderTransaction($order, 'admin', null);
                }
                if(!$ol)
                {
                    return ['type' => 'warning', 'message' => translate('messages.Faield to create order transaction')];
                }
                if($order->delivery_man_id){
                    Helpers::deliverymanLoyaltyPointHistory(deliveryManId:$order->delivery_man_id, amount: $order->order_amount, transactionType:'earn_on_order_completion' ,pointConversionType :'credit', reference: $order->id);
                }

            }

            $order->payment_status = 'paid';

            app(OrderPaymentService::class)->markUnpaidOrderPaymentPaid(orderId: $order->id, paymentMethod: $order->payment_method);

            $order->details->each(function($item, $key){
                if($item->item)
                {
                    $item->item->increment('order_count');
                }
            });
            if($order->is_guest == 0) {
            $order?->customer?->increment('order_count');
            }
        }
        if($request->order_status == 'canceled' || $request->order_status == 'delivered')
        {
            if($order->delivery_man)
            {
                $dm = $order->delivery_man;
                $dm->current_orders = $dm->current_orders>1?$dm->current_orders-1:0;
                $dm->save();
            }
            if($request->order_status == 'canceled'){

                $order->cancellation_reason = $request->reason;
                $order->canceled_by = 'store';

                $order?->store ?   Helpers::increment_order_count($order?->store) : '';

                if($order->is_guest == 0){

                    app(OrderTransactionService::class)->refundBeforeDelivered($order);
                }

            $hasStock = config('module.' . $order->module->module_type)['stock'];
            $hasFlashDiscount = $order->flash_admin_discount_amount > 0 && $order->flash_store_discount_amount > 0;

            if ($hasStock || $hasFlashDiscount) {
                foreach ($order->details as $detail) {

                    if ($hasStock) {
                        $variant = json_decode($detail->variation, true);
                        $variantType = !empty($variant) ? $variant[0]['type'] : null;
                        self::updateItemStock($detail->stockItem($order), -$detail->quantity, $variantType)?->save();
                    }

                    if ($hasFlashDiscount) {
                        self::updateFlashSaleStock($detail->item, $detail->quantity, true)?->save();
                    }
                }
            }

            }


        }

        if($request->order_status == 'delivered')
        {
            $order->store->increment('order_count');
            if($order->delivery_man)
            {
                $order->delivery_man->increment('order_count');
            }

        }

        $order->order_status = $request->order_status;
        if($request->order_status == 'processing') {
            $order->processing_time = ($request?->processing_time) ? $request->processing_time : explode('-', $order['store']['delivery_time'])[0];
        }
        else if ($order->order_type != 'parcel' && in_array($request->order_status, ['picked_up']) ) {
            Helpers::sendOrderDeliveryVerificationOtp($order);
        }

        $order[$request['order_status']] = now();
        $order->save();
        OrderStatusChanged::dispatch($order);

        return ['type' => 'success', 'message' => translate('messages.Order status updated')];
    }

    // ---------------------------------------------------------------------------------------
    // The vendor panel's order lookups (doc section 57, slice D).
    //
    // One method per shape the screens actually use, because the **miss** behaviour differs and
    // that is the part a single shared lookup would flatten: `first()` leaves the caller to show a
    // message, while `firstOrFail()` is a 404. Each keeps `Helpers::get_store_id()` rather than
    // `StoreContext::id()`: the two return the same id, but get_store_data() also runs
    // shareSubscriptionPackage(), and dropping that would be a behaviour change, not a tidy-up.
    //
    // Kept apart from findForVendor()/findVendorEditable(), which are the vendor API's (D15).
    // ---------------------------------------------------------------------------------------

    /** The order-view screen: everything that page reads, in one query. */
    public function findForVendorPanelDetails(mixed $id): ?Order
    {
        return Order::with(['details', 'offline_payments', 'orderEditLogs', 'payments', 'orderProDiscount', 'module:id,module_type', 'customer' => function ($query) {
            return $query->with('storage')->withCount('orders');
        }, 'delivery_man' => function ($query) {
            return $query->with('storage')->withCount('orders');
        }, 'details.item' => function ($query) {
            return $query->withoutGlobalScope(StoreScope::class)->withStorage();
        }, 'details.campaign' => function ($query) {
            return $query->withoutGlobalScope(StoreScope::class)->withStorage();
        }])->where(['id' => $id, 'store_id' => Helpers::get_store_id()])->first();
    }

    /** The order-edit action, which primes the session cart from the order's own lines. */
    public function findForVendorPanelEdit(mixed $id): ?Order
    {
        return Order::with(['details', 'details.item' => function ($query) {
            return $query->withoutGlobalScope(StoreScope::class);
        }, 'details.campaign' => function ($query) {
            return $query->withoutGlobalScope(StoreScope::class);
        }])->where(['id' => $id, 'store_id' => Helpers::get_store_id()])->StoreOrder()->first();
    }

    /** Committing an edited cart back onto the order. */
    public function findForVendorPanelCommit(mixed $id): ?Order
    {
        return Order::with(['details', 'store.module', 'payments'])
            ->where(['id' => $id, 'store_id' => Helpers::get_store_id()])
            ->StoreOrder()
            ->first();
    }

    /** The edit cart's own list partial. Answers null for a miss; the caller renders an empty list. */
    public function findForVendorPanelCartList(mixed $id): ?Order
    {
        return Order::with(['details', 'store.module'])
            ->where('store_id', Helpers::get_store_id())
            ->find($id);
    }

    /**
     * This store's order or a 404 -- the invoice, the invoice sheet and the order-proof actions.
     *
     * The four spelled this two ways, `where(['id' => …, 'store_id' => …])->firstOrFail()` and
     * `where('store_id', …)->findOrFail($id)`. They are the same query and the same 404, which the
     * probe confirms for both a foreign id and a missing one, so they share one method.
     */
    public function findForVendorPanelOrFail(mixed $id): Order
    {
        return Order::where(['id' => $id, 'store_id' => Helpers::get_store_id()])->firstOrFail();
    }

    /**
     * The payment reference code.
     *
     * Deliberately still a bare update that matches nothing for an id this store does not own --
     * the screen reports success either way (recorded in section 14), and changing that is not
     * this refactor's call.
     */
    public function setVendorPanelPaymentRef(mixed $id, mixed $reference): void
    {
        Order::where(['id' => $id, 'store_id' => Helpers::get_store_id()])->update([
            'transaction_reference' => $reference,
        ]);
    }

    /** Replaces an order's proof list wholesale. */
    public function setVendorPanelOrderProof(mixed $id, array $proof): void
    {
        Order::where('id', $id)->update(['order_proof' => json_encode($proof)]);
    }

    /** The cancellation reasons a store may pick from. */
    public function vendorPanelCancelReasons(): mixed
    {
        return OrderCancelReason::where('status', 1)->where('user_type', 'store')->get();
    }

    /** An item of this store, for the order editor's quick-view. */
    public function findVendorPanelEditorItem(mixed $itemId): Item
    {
        return Item::withoutGlobalScope(StoreScope::class)
            ->where('store_id', Helpers::get_store_id())
            ->findOrFail($itemId);
    }

    /**
     * The order editor's item lookups. `find()`, not `findOrFail()` -- each caller answers its own
     * JSON for a miss, which is why these are separate from findVendorPanelEditorItem().
     */
    public function findVendorPanelCartItem(mixed $itemId): ?Item
    {
        return Item::withoutGlobalScope(StoreScope::class)
            ->where('store_id', Helpers::get_store_id())
            ->find($itemId);
    }

    /**
     * A campaign item for the editor.
     *
     * Deliberately **not** store-scoped: a campaign is the admin's, and the panel has always been
     * able to add one. The item branch above is scoped; this asymmetry is the existing behaviour.
     */
    public function findVendorPanelCartCampaign(mixed $campaignId): ?ItemCampaign
    {
        return ItemCampaign::find($campaignId);
    }

    /** The cart line's item with its store, for the tax recompute after a quantity change. */
    public function findVendorPanelCartItemWithStore(mixed $itemId): ?Item
    {
        return $itemId
            ? Item::withoutGlobalScope(StoreScope::class)->with('store')->find($itemId)
            : null;
    }

    /** The same, plus the module, where the caller needs the module's stock capability. */
    public function findVendorPanelCartItemWithModule(mixed $itemId): ?Item
    {
        return Item::withoutGlobalScope(StoreScope::class)->with(['module', 'store'])->find($itemId);
    }

    /**
     * The order editor's item search: the words the screen posted, ten matches at most. The
     * parameter it sends is `keyword`.
     *
     * Takes the base query rather than building one. The caller supplies
     * `OrderFromCartTrait::editItemQuery()`, which answers a pharmacy store's listing query or an
     * ordinary store-scoped one -- that branch belongs to the trait, and duplicating it here to
     * keep the query in this method would be the worse trade (version_4.3 merge, doc section 60).
     * `active()` comes with that query too, which is why it is not applied again here.
     *
     * `module` and `store.storeConfig` are deliberately **not** eager-loaded: the query is pinned
     * to one store, so both can only resolve to the store the request already holds, and the
     * caller attaches that instance instead.
     */
    public function searchVendorPanelEditorItems(mixed $query, ?string $keyword): mixed
    {
        return $query
            ->when($keyword, function ($query) use ($keyword) {
                $keywords = array_filter(array_map('trim', explode(' ', $keyword)));

                return $query->where(function ($q) use ($keywords) {
                    foreach ($keywords as $word) {
                        $q->where(function ($sub) use ($word) {
                            $sub->where('name', 'like', "%{$word}%")
                                ->orWhereHas('translations', function ($t) use ($word) {
                                    $t->where('key', 'name')
                                        ->where('locale', app()->getLocale())
                                        ->where('value', 'like', "%{$word}%");
                                });
                        });
                    }
                });
            })
            ->take(10)->get();
    }

    /**
     * Whether a store still has an order in flight.
     *
     * The admin delete screen refuses to remove a store while one of these is open, so the status
     * list here is the definition of "in flight" for that decision.
     */
    public function storeHasRunningOrder(mixed $storeId): bool
    {
        return Order::where('store_id', $storeId)
            ->whereIn('order_status', ['pending', 'accepted', 'confirmed', 'processing', 'handover', 'picked_up'])
            ->exists();
    }

    /**
     * The order an admin invoice renders, as a query.
     *
     * `generate_invoice`, `print_invoice`, `invoice_sheet` and the dispatch invoice built this
     * eight-line chain four times, identically (doc section 106). The caller finishes it, because
     * the tail is the one thing they do not share: three take `first()` and answer a view with a
     * null order, `invoice_sheet` takes `firstOrFail()` and 404s. That difference is observable --
     * a missing id gives 500 on three and 404 on the fourth -- so it stays with the callers.
     *
     * `ZoneScope` is lifted because an admin opens an invoice for any zone; `StoreScope` is lifted
     * on the item and campaign relations for the same reason.
     */
    public function adminInvoiceQuery(mixed $orderId): mixed
    {
        return Order::withOutGlobalScope(ZoneScope::class)
            ->with([
                'details',
                'store' => fn ($query) => $query->with('storage')->withCount('orders'),
                'details.item' => fn ($query) => $query->withoutGlobalScope(StoreScope::class),
                'details.campaign' => fn ($query) => $query->withoutGlobalScope(StoreScope::class),
            ])
            ->where('id', $orderId);
    }

    /**
     * True when the order is still waiting for an online payment the customer has not made
     * (the details page then offers to switch it to cash on delivery).
     */
    public function isAwaitingOnlinePayment(Order $order): bool
    {
        $isUnpaid = false;

        if (
            in_array($order->order_status, ['pending','failed']) &&
            !in_array($order->payment_method, ['cash_on_delivery', 'wallet'])
        ) {
            if ($order->payment_method == 'partial_payment') {
                if ($order->payment_method === 'partial_payment') {
                    $isUnpaid = $order->payments()
                        ->where('payment_status', 'unpaid')
                        ->whereNotIn('payment_method', ['cash_on_delivery', 'wallet'])
                        ->exists();
                }

            }

            elseif ($order->payment_method == 'offline_payment') {
                if ($order?->offline_payments?->count() == 0) {
                    $isUnpaid = true;
                }
            }

            else {
                $isUnpaid = true;
            }
        }

        return $isUnpaid ? true : false;
    }

    /**
     * Sets the two relations the admin details page reads, from what adminDetailQuery already loaded.
     * The store already carries this module. Eager loading it a second time on the order hydrated
     * the same row twice, and HasTranslationsTrait's global scope fired a translations query for
     * each. Reuse the instance, and only fall back to a load when the store is gone or points at a
     * different module.
     */
    public function linkDetailRelations(Order $order): void
    {
        $order->setRelation('dm_last_location', $order->delivery_man?->last_location);
        if ($order->store?->relationLoaded('module') && $order->store->module?->id == $order->module_id) {
            $order->setRelation('module', $order->store->module);
        } else {
            $order->loadMissing('module');
        }
    }

    /**
     * The order an admin detail screen hydrates.
     *
     * `details()` and `all_details()` each wrote out the same twenty-one relations -- the same set,
     * in a different textual order, which was checked rather than assumed (doc section 108). What
     * they genuinely differ on stays in the controllers: `details()` redirects a parcel order to
     * its own screen, offers a narrower delivery-man list, and lists only active products.
     *
     * `StoreScope` is lifted on the item and campaign relations because an admin opens an order
     * belonging to any store.
     */
    public function adminDetailQuery(mixed $orderId): mixed
    {
        return Order::withStorage()
            ->with([
                'details.item.storage', 'offline_payments', 'refund', 'orderEditLogs', 'coupon',
                'parcelCancellation', 'parcel_category.storage', 'weight', 'dimension', 'zone',
                'delivery_man.storage', 'delivery_man.last_location', 'payments', 'orderProDiscount',
                'store.storage', 'store.module.storage',
                'store' => fn ($query) => $query->with('storage')->withCount('orders'),
                'customer' => fn ($query) => $query->with('storage')->withCount('orders'),
                'delivery_man' => fn ($query) => $query->withCount('orders'),
                'details.item' => fn ($query) => $query->withoutGlobalScope(StoreScope::class),
                'details.campaign' => fn ($query) => $query->withoutGlobalScope(StoreScope::class),
            ])
            ->where(['id' => $orderId]);
    }

    /**
     * Mark every unseen order as seen.
     *
     * The order list and the dispatch list both do this on open -- a query-builder `update()`, so
     * it fires no model events, which is what both sites did inline.
     */
    public function markAllSeen(): void
    {
        Order::where(['checked' => 0])->update(['checked' => 1]);
    }

    /** The order a parcel refund or return is about to act on. A missing id is a 404, as it was. */
    public function findParcelWithCancellation(mixed $orderId): Order
    {
        return Order::with('parcelCancellation')->findOrFail($orderId);
    }

    /** One order, or a 404 -- what the offline-payment and parcel-cancel screens answer for a bad id. */
    public function findOrFail(mixed $orderId): Order
    {
        return Order::findOrFail($orderId);
    }

    /**
     * The admin order and parcel lists, with every filter those screens offer.
     *
     * Moved whole from the controller together with the `OrderListTrait` helpers it leans on. The
     * trait is shared with the API list, so both surfaces keep one definition of what each status
     * means and what a keyword matches. `$type` picks store orders from parcels and also gates the
     * `order_type` filter, which only the order list shows.
     */
    public function adminFilteredQuery($filters, ?array $key, $moduleId, string $status, string $type = 'order')
    {
        $query = Order::when(isset($moduleId), function ($query) use ($moduleId) {
                return $query->module($moduleId);
            })
            ->when(isset($filters->zone), function ($query) use ($filters) {
                return $query->whereHas('store', function ($q) use ($filters) {
                    return $q->whereIn('zone_id', (array) $filters->zone);
                });
            });

        return $this->applyOrderStatusFilters($query, $status)
            ->when(isset($filters->vendor), function ($query) use ($filters) {
                return $query->whereHas('store', function ($query) use ($filters) {
                    return $query->whereIn('id', (array) $filters->vendor);
                });
            })
            ->when(isset($filters->orderStatus) && $status == 'all', function ($query) use ($filters) {
                return $query->whereIn('order_status', $filters->orderStatus);
            })
            ->when(isset($filters->scheduled) && $status == 'all', function ($query) {
                return $query->scheduled();
            })
            ->when(isset($filters->order_type) && $type == 'order', function ($query) use ($filters) {
                return $query->where('order_type', $filters->order_type);
            })
            ->when(isset($filters->from_date) && isset($filters->to_date) && $filters->from_date != null && $filters->to_date != null, function ($query) use ($filters) {
                return $query->whereBetween('created_at', [$filters->from_date . " 00:00:00", $filters->to_date . " 23:59:59"]);
            })
            ->when(array_filter($key ?? []), function ($query) use ($key) {
                return $this->applyOrderKeywordSearch($query, $key);
            })
            ->when($type == 'order', function ($query) {
                return $query->StoreOrder();
            })
            ->when($type == 'parcel', function ($query) {
                return $query->ParcelOrder();
            })
            ->module(Config::get('module.current_module_id'))
            ->orderBy('schedule_at', 'desc');
    }

    /**
     * The dispatch board: store orders due within thirty minutes.
     *
     * Its own query rather than `adminFilteredQuery()` -- it pins a module by id through a
     * `whereHas`, offers `searching_for_deliverymen` and `on_going` as statuses, and always applies
     * `OrderScheduledIn(30)`, none of which the order list does.
     */
    public function adminDispatchList($request, ?array $key, $module, $moduleId, string $status)
    {
        return Order::with(['customer', 'store'])
            ->whereHas('module', function ($query) use ($module) {
                $query->where('id', $module);
            })
            ->when(isset($key), function ($query) use ($key) {
                return $this->applyOrderKeywordSearch($query, $key);
            })
            ->when(isset($moduleId), function ($query) use ($moduleId) {
                return $query->module($moduleId);
            })
            ->when(isset($request->zone), function ($query) use ($request) {
                return $query->whereHas('store', function ($query) use ($request) {
                    return $query->whereIn('zone_id', $request->zone);
                });
            })
            ->when($status == 'searching_for_deliverymen', function ($query) {
                return $query->SearchingForDeliveryman();
            })
            ->when($status == 'on_going', function ($query) {
                return $query->Ongoing();
            })
            ->when(isset($request->vendor), function ($query) use ($request) {
                return $query->whereHas('store', function ($query) use ($request) {
                    return $query->whereIn('id', $request->vendor);
                });
            })
            ->when(isset($request->from_date) && isset($request->to_date) && $request->from_date != null && $request->to_date != null, function ($query) use ($request) {
                return $query->whereBetween('created_at', [$request->from_date . " 00:00:00", $request->to_date . " 23:59:59"]);
            })
            ->StoreOrder()
            ->OrderScheduledIn(30)
            ->orderBy('schedule_at', 'desc')
            ->paginate(config('default_pagination'));
    }

    /**
     * The admin order search box, as a query.
     *
     * The caller finishes it: it narrows by module section and switches between the parcel and
     * store scopes afterwards, which depends on request state this does not take.
     */
    public function adminSearchQuery(array $key)
    {
        return Order::with(['customer', 'store', 'delivery_man'])
            ->withSum('details as items_count', 'quantity')
            ->where(function ($q) use ($key) {
                foreach ($key as $value) {
                    $q->orWhere('id', 'like', "%{$value}%")
                        ->orWhere('display_id', 'like', "%{$value}%")
                        ->orWhere('order_status', 'like', "%{$value}%")
                        ->orWhere('transaction_reference', 'like', "%{$value}%");
                }
            })->module(Config::get('module.current_module_id'));
    }

    /** The offline-payment verification queue, filtered by the payment's own status. */
    public function adminOfflineVerificationList($request, array $key, string $status)
    {
        return Order::with(['customer', 'store', 'offline_payments'])
            ->where('payment_method', 'offline_payment')
            ->whereHas('offline_payments')
            ->when($request['search'], function ($query) use ($key) {
                return $query->where(function ($q) use ($key) {
                    foreach ($key as $value) {
                        $q->orWhere('id', 'like', "%{$value}%")
                            ->orWhere('order_status', 'like', "%{$value}%")
                            ->orWhere('transaction_reference', 'like', "%{$value}%");
                    }
                });
            })
            ->when($status == 'pending', function ($query) {
                return $query->whereHas('offline_payments', function ($query) {
                    return $query->where('status', 'pending');
                });
            })
            ->when($status == 'denied', function ($query) {
                return $query->whereHas('offline_payments', function ($query) {
                    return $query->where('status', 'denied');
                });
            })
            ->when($status == 'verified', function ($query) {
                return $query->whereHas('offline_payments', function ($query) {
                    return $query->where('status', 'verified');
                });
            })
            ->when(Config::get('module.current_module_type') == 'parcel', function ($query) {
                return $query->ParcelOrder();
            }, function ($query) {
                return $query->StoreOrder();
            })
            ->module(Config::get('module.current_module_id'))
            ->orderBy('schedule_at', 'desc')
            ->paginate(config('default_pagination'));
    }

    /** The order id typeahead on a store's detail screen. Fifty at most, ids only. */
    public function adminStoreOrderSearch(array $key)
    {
        return Order::with(['customer', 'store'])->where(function ($q) use ($key) {
            foreach ($key as $value) {
                $q->orWhere('id', 'like', "%{$value}%");
            }
        })->limit(50)->get();
    }

    /** One store's orders for export, under the detail screen's four quick filters. */
    public function adminStoreOrderExport(mixed $storeId, array $key, mixed $filter)
    {
        return Order::where('store_id', $storeId)->Notpos()
            ->when(isset($key), function ($q) use ($key) {
                $q->where(function ($q) use ($key) {
                    foreach ($key as $value) {
                        $q->orWhere('id', 'like', "%{$value}%");
                    }
                });
            })
            ->when(isset($filter) && $filter == 'scheduled_orders', function ($q) {
                $q->Scheduled();
            })
            ->when(isset($filter) && $filter == 'pending_orders', function ($q) {
                $q->where(['order_status' => 'pending'])->OrderScheduledIn(30);
            })
            ->when(isset($filter) && $filter == 'delivered_orders', function ($q) {
                $q->where(['order_status' => 'delivered']);
            })
            ->when(isset($filter) && $filter == 'canceled_orders', function ($q) {
                $q->where(['order_status' => 'canceled']);
            })
            ->StoreOrder()
            ->Notpos()
            ->get();
    }

    /**
     * The order a status change is about to act on.
     *
     * `ZoneScope` is lifted because an admin changes the status of an order in any zone.
     */
    public function adminStatusTarget(mixed $orderId): ?Order
    {
        return Order::with(['details', 'coupon', 'orderEditLogs', 'delivery_man', 'payments', 'orderProDiscount', 'store.module', 'store' => function ($query) {
            return $query->with('storage')->withCount('orders');
        }, 'details.item' => function ($query) {
            return $query->withoutGlobalScope(StoreScope::class);
        }, 'details.campaign' => function ($query) {
            return $query->withoutGlobalScope(StoreScope::class);
        }])->withOutGlobalScope(ZoneScope::class)->find($orderId);
    }

    /** The order a delivery-man assignment is about to act on, across zones. */
    public function adminAssignTarget(mixed $orderId): ?Order
    {
        return Order::withOutGlobalScope(ZoneScope::class)
            ->with(['delivery_man', 'customer', 'guest', 'module', 'store'])
            ->find($orderId);
    }

    /** The order behind a switch-to-cash decision. */
    public function findWithDeliveryMan(mixed $orderId): ?Order
    {
        return Order::with('delivery_man')->where('id', $orderId)->first();
    }

    /**
     * The order the admin edit screen rebuilds a cart from.
     *
     * `store.module` is loaded because the edit path prices through `PlaceNewOrderTrait`, which
     * reads the store's module_type to decide pro-customer discount eligibility.
     */
    public function adminEditableOrder(mixed $orderId): ?Order
    {
        return Order::with(['details', 'store' => function ($query) {
            return $query->withCount('orders')->with(['discount', 'module']);
        }, 'customer' => function ($query) {
            return $query->with('storage')->withCount('orders');
        }, 'delivery_man' => function ($query) {
            return $query->withCount('orders');
        }, 'details.item' => function ($query) {
            return $query->withoutGlobalScope(StoreScope::class);
        }, 'details.campaign' => function ($query) {
            return $query->withoutGlobalScope(StoreScope::class);
        }])->where(['id' => $orderId])->StoreOrder()->first();
    }

    /** The order an admin edit is about to write. Store orders only -- a parcel has no cart. */
    public function adminUpdatableOrder(mixed $orderId): ?Order
    {
        return Order::with(['details', 'store.module', 'payments'])
            ->where(['id' => $orderId])
            ->StoreOrder()
            ->first();
    }

    /** The order whose cart the edit screen re-renders. */
    public function adminCartOrder(mixed $orderId): ?Order
    {
        return Order::with(['details', 'store.module'])->find($orderId);
    }

    /** A store order by id, excluding POS sales. */
    public function findStoreOrderNotPos(mixed $orderId): ?Order
    {
        return Order::Notpos()->find($orderId);
    }

    /** A store order by id, for the item picker on the edit screen. */
    public function findStoreOrder(mixed $orderId): ?Order
    {
        return Order::StoreOrder()->find($orderId);
    }

    /**
     * Stamp a payment reference onto an order.
     *
     * A query-builder `update()`, so it fires no model events -- which is what the controller did.
     */
    public function setTransactionReference(mixed $orderId, mixed $reference): void
    {
        Order::where(['id' => $orderId])->update(['transaction_reference' => $reference]);
    }

    /** Replace an order's proof-image list. Query builder, no model events, as it was. */
    public function setOrderProof(mixed $orderId, array $images): void
    {
        Order::where('id', $orderId)->update(['order_proof' => json_encode($images)]);
    }

    /**
     * Whether this id is a repeat-series container rather than a single order.
     *
     * `Order::isRepeatContainerId()` is a static on the model that runs a real query
     * (`withoutGlobalScopes()->whereKey()->whereNotNull('repeat_type')->exists()`), so calling it
     * from a controller is a model query like any other -- the panel ratchet is right to flag it
     * (doc section 113). Controllers go through here.
     */
    public function isRepeatContainer(mixed $orderId): bool
    {
        return Order::isRepeatContainerId($orderId);
    }

    /** A store's orders for its order tab, searched and filtered, paginated. */
    public function ordersForStoreTab($store, $key, $filter)
    {
        return Order::with('customer')->where('store_id', $store->id)->latest()
                ->when(request()->search, function ($q) use ($key) {
                    $q->where(function ($q) use ($key) {
                        foreach ($key as $value) {
                            $q->orWhere('id', 'like', "%{$value}%");
                        }
                    });
                })
                ->when(isset($filter) && $filter == 'scheduled_orders', function ($q) {
                    $q->Scheduled();
                })
                ->when(isset($filter) && $filter == 'pending_orders', function ($q) {
                    $q->where(['order_status' => 'pending'])->OrderScheduledIn(30);
                })
                ->when(isset($filter) && $filter == 'delivered_orders', function ($q) {
                    $q->where(['order_status' => 'delivered']);
                })
                ->when(isset($filter) && $filter == 'canceled_orders', function ($q) {
                    $q->where(['order_status' => 'canceled']);
                })
                ->StoreOrder()
                ->Notpos()->paginate(10);
    }

    /** Marks every unseen parcel order as seen. */
    public function markParcelOrdersChecked()
    {
        return Order::withOutGlobalScope(ZoneScope::class)->where(['checked' => 0, 'order_type' => 'parcel'])->update(['checked' => 1]);
    }

    /** Parcel orders for the list screen, filtered and searched. */
    public function parcelOrdersQuery($key, $filters)
    {
        return Order::withOutGlobalScope(ZoneScope::class)
            ->when(isset($key), function ($query) use ($key) {
                return $this->applyOrderKeywordSearch($query, $key);
            })
            ->when(isset($filters->zone), function ($query) use ($filters) {
                return $query->whereIn('zone_id', (array) $filters->zone);
            });
    }

    /** One parcel order with what its detail screen renders, or a 404. */
    public function findParcelOrderForDetails($id)
    {
        return Order::withOutGlobalScope(ZoneScope::class)->with(['customer' => function ($query) {
            return $query->with('storage')->withCount('orders');
        }, 'delivery_man' => function ($query) {
            return $query->withCount('orders');
        },'parcelCancellation','coupon','payments','offline_payments','orderProDiscount','parcel_category.storage','weight','dimension','zone','store','delivery_man.last_location'])->where(['id' => $id])->ParcelOrder()->first();
    }

    /** Marks every unseen order as seen. */
    public function markOrdersChecked()
    {
        return Order::where(['checked' => 0])->update(['checked' => 1]);
    }

    /** Orders with customer and store for a status list. */
    public function ordersForCancelledList($module_id, $key, $request, $status)
    {
        return Order::with(['customer', 'store'])
            ->when(isset($module_id), function ($query) use ($module_id) {
                return $query->module($module_id);
            })
            ->when(isset($key), function ($query) use ($key) {
                return $this->applyOrderKeywordSearch($query, $key);
            })
            ->when(isset($request->zone), function ($query) use ($request) {
                return $query->whereHas('store', function ($query) use ($request) {
                    return $query->whereIn('zone_id', $request->zone);
                });
            })
            ->when($status == 'searching_for_deliverymen', function ($query) {
                return $query->SearchingForDeliveryman();
            })
            ->when($status == 'on_going', function ($query) {
                return $query->Ongoing();
            })
            ->when(isset($request->vendor), function ($query) use ($request) {
                return $query->whereHas('store', function ($query) use ($request) {
                    return $query->whereIn('id', $request->vendor);
                });
            })
            ->when(isset($request->from_date) && isset($request->to_date) && $request->from_date != null && $request->to_date != null, function ($query) use ($request) {
                return $query->whereBetween('created_at', [$request->from_date . " 00:00:00", $request->to_date . " 23:59:59"]);
            })
            ->ParcelOrder()
            ->module(Config::get('module.current_module_id'))
            ->OrderScheduledIn(30)
            ->orderBy('schedule_at', 'desc')
            ->paginate(config('default_pagination'));
    }

    /** Orders with customer and store for another status list. */
    public function ordersForStatusList($module, $key, $module_id, $request, $zone_ids, $status)
    {
        return Order::with(['customer', 'store'])
            ->whereHas('module', function ($query) use ($module) {
                $query->where('id', $module);
            })
            ->when(isset($key), function ($query) use ($key) {
                return $this->applyOrderKeywordSearch($query, $key);
            })
            ->when(isset($module_id), function ($query) use ($module_id) {
                return $query->module($module_id);
            })
            ->when(isset($request->zone), function ($query) use ($zone_ids) {
                return $query->whereIn('zone_id', $zone_ids);
            })
            ->when($status == 'searching_for_deliverymen', function ($query) {
                return $query->SearchingForDeliveryman();
            })
            ->when($status == 'on_going', function ($query) {
                return $query->Ongoing();
            })
            ->when(isset($request->vendor), function ($query) use ($request) {
                return $query->whereHas('store', function ($query) use ($request) {
                    return $query->whereIn('id', $request->vendor);
                });
            })
            ->when(isset($request->from_date) && isset($request->to_date) && $request->from_date != null && $request->to_date != null, function ($query) use ($request) {
                return $query->whereBetween('created_at', [$request->from_date . " 00:00:00", $request->to_date . " 23:59:59"]);
            })
            ->ParcelOrder()
            ->OrderScheduledIn(30)
            ->orderBy('schedule_at', 'desc')
            ->paginate(config('default_pagination'));
    }

    /** One order with what the invoice renders, or null. */
    public function findForInvoice($id)
    {
        return Order::with(['details', 'store' => function ($query) {
            return $query->withCount('orders');
        }, 'details.item' => function ($query) {
            return $query->withoutGlobalScope(StoreScope::class);
        }, 'details.campaign' => function ($query) {
            return $query->withoutGlobalScope(StoreScope::class);
        }])->where('id', $id)->first();
    }

    /** How many orders of the store nobody has looked at yet. */
    public function uncheckedOrderCountOfStore($storeId)
    {
        return DB::table('orders')->where(['checked' => 0])->where('store_id', $storeId)->count();
    }

    /** Vendor app: base query of ongoing orders across the vendor's stores; Pro-customer orders only for the Subscription tab. */
    public function vendorAppOrdersBase($subscription)
    {
        return Order::withoutGlobalScopes()->withoutRepeatContainer()->whereIn('store_id', \App\Support\Vendor\StoreContext::accessibleStoreIds())
            ->notpos()
            ->notDigitalOrder()
            // 6amMart has no recurring order, so the design's Subscription tab (from StackFood)
            // reads as the customer's own subscription: orders placed by a Pro customer
            // (settled 2026-10-12, Part 1 A1). Regular stays every order, Pro ones included --
            // the tab narrows the list, it does not split it.
            ->when($subscription, fn ($query) => $query->whereHas('customer.activeProCustomerSubscription'));
    }

    /** Vendor app: all of a store's orders except repeat-series containers. */
    public function vendorAppStoreOrdersBase($storeId)
    {
        return Order::withoutGlobalScopes()->withoutRepeatContainer()->where('store_id', $storeId);
    }

    /** The order with this id owned by this user, or null. */
    public function firstByIdAndUser($orderId, $userId)
    {
        return Order::where(['id' => $orderId, 'user_id' => $userId])->first();
    }

    /** Stores the redirect URL to use after payment. */
    public function setCallback($orderId, $callback)
    {
        return Order::where(['id' => $orderId])->update(['callback' => $callback]);
    }

    /** Links an order to its repeat-series container and gives it its series display id. */
    public function attachToRepeatSeries($orderId, $repeatType, $parentId, $index)
    {
        return Order::whereKey($orderId)->update([
                'repeat_type' => $repeatType,
                'parent_order_id' => $parentId,
                'display_id' => Order::repeatDisplayId($parentId, $index),
            ]);
    }

    /** Creates the empty repeat-series container order. */
    public function createRepeatContainer($store, $orderType, $paymentMethod, $repeatType, $firstDate)
    {
        return Order::forceCreate([
            'user_id' => auth('api')->id(),
            'is_guest' => 0,
            'store_id' => $store->id,
            'module_id' => $store->module_id,
            'zone_id' => $store->zone_id,
            'order_type' => $orderType,
            'payment_method' => $paymentMethod,
            'payment_status' => 'unpaid',
            'order_status' => 'pending',
            'order_amount' => 0,
            'repeat_type' => $repeatType,
            'schedule_at' => $firstDate,
            'scheduled' => 1,
            'checked' => 1,
        ]);
    }

    /** One order by id across every scope, or a 404. */
    public function findIgnoringScopesOrFail($id)
    {
        return Order::withoutGlobalScopes()->findOrFail($id);
    }

    /** Deletes an order by id across every scope. */
    public function deleteIgnoringScopes($id)
    {
        return Order::withoutGlobalScopes()->whereKey($id)->delete();
    }

    /** Links the first placed order to its repeat-series container (display id index 0). */
    public function attachToRepeatSeriesAsFirst($orderId, $repeatType, $parentId)
    {
        return Order::whereKey($orderId)->update(['repeat_type' => $repeatType, 'parent_order_id' => $parentId, 'display_id' => Order::repeatDisplayId($parentId, 0)]);
    }

    /** One order with the parcel category and both tiers the parcel invoice prints, or a 404. */
    public function findForParcelInvoiceOrFail(mixed $id): Order
    {
        return Order::with(['parcel_category', 'weight', 'dimension'])->findOrFail($id);
    }
}
