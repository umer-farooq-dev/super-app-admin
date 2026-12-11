<?php

namespace App\Services\Report;

use App\Models\Order;
use App\Services\BaseService;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * The order-amount trend series the three admin store charts draw.
 *
 * The store summary, the store sales report and the store order report each built the same
 * `switch ($filter)` by hand -- five windows apiece, and two of them a four-branch custom range on
 * top, 24 `Order::` chains over about 450 lines (doc section 100). They differ only in the base
 * query, which arrives as `$scope`:
 *
 * | screen | delivered only | zone / store filters |
 * |---|---|---|
 * | store summary | yes | no |
 * | store sales report | yes | yes |
 * | store order report | **no** | yes |
 *
 * Returns `['monthly_order' => …, 'label' => …, 'data' => …]`, the three names the views already
 * compact. For `all_time` and the year-spanning custom range `monthly_order` is the grouped rows
 * themselves and label/data are read off them, which is why it is not always a list of sums.
 *
 * The per-window sums come from one grouped query each, not one query per bucket -- that is the
 * `chartSums()` this absorbed, and it is why this is not shared with the rental twin
 * `TripTrendSeriesService`, which still counts bucket by bucket.
 */
class OrderTrendSeriesService extends BaseService
{
    public const MONTHS = ['"Jan"', '"Feb"', '"Mar"', '"Apr"', '"May"', '"Jun"', '"Jul"', '"Aug"', '"Sep"', '"Oct"', '"Nov"', '"Dec"'];
    public const DAYS = ['"Sun"', '"Mon"', '"Tue"', '"Wed"', '"Thu"', '"Fri"', '"Sat"'];

    /**
     * @param  array  $scope  `delivered`, `zone`, `store` -- see baseQuery()
     * @param  array  $months  the twelve month labels the chart prints
     * @param  array  $days  the seven day labels, for the this_week window
     */
    public function build(array $scope, mixed $filter, array $months, array $days = []): array
    {
        $monthly_order = [];

        switch ($filter) {
            case 'all_time':
                $monthly_order = $this->baseQuery($scope)
                    ->select(
                        DB::raw('(sum(order_amount)) as order_amount'),
                        DB::raw("(DATE_FORMAT(schedule_at, '%Y')) as year")
                    )
                    ->groupBy(DB::raw("DATE_FORMAT(schedule_at, '%Y')"))
                    ->get()->makeHidden('module_type')->toArray();

                return [
                    'monthly_order' => $monthly_order,
                    'label' => array_map(fn ($order) => $order['year'], $monthly_order),
                    'data' => array_map(fn ($order) => $order['order_amount'], $monthly_order),
                ];

            case 'previous_year':
                return $this->monthsOfYear($scope, $months, now()->subYear()->startOfYear(), now()->subYear()->endOfYear());

            case 'this_week':
                $sums = $this->sums($scope, 'DATE(schedule_at)', now()->startOfWeek(), now()->endOfWeek());
                $weekStartDate = now()->startOfWeek();
                for ($i = 1; $i <= 7; $i++) {
                    $monthly_order[$i] = (float) ($sums[$weekStartDate->format('Y-m-d')] ?? 0);
                    $weekStartDate = $weekStartDate->addDays(1);
                }

                return ['monthly_order' => $monthly_order, 'label' => $days, 'data' => $monthly_order];

            case 'this_month':
                // Four buckets of seven days, the last one carrying whatever the month has left.
                // Summed one bucket at a time, as it was: the buckets are not calendar weeks, so
                // there is no SQL expression that groups by them.
                $start = now()->startOfMonth();
                $end = now()->startOfMonth()->addDays(6);
                $total_day = now()->daysInMonth;
                $remaining_days = now()->daysInMonth - 28;
                $weeks = [
                    '"'.translate('Day').' 1-7"',
                    '"'.translate('Day').' 8-14"',
                    '"'.translate('Day').' 15-21"',
                    '"'.translate('Day').' 22-'.$total_day.'"',
                ];

                for ($i = 1; $i <= 4; $i++) {
                    $monthly_order[$i] = $this->baseQuery($scope)
                        ->whereBetween('schedule_at', ["{$start->format('Y-m-d')} 00:00:00", "{$end->format('Y-m-d')} 23:59:59"])
                        ->sum('order_amount');
                    $start = $start->addDays(7);
                    $end = $i == 3 ? $end->addDays(7 + $remaining_days) : $end->addDays(7);
                }

                return ['monthly_order' => $monthly_order, 'label' => $weeks, 'data' => $monthly_order];

            case 'this_year':
            default:
                return $this->monthsOfYear($scope, $months, now()->startOfYear(), now()->endOfYear());
        }
    }

    /**
     * The same series for a hand-picked date range.
     *
     * Four windows chosen by how far apart the dates are: over a year it groups by year, over a
     * month by month, and anything shorter day by day. The weeks and days branches were
     * byte-identical in both screens -- `$weeks_count > 0` and `$days_count >= 0` ask the same
     * question of a range under a month -- so one branch serves both.
     *
     * A range that matches no branch returns three empty arrays. The store order report left
     * `$data` undefined there, which would have been a 500; no reachable range does it, since even
     * a reversed one lands in the day branch.
     */
    public function buildCustomRange(array $scope, mixed $from, mixed $to, array $months): array
    {
        $to = Carbon::parse($to);
        $from = Carbon::parse($from);

        $years_count = (int) $from->diffInYears($to);
        $months_count = (int) $from->diffInMonths($to);
        $days_count = (int) $from->diffInDays($to);

        if ($years_count > 0) {
            $monthly_order = $this->baseQuery($scope)
                ->whereBetween('schedule_at', ["{$from}", "{$to->format('Y-m-d')} 23:59:59"])
                ->select(
                    DB::raw('(sum(order_amount)) as order_amount'),
                    DB::raw("(DATE_FORMAT(schedule_at, '%Y')) as year")
                )
                ->groupBy('year')
                ->get()->makeHidden('module_type')->toArray();

            return [
                'monthly_order' => $monthly_order,
                'label' => array_map(fn ($order) => $order['year'], $monthly_order),
                'data' => array_map(fn ($order) => $order['order_amount'], $monthly_order),
            ];
        }

        $monthly_order = [];
        $label = [];

        if ($months_count > 0) {
            $sums = $this->sums($scope, "DATE_FORMAT(schedule_at, '%Y-%m')", $from->copy()->startOfMonth(), $to->copy()->endOfMonth());
            $cursor = $from->copy()->startOfMonth();
            for ($i = (int) $from->format('m'); $i <= (int) $from->format('m') + $months_count; $i++) {
                $monthly_order[$i] = (float) ($sums[$cursor->format('Y-m')] ?? 0);
                $label[$i] = $months[$cursor->month - 1];
                $cursor = $cursor->addMonth();
            }

            return ['monthly_order' => $monthly_order, 'label' => $label, 'data' => $monthly_order];
        }

        if ($days_count >= 0) {
            $sums = $this->sums($scope, 'DATE(schedule_at)', $from->copy()->startOfDay(), $to->copy()->endOfDay());
            for ($day = $from->copy()->startOfDay(); $day->lte($to); $day->addDay()) {
                $bucket = $day->format('Y-m-d');
                $monthly_order[$bucket] = (float) ($sums[$bucket] ?? 0);
                $label[$bucket] = $day->format('j M');
            }

            return ['monthly_order' => $monthly_order, 'label' => $label, 'data' => $monthly_order];
        }

        return ['monthly_order' => $monthly_order, 'label' => $label, 'data' => []];
    }

    /** Twelve monthly buckets of one year -- `this_year`, `previous_year` and the default. */
    private function monthsOfYear(array $scope, array $months, mixed $start, mixed $end): array
    {
        $sums = $this->sums($scope, 'MONTH(schedule_at)', $start, $end);
        $monthly_order = [];
        for ($i = 1; $i <= 12; $i++) {
            $monthly_order[$i] = (float) ($sums[$i] ?? 0);
        }

        return ['monthly_order' => $monthly_order, 'label' => $months, 'data' => $monthly_order];
    }

    /** One grouped query for a whole window, keyed by bucket. */
    private function sums(array $scope, string $bucketExpr, mixed $start, mixed $end): mixed
    {
        return $this->baseQuery($scope)
            ->whereBetween('schedule_at', [
                $start instanceof \DateTimeInterface ? $start->format('Y-m-d H:i:s') : $start,
                $end instanceof \DateTimeInterface ? $end->format('Y-m-d H:i:s') : $end,
            ])
            ->selectRaw("{$bucketExpr} as chart_bucket, SUM(order_amount) as chart_total")
            ->groupBy('chart_bucket')
            ->pluck('chart_total', 'chart_bucket');
    }

    /**
     * A fresh query for one window of the series.
     *
     * `delivered` is the difference between the two sales charts and the order report: the order
     * report charts every order that was not refunded, the other two only delivered ones.
     */
    private function baseQuery(array $scope): mixed
    {
        $zone = $scope['zone'] ?? null;
        $store = $scope['store'] ?? null;

        return Order::StoreOrder()->NotRefunded()
            ->when($scope['delivered'] ?? false, fn ($query) => $query->Delivered())
            ->when($zone !== null, fn ($query) => $query->whereIn('store_id', $zone->stores->pluck('id')))
            ->when($store !== null, fn ($query) => $query->where('store_id', $store->id));
    }
}
