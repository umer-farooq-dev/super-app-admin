<?php

namespace App\Http\Controllers\Api\V1\Vendor\Business;

use App\Http\Controllers\Api\BaseApiController;
use App\Http\Resources\Vendor\Business\StoreCardResource;
use App\Http\Resources\Vendor\Order\OrderResource;
use App\Http\Resources\Vendor\Profile\WalletResource;
use App\Models\Order;
use App\Models\Store;
use App\Services\Order\OrderTransactionService;
use App\Services\Vendor\BusinessOverviewService;
use App\Services\Vendor\VendorEarningReportService;
use App\Traits\Api\ApiRequestContextTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use App\Services\Store\StoreService;
use App\Services\Order\OrderService;

/**
 * The vendor app's Business level (multi-store plan, Phase 7): the vendor and all their stores,
 * with no `storeId` header. Same figures as the web panel's Business dashboard.
 */
class BusinessController extends BaseApiController
{
    use ApiRequestContextTrait;

    /** The tabs of Ongoing Orders, and what each one holds. */
    private const ORDER_TABS = [
        'all' => ['pending', 'accepted', 'confirmed', 'processing', 'handover', 'picked_up'],
        'pending' => ['pending'],
        'confirmed' => ['confirmed', 'accepted'],
        'processing' => ['processing'],
        'ready_for_delivery' => ['handover'],
        'on_the_way' => ['picked_up'],
    ];

    public function __construct(private readonly BusinessOverviewService $overview) {}

    /** Business Analytics: Total Store / Items / Order / Earning, with the period filter. */
    public function analytics(Request $request): JsonResponse
    {
        $vendor = $request->input('vendor');
        $period = in_array($request->query('period'), BusinessOverviewService::PERIODS, true) ? $request->query('period') : 'overall';
        $counters = $this->overview->counters($vendor, $period);

        return $this->responseFormatter(config('response.default_200'), [
            'period' => $period,
            'total_stores' => $counters['stores'],
            'total_items' => $counters['items'],
            'total_orders' => $counters['orders'],
            'total_earning' => $this->overview->earningChart($vendor, $period === 'overall' ? 'overall' : $period)['total'],
            'order_statuses' => $this->orderStatuses($counters),
            'status_sections' => $this->statusSections($counters['sections']),
            'store_wise_earning' => $this->overview->storeWiseEarning($vendor, $period)->values()->all(),
            'requested_stores' => $counters['stores_requested'],
            // Any store at all, approved or not: false shows the "Create Store" banner.
            'has_store' => $counters['stores'] + $counters['stores_requested'] > 0,
            // The panel's overview cards: stores, items / services / vehicles (each only when the
            // vendor runs that kind of store) and orders, every total with its pending part
            // (orders: the ones not finished yet).
            'overview_cards' => $this->overview->overviewCards($vendor, $counters),
            // Pending stores and listed services / vehicles of the vendor's Service and Rental providers; a key is there only when the vendor runs that kind.
            ...$this->overview->providerScopes($vendor),
        ]);
    }

    /**
     * The report tabs the panel shows on its Business-level Earning, Expense and VAT reports, and
     * the stores each tab's picker offers. Rental and Service appear only when their addon is
     * published and the vendor has an approved provider of that kind. Send the key as `?tab=` to
     * `earning-report`, `get-expense` and `get-tax-report`.
     */
    public function reportTabs(): JsonResponse
    {
        $reports = app(VendorEarningReportService::class);

        return $this->responseFormatter(config('response.default_200'), [
            'tabs' => collect($reports->tabs())->map(fn ($label, $key) => [
                'key' => $key,
                'label' => $label,
                'stores' => ($key === VendorEarningReportService::TAB_ORDER ? $reports->orderStores() : $reports->providers($key))
                    ->map(fn ($store) => ['id' => $store->id, 'name' => $store->name])->values()->all(),
            ])->values()->all(),
        ]);
    }

    /** The overview's earning chart: one value per hour, day or month of the period, as the panel draws it. */
    public function earningChart(Request $request): JsonResponse
    {
        $period = in_array($request->query('period'), BusinessOverviewService::PERIODS, true) ? $request->query('period') : 'this_year';

        return $this->responseFormatter(config('response.default_200'),
            ['period' => $period] + $this->overview->earningChart($request->input('vendor'), $period));
    }

    /** The overview's Top Selling Items rail: the vendor's ten best sellers across every store. */
    public function topSellingItems(Request $request): JsonResponse
    {
        return $this->responseFormatter(config('response.default_200'), [
            'items' => $this->overview->topItems($request->input('vendor'))['top_selling']->map(fn ($item) => $this->railItem($item))->all(),
        ]);
    }

    /** The overview's Top Rated Items rail: the vendor's ten best rated items across every store. */
    public function topRatedItems(Request $request): JsonResponse
    {
        return $this->responseFormatter(config('response.default_200'), [
            'items' => $this->overview->topItems($request->input('vendor'))['top_rated']->map(fn ($item) => $this->railItem($item))->all(),
        ]);
    }

    /**
     * The store home's Business Analytics (`storeId` header): one store's earning and orders for
     * the period, with the same figures as the Business level's.
     */
    public function storeAnalytics(Request $request): JsonResponse
    {
        $storeId = (int) $this->vendorStoreId($request);
        $period = in_array($request->query('period'), BusinessOverviewService::PERIODS, true) ? $request->query('period') : 'overall';
        $counters = $this->overview->counters($request->input('vendor'), $period, [$storeId]);

        return $this->responseFormatter(config('response.default_200'), [
            'store_id' => $storeId,
            'period' => $period,
            'total_earning' => $this->overview->earningChart($request->input('vendor'), $period, [$storeId])['total'],
            'total_orders' => $counters['orders'],
            'order_statuses' => $this->orderStatuses($counters),
            'status_sections' => $this->statusSections($counters['sections']),
        ]);
    }

    /**
     * `order_statuses`: the grouped counts older app versions read; pending + ongoing + delivered
     * + canceled + refunded = total_orders, scheduled is inside them.
     * `status_sections`: the dashboard's blocks in display order, one per kind of sale the stores
     * take (order, rental, service): key, label, total, scheduled, and statuses (key, label, count,
     * share %, tone) whose counts add up to the total exactly.
     */
    private function orderStatuses(array $counters): array
    {
        return collect($counters)->only(['pending', 'ongoing', 'delivered', 'canceled', 'refunded', 'scheduled'])->all();
    }

    /** The dashboard's blocks without the panel's icon font, which the app has no use for. */
    private function statusSections(array $sections): array
    {
        return collect($this->overview->presentSections($sections))->map(fn (array $section) => [
            ...$section,
            'statuses' => collect($section['statuses'])->map(fn (array $status) => collect($status)->except('icon')->all())->all(),
        ])->all();
    }

    /** My Profile: the owner and the counters under their name. */
    public function profile(Request $request): JsonResponse
    {
        $vendor = $request->input('vendor');
        $employee = $request->input('vendor_employee');

        return $this->responseFormatter(config('response.default_200'), [
            'id' => $vendor->id,
            'f_name' => $vendor->f_name,
            'l_name' => $vendor->l_name,
            'phone' => $vendor->phone,
            'email' => $vendor->email,
            'address' => $vendor->address,
            'image_full_url' => $vendor->image_full_url,
            'is_employee' => (bool) $employee,
            'employee_role' => $employee?->loadMissing('role')->role?->only(['id', 'name']),
            ...($employee ? ['roles' => $employee->role ? json_decode($employee->role->modules) : []] : []),
            'counters' => $this->overview->profileCounters($vendor),
            'wallet' => WalletResource::payload($vendor->wallet),
        ]);
    }

    /** My Stores on the home screen: every store (approved, pending and denied), with items and active orders. */
    public function myStores(Request $request): JsonResponse
    {
        $stores = app(StoreService::class)->vendorAppMyStores($request->query('sort') === 'name');

        return $this->responseFormatter(config('response.default_200'), ['stores' => StoreCardResource::renderList($stores)]);
    }

    /**
     * Ongoing Orders across every store, by tab, Regular or Subscription (decisions #30, #31).
     * Each order carries its store; acting on one goes through the usual order endpoints, which
     * check it against the order's own store.
     */
    public function orders(Request $request): JsonResponse
    {
        $tab = array_key_exists($request->query('status'), self::ORDER_TABS) ? $request->query('status') : 'all';
        $subscription = $request->query('order_type') === 'subscription';
        $base = app(OrderService::class)->vendorAppOrdersBase($subscription);

        $counts = collect(self::ORDER_TABS)->map(fn ($statuses) => (clone $base)->whereIn('order_status', $statuses)->count());

        $orders = (clone $base)->whereIn('order_status', self::ORDER_TABS[$tab])
            ->with(['customer.storage', 'storage', 'module.storage', 'store.storage', 'store.translations', 'store.module:id,module_name,module_type', 'store.store_sub', 'orderProDiscount',
                'details' => fn ($query) => $query->select('id', 'order_id', 'item_campaign_id')])
            ->withCount('details')
            ->orderBy('schedule_at', 'desc')
            ->paginate($this->perPage($request), ['*'], 'page', $this->page($request));

        return $this->responseFormatter(config('response.default_200'), [
            'status' => $tab,
            'order_type' => $subscription ? 'subscription' : 'regular',
            'counts' => $counts->all(),
            'orders' => collect($orders->items())->map(fn ($order) => (new OrderResource($order))->toArray($request) + [
                'store' => [
                    'id' => $order->store?->id,
                    'name' => $order->store?->name,
                    'logo_full_url' => $order->store?->logo_full_url,
                    'module_name' => $order->store?->module?->module_name,
                ],
                'items_count' => (int) $order->details_count,
            ])->all(),
            'pagination' => $this->paginateFormatter($orders),
        ]);
    }

    /** A store's share of the vendor wallet, for the Business level's store cards. */
    public function storeWallet(Request $request): JsonResponse
    {
        $storeId = (int) $request->query('store_id');
        abort_unless(\App\Support\Vendor\StoreContext::canAccess($storeId), 404);

        return $this->responseFormatter(config('response.default_200'), ['store_id' => $storeId]
            + app(OrderTransactionService::class)->storeWalletSummary($storeId));
    }

    private function railItem($item): array
    {
        return [
            'id' => $item->id,
            // item | service | vehicle: the three kinds of catalogue row share id numbers.
            'type' => $item->type,
            'name' => $item->name,
            'image_full_url' => $item->image_full_url,
            'order_count' => (int) $item->order_count,
            'avg_rating' => round((float) $item->avg_rating, 1),
            'rating_count' => (int) $item->rating_count,
            'store' => ['id' => $item->store?->id, 'name' => $item->store?->name],
        ];
    }
}
