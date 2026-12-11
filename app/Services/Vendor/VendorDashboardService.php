<?php

namespace App\Services\Vendor;

use App\Services\BaseService;
use App\Services\Item\ItemService;
use App\Services\Item\PharmacyStoreItemService;
use App\Support\Vendor\StoreContext;
use App\Services\Order\OrderService;
use App\Services\Order\OrderTransactionService;
use App\Support\Settings\BusinessRules;
use Carbon\Carbon;
use Modules\Rental\Entities\Trips;
use Modules\Service\Entities\ServiceBooking;

/**
 * The vendor dashboard's numbers.
 *
 * Sibling to `VendorSidebarCountService`, and for the same reason: the dashboard was eight
 * separate COUNT(*) queries plus a year of transaction rows plus two item lists, all assembled
 * with raw SQL inside the controller. The queries themselves belong to the services that own the
 * models — `OrderService`, `OrderTransactionService`, `ItemService`, `VendorService` — so this
 * class holds only what is specific to the dashboard: which aggregates it asks for, and the
 * shaping the view needs.
 */
class VendorDashboardService extends BaseService
{
    // Ten, as the Business overview: two full rows of item cards.
    public const ITEM_LIST_LIMIT = 10;

    private const SCHEDULE_WINDOW_MINUTES = 30;

    // As many as the service provider dashboard's Recent activities.
    private const RECENT_ORDER_LIMIT = 6;

    /**
     * The eight order-status tiles.
     *
     * `$statisticsType` is one of `overall`, `today`, `this_month`. Every per-status condition is
     * a conditional aggregate over one shared base, which is why this is one query rather than
     * the eight it replaced.
     */
    public function orderStatusCounts(string $statisticsType, mixed $storeId, bool $storeConfirms, bool $subSelfDelivery): array
    {
        $now = Carbon::now()->toDateTimeString();
        $windowEnd = Carbon::now()->addMinutes(self::SCHEDULE_WINDOW_MINUTES)->toDateTimeString();

        // Mirrors Order::scopeOrderScheduledIn(30).
        $scheduledIn = '((((created_at <> schedule_at) and (schedule_at between ? and ?)) or schedule_at < ?) or created_at = schedule_at)';

        // Mirrors Order::scopeScheduled().
        $isScheduled = "(created_at <> schedule_at and scheduled = '1')";

        $activeFor = fn (bool $storeSide) => $storeSide
            ? "(order_status not in ('failed','canceled','refund_requested','refunded'))"
            : "(order_status not in ('pending','failed','canceled','refund_requested','refunded') or (order_status = 'pending' and order_type = 'take_away'))";

        $select = implode(', ', [
            "coalesce(sum(order_status in ('confirmed','accepted') and confirmed is not null and {$scheduledIn}), 0) as confirmed",
            "coalesce(sum(order_status = 'processing'), 0) as cooking",
            "coalesce(sum(order_status = 'handover'), 0) as ready_for_delivery",
            "coalesce(sum(order_status = 'picked_up'), 0) as item_on_the_way",
            "coalesce(sum(order_status = 'delivered'), 0) as delivered",
            "coalesce(sum({$isScheduled} and {$activeFor($storeConfirms)}), 0) as scheduled",
            "coalesce(sum({$activeFor($storeConfirms || $subSelfDelivery)}), 0) as `all`",
        ]);

        $row = app(OrderService::class)->storeOrderCounts($storeId, $select, [$now, $windowEnd, $now], [
            'today' => $statisticsType === 'today',
            'this_month' => $statisticsType === 'this_month',
            'series_current' => true,
        ]);
        $refunds = app(OrderService::class)->storeOrderCounts(storeId: $storeId, select: "coalesce(sum(order_status = 'refunded'), 0) as refunded", bindings: [], filters: [
            'today' => $statisticsType === 'today',
            'this_month' => $statisticsType === 'this_month',
        ]);

        $counts = [];

        foreach (['confirmed', 'cooking', 'ready_for_delivery', 'item_on_the_way', 'delivered', 'refunded', 'scheduled', 'all'] as $key) {
            $counts[$key] = (int) ($row->{$key} ?? $refunds->{$key} ?? 0);
        }

        return $counts;
    }

    /**
     * Earning and commission for each of the twelve months of the current year.
     *
     * Months with no transactions come back as 0 rather than being absent, because the chart plots
     * a fixed twelve points and reads them by month number.
     *
     * @return array{earning:array<int,mixed>,commission:array<int,mixed>}
     */
    public function yearlyEarning(mixed $storeId): array
    {
        $rows = app(OrderTransactionService::class)->storeMonthlyEarningRows(
            $storeId,
            Carbon::now()->startOfYear()->format('Y-m-d'),
            Carbon::now()->endOfYear()->format('Y-m-d')
        );

        $earning = [];
        $commission = [];

        for ($month = 1; $month <= 12; $month++) {
            $earning[$month] = 0;
            $commission[$month] = 0;

            foreach ($rows as $row) {
                if ($row['month'] == $month) {
                    $earning[$month] = $row['earning'];
                    $commission[$month] = $row['commission'];
                }
            }
        }

        return ['earning' => $earning, 'commission' => $commission];
    }

    /**
     * The dashboard's two rails: Top selling items, then Top rated items -- or, for a pharmacy,
     * its Recent orders, as the service provider dashboard lists its recent bookings.
     *
     * @return array{top_sell:mixed,most_rated_items?:mixed,recent_orders?:array}
     */
    public function itemHighlights(): array
    {
        $store = StoreContext::store();

        if ($store?->module_type === 'pharmacy') {
            return [
                'top_sell' => app(PharmacyStoreItemService::class)->dashboardHighlights($store->id, self::RECENT_ORDER_LIMIT)['top_sell'],
                'recent_orders' => $this->recentOrders($store->id),
            ];
        }

        return app(ItemService::class)->getStoreDashboardHighlights(self::ITEM_LIST_LIMIT);
    }

    /**
     * The Recent orders rail, ready to print: a link, avatar, "Order #id", who and when, and the
     * status as a label and a tone (the panel's colour names).
     *
     * @return list<array{url:string,image:?string,name:string,sub:string,status:string,tone:string}>
     */
    public function recentOrders(mixed $storeId, ?\Closure $link = null): array
    {
        $badges = [
            'pending' => [translate('messages.Pending'), 'amber'],
            'accepted' => [translate('messages.Accepted'), 'slate'],
            'confirmed' => [translate('messages.Confirmed'), 'blue'],
            'processing' => [translate('messages.Processing'), 'violet'],
            'handover' => [translate('messages.Ready for delivery'), 'orange'],
            'picked_up' => [translate('messages.On the way'), 'teal'],
            'delivered' => [translate('messages.Delivered'), 'green'],
            'refund_requested' => [translate('messages.Refund requested'), 'orange'],
            'refund_request_canceled' => [translate('Refund rejected'), 'slate'],
            'refunded' => [translate('messages.Refunded'), 'slate'],
            'canceled' => [translate('messages.Canceled'), 'red'],
            'failed' => [translate('messages.Failed'), 'red'],
        ];
        $dates = app(\App\Services\System\DateTimeFormatService::class);

        return app(OrderService::class)->latestForStore($storeId, self::RECENT_ORDER_LIMIT)->map(function ($order) use ($badges, $dates, $link) {
            $address = is_array($order->delivery_address) ? $order->delivery_address : (json_decode((string) $order->delivery_address, true) ?: []);
            $who = $order->customer ? trim($order->customer->f_name.' '.$order->customer->l_name) : ($address['contact_person_name'] ?? '');
            [$status, $tone] = $badges[$order->order_status] ?? [ucfirst(str_replace('_', ' ', (string) $order->order_status)), 'slate'];

            return [
                'url' => $link ? $link($order->id) : route('vendor.order.details', ['id' => $order->id]),
                'image' => $order->customer?->image_full_url,
                'name' => translate('messages.Order').' #'.$order->id,
                'sub' => ($who !== '' ? $who.' · ' : '').$dates->dateTime($order->updated_at),
                'status' => $status,
                'tone' => $tone,
            ];
        })->all();
    }

    /**
     * The low-stock banner: how many items are at or below the store's warning level, and — when
     * that is exactly one — which item it is, so the banner can name it.
     *
     * The count comes from `VendorService::outOfStockCount()`, which the vendor API already uses,
     * so the panel and the app cannot drift apart on what "low stock" means.
     *
     * @return array{count:int,item:mixed}
     */
    public function lowStockAlert(mixed $store): array
    {
        $count = app(VendorService::class)->outOfStockCount($store);

        return [
            'count' => $count,
            'item' => $count !== 1 ? null : ($store->module_type === 'pharmacy'
                ? app(PharmacyStoreItemService::class)->lowestStockItem($store->id, (int) $store?->storeConfig?->minimum_stock_for_warning)
                : app(ItemService::class)->findLowestStockForStore(
                    $store->id,
                    (int) $store?->storeConfig?->minimum_stock_for_warning
                )),
        ];
    }

    /**
     * What the dashboard polls for every few seconds: work that has arrived and not been looked at.
     *
     * The three branches are the three things a provider can receive. Rental and Service are
     * module entities and are referenced here exactly as the controller referenced them before —
     * decoupling those behind a contract would be a change of architecture, not a refactor.
     *
     * @return array{new_pending_order:int,new_confirmed_order:int,order_type:string}
     */
    public function unseenWorkCounts(mixed $store): array
    {
        if ($store->module_type == 'rental') {
            return [
                'new_pending_order' => Trips::where(['checked' => 0])->where('provider_id', $store->id)->count(),
                'new_confirmed_order' => 0,
                'order_type' => 'trip',
            ];
        }

        if ($store->module_type == 'service' && service_addon_active()) {
            return [
                'new_pending_order' => ServiceBooking::where(['notification_checked' => 0])->where('provider_id', $store->id)->count(),
                'new_confirmed_order' => 0,
                'order_type' => 'service_booking',
            ];
        }

        $counts = app(OrderService::class)->unseenStoreOrderCounts(
            $store->id,
            ! BusinessRules::storeConfirmsOrder() && ! $store->sub_self_delivery
        );

        return [
            'new_pending_order' => $counts['pending'],
            'new_confirmed_order' => $counts['confirmed'],
            'order_type' => 'store_order',
        ];
    }
}
