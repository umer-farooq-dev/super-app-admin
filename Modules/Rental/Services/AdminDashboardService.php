<?php

namespace Modules\Rental\Services;

use App\Models\Store;
use App\Models\SubscriptionTransaction;
use App\Models\User;
use App\Models\Zone;
use Illuminate\Support\Facades\DB;
use Modules\Rental\Entities\Trips;
use Modules\Rental\Entities\TripTransaction;

/**
 * Everything the admin rental dashboard counts (doc section 79).
 *
 * Three routes feed off this: the dashboard itself, the trip-type card and the earning chart. The
 * card and the chart each keep their **own** period selector so changing the zone does not reset
 * them, which is why the three take their filters separately rather than sharing one context.
 *
 * The earning chart is built as a bucket list -- `[key => [sql condition, bindings]]` -- and then
 * **one** query per table sums every bucket in a single pass. The alternative, one `sum()` per
 * bucket, is twelve to thirty-one round trips per card.
 */
class AdminDashboardService
{
    /** Pre-quoted because the chart view drops them straight into a JS array literal. */
    private const MONTHS = ['"Jan"', '"Feb"', '"Mar"', '"Apr"', '"May"', '"Jun"', '"Jul"', '"Aug"', '"Sep"', '"Oct"', '"Nov"', '"Dec"'];

    private const DAYS = ['"Mon"', '"Tue"', '"Wed"', '"Thu"', '"Fri"', '"Sat"', '"Sun"'];

    /**
     * The trip query the status cards count, narrowed by zone and by **both** period selectors.
     *
     * `statistics_type` and `statistics_chart_type` are applied to the same query, so sending both
     * ANDs them -- a year filter plus a month filter means that month of that year. That is what it
     * did.
     */
    public function tripQuery($zoneId, ?string $statisticsType, ?string $statisticsChartType)
    {
        $query = Trips::when($zoneId != 'all', fn ($query) => $this->inPickupZone($query, $zoneId));

        foreach ([$statisticsType, $statisticsChartType] as $period) {
            $this->applyPeriod($query, $period);
        }

        return $query;
    }

    private function applyPeriod($query, ?string $period): void
    {
        if ($period == 'this_year') {
            $query->whereYear('created_at', now()->year);
        } elseif ($period == 'this_month') {
            $query->whereMonth('created_at', now()->month)->whereYear('created_at', now()->year);
        } elseif ($period == 'this_week') {
            $query->whereBetween('created_at', [now()->startOfWeek(), now()->endOfWeek()]);
        }
    }

    /**
     * A trip belongs to the zone it is picked up in, not the provider's home zone. Trips booked
     * before the pickup zone was stored fall back to the trip's zone.
     */
    private function inPickupZone($query, $zoneId)
    {
        return $query->where(fn ($zone) => $zone->where('pickup_zone_id', $zoneId)
            ->orWhere(fn ($legacy) => $legacy->whereNull('pickup_zone_id')->where('zone_id', $zoneId)));
    }

    public function statusCounts($tripQuery)
    {
        return Trips::statusCounts($tripQuery);
    }

    /**
     * Trip counts per status, split by rent type: `['pending' => ['driver' => n, 'self' => n], …]`
     * plus a `total` row.
     *
     * Anything that is not the string `self` counts as driver-driven, including a null -- trips
     * booked before the column existed.
     */
    public function statusCountsByFlow($tripQuery): array
    {
        $rows = (clone $tripQuery)->toBase()
            ->selectRaw('trip_status, driven_by, count(*) as aggregate')
            ->groupBy('trip_status', 'driven_by')->get();

        $counts = ['total' => ['driver' => 0, 'self' => 0]];

        foreach ($rows as $row) {
            $flow = $row->driven_by === 'self' ? 'self' : 'driver';
            $counts[$row->trip_status][$flow] = ($counts[$row->trip_status][$flow] ?? 0) + (int) $row->aggregate;
            $counts['total'][$flow] += (int) $row->aggregate;
        }

        return $counts;
    }

    /**
     * Trip counts per trip type for the Trip type card: zone, period and rent type
     * (`all|driver|self`).
     *
     * One grouped count for every type, legacy `distance_wise` included.
     */
    public function tripTypeCounts($zoneId, $period, $drivenBy): array
    {
        $query = Trips::when($zoneId != 'all', fn ($query) => $this->inPickupZone($query, $zoneId));

        $this->applyPeriod($query, $period);

        return $query
            ->when(in_array($drivenBy, ['driver', 'self'], true), fn ($query) => $query->where('driven_by', $drivenBy))
            ->selectRaw('trip_type, COUNT(*) as aggregate')->groupBy('trip_type')
            ->pluck('aggregate', 'trip_type')->map(fn ($count) => (int) $count)->all();
    }

    public function zoneName($zoneId): ?string
    {
        return $zoneId == 'all' ? 'All' : Zone::where('id', $zoneId)->value('name');
    }

    // ---------------------------------------------------------------- the earning chart

    /**
     * Everything the dashboard and the two cards read: the two top-five lists and the four chart
     * series.
     *
     * Takes the raw filter values rather than the request, so the three callers can pass what each
     * of them actually has.
     */
    public function dashboardData($moduleId, $zoneId, $commissionOverview): array
    {
        [$buckets, $label] = $this->chartBuckets($commissionOverview, $moduleId, $zoneId);

        [$total_sell, $commission, $driver_sell, $self_sell] = $this->tripTransactionBucketSums($buckets, $moduleId, $zoneId);

        return [
            'top_providers' => $this->topProviders($moduleId, $zoneId),
            'top_customers' => $this->topCustomers($zoneId),
            'total_sell' => $total_sell,
            'commission' => $commission,
            'total_subs' => $this->subscriptionBucketSums($buckets, $moduleId, $zoneId),
            'driver_sell' => $driver_sell,
            'self_sell' => $self_sell,
            'label' => $label,
        ];
    }

    /**
     * The chart's x-axis as a list of `[condition, bindings]` pairs, plus its labels.
     *
     * The default is all time: one point per year from the first year with earnings to this one, so
     * the axis grows with the data instead of being a fixed twelve months.
     *
     * @return array{0: array, 1: array}
     */
    private function chartBuckets($commissionOverview, $moduleId, $zoneId): array
    {
        $buckets = [];

        switch ($commissionOverview) {
            case 'this_year':
                for ($i = 1; $i <= 12; $i++) {
                    $buckets[$i] = ['month(`created_at`) = ? and year(`created_at`) = ?', [$i, now()->format('Y')]];
                }

                return [$buckets, self::MONTHS];

            case 'this_week':
                $weekStartDate = now()->startOfWeek();
                for ($i = 0; $i < 7; $i++) {
                    $buckets[$i] = ['date(`created_at`) = ?', [$weekStartDate->copy()->addDays($i)->format('Y-m-d')]];
                }

                return [$buckets, self::DAYS];

            case 'this_month':
                $start = now()->startOfMonth();
                $total_days = now()->daysInMonth;
                $weeks = [
                    '"Day 1-7"',
                    '"Day 8-14"',
                    '"Day 15-21"',
                    '"Day 22-'.$total_days.'"',
                ];

                for ($i = 1; $i <= 4; $i++) {
                    $end = $start->copy()->addDays(6);

                    if ($i == 4) {
                        $end = now()->endOfMonth();
                    }

                    $buckets[$i] = ['`created_at` between ? and ?', ["{$start->format('Y-m-d')} 00:00:00", "{$end->format('Y-m-d')} 23:59:59"]];

                    $start = $end->copy()->addDay();
                }

                return [$buckets, $weeks];

            default:
                $label = [];
                for ($year = $this->firstEarningYear($moduleId, $zoneId); $year <= now()->year; $year++) {
                    $buckets[$year] = ['year(`created_at`) = ?', [$year]];
                    $label[] = '"'.$year.'"';
                }

                return [$buckets, $label];
        }
    }

    /**
     * MySQL hands a SUM back as a string. Kept as an int when it has no decimal part so the chart
     * series look the way they always did.
     */
    private function bucketAggregate($value)
    {
        if (! $value) {
            return 0;
        }

        if (is_int($value) || is_float($value)) {
            return $value;
        }

        return ! str_contains((string) $value, '.') ? (int) $value : (float) $value;
    }

    /**
     * Four series out of one pass: gross, commission, and gross split by rent type for the
     * Driver driven / Self driven lines.
     *
     * @return array{0: array, 1: array, 2: array, 3: array}
     */
    private function tripTransactionBucketSums(array $buckets, $moduleId, $zoneId): array
    {
        $select = [];
        $bindings = [];

        $sums = [
            'trip_amount' => 's',
            'admin_commission' => 'c',
            "case when driven_by = 'self' then trip_amount else 0 end" => 'sd',
            "case when driven_by = 'self' then 0 else trip_amount end" => 'dd',
        ];

        foreach ($sums as $expression => $prefix) {
            foreach ($buckets as $key => [$condition, $binds]) {
                $select[] = "sum(case when {$condition} then {$expression} else 0 end) as {$prefix}_{$key}";

                foreach ($binds as $bind) {
                    $bindings[] = $bind;
                }
            }
        }

        $row = TripTransaction::when(is_numeric($moduleId), fn ($q) => $q->where('module_id', $moduleId))
            ->when(is_numeric($zoneId), fn ($q) => $q->where('zone_id', $zoneId))
            ->toBase()
            ->selectRaw(implode(', ', $select), $bindings)
            ->first();

        $total_sell = [];
        $commission = [];
        $driver_sell = [];
        $self_sell = [];

        foreach (array_keys($buckets) as $key) {
            $total_sell[$key] = $this->bucketAggregate($row?->{"s_{$key}"});
            $commission[$key] = $this->bucketAggregate($row?->{"c_{$key}"});
            $driver_sell[$key] = $this->bucketAggregate($row?->{"dd_{$key}"});
            $self_sell[$key] = $this->bucketAggregate($row?->{"sd_{$key}"});
        }

        return [$total_sell, $commission, $driver_sell, $self_sell];
    }

    /**
     * The subscription line of the same chart. A zone filter here reaches through the store,
     * because a subscription payment has no zone of its own.
     */
    private function subscriptionBucketSums(array $buckets, $moduleId, $zoneId): array
    {
        $select = [];
        $bindings = [];

        foreach ($buckets as $key => [$condition, $binds]) {
            $select[] = "sum(case when {$condition} then paid_amount else 0 end) as p_{$key}";

            foreach ($binds as $bind) {
                $bindings[] = $bind;
            }
        }

        $row = SubscriptionTransaction::when(is_numeric($zoneId), function ($q) use ($zoneId, $moduleId) {
            return $q->whereHas('store', function ($query) use ($zoneId, $moduleId) {
                return $query->where('zone_id', $zoneId)->where('module_id', $moduleId);
            });
        })
            ->toBase()
            ->selectRaw(implode(', ', $select), $bindings)
            ->first();

        $total_subs = [];

        foreach (array_keys($buckets) as $key) {
            $total_subs[$key] = $this->bucketAggregate($row?->{"p_{$key}"});
        }

        return $total_subs;
    }

    /**
     * The year of the first trip transaction or subscription payment in scope; this year when there
     * is none.
     */
    private function firstEarningYear($moduleId, $zoneId): int
    {
        $first = collect([
            TripTransaction::when(is_numeric($moduleId), fn ($q) => $q->where('module_id', $moduleId))
                ->when(is_numeric($zoneId), fn ($q) => $q->where('zone_id', $zoneId))
                ->min('created_at'),
            SubscriptionTransaction::when(is_numeric($zoneId), fn ($q) => $q->whereHas('store',
                fn ($query) => $query->where('zone_id', $zoneId)->where('module_id', $moduleId)))
                ->min('created_at'),
        ])->filter()->min();

        return $first ? min((int) substr((string) $first, 0, 4), now()->year) : now()->year;
    }

    // ---------------------------------------------------------------- the two top-five lists

    /**
     * The five customers with the most trips.
     *
     * Ranked from the trips side: the previous join plus `withCount('trips')`, ordered on the
     * alias, could not terminate early and was still running after 690s against 2M trips to produce
     * five rows. `is_guest = 0` mirrors the `User::trips()` relation.
     */
    private function topCustomers($zoneId)
    {
        $topTripCounts = DB::table('trips')
            ->selectRaw('user_id, COUNT(*) AS trip_count')
            ->where('is_guest', 0)
            // Raw query, so the Trips `placed` scope doesn't apply: leave out trips held for a deposit.
            ->where('awaiting_deposit', 0)
            ->whereNotNull('user_id')
            ->when(is_numeric($zoneId), function ($query) use ($zoneId) {
                // Users in the zone, as the original users.zone_id filter meant -- trips carry the
                // provider's zone.
                return $query->whereIn('user_id', User::select('id')->where('zone_id', $zoneId));
            })
            ->groupBy('user_id')
            ->orderByDesc('trip_count')
            ->limit(5)
            ->pluck('trip_count', 'user_id');

        return User::withStorage()
            ->whereIn('id', $topTripCounts->keys())
            ->get()
            ->each(function ($customer) use ($topTripCounts) {
                // Both names are set: the view reads trip_count, and trips_count is what
                // withCount('trips') used to expose.
                $count = (int) ($topTripCounts[$customer->id] ?? 0);
                $customer->trip_count = $count;
                $customer->trips_count = $count;
            })
            ->sortByDesc('trip_count')
            ->values();
    }

    private function topProviders($moduleId, $zoneId)
    {
        return Store::withStorage()->withcount('trips')
            ->when(is_numeric($moduleId), fn ($q) => $q->where('module_id', $moduleId))
            ->when(is_numeric($zoneId), fn ($q) => $q->where('zone_id', $zoneId))
            ->having('trips_count', '>', 0)
            ->orderBy('trips_count', 'desc')
            ->take(5)
            ->get();
    }
}
