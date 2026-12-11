<?php

namespace App\Services\Report;

use App\Models\Store;
use Illuminate\Support\Facades\DB;

/**
 * The per-item order totals the admin's item sales report and its export join back to `items` (doc section 139).
 *
 * Moved out of `ReportController` verbatim: each is a subquery on `order_details`, aggregated BEFORE it is joined to items, because grouping a
 * three-table join by items.id exceeded the gateway timeout on production-sized data. The controller still does the `joinSub`.
 */
class ItemOrderAggregateService
{
    /** Orders that count (delivered, or in a refund flow) in a period of `order_details.created_at`, optionally of one zone or one store. */
    public function byCreatedDate(?string $rangeStart, ?string $rangeEnd, $zone = null, $store = null)
    {
        return DB::table('order_details')
            ->join('orders', function ($join) {
                $join->on('orders.id', '=', 'order_details.order_id')
                    ->whereIn('orders.order_status', ['delivered', 'refund_requested', 'refund_request_canceled']);
            })
            ->when($rangeStart && $rangeEnd, fn ($q) => $q->whereBetween('order_details.created_at', [$rangeStart, $rangeEnd]))
            ->when(isset($zone), fn ($q) => $q->whereIn('orders.store_id', Store::withoutGlobalScopes()->where('zone_id', $zone->id)->select('id')))
            ->when(isset($store), fn ($q) => $q->where('orders.store_id', $store->id))
            ->selectRaw('
                order_details.item_id,
                COUNT(DISTINCT orders.id) as orders_count,
                SUM(order_details.quantity) as orders_sum_quantity,
                SUM(order_details.price * order_details.quantity) as orders_sum_price,
                -- A BOGO free item carries no discount_on_item: it is priced at zero rather
                -- than discounted, so its give-away is added from the column that records
                -- what one free unit was worth. Null on every other line, hence the IFNULL.
                SUM(order_details.discount_on_item * order_details.quantity)
                    + SUM(IFNULL(order_details.bogo_free_value, 0) * order_details.quantity) as total_discount
            ')
            ->groupBy('order_details.item_id');
    }

    /** The same totals with the period taken from the order's `schedule_at` instead (the export's rule). */
    public function byScheduledDate(?string $rangeStart, ?string $rangeEnd)
    {
            return DB::table('order_details')
                ->join('orders', function ($join) use ($rangeStart, $rangeEnd) {
                    $join->on('orders.id', '=', 'order_details.order_id')
                        ->whereIn('orders.order_status', ['delivered', 'refund_requested', 'refund_request_canceled']);

                    if ($rangeStart && $rangeEnd) {
                        $join->whereBetween('orders.schedule_at', [$rangeStart, $rangeEnd]);
                    }
                })
                ->selectRaw('
                    order_details.item_id,
                    COUNT(DISTINCT orders.id) as orders_count,
                    SUM(order_details.quantity) as orders_sum_quantity,
                    SUM(order_details.price * order_details.quantity) as orders_sum_price,
                    -- Same rule as the item report above: the BOGO give-away is not a discount
                    -- on the line, it is the line, so its recorded worth is added in.
                    SUM(order_details.discount_on_item * order_details.quantity)
                    + SUM(IFNULL(order_details.bogo_free_value, 0) * order_details.quantity) as total_discount
                ')
                ->groupBy('order_details.item_id');
    }
}
