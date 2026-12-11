<?php

namespace App\Services\Report;

use App\Models\Expense;
use App\Services\BaseService;

/**
 * The queries behind the admin expense report screens and their exports.
 *
 * Six screens and six exports each built the same head by hand -- `Expense::with(...)
 * ->notRefunded()->where('amount', '>', 0)` -- thirteen times in one controller (doc section 99).
 * Between a screen and its export the conditions were identical; only the ordering differed, so
 * every method here returns the filtered query and the caller decides: newest-first and paginated
 * for a screen, by id and whole for an export.
 *
 * The rental, rideshare and service chains were three copies of one query that differed in four
 * tokens -- the relation, the id column that must be set, the addon that must be on, and the
 * column holding the customer -- so they are one method keyed by source. The order-expense screen
 * and its export are NOT merged: the export filters modules through the `module()` scope on
 * `request()->module`, the screen through a `module_id` column match, and those are different
 * filters rather than two spellings of one.
 */
class AdminExpenseReportQueryService extends BaseService
{
    /** Relation, the id column a row must have set, and the customer column, per booking source. */
    private const SOURCES = [
        'rental' => ['relation' => 'trip', 'column' => 'trip_id', 'customer_column' => 'user_id'],
        'rideshare' => ['relation' => 'ride', 'column' => 'ride_id', 'customer_column' => 'customer_id'],
        'service' => ['relation' => 'serviceBooking', 'column' => 'service_booking_id', 'customer_column' => 'user_id'],
    ];

    /** The order-expense screen: every admin expense against a non-parcel order. */
    public function orderExpenseQuery(mixed $zone, mixed $store, mixed $customer, mixed $moduleId, mixed $type, mixed $filter, mixed $from, mixed $to, mixed $search)
    {
        return Expense::with('user', 'order', 'order.customer:id,f_name,l_name')->notRefunded()->where('amount', '>', 0)
            ->whereHas('order', function ($query) {
                $query->where('order_type', '!=', 'parcel');
            })
            ->when(isset($zone) || isset($store) || isset($customer), function ($query) use ($zone, $store, $customer) {
                return $query->whereHas('order', function ($query) use ($zone, $store, $customer) {
                    $query->when($zone, function ($query) use ($zone) {
                        return $query->where('zone_id', $zone->id);
                    });
                    $query->when($store, function ($query) use ($store) {
                        return $query->where('store_id', $store->id);
                    });
                    $query->when($customer, function ($query) use ($customer) {
                        return $query->where('user_id', $customer->id);
                    });
                });
            })
            ->when(isset($type) && $type != 'all', function ($query) use ($type) {
                return $query->where('type', $type);
            })
            ->when(isset($moduleId) && is_numeric($moduleId), function ($query) use ($moduleId) {
                return $query->whereHas('order', function ($query) use ($moduleId) {
                    $query->when(is_numeric($moduleId), function ($query) use ($moduleId) {
                        return $query->where('module_id', $moduleId);
                    });
                });
            })
            ->when(isset($filter), function ($query) use ($filter, $from, $to) {
                return $query->applyDateFilter($filter, $from, $to);
            })
            ->search(keywords: $search, mainCol: ['type', 'order_id'])
            ->where('created_by', 'admin');
    }

    /** The order-expense export. Filters modules through the `module()` scope, not a column match. */
    public function orderExpenseExportQuery(mixed $zone, mixed $store, mixed $customer, mixed $module, mixed $type, mixed $filter, mixed $from, mixed $to, mixed $search)
    {
        return Expense::with('order', 'order.customer:id,f_name,l_name')->notRefunded()->where('created_by', 'admin')->where('amount', '>', 0)
            ->whereHas('order', function ($query) {
                $query->where('order_type', '!=', 'parcel');
            })
            ->when($zone || $module || $customer || $store, function ($query) use ($zone, $module, $customer, $store) {
                $query->whereHas('order', function ($query) use ($zone, $store, $customer, $module) {
                    $query->when($module, function ($query) use ($module) {
                        return $query->module($module);
                    });
                    $query->when($zone, function ($query) use ($zone) {
                        return $query->where('zone_id', $zone->id);
                    });
                    $query->when($store, function ($query) use ($store) {
                        return $query->where('store_id', $store->id);
                    });
                    $query->when($customer, function ($query) use ($customer) {
                        return $query->where('user_id', $customer->id);
                    });
                });
            })
            ->when(isset($type) && $type != 'all', function ($query) use ($type) {
                return $query->where('type', $type);
            })
            ->when(isset($filter), function ($query) use ($filter, $from, $to) {
                return $query->applyDateFilter($filter, $from, $to);
            })
            ->search(keywords: $search, mainCol: ['type', 'order_id']);
    }

    /**
     * The typeahead behind the expense screen's search box.
     *
     * Not the screen's own query: it has no `created_by` filter, applies the order filters
     * unconditionally, dates off `created_at`, and matches keywords against the trip and ride ids
     * too -- so a merge would change what the box finds.
     *
     * `order.customer` is loaded because the partial this feeds prints the customer's name. It
     * loaded only `order`, so with lazy loading disabled every search that matched a row threw
     * instead of answering -- the box worked only while it found nothing (doc section 99, D-93).
     */
    public function orderExpenseSearchQuery(mixed $zone, mixed $store, mixed $customer, mixed $type, mixed $filter, mixed $from, mixed $to, array $key, mixed $search)
    {
        return Expense::with('order', 'order.customer:id,f_name,l_name')->notRefunded()->where('amount', '>', 0)
            ->whereHas('order', function ($query) use ($zone, $store, $customer) {
                $query->when(request('module_id'), function ($query) {
                    return $query->module(request('module_id'));
                });
                $query->when($zone, function ($query) use ($zone) {
                    return $query->where('zone_id', $zone->id);
                });
                $query->when($store, function ($query) use ($store) {
                    return $query->where('store_id', $store->id);
                });
                $query->when($customer, function ($query) use ($customer) {
                    return $query->where('user_id', $customer->id);
                });
            })
            ->when(isset($type) && $type != 'all', function ($query) use ($type) {
                return $query->where('type', $type);
            })
            ->applyDateFilter($filter, $from, $to, 'created_at')
            ->when($search, function ($query) use ($key) {
                return $query->where(function ($q) use ($key) {
                    foreach ($key as $value) {
                        $q->orWhere('type', 'like', "%{$value}%")
                            ->orWhere('order_id', 'like', "%{$value}%")
                            ->orWhere('trip_id', 'like', "%{$value}%");

                        if (addon_published_status('RideShare')) {
                            $q->orWhereHas('ride', function ($query) use ($value) {
                                $query->where('id', 'like', "%{$value}%");
                            });
                        }
                    }
                });
            });
    }

    /**
     * Parcel expenses. `$with` is the caller's because the screen names the admin who filed the
     * expense and the export does not, so loading `user` for the export would be a query it never
     * had.
     */
    public function parcelExpenseQuery(array $with, array $parcelModuleIds, mixed $moduleId, mixed $zone, mixed $customer, mixed $type, mixed $filter, mixed $from, mixed $to, mixed $search)
    {
        return Expense::with($with)->notRefunded()->where('amount', '>', 0)
            ->whereHas('order', function ($query) use ($parcelModuleIds) {
                $query->where('order_type', 'parcel');
                if (! empty($parcelModuleIds)) {
                    $query->whereIn('module_id', $parcelModuleIds);
                }
            })
            ->when(isset($zone) || isset($customer), function ($query) use ($zone, $customer) {
                return $query->whereHas('order', function ($query) use ($zone, $customer) {
                    $query->when($zone, fn ($q) => $q->where('zone_id', $zone->id));
                    $query->when($customer, fn ($q) => $q->where('user_id', $customer->id));
                });
            })
            ->when($moduleId, function ($query) use ($moduleId) {
                return $query->whereHas('order', fn ($q) => $q->where('module_id', $moduleId));
            })
            ->when(isset($type) && $type != 'all', fn ($q) => $q->where('type', $type))
            ->when(isset($filter), fn ($q) => $q->applyDateFilter($filter, $from, $to))
            ->search(keywords: $search, mainCol: ['type', 'order_id'])
            ->where('created_by', 'admin');
    }

    /**
     * Expenses against a rental trip, a rideshare ride or a service booking.
     *
     * When the addon behind a source is off there is nothing to join to, so a zone or customer
     * filter matches no row rather than every row. The guard stays inside the closure because it
     * only matters once one of those filters is set -- the same place the original put it.
     */
    public function bookingExpenseQuery(string $source, mixed $zone, mixed $customer, mixed $type, mixed $filter, mixed $from, mixed $to, mixed $search)
    {
        ['relation' => $relation, 'column' => $column, 'customer_column' => $customerColumn] = self::SOURCES[$source];

        return Expense::with($relation, $relation.'.customer')->notRefunded()->where('amount', '>', 0)
            ->whereNotNull($column)
            ->when(isset($zone) || isset($customer), function ($query) use ($source, $relation, $customerColumn, $zone, $customer) {
                if (! $this->sourceIsActive($source)) {
                    return $query->whereRaw('1 = 0');
                }

                return $query->whereHas($relation, function ($q) use ($customerColumn, $zone, $customer) {
                    $q->when($zone, fn ($qq) => $qq->where('zone_id', $zone->id));
                    $q->when($customer, fn ($qq) => $qq->where($customerColumn, $customer->id));
                });
            })
            ->when(isset($type) && $type != 'all', fn ($q) => $q->where('type', $type))
            ->when(isset($filter), fn ($q) => $q->applyDateFilter($filter, $from, $to))
            ->search(keywords: $search, mainCol: ['type', $column])
            ->where('created_by', 'admin');
    }

    /**
     * Admin expenses tied to nothing -- no order, trip, ride or booking.
     *
     * Refunds are not excluded here, as they were not before: an expense with no subject has
     * nothing to refund against.
     */
    public function otherExpenseQuery(mixed $customer, mixed $type, mixed $filter, mixed $from, mixed $to, mixed $search)
    {
        return Expense::with('user:id,f_name,l_name')->where('amount', '>', 0)
            ->whereNull('order_id')->whereNull('trip_id')->whereNull('ride_id')->whereNull('service_booking_id')
            ->when($customer, fn ($q) => $q->where('user_id', $customer->id))
            ->when(isset($type) && $type != 'all', fn ($q) => $q->where('type', $type))
            ->when(isset($filter), fn ($q) => $q->applyDateFilter($filter, $from, $to))
            ->search(keywords: $search, mainCol: ['type'])
            ->where('created_by', 'admin');
    }

    private function sourceIsActive(string $source): bool
    {
        return match ($source) {
            'rental' => (bool) addon_published_status('Rental'),
            'rideshare' => (bool) addon_published_status('RideShare'),
            'service' => (bool) service_addon_active(),
        };
    }
}
