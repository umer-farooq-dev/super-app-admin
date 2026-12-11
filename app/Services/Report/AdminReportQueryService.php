<?php

namespace App\Services\Report;

use App\Services\BaseService;
use App\Models\Order;
use App\Models\OrderTransaction;
use App\Models\Item;
use App\Models\Store;
use App\Models\DeliveryMan;
use App\Models\WithdrawalMethod;
use App\Models\DisbursementDetails;
use App\Scopes\StoreScope;
use App\Scopes\ZoneScope;
use Illuminate\Database\Query\Expression;

/**
 * The queries behind the admin report screens and their exports, moved out of Admin/ReportController
 * as they were written. Each method answers one query; the screens decide what to do with it.
 */
class AdminReportQueryService extends BaseService
{

    /** Order transactions of the day-wise report. */
    public function dayWiseTransactions($zone, $search, $key, $store, $moduleId, $filter, $from, $to)
    {
        return OrderTransaction::whereHas('order', function ($q) {
                $q->where('order_type', '!=', 'parcel');
            })
            ->when(isset($zone), function ($query) use ($zone) {
                return $query->where('order_transactions.zone_id', $zone->id);
            })
            ->when($search, function ($query) use ($key) {
                return $query->search(keywords: $key, mainCol: 'order_id', orderByRelevance: false);
            })
            ->when(isset($store), function ($query) use ($store) {
                return $query->whereHas('order', function ($q) use ($store) {
                    $q->where('store_id', $store->id);
                });
            })
            ->when($moduleId, function ($query) use ($moduleId) {
                return $query->where('order_transactions.module_id', $moduleId);
            })
            ->applyDateFilter($filter, $from, $to, 'order_transactions.created_at');
    }

    /** Orders of the day-wise report. */
    public function dayWiseOrders($zone, $search, $key, $moduleId, $store, $filter, $from, $to)
    {
        return Order::where('order_type', '!=', 'parcel')
                ->when(isset($zone), function ($query) use ($zone) {
                    return $query->where('zone_id', $zone->id);
                })
                ->when($search, function ($query) use ($key) {
                    return $query->search(keywords: $key, mainCol: 'id', orderByRelevance: false);
                })
                ->when($moduleId, function ($query) use ($moduleId) {
                    return $query->module($moduleId);
                })
                ->when(isset($store), function ($query) use ($store) {
                    return $query->where('store_id', $store->id);
                })
                ->applyDateFilter($filter, $from, $to)
                ->Notpos();
    }

    /** Items of the item-wise export. */
    public function itemWiseExportItems($orderAggregates, $request, $category, $key)
    {
        return Item::withoutGlobalScope(StoreScope::class)->withStorage()
        ->joinSub($orderAggregates, 'item_orders', function ($join) {
            $join->on('item_orders.item_id', '=', 'items.id');
        })
        ->select([
            'items.*',
            'item_orders.orders_count',
            'item_orders.orders_sum_quantity',
            'item_orders.orders_sum_price',
            'item_orders.total_discount',
        ])
        ->when($request->query('module_id', null), fn($q) => $q->where('items.module_id', $request->query('module_id')))
        ->when(isset($category), fn($q) => $q->where('items.category_id', $category->id))
        ->when($request['search'], fn($q) => $q->where(function ($q2) use ($key) {
            foreach ($key as $value) {
                $q2->orWhere('items.name', 'like', "%{$value}%");
            }
        }))
        ->with('module', 'store')
        ->orderByDesc('orders_count');
    }

    /** Parcel transactions of the report screen. */
    public function parcelTransactions($parcelModuleIds, $module_id, $zone, $request, $key, $filter, $from, $to)
    {
        return OrderTransaction::whereHas('order', function ($q) {
                    $q->where('order_type', 'parcel');
                })
                ->when(! empty($parcelModuleIds), function ($q) use ($module_id, $parcelModuleIds) {
                    if ($module_id) {
                        $q->where('module_id', $module_id);
                    } else {
                        $q->whereIn('module_id', $parcelModuleIds);
                    }
                })
                ->when(isset($zone), function ($q) use ($zone) {
                    return $q->where('zone_id', $zone->id);
                })
                ->when($request['search'], function ($q) use ($key) {
                    return $q->where(function ($qq) use ($key) {
                        foreach ($key as $value) {
                            $qq->orWhere('order_id', 'like', "%{$value}%");
                        }
                    });
                })
                ->applyDateFilter($filter, $from, $to, 'created_at');
    }

    /** Parcel orders behind the report totals. */
    public function parcelOrdersStatsQuery($appliedModuleIds, $zone, $search, $key, $filter, $from, $to)
    {
        return Order::where('order_type', 'parcel')
                ->when(! empty($appliedModuleIds), function ($query) use ($appliedModuleIds) {
                    return $query->whereIn('module_id', $appliedModuleIds);
                })
                ->when(isset($zone), function ($query) use ($zone) {
                    return $query->where('zone_id', $zone->id);
                })
                ->when($search, function ($query) use ($key) {
                    return $query->search(keywords: $key, mainCol: 'id', orderByRelevance: false);
                })
                ->applyDateFilter($filter, $from, $to)
                ->Notpos();
    }

    /** Parcel transactions of the export. */
    public function parcelTransactionsForExport($parcelModuleIds, $module_id, $zone, $request, $key, $filter, $from, $to)
    {
        return OrderTransaction::whereHas('order', function ($q) {
                    $q->where('order_type', 'parcel');
                })
                ->when(! empty($parcelModuleIds), function ($q) use ($module_id, $parcelModuleIds) {
                    if ($module_id) {
                        $q->where('module_id', $module_id);
                    } else {
                        $q->whereIn('module_id', $parcelModuleIds);
                    }
                })
                ->when(isset($zone), function ($q) use ($zone) {
                    return $q->where('zone_id', $zone->id);
                })
                ->when($request['search'], function ($q) use ($key) {
                    return $q->where(function ($qq) use ($key) {
                        foreach ($key as $value) {
                            $qq->orWhere('order_id', 'like', "%{$value}%");
                        }
                    });
                })
                ->applyDateFilter($filter, $from, $to, 'created_at');
    }

    /** The four figures at the top of the parcel transaction export. */
    public function parcelExportTotals($parcelModuleIds, $module_id, $zone, $request, $key, $filter, $from, $to): array
    {
        $base = function () use ($request, $zone, $key, $module_id, $parcelModuleIds, $from, $to, $filter) {
            return $this->parcelTransactionsForExport($parcelModuleIds, $module_id, $zone, $request, $key, $filter, $from, $to);
        };

        $admin_earned = (clone $base())->notRefunded()->sum(new Expression('admin_commission'));
        $admin_earned_delivery_commission = (clone $base())
            ->sum(new Expression('case when delivery_man_id is null then original_delivery_charge else delivery_fee_comission end'));
        $deliveryman_earned = (clone $base())
            ->whereNotNull('delivery_man_id')
            ->sum(new Expression('original_delivery_charge + dm_tips'));

        $parcelOrderBase = function () use ($request, $zone, $key, $module_id, $parcelModuleIds, $from, $to, $filter) {
            return $this->parcelOrdersForExport($parcelModuleIds, $module_id, $zone, $request, $key, $filter, $from, $to);
        };

        $delivered = (clone $parcelOrderBase())
            ->whereIn('order_status', ['delivered', 'refund_requested', 'refund_request_canceled'])
            ->sum('order_amount');
        $canceled = (clone $parcelOrderBase())
            ->where('order_status', 'refunded')
            ->sum(new Expression('order_amount - delivery_charge - dm_tips'));

        return [
            'admin_earned' => $admin_earned + $admin_earned_delivery_commission,
            'deliveryman_earned' => $deliveryman_earned,
            'delivered' => $delivered,
            'canceled' => $canceled,
        ];
    }

    /** Parcel orders of the export. */
    public function parcelOrdersForExport($parcelModuleIds, $module_id, $zone, $request, $key, $filter, $from, $to)
    {
        return Order::where('order_type', 'parcel')
                ->when(! empty($parcelModuleIds), function ($q) use ($module_id, $parcelModuleIds) {
                    if ($module_id) {
                        $q->where('module_id', $module_id);
                    } else {
                        $q->whereIn('module_id', $parcelModuleIds);
                    }
                })
                ->when(isset($zone), function ($q) use ($zone) {
                    return $q->where('zone_id', $zone->id);
                })
                ->when($request['search'], function ($q) use ($key) {
                    return $q->where(function ($qq) use ($key) {
                        foreach ($key as $value) {
                            $qq->orWhere('id', 'like', "%{$value}%");
                        }
                    });
                })
                ->applyDateFilter($filter, $from, $to, 'created_at')
                ->Notpos();
    }

    /** Per-store order totals for the store summary. */
    public function storeOrderAggregates($rangeStart, $rangeEnd)
    {
        return Order::StoreOrder()
            ->when($rangeStart && $rangeEnd, fn ($q) => $q->whereBetween('schedule_at', [$rangeStart, $rangeEnd]))
            ->toBase()
            ->selectRaw("
                store_id,
                COUNT(*) as total_orders,
                COALESCE(SUM(order_status = 'delivered'), 0) as delivered,
                COALESCE(SUM(order_status = 'canceled'), 0) as canceled,
                COALESCE(SUM(order_status = 'refunded'), 0) as refunded,
                COALESCE(SUM(refund_requested IS NOT NULL), 0) as refund_requested,
                COALESCE(SUM(CASE WHEN order_status = 'delivered' THEN order_amount ELSE 0 END), 0) as delivered_amount
            ")
            ->groupBy('store_id');
    }

    /** Stores joined to their order totals, for the store summary. */
    public function storeSummaryRows($orderAggregates, $request, $key)
    {
        return Store::leftJoinSub($orderAggregates, 'order_aggregates', function ($join) {
            $join->on('order_aggregates.store_id', '=', 'stores.id');
        })
        ->when($request['search'], function ($query) use ($key) {
            $query->where(function ($q) use ($key) {
                foreach ($key as $value) {
                    $q->orWhere('name', 'like', "%{$value}%");
                }
            });
        })
        ->select([
            'stores.*',
            new Expression('COALESCE(order_aggregates.total_orders, 0) AS total_orders'),
            new Expression('COALESCE(order_aggregates.delivered, 0) AS delivered'),
            new Expression('COALESCE(order_aggregates.canceled, 0) AS canceled'),
            new Expression('COALESCE(order_aggregates.refunded, 0) AS refunded'),
            new Expression('COALESCE(order_aggregates.refund_requested, 0) AS refund_requested'),
            new Expression('COALESCE(order_aggregates.delivered_amount, 0) AS delivered_amount'),
        ])
        ->orderByDesc('total_orders')
        ->paginate(config('default_pagination'));
    }

    /** How many stores were created in the period. */
    public function newStoresCount($filter)
    {
        return Store::applyDateFilter($filter, null, null, 'created_at')->count();
    }

    /** Order totals by payment method in the period. */
    public function paymentMethodTotals($filter)
    {
        return Order::applyDateFilter($filter, null, null, 'schedule_at')
            ->StoreOrder()->Delivered()->NotRefunded()
            ->selectRaw(new Expression("sum(`order_amount`) as total_order_amount, count(*) as order_count, IF((`payment_method`='cash_on_delivery'), `payment_method`, IF(`payment_method`='wallet',`payment_method`, 'digital_payment')) as 'payment_methods'"))->groupBy('payment_methods')
            ->get();
    }

    /** Order totals for the summary cards. */
    public function summaryTotals($filter)
    {
        return Order::applyDateFilter($filter, null, null, 'schedule_at')
        ->StoreOrder()
        ->selectRaw("
            COUNT(*) as total_orders,

            SUM(CASE
                WHEN order_status = 'delivered'
                THEN order_amount
                ELSE 0
            END) as total_order_amount,

            SUM(CASE
                WHEN order_status IN ('pending','accepted','confirmed','processing','handover','picked_up')
                THEN 1 ELSE 0
            END) as total_ongoing,

            SUM(CASE
                WHEN order_status IN ('failed','canceled')
                THEN 1 ELSE 0
            END) as total_canceled,

            SUM(CASE
                WHEN order_status = 'delivered'
                THEN 1 ELSE 0
            END) as total_delivered
        ")
        ->first();
    }

    /** How many items were created in the period. */
    public function newItemsCount($filter)
    {
        return Item::applyDateFilter($filter, null, null, 'created_at')->count();
    }

    /** Stores of the summary, searched. */
    public function storeSummarySearchRows($filter, $key)
    {
        return Store::with('orders')
            ->when(in_array($filter, ['this_year', 'this_month', 'previous_year', 'this_week', 'all_time']), function ($query) use ($filter) {
                return $query->with([
                    'orders' => function ($query) use ($filter) {
                        $query->StoreOrder()->applyDateFilter($filter, null, null, 'schedule_at');
                    },
                ]);
            })
            ->where(function ($q) use ($key) {
                foreach ($key as $value) {
                    $q->orWhere('name', 'like', "%{$value}%");
                }
            })->Active()
            ->limit(25)->get();
    }

    /** Items sold, for the store sales export. */
    public function storeSalesExportItems($orderAggregates, $zone, $store, $request, $key)
    {
        return Item::withoutGlobalScope(StoreScope::class)
            ->joinSub($orderAggregates, 'item_orders', function ($join) {
                $join->on('item_orders.item_id', '=', 'items.id');
            })
            // A subquery rather than pluck('id'), which inlined every store id in the zone.
            ->when(isset($zone), fn($q) => $q->whereIn('items.store_id',
                Store::withoutGlobalScopes()->where('zone_id', $zone->id)->select('id')))
            ->when(isset($store), fn($q) => $q->where('items.store_id', $store->id))
            ->when(isset($request['search']), function ($q) use ($key) {
                $q->where(function ($sub) use ($key) {
                    foreach ($key as $value) {
                        $sub->orWhere('items.name', 'like', "%{$value}%");
                    }
                });
            })
            ->select([
                'items.*',
                'item_orders.orders_count',
                'item_orders.orders_sum_quantity',
                'item_orders.orders_sum_price',
                'item_orders.total_discount',
            ])
            ->orderByDesc('orders_count');
    }

    /** Orders for the store sales export. */
    public function storeSalesOrders($zone, $store, $from, $to, $filter)
    {
        return Order::StoreOrder()
            ->whereNotIn('orders.order_status', ['refunded', 'failed', 'canceled'])
            ->Delivered()
            ->when(isset($zone), fn($q) => $q->whereIn('orders.store_id', $zone->stores()->pluck('id')))
            ->when(isset($store), fn($q) => $q->where('orders.store_id', $store->id))
            ->when(isset($from, $to) && $from && $to && $filter == 'custom', fn($q) =>
                $q->whereBetween('orders.schedule_at', [$from . " 00:00:00", $to . " 23:59:59"])
            )
            ->applyDateFilter($filter, $from, $to, 'orders.schedule_at')
            ->leftJoin('order_transactions', 'order_transactions.order_id', '=', 'orders.id')
            ->selectRaw("
                SUM(orders.order_amount) as total_order_amount,
                SUM(orders.total_tax_amount) as total_tax_amount,
                COUNT(*) as total_order,
                SUM(order_transactions.admin_commission) as transaction_sum_admin_commission,
                SUM(order_transactions.delivery_fee_comission) as transaction_sum_delivery_fee_comission,
                SUM(order_transactions.admin_expense) as transaction_sum_admin_expense,
                SUM(order_transactions.store_amount) as transaction_sum_store_amount
            ")
            ->first();
    }

    /** Orders of the store order report screen. */
    public function storeOrdersPage($request, $key, $zone, $store, $filter, $from, $to)
    {
        return Order::with(['customer', 'store', 'orderProDiscount'])
            ->when(isset($request['search']), function ($query) use ($key) {
                return $query->where(function ($q) use ($key) {
                    foreach ($key as $value) {
                        $q->orWhere('id', 'like', "%{$value}%");
                    }
                });
            })
            ->when(isset($zone), function ($query) use ($zone) {
                return $query->whereIn('store_id', $zone->stores->pluck('id'));
            })
            ->when(isset($store), function ($query) use ($store) {
                return $query->where('store_id', $store->id);
            })
            ->applyDateFilter($filter, $from, $to, 'schedule_at')
            ->StoreOrder()->NotRefunded()
            ->withSum('transaction', 'admin_commission')
            ->withSum('transaction', 'admin_expense')
            ->withSum('transaction', 'delivery_fee_comission')
            ->orderBy('schedule_at', 'desc')->paginate(config('default_pagination'));
    }

    /** Totals of the store order report. */
    public function storeOrdersSummary($zone, $store, $from, $to, $filter)
    {
        return Order::StoreOrder()
            ->NotRefunded()
            ->when(isset($zone), fn($q) => $q->whereIn('orders.store_id', $zone->stores->pluck('id')))
            ->when(isset($store), fn($q) => $q->where('orders.store_id', $store->id))
            ->when(isset($from, $to) && $from && $to && $filter == 'custom', fn($q) =>
                $q->whereBetween('orders.schedule_at', [$from . " 00:00:00", $to . " 23:59:59"])
            )
            ->applyDateFilter($filter, $from, $to, 'orders.schedule_at')
            ->leftJoin('order_transactions', 'order_transactions.order_id', '=', 'orders.id')
            ->selectRaw("
                COUNT(*) as total_orders_count,
                SUM(orders.order_amount) as total_order_amount,
                SUM(orders.coupon_discount_amount) as total_coupon_discount,
                SUM(orders.store_discount_amount) as total_product_discount,
                SUM(CASE WHEN orders.order_status IN ('pending', 'accepted', 'confirmed', 'processing', 'handover', 'picked_up') THEN orders.order_amount ELSE 0 END) as total_ongoing,
                SUM(CASE WHEN orders.order_status IN ('failed', 'canceled') THEN orders.order_amount ELSE 0 END) as total_canceled,
                SUM(CASE WHEN orders.order_status = 'delivered' THEN orders.order_amount ELSE 0 END) as total_delivered,
                SUM(CASE WHEN orders.order_status IN ('pending', 'accepted', 'confirmed', 'processing', 'handover', 'picked_up') THEN 1 ELSE 0 END) as total_ongoing_count,
                SUM(CASE WHEN orders.order_status IN ('failed', 'canceled') THEN 1 ELSE 0 END) as total_canceled_count,
                SUM(CASE WHEN orders.order_status = 'delivered' THEN 1 ELSE 0 END) as total_delivered_count,
                SUM(order_transactions.admin_commission) as transaction_sum_admin_commission,
                SUM(order_transactions.delivery_fee_comission) as transaction_sum_delivery_fee_comission,
                SUM(order_transactions.admin_expense) as transaction_sum_admin_expense
            ")
            ->first();
    }

    /** Order totals by payment method for the store order report. */
    public function storeOrderPaymentMethods($zone, $store, $filter, $from, $to)
    {
        return Order::when(isset($zone), function ($query) use ($zone) {
            return $query->whereIn('store_id', $zone->stores->pluck('id'));
        })
            ->when(isset($store), function ($query) use ($store) {
                return $query->where('store_id', $store->id);
            })
            ->applyDateFilter($filter, $from, $to, 'schedule_at')
            ->StoreOrder()->NotRefunded()
            ->selectRaw(new Expression("sum(`order_amount`) as total_order_amount, count(*) as order_count, IF((`payment_method`='cash_on_delivery'), `payment_method`, IF(`payment_method`='wallet',`payment_method`, 'digital_payment')) as 'payment_methods'"))
            ->groupBy('payment_methods')
            ->get();
    }

    /** Orders of the store order report, searched. */
    public function storeOrdersSearchPage($zone, $store, $from, $to, $key)
    {
        return Order::with(['customer', 'store', 'orderProDiscount'])
            ->when(isset($zone), function ($query) use ($zone) {
                return $query->whereIn('store_id', $zone->stores->pluck('id'));
            })
            ->when(isset($store), function ($query) use ($store) {
                return $query->where('store_id', $store->id);
            })
            ->when(isset($from) && isset($to) && $from != null && $to != null, function ($query) use ($from, $to) {
                return $query->whereBetween('created_at', [$from . " 00:00:00", $to . " 23:59:59"]);
            })
            ->where(function ($q) use ($key) {
                foreach ($key as $value) {
                    $q->orWhere('id', 'like', "%{$value}%");
                }
            })
            ->withSum('transaction', 'admin_commission')
            ->withSum('transaction', 'admin_expense')
            ->withSum('transaction', 'delivery_fee_comission')
            ->StoreOrder()->NotRefunded()
            ->orderBy('schedule_at', 'desc')
            ->limit(25)->get();
    }

    /** Base query of the store order export. */
    public function storeOrdersExportBase($request, $key, $zone, $store, $filter, $from, $to)
    {
        return Order::query()
        ->with([
            'customer',
            'store',
            'orderProDiscount',
        ])
        ->when(isset($request['search']), function ($query) use ($key) {
            return $query->where(function ($q) use ($key) {
                foreach ($key as $value) {
                    $q->orWhere('id', 'like', "%{$value}%");
                }
            });
        })
            ->when(isset($zone), function ($query) use ($zone) {
                return $query->whereIn('store_id', $zone->stores->pluck('id'));
            })
            ->when(isset($store), function ($query) use ($store) {
                return $query->where('store_id', $store->id);
            })
            ->applyDateFilter($filter, $from, $to, 'schedule_at')
            ->StoreOrder()->NotRefunded()
            ->withSum('transaction', 'admin_commission')
            ->withSum('transaction', 'admin_expense')
            ->withSum('transaction', 'delivery_fee_comission')
            ->orderBy('schedule_at', 'desc')
            ->orderBy('id');
    }

    /** Order list of the store order export. */
    public function storeOrdersExportList($zone, $store, $filter, $from, $to)
    {
        return Order::query()
            ->with([
                'customer',
                'store',
                'orderProDiscount',
            ])
            ->when(isset($zone), function ($query) use ($zone) {
                return $query->whereIn('store_id', $zone->stores->pluck('id'));
            })
            ->when(isset($store), function ($query) use ($store) {
                return $query->where('store_id', $store->id);
            })
            ->applyDateFilter($filter, $from, $to, 'schedule_at')
            ->StoreOrder()->NotRefunded()
            ->withSum('transaction', 'admin_commission')
            ->withSum('transaction', 'admin_expense')
            ->withSum('transaction', 'delivery_fee_comission')
            ->orderBy('schedule_at', 'desc')->get();
    }

    /** Stores of the store summary export. */
    public function storeSummaryExportStores($filter, $key)
    {
        return Store::with('orders')
            ->when(in_array($filter, ['this_year', 'this_month', 'previous_year', 'this_week', 'all_time']), function ($query) use ($filter) {
                return $query->with([
                    'orders' => function ($query) use ($filter) {
                        $query->StoreOrder()->applyDateFilter($filter, null, null, 'schedule_at');
                    },
                ]);
            })
            ->where(function ($q) use ($key) {
                foreach ($key as $value) {
                    $q->orWhere('name', 'like', "%{$value}%");
                }
            })
            ->Active()->orderBy('order_count', 'DESC')->get();
    }

    /** Order totals by payment method for the summary export. */
    public function storeSummaryExportPaymentMethods($filter)
    {
        return Order::applyDateFilter($filter, null, null, 'schedule_at')
                ->StoreOrder()->Delivered()->NotRefunded()
                ->selectRaw(new Expression("sum(`order_amount`) as total_order_amount, count(*) as order_count, IF((`payment_method`='cash_on_delivery'), `payment_method`, IF(`payment_method`='wallet',`payment_method`, 'digital_payment')) as 'payment_methods'"))->groupBy('payment_methods')
                ->get();
    }

    /** Orders of the store summary export. */
    public function storeSummaryExportOrders($filter)
    {
        return Order::applyDateFilter($filter, null, null, 'schedule_at')->StoreOrder()->select(['id', 'order_status', 'order_amount'])->get();
    }

    /** Orders of the order report. */
    public function orderReportPage($zone, $store, $customer, $filter, $from, $to, $request, $key)
    {
        return Order::with(['customer', 'store', 'transaction', 'orderProDiscount'])
            ->withSum('details as item_discount_total', new Expression('discount_on_item * quantity'))
            ->when(request('module_id'), function ($query) {
                return $query->module(request('module_id'));
            })
            ->when(isset($zone), function ($query) use ($zone) {
                return $query->where('zone_id', $zone->id);
            })
            ->when(isset($store), function ($query) use ($store) {
                return $query->where('store_id', $store->id);
            })
            ->when(isset($customer), function ($query) use ($customer) {
                return $query->where('user_id', $customer->id);
            })
            ->applyDateFilter($filter, $from, $to, 'schedule_at')
            ->when($request['search'], function ($query) use ($key) {
                return $query->where(function ($q) use ($key) {
                    foreach ($key as $value) {
                        $q->orWhere('id', 'like', "%{$value}%");
                    }
                });
            })
            ->StoreOrder()
            ->withSum('transaction', 'admin_commission')
            ->withSum('transaction', 'admin_expense')
            ->withSum('transaction', 'delivery_fee_comission')
            ->orderBy('schedule_at', 'desc')->paginate(config('default_pagination'))->withQueryString();
    }

    /** Totals of the order report. */
    public function orderReportStats($zone, $store, $customer, $filter, $from, $to, $request, $key)
    {
        return Order::when(request('module_id'), function ($query) {
            return $query->module(request('module_id'));
        })
            ->when(isset($zone), function ($query) use ($zone) {
                return $query->where('zone_id', $zone->id);
            })
            ->when(isset($store), function ($query) use ($store) {
                return $query->where('store_id', $store->id);
            })
            ->when(isset($customer), function ($query) use ($customer) {
                return $query->where('user_id', $customer->id);
            })
            ->applyDateFilter($filter, $from, $to, 'schedule_at')
            ->when($request['search'], function ($query) use ($key) {
                return $query->where(function ($q) use ($key) {
                    foreach ($key as $value) {
                        $q->orWhere('id', 'like', "%{$value}%");
                    }
                });
            })
            ->StoreOrder()
            ->selectRaw("
                COUNT(CASE WHEN order_status = 'canceled' THEN 1 END) as canceled_count,
                COUNT(CASE WHEN order_status = 'delivered' THEN 1 END) as delivered_count,
                COUNT(CASE WHEN order_status IN ('accepted', 'confirmed', 'processing', 'handover') THEN 1 END) as progress_count,
                COUNT(CASE WHEN order_status = 'failed' THEN 1 END) as failed_count,
                COUNT(CASE WHEN order_status = 'refunded' THEN 1 END) as refunded_count,
                COUNT(CASE WHEN order_status = 'picked_up' THEN 1 END) as on_the_way_count
            ")
            ->first();
    }

    /** Orders of the order report export. */
    public function orderReportExport($zone, $store, $customer, $filter, $from, $to, $request, $key)
    {
        return Order::with(['customer', 'store', 'orderProDiscount'])
            ->withSum('details as item_discount_total', new Expression('discount_on_item * quantity'))
            ->when(request('module_id'), function ($query) {
                return $query->module(request('module_id'));
            })
            ->when(isset($zone), function ($query) use ($zone) {
                return $query->where('zone_id', $zone->id);
            })
            ->when(isset($store), function ($query) use ($store) {
                return $query->where('store_id', $store->id);
            })
            ->when(isset($customer), function ($query) use ($customer) {
                return $query->where('user_id', $customer->id);
            })
            ->applyDateFilter($filter, $from, $to, 'schedule_at')
            ->when(isset($request['search']), function ($query) use ($key) {
                return $query->where(function ($q) use ($key) {
                    foreach ($key as $value) {
                        $q->orWhere('id', 'like', "%{$value}%");
                    }
                });
            })
            ->StoreOrder()
            ->withSum('transaction', 'admin_commission')
            ->withSum('transaction', 'admin_expense')
            ->withSum('transaction', 'delivery_fee_comission')
            ->orderBy('schedule_at', 'desc')
            ->orderBy('id', 'asc');
    }

    /** Parcel orders of the parcel report. */
    public function parcelReportQuery($parcelModuleIds, $module_id, $zone, $customer, $filter, $from, $to, $key)
    {
        return Order::query()
                ->ParcelOrder()
                ->when(! empty($parcelModuleIds), function ($q) use ($module_id, $parcelModuleIds) {
                    if ($module_id) {
                        $q->where('module_id', $module_id);
                    } else {
                        $q->whereIn('module_id', $parcelModuleIds);
                    }
                })
                ->when(isset($zone), fn ($q) => $q->where('zone_id', $zone->id))
                ->when(isset($customer), fn ($q) => $q->where('user_id', $customer->id))
                ->applyDateFilter($filter, $from, $to, 'schedule_at')
                ->when(! empty($key), function ($q) use ($key) {
                    return $q->where(function ($qq) use ($key) {
                        foreach ($key as $value) {
                            $qq->orWhere('id', 'like', "%{$value}%");
                        }
                    });
                });
    }

    /** Parcel orders of the parcel report export. */
    public function parcelReportExportList($parcelModuleIds, $module_id, $zone, $customer, $filter, $from, $to, $key)
    {
        return Order::query()
            ->with([
                'customer',
                'transaction',
                'orderProDiscount',
            ])
            ->ParcelOrder()
            ->when(! empty($parcelModuleIds), function ($q) use ($module_id, $parcelModuleIds) {
                if ($module_id) {
                    $q->where('module_id', $module_id);
                } else {
                    $q->whereIn('module_id', $parcelModuleIds);
                }
            })
            ->when(isset($zone), fn ($q) => $q->where('zone_id', $zone->id))
            ->when(isset($customer), fn ($q) => $q->where('user_id', $customer->id))
            ->applyDateFilter($filter, $from, $to, 'schedule_at')
            ->when(! empty($key), function ($q) use ($key) {
                return $q->where(function ($qq) use ($key) {
                    foreach ($key as $value) {
                        $qq->orWhere('id', 'like', "%{$value}%");
                    }
                });
            })
            ->withSum('transaction', 'admin_commission')
            ->withSum('transaction', 'admin_expense')
            ->withSum('transaction', 'delivery_fee_comission')
            ->orderBy('schedule_at', 'desc')->get();
    }

    /** One order transaction with what a statement prints. */
    public function statementTransaction($id)
    {
        return OrderTransaction::with('order', 'order.details', 'order.customer', 'order.store')->where('id', $id)->first();
    }

    /** One rider, or a 404. */
    public function findRiderOrFail($rider_id)
    {
        return DeliveryMan::rider()->findOrFail($rider_id);
    }

    /** Withdrawal methods that are switched on. */
    public function activeWithdrawalMethods()
    {
        return WithdrawalMethod::ofStatus(1)->get();
    }

    /** Payout lines of the disbursement report. */
    public function disbursementReportQuery($tab, $zone, $store, $module_id, $delivery_man, $rider, $payment_method_id, $status, $filter, $from, $to, $request, $key)
    {
        return DisbursementDetails::with(['vendor.stores:id,vendor_id,name', 'store.vendor', 'delivery_man', 'rider', 'withdraw_method'])
        // Store payouts are made per vendor (multi-store plan, decision #17): the store, zone and
        // module filters match the vendor who owns such a store.
        ->when((isset($tab) && ($tab == 'store')), function ($query) {
            return $query->whereNotNull('vendor_id');
        })
            ->when((isset($tab) && ($tab == 'delivery_man')), function ($query) {
                return $query->whereNotNull('delivery_man_id')->whereHas('delivery_man', function($q) {
                    $q->where('is_ride', 0);
                });
            })
            ->when((isset($tab) && ($tab == 'rider')), function ($query) {
                return $query->whereNotNull('delivery_man_id')->whereHas('rider', function($q) {
                    return $q;
                });
            })
            ->when((isset($zone) && ($tab == 'store')), function ($query) use ($zone) {
                return $query->whereHas('vendor.stores',function($q)use ($zone){
                    $q->where('zone_id', $zone->id);
                });
            })
            ->when((isset($store) && ($tab == 'store')), function ($query) use ($store) {
                return $query->where('vendor_id', $store->vendor_id);
            })
            ->when((isset($module_id) &&  is_numeric($module_id)&& ($tab == 'store')), function ($query) use ($module_id) {
                return $query->whereHas('vendor.stores', function ($query) use ($module_id) {
                    $query->where('module_id',$module_id);
                });
            })
            // A delivery-man payout line carries no store, so going through `store` matched
            // nothing and the zone filter emptied the tab. Their own zone is the one meant (D3/D2).
            ->when((isset($zone) && ($tab == 'delivery_man')), function ($query) use ($zone) {
                return $query->whereHas('delivery_man',function($q)use ($zone){
                    $q->where('zone_id', $zone->id);
                });
            })
            ->when((isset($zone) && ($tab == 'rider')), function ($query) use ($zone) {
                return $query->whereHas('rider',function($q)use ($zone){
                    $q->where('zone_id', $zone->id);
                });
            })
            ->when((isset($delivery_man) && ($tab == 'delivery_man')), function ($query) use ($delivery_man) {
                return $query->where('delivery_man_id', $delivery_man->id);
            })
            ->when((isset($rider) && ($tab == 'rider')), function ($query) use ($rider) {
                return $query->where('delivery_man_id', $rider->id);
            })
            ->when((isset($payment_method_id) && ($payment_method_id != 'all')), function ($query) use ($payment_method_id) {
                return $query->whereHas('withdraw_method',function($q)use ($payment_method_id){
                    $q->where('withdrawal_method_id', $payment_method_id);
                });
            })
            ->when((isset($status) && ($status != 'all')), function ($query) use ($status) {
                return $query->where('status', $status);
            })
            ->when(isset($filter) , function ($query) use ($filter,$from, $to) {
                return $query->applyDateFilter($filter, $from, $to);
            })
            ->when($request['search'], function ($q) use ($key) {
                $q->where(function ($query) use ($key) {
                    foreach ($key as $value) {
                        $query->orWhere('disbursement_id', 'like', "%{$value}%")
                              ->orWhere('status', 'like', "%{$value}%")
                              ->orWhereHas('withdraw_method', function ($subQuery) use ($value) {
                                  $subQuery->where('method_name','like', "%{$value}%");
                              });
                    }
                });
            })
            ->latest();
    }

    /** Payout lines of the disbursement report export. */
    public function disbursementReportExportQuery($tab, $zone, $store, $module_id, $delivery_man, $rider, $payment_method_id, $status, $filter, $from, $to, $request, $key)
    {
        return DisbursementDetails::with(['vendor.stores:id,vendor_id,name', 'store', 'delivery_man', 'rider', 'withdraw_method'])
        // Store payouts are made per vendor (multi-store plan, decision #17): the store, zone and
        // module filters match the vendor who owns such a store.
        ->when((isset($tab) && ($tab == 'store')), function ($query) {
            return $query->whereNotNull('vendor_id');
        })
            ->when((isset($tab) && ($tab == 'delivery_man')), function ($query) {
                return $query->whereNotNull('delivery_man_id')->whereHas('delivery_man', function($q) {
                    $q->where('is_ride', 0);
                });
            })
            ->when((isset($tab) && ($tab == 'rider')), function ($query) {
                return $query->whereNotNull('delivery_man_id')->whereHas('rider', function($q) {
                    return $q;
                });
            })
            ->when((isset($zone) && ($tab == 'store')), function ($query) use ($zone) {
                return $query->whereHas('vendor.stores',function($q)use ($zone){
                    $q->where('zone_id', $zone->id);
                });
            })
            ->when((isset($store) && ($tab == 'store')), function ($query) use ($store) {
                return $query->where('vendor_id', $store->vendor_id);
            })
            // A delivery-man payout line carries no store, so going through `store` matched
            // nothing and the zone filter emptied the tab. Their own zone is the one meant (D3/D2).
            ->when((isset($zone) && ($tab == 'delivery_man')), function ($query) use ($zone) {
                return $query->whereHas('delivery_man',function($q)use ($zone){
                    $q->where('zone_id', $zone->id);
                });
            })
            ->when((isset($zone) && ($tab == 'rider')), function ($query) use ($zone) {
                return $query->whereHas('rider',function($q)use ($zone){
                    $q->where('zone_id', $zone->id);
                });
            })
            ->when((isset($module_id) &&  is_numeric($module_id)&& ($tab == 'store')), function ($query) use ($module_id) {
                return $query->whereHas('vendor.stores', function ($query) use ($module_id) {
                    $query->where('module_id',$module_id);
                });
            })
            ->when((isset($delivery_man) && ($tab == 'delivery_man')), function ($query) use ($delivery_man) {
                return $query->where('delivery_man_id', $delivery_man->id);
            })
            ->when((isset($rider) && ($tab == 'rider')), function ($query) use ($rider) {
                return $query->where('delivery_man_id', $rider->id);
            })
            ->when((isset($payment_method_id) && ($payment_method_id != 'all')), function ($query) use ($payment_method_id) {
                return $query->whereHas('withdraw_method',function($q)use ($payment_method_id){
                    $q->where('withdrawal_method_id', $payment_method_id);
                });
            })
            ->when((isset($status) && ($status != 'all')), function ($query) use ($status) {
                return $query->where('status', $status);
            })
            ->when(isset($filter) , function ($query) use ($filter,$from, $to) {
                return $query->applyDateFilter($filter, $from, $to);
            })
            ->when($request['search'], function ($q) use ($key) {
                $q->where(function ($query) use ($key) {
                    foreach ($key as $value) {
                        $query->orWhere('disbursement_id', 'like', "%{$value}%")
                              ->orWhere('status', 'like', "%{$value}%")
                              ->orWhereHas('withdraw_method', function ($subQuery) use ($value) {
                                  $subQuery->where('method_name','like', "%{$value}%");
                              });
                    }
                });
            })
            ->latest()->orderBy('id', 'asc');
    }

    /** Items with their delivered-order counts and sums for the item report. */
    public function itemWiseReportItems($from, $to, $filter, $request, $zone, $store, $category, $key)
    {
        return \App\Models\Item::withoutGlobalScope(StoreScope::class)
        ->withCount([
            'orders' => function ($query) use ($from, $to, $filter) {
                $query->applyDateFilter($filter, $from, $to, 'created_at')
                    ->when(isset($filter) && $filter == 'all_time', function ($query) {
                        return $query;
                    })
                    ->whereHas('order', function ($query) {
                        return $query->whereIn('order_status', ['delivered', 'refund_requested', 'refund_request_canceled']);
                    });
            },
        ])
        ->withSum([
            'orders' => function ($query) use ($from, $to, $filter) {
                $query->applyDateFilter($filter, $from, $to, 'created_at')
                    ->when(isset($filter) && $filter == 'all_time', function ($query) {
                        return $query;
                    })
                    ->whereHas('order', function ($query) {
                        return $query->whereIn('order_status', ['delivered', 'refund_requested', 'refund_request_canceled']);
                    });
            },
        ], 'discount_on_item')
        ->withSum([
            'orders' => function ($query) use ($from, $to, $filter) {
                $query->applyDateFilter($filter, $from, $to, 'created_at')
                    ->when(isset($filter) && $filter == 'all_time', function ($query) {
                        return $query;
                    })
                    ->whereHas('order', function ($query) {
                        return $query->whereIn('order_status', ['delivered', 'refund_requested', 'refund_request_canceled']);
                    });
            },
        ], 'price')
        ->when($request->query('module_id', null), function ($query) use ($request) {
            return $query->module($request->query('module_id'));
        })
        ->when(isset($zone), function ($query) use ($zone) {
            return $query->whereIn('store_id', $zone->stores->pluck('id'));
        })
        ->when(isset($store), function ($query) use ($store) {
            return $query->where('store_id', $store->id);
        })
        ->when(isset($category), function ($query) use ($category) {
            return $query->where('category_id', $category->id);
        })
        ->with('module', 'store')
        ->where(function ($q) use ($key) {
            foreach ($key as $value) {
                $q->orWhere('name', 'like', "%{$value}%");
            }
        })
        ->limit(25)->get();
    }
}
