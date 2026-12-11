<?php

namespace Modules\Rental\Services\Report;

use App\Models\Store;
use Modules\Rental\Entities\TripTransaction;
use Modules\Rental\Entities\Trips;
use Modules\Rental\Entities\Vehicle;

// The admin rental report queries, lifted out of the controller unchanged. Panel-only: the
// provider panel and the rental APIs have their own report code and do not call this.
class AdminReportQueryService
{
    public function transactionRows(mixed $zone, mixed $provider, ?string $search, mixed $filter, mixed $from, mixed $to)
    {
        $key = explode(' ', (string) $search);

        return TripTransaction::with('trip', 'trip.trip_details', 'trip.customer', 'trip.provider', 'trip.proDiscount')->when(isset($zone), function ($query) use ($zone) {
            return $query->where('zone_id', $zone->id);
        })
            ->when($search, function ($query) use ($key) {
                return $query->where(function ($q) use ($key) {
                    foreach ($key as $value) {
                        $q->orWhere('trip_id', 'like', "%{$value}%");
                    }
                });
            })
            ->when(isset($provider), function ($query) use ($provider) {
                return $query->where('provider_id', $provider->id);
            })
            ->when(in_array(request('driven_by'), ['driver', 'self'], true), fn ($query) => $query->where('driven_by', request('driven_by')))
            ->when(request('module_id'), function ($query) {
                return $query->module(request('module_id'));
            })
            ->applyDateFilter($filter, $from, $to)
            ->orderBy('created_at', 'desc');
    }

    public function transactionEarnings(mixed $zone, mixed $provider, ?string $search, mixed $filter, mixed $from, mixed $to)
    {
        $key = explode(' ', (string) $search);

        return TripTransaction::when(isset($zone), function ($query) use ($zone) {
            return $query->where('zone_id', $zone->id);
        })
        ->when($search, function ($query) use ($key) {
            return $query->where(function ($q) use ($key) {
                foreach ($key as $value) {
                    $q->orWhere('trip_id', 'like', "%{$value}%");
                }
            });
        })
        ->when(isset($provider), function ($query) use ($provider) {
            return $query->where('provider_id', $provider->id);
        })
        ->when(in_array(request('driven_by'), ['driver', 'self'], true), fn ($query) => $query->where('driven_by', request('driven_by')))
        ->when(request('module_id'), function ($query) {
            return $query->module(request('module_id'));
        })
        ->applyDateFilter($filter, $from, $to)
        ->selectRaw('SUM(admin_net_income) as admin_earned, SUM(store_amount - tax) as provider_earned, SUM(tax) as provider_tax, SUM(trip_amount) as total_amount')
        ->first();
    }

    public function tripReportQuery(mixed $zone, mixed $provider, mixed $customer, ?string $search, mixed $start, mixed $end)
    {
        $key = explode(' ', (string) $search);

        return Trips::when(request('module_id'), function ($query) {
            return $query->module(request('module_id'));
        })
            ->when(isset($zone), function ($query) use ($zone) {
                return $query->where('zone_id', $zone->id);
            })
            ->when(isset($provider), function ($query) use ($provider) {
                return $query->where('provider_id', $provider->id);
            })
            ->when(isset($customer), function ($query) use ($customer) {
                return $query->where('user_id', $customer->id);
            })
            ->when(in_array(request('driven_by'), ['driver', 'self'], true), fn ($query) => $query->where('driven_by', request('driven_by')))
            ->when($start && $end, function ($query) use ($start, $end) {
                return $query->whereBetween('schedule_at', [$start, $end]);
            })
            ->when($search, function ($query) use ($key) {
                return $query->where(function ($q) use ($key) {
                    foreach ($key as $value) {
                        $q->orWhere('id', 'like', "%{$value}%");
                    }
                });
            });
    }

    public function vehicleReportQuery(mixed $zone, mixed $provider, mixed $category, ?string $search, mixed $filter, mixed $from, mixed $to, mixed $moduleId)
    {
        $key = explode(' ', (string) $search);

        return $this->vehicleTripAggregates($filter, $from, $to)
            ->withStorage()
            ->when($moduleId, function ($query) use ($moduleId) {
                return $query->module($moduleId);
            })
            ->when(isset($zone), function ($query) use ($zone) {
                return $query->whereIn('provider_id', $zone->stores->pluck('id'));
            })
            ->when(isset($provider), function ($query) use ($provider) {
                return $query->where('provider_id', $provider->id);
            })
            ->when(isset($category), function ($query) use ($category) {
                return $query->where('category_id', $category->id);
            })
            ->when($search, function ($query) use ($key) {
                return $query->where(function ($q) use ($key) {
                    foreach ($key as $value) {
                        $q->orWhere('name', 'like', "%{$value}%");
                    }
                });
            })
            ->with('provider')
            ->having('trips_count', '>' ,0)
            ->orderBy('trips_count', 'desc');
    }

    public function salesVehicleQuery(mixed $zone, mixed $provider, ?string $search, mixed $filter, mixed $from, mixed $to)
    {
        $key = explode(' ', (string) $search);

        return $this->vehicleTripAggregates($filter, $from, $to)
            ->when(isset($zone), function ($query) use ($zone) {
                return $query->whereIn('provider_id', $zone->stores->pluck('id'));
            })
            ->when(isset($provider), function ($query) use ($provider) {
                return $query->where('provider_id', $provider->id);
            })
            ->when($search !== null, function ($query) use ($key) {
                return $query->where(function ($q) use ($key) {
                    foreach ($key as $value) {
                        $q->orWhere('name', 'like', "%{$value}%");
                    }
                });
            })
            ->having('trips_count', '>' ,0)
            ->orderBy('trips_count', 'desc');
    }

    public function providerSummaryRows(?string $search, mixed $rangeStart, mixed $rangeEnd)
    {
        $key = explode(' ', (string) $search);

        return Store::leftJoinSub($this->providerTripAggregates($rangeStart, $rangeEnd), 'trip_aggregates', function ($join) {
            $join->on('trip_aggregates.provider_id', '=', 'stores.id');
        })
            ->approved()
            ->withModuleType('rental')
            ->when($search, function ($query) use ($key) {
                return $query->where(function ($q) use ($key) {
                    foreach ($key as $value) {
                        $q->orWhere('name', 'like', "%{$value}%");
                    }
                });
            })
            ->select('stores.*')->selectRaw('COALESCE(trip_aggregates.trips_count, 0) AS trips_count, COALESCE(trip_aggregates.completed_trips_count, 0) AS completed_trips_count, COALESCE(trip_aggregates.canceled_trips_count, 0) AS canceled_trips_count, COALESCE(trip_aggregates.completed_trips_amount, 0) AS completed_trips_amount')
            ->orderBy('trips_count', 'DESC')->paginate(config('default_pagination'));
    }

    public function providerSummaryExportRows(?string $search, mixed $filter)
    {
        $key = explode(' ', (string) $search);

        return Store::with('trips')->withCount('trips')
            ->approved()
            ->withModuleType('rental')
            ->when($search !== null, function ($query) use ($key) {
                return $query->where(function ($q) use ($key) {
                    foreach ($key as $value) {
                        $q->orWhere('name', 'like', "%{$value}%");
                    }
                });
            })
            ->when(isset($filter) && $filter == 'this_year', function ($query) {
                return $query->with([
                    'trips' => function ($query) {
                        $query->whereYear('schedule_at', now()->format('Y'));
                    },
                ]);
            })
            ->when(isset($filter) && $filter == 'this_month', function ($query) {
                return $query->with([
                    'trips' => function ($query) {
                        $query->whereMonth('schedule_at', now()->format('m'))->whereYear('schedule_at', now()->format('Y'));
                    },
                ]);
            })
            ->when(isset($filter) && $filter == 'previous_year', function ($query) {
                return $query->with([
                    'trips' => function ($query) {
                        $query->whereYear('schedule_at', date('Y') - 1);
                    },
                ]);
            })
            ->when(isset($filter) && $filter == 'this_week', function ($query) {
                return $query->with([
                    'trips' => function ($query) {
                        $query->whereBetween('schedule_at', [now()->startOfWeek()->format('Y-m-d H:i:s'), now()->endOfWeek()->format('Y-m-d H:i:s')]);
                    },
                ]);
            })
            ->when(isset($filter) && $filter == 'all_time', function ($query) {
                return $query->with([
                    'trips' => function ($query) {
                        $query;
                    },
                ]);
            })
            ->orderBy('trips_count', 'DESC')->get();
    }

    public function newProviderCount(mixed $filter)
    {
        return Store::withModuleType('rental')->approved()
            ->applyDateFilter($filter)
            ->count();
    }

    public function paymentMethodTotals(mixed $filter)
    {
        return Trips::when(isset($filter) && $filter == 'this_year', function ($query) {
            return $query->whereYear('schedule_at', now()->format('Y'));
        })
            ->when(isset($filter) && $filter == 'this_month', function ($query) {
                return $query->whereMonth('schedule_at', now()->format('m'))->whereYear('schedule_at', now()->format('Y'));
            })
            ->when(isset($filter) && $filter == 'this_month', function ($query) {
                return $query->whereMonth('schedule_at', now()->format('m'))->whereYear('schedule_at', now()->format('Y'));
            })
            ->when(isset($filter) && $filter == 'previous_year', function ($query) {
                return $query->whereYear('schedule_at', date('Y') - 1);
            })
            ->when(isset($filter) && $filter == 'this_week', function ($query) {
                return $query->whereBetween('schedule_at', [now()->startOfWeek()->format('Y-m-d H:i:s'), now()->endOfWeek()->format('Y-m-d H:i:s')]);
            })
            ->Completed()
            ->where('payment_status', 'paid')
            ->selectRaw("sum(`trip_amount`) as total_trip_amount, count(*) as trip_count, IF((`payment_method`='cash_payment'), `payment_method`, IF(`payment_method`='wallet',`payment_method`, 'digital_payment')) as 'payment_methods'")->groupBy('payment_methods')
            ->orderBy('payment_methods')
            ->get();
    }

    public function summaryTotals(mixed $rangeStart, mixed $rangeEnd)
    {
        return Trips::when($rangeStart && $rangeEnd, fn ($q) => $q->whereBetween('schedule_at', [$rangeStart, $rangeEnd]))
            ->selectRaw("
                COUNT(*) AS total_trips,
                COALESCE(SUM(CASE WHEN trip_status = 'completed' THEN trip_amount ELSE 0 END), 0) AS completed_amount,
                COALESCE(SUM(CASE WHEN trip_status = 'completed' AND payment_status = 'paid' THEN trip_amount ELSE 0 END), 0) AS paid_amount,
                COALESCE(SUM(trip_status = 'completed' AND payment_status = 'paid'), 0) AS paid_count,
                COALESCE(SUM(trip_status IN ('pending','accepted','confirmed','processing','ongoing')), 0) AS ongoing_count,
                COALESCE(SUM(trip_status IN ('failed','canceled')), 0) AS canceled_count,
                COALESCE(SUM(trip_status = 'completed'), 0) AS completed_count
            ")->first();
    }

    public function summaryTripRows(mixed $filter)
    {
        return Trips::when(isset($filter) && $filter == 'this_year', function ($query) {
            return $query->whereYear('schedule_at', now()->format('Y'));
        })
            ->when(isset($filter) && $filter == 'this_month', function ($query) {
                return $query->whereMonth('schedule_at', now()->format('m'))->whereYear('schedule_at', now()->format('Y'));
            })
            ->when(isset($filter) && $filter == 'this_month', function ($query) {
                return $query->whereMonth('schedule_at', now()->format('m'))->whereYear('schedule_at', now()->format('Y'));
            })
            ->when(isset($filter) && $filter == 'previous_year', function ($query) {
                return $query->whereYear('schedule_at', date('Y') - 1);
            })
            ->when(isset($filter) && $filter == 'this_week', function ($query) {
                return $query->whereBetween('schedule_at', [now()->startOfWeek()->format('Y-m-d H:i:s'), now()->endOfWeek()->format('Y-m-d H:i:s')]);
            })->get();
    }

    public function vehicleCount(mixed $filter)
    {
        return Vehicle::applyDateFilter($filter)->count();
    }

    public function salesTripTotals(mixed $zone, mixed $provider, mixed $rangeStart, mixed $rangeEnd)
    {
        // provider_id is qualified because of the trip_transactions join below: that table has a
        // provider_id too, so an unqualified one is ambiguous and MySQL refuses the query. The
        // screen 500'd under any zone or provider filter until this was spelled out (D-90).
        return Trips::whereNotIn('trip_status', ['failed', 'canceled'])
            ->Completed()
            ->when(isset($zone), function ($query) use ($zone) {
                return $query->whereIn('trips.provider_id', app(ReportFilterSubjectService::class)->providerIdsInZone($zone->id));
            })
            ->when(isset($provider), function ($query) use ($provider) {
                return $query->where('trips.provider_id', $provider->id);
            })
            ->when($rangeStart && $rangeEnd, function ($query) use ($rangeStart, $rangeEnd) {
                return $query->whereBetween('schedule_at', [$rangeStart, $rangeEnd]);
            })
            ->leftJoin('trip_transactions', 'trip_transactions.trip_id', '=', 'trips.id')
            ->toBase()
            ->selectRaw('
                COUNT(*) AS trips_count,
                COALESCE(SUM(trips.trip_amount), 0) AS trip_amount,
                COALESCE(SUM(trips.tax_amount), 0) AS tax_amount,
                COALESCE(SUM(trip_transactions.admin_commission), 0) AS admin_commission,
                COALESCE(SUM(trip_transactions.admin_expense), 0) AS admin_expense,
                COALESCE(SUM(trip_transactions.store_amount), 0) AS store_amount
            ')
            ->first();
    }

    // The screen paginates this and the export gets() it; the export list passes $search = null.
    public function tripRowsQuery(mixed $zone, mixed $provider, ?string $search, mixed $filter, mixed $from, mixed $to)
    {
        $key = explode(' ', (string) $search);

        return Trips::with(['customer', 'provider', 'proDiscount'])
            ->when($search !== null, function ($query) use ($key) {
                return $query->where(function ($q) use ($key) {
                    foreach ($key as $value) {
                        $q->orWhere('id', 'like', "%{$value}%");
                    }
                });
            })
            ->when(isset($zone), function ($query) use ($zone) {
                return $query->whereIn('provider_id', $zone->stores->pluck('id'));
            })
            ->when(isset($provider), function ($query) use ($provider) {
                return $query->where('provider_id', $provider->id);
            })
            ->when(in_array(request('driven_by'), ['driver', 'self'], true), fn ($query) => $query->where('driven_by', request('driven_by')))
            ->when(isset($from) && isset($to) && $from != null && $to != null && $filter == 'custom', function ($query) use ($from, $to) {
                return $query->whereBetween('schedule_at', [$from . " 00:00:00", $to . " 23:59:59"]);
            })
            ->when(isset($filter) && $filter == 'this_year', function ($query) {
                return $query->whereYear('schedule_at', now()->format('Y'));
            })
            ->when(isset($filter) && $filter == 'this_month', function ($query) {
                return $query->whereMonth('schedule_at', now()->format('m'))->whereYear('schedule_at', now()->format('Y'));
            })
            ->when(isset($filter) && $filter == 'this_month', function ($query) {
                return $query->whereMonth('schedule_at', now()->format('m'))->whereYear('schedule_at', now()->format('Y'));
            })
            ->when(isset($filter) && $filter == 'previous_year', function ($query) {
                return $query->whereYear('schedule_at', date('Y') - 1);
            })
            ->when(isset($filter) && $filter == 'this_week', function ($query) {
                return $query->whereBetween('schedule_at', [now()->startOfWeek()->format('Y-m-d H:i:s'), now()->endOfWeek()->format('Y-m-d H:i:s')]);
            })
            ->withSum('trip_transaction', 'admin_commission')
            ->withSum('trip_transaction', 'admin_expense')
            ->orderBy('schedule_at', 'desc');
    }

    public function tripReportTotals(mixed $zone, mixed $provider, mixed $rangeStart, mixed $rangeEnd, string $ongoingList, string $canceledList)
    {
        return Trips::when(isset($zone), function ($query) use ($zone) {
            return $query->whereIn('provider_id', app(ReportFilterSubjectService::class)->providerIdsInZone($zone->id));
        })
            ->when(isset($provider), function ($query) use ($provider) {
                return $query->where('provider_id', $provider->id);
            })
            ->when(in_array(request('driven_by'), ['driver', 'self'], true), fn ($query) => $query->where('driven_by', request('driven_by')))
            ->when($rangeStart && $rangeEnd, function ($query) use ($rangeStart, $rangeEnd) {
                return $query->whereBetween('schedule_at', [$rangeStart, $rangeEnd]);
            })
            ->leftJoin('order_pro_discounts', 'order_pro_discounts.trip_id', '=', 'trips.id')
            ->toBase()
            ->selectRaw("
                COUNT(*) AS trips_count,
                COALESCE(SUM(trips.trip_amount), 0) AS total_trip_amount,
                COALESCE(SUM(trips.coupon_discount_amount), 0) AS total_coupon_discount,
                COALESCE(SUM(trips.discount_on_trip), 0) AS total_product_discount,
                COALESCE(SUM(order_pro_discounts.amount_saved), 0) AS total_pro_discount,
                COALESCE(SUM(CASE WHEN trips.trip_status IN ({$ongoingList}) THEN trips.trip_amount ELSE 0 END), 0) AS total_ongoing,
                COALESCE(SUM(CASE WHEN trips.trip_status IN ({$canceledList}) THEN trips.trip_amount ELSE 0 END), 0) AS total_canceled,
                COALESCE(SUM(CASE WHEN trips.trip_status = 'completed' THEN trips.trip_amount ELSE 0 END), 0) AS total_completed,
                COALESCE(SUM(trips.trip_status IN ({$ongoingList})), 0) AS total_ongoing_count,
                COALESCE(SUM(trips.trip_status IN ({$canceledList})), 0) AS total_canceled_count,
                COALESCE(SUM(trips.trip_status = 'completed'), 0) AS total_completed_count
            ")
            ->first();
    }

    public function tripReportPaymentMethods(mixed $zone, mixed $provider, mixed $filter, mixed $from, mixed $to)
    {
        return Trips::when(isset($zone), function ($query) use ($zone) {
            return $query->whereIn('provider_id', $zone->stores->pluck('id'));
        })
            ->when(isset($provider), function ($query) use ($provider) {
                return $query->where('provider_id', $provider->id);
            })
            ->when(in_array(request('driven_by'), ['driver', 'self'], true), fn ($query) => $query->where('driven_by', request('driven_by')))
            ->when(isset($from) && isset($to) && $from != null && $to != null && $filter == 'custom', function ($query) use ($from, $to) {
                return $query->whereBetween('schedule_at', [$from . " 00:00:00", $to . " 23:59:59"]);
            })
            ->when(isset($filter) && $filter == 'this_year', function ($query) {
                return $query->whereYear('schedule_at', now()->format('Y'));
            })
            ->when(isset($filter) && $filter == 'this_month', function ($query) {
                return $query->whereMonth('schedule_at', now()->format('m'))->whereYear('schedule_at', now()->format('Y'));
            })
            ->when(isset($filter) && $filter == 'this_month', function ($query) {
                return $query->whereMonth('schedule_at', now()->format('m'))->whereYear('schedule_at', now()->format('Y'));
            })
            ->when(isset($filter) && $filter == 'previous_year', function ($query) {
                return $query->whereYear('schedule_at', date('Y') - 1);
            })
            ->when(isset($filter) && $filter == 'this_week', function ($query) {
                return $query->whereBetween('schedule_at', [now()->startOfWeek()->format('Y-m-d H:i:s'), now()->endOfWeek()->format('Y-m-d H:i:s')]);
            })
            ->selectRaw("sum(`trip_amount`) as total_trip_amount, count(*) as trip_count, IF((`payment_method`='cash_payment'), `payment_method`, IF(`payment_method`='wallet',`payment_method`, 'digital_payment')) as 'payment_methods'")
            ->groupBy('payment_methods')
            ->get();
    }

    // The four per-provider numbers the view needs, grouped once on the trips side and
    // left-joined in. Two earlier shapes both failed here: with('trips') pulled every trip
    // of every provider on the page into memory and exhausted the limit, and withCount()
    // ran four correlated subqueries per provider across all 5k of them before sorting on
    // the alias, which cannot terminate early -- measured at 8.9s for one page. Grouping
    // trips once is a single pass over the (provider_id, trip_status) index.
    //
    // Left join, not inner: a provider with no trips still belongs in the report, and the
    // COALESCE keeps its columns at 0 rather than null.
    private function providerTripAggregates(mixed $rangeStart, mixed $rangeEnd)
    {
        return Trips::selectRaw("
                provider_id,
                COUNT(*) AS trips_count,
                COALESCE(SUM(trip_status = 'completed'), 0) AS completed_trips_count,
                COALESCE(SUM(trip_status = 'canceled'), 0) AS canceled_trips_count,
                COALESCE(SUM(CASE WHEN trip_status = 'completed' AND payment_status = 'paid' THEN trip_amount ELSE 0 END), 0) AS completed_trips_amount
            ")
            ->when($rangeStart && $rangeEnd, fn ($q) => $q->whereBetween('schedule_at', [$rangeStart, $rangeEnd]))
            ->groupBy('provider_id');
    }

    // Both vehicle reports count and sum the same completed trip_details the same way.
    private function vehicleTripAggregates(mixed $filter, mixed $from, mixed $to)
    {
        return Vehicle::withCount([
            'tripDetails as trips_count' => function ($query) use ($from, $to, $filter) {
                $query->whereHas('trip', function ($query) {
                    return $query->whereIn('trip_status', ['completed']);
                })->applyDateFilter($filter, $from, $to);
            }, 'vehicleIdentities'
        ] )
            ->withSum([
                'tripDetails' => function ($query) use ($from, $to, $filter) {
                    $query->whereHas('trip', function ($query) {
                        return $query->whereIn('trip_status', ['completed']);
                    })->applyDateFilter($filter, $from, $to);
                },
            ], 'quantity')
            ->addSelect([
                'total_discount' => function ($query) use ($from, $to, $filter) {
                    $query->selectRaw('SUM(trip_details.discount_on_trip * trip_details.quantity)')
                        ->from('trip_details')
                        ->join('trips', 'trips.id', '=', 'trip_details.trip_id')
                        ->whereColumn('trip_details.vehicle_id', 'vehicles.id')
                        ->whereIn('trips.trip_status', ['completed'])
                        ->when(isset($from) && isset($to) && $from != null && $to != null && $filter == 'custom', function ($query) use ($from, $to) {
                            return $query->whereBetween('trip_details.created_at', [$from . " 00:00:00", $to . " 23:59:59"]);
                        })
                        ->when(isset($filter) && $filter == 'this_year', function ($query) {
                            return $query->whereYear('trip_details.created_at', now()->format('Y'));
                        })
                        ->when(isset($filter) && $filter == 'this_month', function ($query) {
                            return $query->whereMonth('trip_details.created_at', now()->format('m'))
                                ->whereYear('trip_details.created_at', now()->format('Y'));
                        })
                        ->when(isset($filter) && $filter == 'previous_year', function ($query) {
                            return $query->whereYear('trip_details.created_at', date('Y') - 1);
                        })
                        ->when(isset($filter) && $filter == 'this_week', function ($query) {
                            return $query->whereBetween('trip_details.created_at', [now()->startOfWeek()->format('Y-m-d H:i:s'), now()->endOfWeek()->format('Y-m-d H:i:s')]);
                        });
                },
                'trips_sum_price' => function ($query) use ($from, $to, $filter) {
                    $query->selectRaw('SUM(trip_details.price * trip_details.quantity)')
                        ->from('trip_details')
                        ->join('trips', 'trips.id', '=', 'trip_details.trip_id')
                        ->whereColumn('trip_details.vehicle_id', 'vehicles.id')
                        ->whereIn('trips.trip_status', ['completed'])
                        ->when(isset($from) && isset($to) && $from != null && $to != null && $filter == 'custom', function ($query) use ($from, $to) {
                            return $query->whereBetween('trip_details.created_at', [$from . " 00:00:00", $to . " 23:59:59"]);
                        })
                        ->when(isset($filter) && $filter == 'this_year', function ($query) {
                            return $query->whereYear('trip_details.created_at', now()->format('Y'));
                        })
                        ->when(isset($filter) && $filter == 'this_month', function ($query) {
                            return $query->whereMonth('trip_details.created_at', now()->format('m'))
                                ->whereYear('trip_details.created_at', now()->format('Y'));
                        })
                        ->when(isset($filter) && $filter == 'previous_year', function ($query) {
                            return $query->whereYear('trip_details.created_at', date('Y') - 1);
                        })
                        ->when(isset($filter) && $filter == 'this_week', function ($query) {
                            return $query->whereBetween('trip_details.created_at', [now()->startOfWeek()->format('Y-m-d H:i:s'), now()->endOfWeek()->format('Y-m-d H:i:s')]);
                        });
                },
            ]);
    }
}
