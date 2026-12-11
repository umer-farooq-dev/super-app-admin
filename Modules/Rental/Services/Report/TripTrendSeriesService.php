<?php

namespace Modules\Rental\Services\Report;

use App\Services\BaseService;
use Carbon\Carbon;
use Modules\Rental\Entities\Trips;

/**
 * The trip-amount trend series the three admin report charts draw.
 *
 * The provider summary, the provider sales report and the provider trip report each built this
 * `switch ($filter)` by hand — five windows apiece, twenty-four queries in all (doc section 90).
 * They differ only in the base query: the summary counts every completed trip, the sales report
 * narrows it to a zone and provider, and the trip report narrows it further by `driven_by` and
 * does **not** restrict to completed trips. That difference arrives as `$base`, a factory called
 * once per bucket so each query starts clean.
 *
 * Returns `['series' => <per-bucket sums>, 'label' => <chart labels>, 'data' => <chart values>]`.
 * For `all_time` the series is the grouped rows themselves, and label/data are read off them —
 * which is why `series` is not always a list of sums.
 */
class TripTrendSeriesService extends BaseService
{
    public const MONTHS = ['"Jan"', '"Feb"', '"Mar"', '"Apr"', '"May"', '"Jun"', '"Jul"', '"Aug"', '"Sep"', '"Oct"', '"Nov"', '"Dec"'];
    public const DAYS = ['"Sun"', '"Mon"', '"Tue"', '"Wed"', '"Thu"', '"Fri"', '"Sat"'];

    /**
     * @param  array  $scope  completed-only, zone, provider and driven_by — see baseQuery()
     * @param  array  $months  the twelve month labels the chart prints
     * @param  array  $days  the seven day labels, for the this_week window
     */
    public function build(array $scope, ?string $filter, array $months, array $days = []): array
    {
        $series = [];

        switch ($filter) {
            case 'all_time':
                $series = $this->baseQuery($scope)
                    ->selectRaw("(sum(trip_amount)) as trip_amount, (DATE_FORMAT(schedule_at, '%Y')) as year")
                    ->groupByRaw("DATE_FORMAT(schedule_at, '%Y')")
                    ->get()->toArray();

                return [
                    'series' => $series,
                    'label' => array_map(fn ($trip) => $trip['year'], $series),
                    'data' => array_map(fn ($trip) => $trip['trip_amount'], $series),
                ];

            case 'previous_year':
                for ($i = 1; $i <= 12; $i++) {
                    $series[$i] = $this->baseQuery($scope)->whereMonth('schedule_at', $i)->whereYear('schedule_at', date('Y') - 1)->sum('trip_amount');
                }

                return ['series' => $series, 'label' => $months, 'data' => $series];

            case 'this_week':
                $weekStartDate = now()->startOfWeek();
                for ($i = 1; $i <= 7; $i++) {
                    $series[$i] = $this->baseQuery($scope)
                        ->whereDay('schedule_at', $weekStartDate->format('d'))
                        ->whereMonth('schedule_at', now()->format('m'))
                        ->sum('trip_amount');
                    $weekStartDate = $weekStartDate->addDays(1);
                }

                return ['series' => $series, 'label' => $days, 'data' => $series];

            case 'this_month':
                // Four buckets of seven days, the last one carrying whatever the month has left.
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
                    $series[$i] = $this->baseQuery($scope)
                        ->whereBetween('schedule_at', ["{$start->format('Y-m-d')} 00:00:00", "{$end->format('Y-m-d')} 23:59:59"])
                        ->sum('trip_amount');
                    $start = $start->addDays(7);
                    $end = $i == 3 ? $end->addDays(7 + $remaining_days) : $end->addDays(7);
                }

                return ['series' => $series, 'label' => $weeks, 'data' => $series];

            case 'this_year':
            default:
                for ($i = 1; $i <= 12; $i++) {
                    $series[$i] = $this->baseQuery($scope)->whereMonth('schedule_at', $i)->whereYear('schedule_at', now()->format('Y'))->sum('trip_amount');
                }

                return ['series' => $series, 'label' => $months, 'data' => $series];
        }
    }

    /**
     * The same series for a hand-picked date range.
     *
     * Four windows chosen by how far apart the dates are: over a year it groups by year, over a
     * month by month, and anything shorter day by day. The weeks and days branches were byte-identical
     * in both screens, so one branch serves both — `$weeks_count > 0` and `$days_count >= 0` ask the
     * same question of a range under a month.
     */
    public function buildCustomRange(array $scope, mixed $from, mixed $to, array $months): array
    {
        $to = Carbon::parse($to);
        $from = Carbon::parse($from);

        $years_count = (int) $from->diffInYears($to);
        $months_count = (int) $from->diffInMonths($to);

        if ($years_count > 0) {
            $series = $this->baseQuery($scope)
                ->whereBetween('schedule_at', ["{$from}", "{$to->format('Y-m-d')} 23:59:59"])
                ->selectRaw("(sum(trip_amount)) as trip_amount, (DATE_FORMAT(schedule_at, '%Y')) as year")
                ->groupBy('year')
                ->get()->toArray();

            return [
                'series' => $series,
                'label' => array_map(fn ($trip) => $trip['year'], $series),
                'data' => array_map(fn ($trip) => $trip['trip_amount'], $series),
            ];
        }

        $series = [];
        $label = [];

        if ($months_count > 0) {
            for ($i = (int) $from->format('m'); $i <= (int) $from->format('m') + $months_count; $i++) {
                $series[$i] = $this->baseQuery($scope)->whereMonth('schedule_at', $i)->sum('trip_amount');
                $label[$i] = $months[$i - 1];
            }

            return ['series' => $series, 'label' => $label, 'data' => $series];
        }

        for ($day = $from->copy()->startOfDay(); $day->lte($to); $day->addDay()) {
            $key = $day->format('Y-m-d');
            $series[$key] = $this->baseQuery($scope)
                ->whereBetween('schedule_at', ["{$key} 00:00:00", "{$key} 23:59:59"])
                ->sum('trip_amount');
            $label[$key] = $day->format('j M');
        }

        return ['series' => $series, 'label' => $label, 'data' => $series];
    }

    /**
     * A fresh query for one bucket of the series.
     *
     * `completed` is the difference between the two sales charts and the trip report: the trip
     * report counts every trip, the other two only completed ones. The rest are the screen's
     * filters, each skipped when it was left on "all".
     */
    private function baseQuery(array $scope): mixed
    {
        $zone = $scope['zone'] ?? null;
        $provider = $scope['provider'] ?? null;
        $drivenBy = $scope['driven_by'] ?? null;

        return Trips::query()
            ->when($scope['completed'] ?? false, fn ($query) => $query->Completed())
            ->when($zone !== null, fn ($query) => $query->whereIn('provider_id', $zone->stores->pluck('id')))
            ->when($provider !== null, fn ($query) => $query->where('provider_id', $provider->id))
            ->when(in_array($drivenBy, ['driver', 'self'], true), fn ($query) => $query->where('driven_by', $drivenBy));
    }
}
