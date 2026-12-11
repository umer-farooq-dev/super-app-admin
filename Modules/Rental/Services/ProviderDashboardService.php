<?php

namespace Modules\Rental\Services;

use App\CentralLogics\Helpers;
use Modules\Rental\Entities\TripTransaction;
use Modules\Rental\Entities\Vehicle;
use Modules\Rental\Entities\Trips;
use Modules\Rental\Services\Report\ProviderEarningStatisticsService;

/**
 * The provider panel's rental dashboard (doc section 91): the trip-status cards and the earning
 * chart behind them.
 *
 * **Not** `AdminDashboardService` (doc section 79), which is the admin's version of the same page
 * over every provider, with its own cards and its own chart buckets. And not
 * `Report/ProviderEarningStatisticsService`, which answers the **vendor app** with today / this
 * week / this month and a month-by-month series.
 *
 * The store is read from the panel's session here, so no caller can point the dashboard at another
 * provider.
 */
class ProviderDashboardService
{
    /**
     * The trip cards, for one of the four windows the picker offers.
     *
     * Anything other than the three named windows -- including nothing at all -- is all time, as
     * the screen has always behaved.
     */
    public function tripCounts(mixed $window): array
    {
        $tripQuery = Trips::where('provider_id', Helpers::get_store_id());

        if ($window == 'this_year') {
            $tripQuery->whereYear('created_at', now()->year);
        } elseif ($window == 'this_month') {
            $tripQuery->whereMonth('created_at', now()->month)
                ->whereYear('created_at', now()->year);
        } elseif ($window == 'this_week') {
            $tripQuery->whereBetween('created_at', [now()->startOfWeek(), now()->endOfWeek()]);
        }

        return [
            'pendingCount' => (clone $tripQuery)->pending()->count(),
            'confirmedCount' => (clone $tripQuery)->confirmed()->count(),
            'ongoingCount' => (clone $tripQuery)->ongoing()->count(),
            'completedCount' => (clone $tripQuery)->completed()->count(),
            'canceledCount' => (clone $tripQuery)->canceled()->count(),
            'paymentFailedCount' => (clone $tripQuery)->paymentFailed()->count(),
            'scheduledCount' => (clone $tripQuery)->scheduled()->count(),
            'instantCount' => (clone $tripQuery)->instant()->count(),
            'totalCount' => (clone $tripQuery)->count(),
            'flowCounts' => $this->countsByFlow($tripQuery),
        ];
    }

    /**
     * Driver driven / self driven counts for every card: ['all' => [...], '<status>' => [...],
     * 'scheduled' => [...], 'instant' => [...]], each ['driver' => n, 'self' => n].
     * A null or other driven_by counts as driver.
     */
    private function countsByFlow($tripQuery): array
    {
        $rows = (clone $tripQuery)->toBase()
            ->selectRaw('trip_status, scheduled, driven_by, count(*) as aggregate')
            ->groupBy('trip_status', 'scheduled', 'driven_by')->get();

        $counts = [];
        foreach ($rows as $row) {
            $flow = $row->driven_by === 'self' ? 'self' : 'driver';
            foreach (['all', $row->trip_status, $row->scheduled ? 'scheduled' : 'instant'] as $key) {
                $counts[$key][$flow] = ($counts[$key][$flow] ?? 0) + (int) $row->aggregate;
            }
        }

        return $counts;
    }

    /**
     * The earning chart: the series, the two flow series and the labels, for one of the four
     * windows.
     *
     * All time is one point per **year**, from the year the provider was created to this one. A
     * provider created this year has a single year, which draws as a lone dot, so it gets this
     * year month by month instead. Labels are quoted strings because the Blade feeds them straight
     * to Chart.js.
     *
     * @return array{commission: array, driver_earning: array, self_earning: array, label: array}
     */
    public function earningChart(mixed $window): array
    {
        $months = ['"Jan"', '"Feb"', '"Mar"', '"Apr"', '"May"', '"Jun"',
            '"Jul"', '"Aug"', '"Sep"', '"Oct"', '"Nov"', '"Dec"'];
        $days = ['"Mon"', '"Tue"', '"Wed"', '"Thu"', '"Fri"', '"Sat"', '"Sun"'];
        $firstYear = min((int) (Helpers::get_store_data()?->created_at?->year ?? now()->year), now()->year);

        if (! in_array($window, ['this_week', 'this_month', 'this_year'], true) && $firstYear === now()->year) {
            $window = 'this_year';
        }

        switch ($window) {
            case 'this_week':
                $weekStartDate = now()->startOfWeek();
                $buckets = [];
                for ($i = 0; $i < 7; $i++) {
                    $buckets[$i] = ['DATE(created_at) = ?', [$weekStartDate->copy()->addDays($i)->format('Y-m-d')]];
                }
                $label = $days;

                break;

            case 'this_month':
                $start = now()->startOfMonth();
                $total_days = now()->daysInMonth;
                $label = ['"Day 1-7"', '"Day 8-14"', '"Day 15-21"', '"Day 22-'.$total_days.'"'];

                $buckets = [];
                for ($i = 1; $i <= 4; $i++) {
                    $end = $i == 4 ? now()->endOfMonth() : $start->copy()->addDays(6);
                    $buckets[$i] = ['created_at BETWEEN ? AND ?', ["{$start->format('Y-m-d')} 00:00:00", "{$end->format('Y-m-d')} 23:59:59"]];
                    $start = $end->copy()->addDay();
                }

                break;

            case 'this_year':
                $buckets = [];
                for ($i = 1; $i <= 12; $i++) {
                    $buckets[$i] = ['MONTH(created_at) = ? AND YEAR(created_at) = ?', [$i, now()->format('Y')]];
                }
                $label = $months;

                break;

            default: // all time: one point per year, from the year the provider was created to this year
                $buckets = [];
                $label = [];
                for ($year = $firstYear; $year <= now()->year; $year++) {
                    $buckets[$year] = ['YEAR(created_at) = ?', [$year]];
                    $label[] = '"'.$year.'"';
                }
        }

        [$commission, $driver_earning, $self_earning] = $this->earningBucketSums($buckets);

        return [
            'commission' => $commission,
            'driver_earning' => $driver_earning,
            'self_earning' => $self_earning,
            'label' => $label,
        ];
    }

    /**
     * The provider's earning (ProviderEarningStatisticsService::EARNING, tax included) per bucket
     * in one query: total, driver driven and self driven. A bucket with no transactions yields 0.
     */
    private function earningBucketSums(array $buckets): array
    {
        $select = [];
        $bindings = [];
        $earning = ProviderEarningStatisticsService::EARNING;
        $expressions = [
            't' => $earning,
            'd' => "CASE WHEN driven_by = 'self' THEN 0 ELSE {$earning} END",
            's' => "CASE WHEN driven_by = 'self' THEN {$earning} ELSE 0 END",
        ];

        foreach ($expressions as $prefix => $expression) {
            foreach ($buckets as $key => [$condition, $binds]) {
                $select[] = "SUM(CASE WHEN {$condition} THEN {$expression} ELSE 0 END) AS {$prefix}_{$key}";
                array_push($bindings, ...$binds);
            }
        }

        $row = TripTransaction::where('provider_id', Helpers::get_store_id())->toBase()
            ->selectRaw(implode(', ', $select), $bindings)->first();

        $sums = ['t' => [], 'd' => [], 's' => []];
        foreach (array_keys($sums) as $prefix) {
            foreach (array_keys($buckets) as $key) {
                $sums[$prefix][$key] = (float) ($row?->{"{$prefix}_{$key}"} ?? 0);
            }
        }

        return [$sums['t'], $sums['d'], $sums['s']];
    }

    /**
     * The dashboard's two vehicle rails, as the store dashboard's Top selling / Top rated items:
     * the provider's vehicles with the most trips, and the best rated ones. Only vehicles that have
     * a trip (or a rating) count, so a new provider sees the empty state. Ten each, two rows of cards.
     *
     * @return array{top_booked: \Illuminate\Support\Collection, top_rated: \Illuminate\Support\Collection}
     */
    public function vehicleHighlights(int $limit = 10): array
    {
        $vehicles = fn (string $column) => Vehicle::with(['translations', 'storage'])
            ->where('provider_id', Helpers::get_store_id())
            ->where($column, '>', 0)
            ->orderByDesc($column)
            ->orderByDesc($column === 'avg_rating' ? 'total_reviews' : 'avg_rating')
            ->take($limit)
            ->get(['id', 'name', 'thumbnail', 'total_trip', 'avg_rating', 'total_reviews']);

        return ['top_booked' => $vehicles('total_trip'), 'top_rated' => $vehicles('avg_rating')];
    }
}
