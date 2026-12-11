<?php

namespace Modules\Rental\Services\Report;

use App\Services\BaseService;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Modules\Rental\Entities\TripTransaction;
use Modules\Rental\Support\RentalTripTypes;
use App\Services\System\CurrencyService;

/**
 * The vendor app dashboard's earnings (Figma 28792:19697): today / this week / this month, and a
 * month-by-month chart with driver-driven and self-driven earnings as two series.
 *
 * Earnings are what the provider keeps on each trip, `store_amount` with the tax in it: the same
 * figure the vendor panel dashboard charts and the Business overview counts (provider screens
 * include tax, settled 2026-11-16). The admin's provider page keeps `ADMIN_EARNING`, without tax.
 * Rows from before the flow split are driver-driven.
 */
class ProviderEarningStatisticsService extends BaseService
{
    public const EARNING = 'store_amount';

    /** Admin screens show a provider's earning without the tax it collected. */
    public const ADMIN_EARNING = 'store_amount - tax';

    /**
     * Where today, this week and this month start — the one period rule of the vendor app (profile
     * stats, earning statistics, trip summary). The week starts on Monday whatever the locale, and
     * is clamped to the month so "this week" never counts more than "this month".
     *
     * @return array{today: Carbon, this_week: Carbon, this_month: Carbon}
     */
    public static function periodStarts(?Carbon $now = null): array
    {
        $now = ($now ?? now())->copy();
        $month = $now->copy()->startOfMonth();
        $week = $now->copy()->startOfWeek(CarbonInterface::MONDAY);

        return [
            'today' => $now->copy()->startOfDay(),
            'this_week' => $week->lt($month) ? $month->copy() : $week,
            'this_month' => $month,
        ];
    }

    /**
     * Today / this week / this month earnings of the provider, after commission, tax included.
     *
     * @return array{today: float, this_week: float, this_month: float}
     */
    public function totals(mixed $providerId): array
    {
        $starts = self::periodStarts();
        $earning = self::EARNING;

        $totals = TripTransaction::query()
            ->where('provider_id', $providerId)
            ->selectRaw("SUM(CASE WHEN created_at >= ? THEN {$earning} ELSE 0 END) as today", [$starts['today']])
            ->selectRaw("SUM(CASE WHEN created_at >= ? THEN {$earning} ELSE 0 END) as this_week", [$starts['this_week']])
            ->selectRaw("SUM(CASE WHEN created_at >= ? THEN {$earning} ELSE 0 END) as this_month", [$starts['this_month']])
            ->toBase()
            ->first();

        return [
            'today' => round((float) ($totals->today ?? 0), 2),
            'this_week' => round((float) ($totals->this_week ?? 0), 2),
            'this_month' => round((float) ($totals->this_month ?? 0), 2),
        ];
    }

    /**
     * The admin provider page's business overview: all-time and this-month earnings without tax
     * (admin screens leave it out), and the admin's commission off this provider's trips.
     *
     * @return array{total_earning: float, admin_commission: float, this_month_earning: float}
     */
    public function overview(mixed $providerId): array
    {
        $earning = self::ADMIN_EARNING;

        $totals = TripTransaction::query()
            ->where('provider_id', $providerId)
            ->selectRaw("SUM({$earning}) as total_earning")
            ->selectRaw('SUM(admin_commission) as admin_commission')
            ->selectRaw("SUM(CASE WHEN created_at >= ? THEN {$earning} ELSE 0 END) as this_month_earning", [self::periodStarts()['this_month']])
            ->toBase()
            ->first();

        return array_map(fn ($amount) => round((float) $amount, 2), (array) $totals);
    }

    /**
     * With `$month`, a `daily` list is added: one entry per day of that month, same rule as `monthly`.
     *
     * @return array{year: int, totals: array{today: float, this_week: float, this_month: float}, monthly: list<array{month: int, driver: float, self: float, total: float}>, month?: int, daily?: list<array{day: int, driver: float, self: float, total: float}>}
     */
    public function forProvider(mixed $providerId, int $year, ?int $month = null): array
    {
        $earning = self::EARNING;

        $rows = TripTransaction::query()
            ->where('provider_id', $providerId)
            ->whereYear('created_at', $year)
            ->selectRaw("MONTH(created_at) as month, COALESCE(driven_by, ?) as flow, SUM({$earning}) as amount", [RentalTripTypes::DRIVER])
            ->groupBy('month', 'flow')
            ->toBase()
            ->get();

        $monthly = [];
        for ($m = 1; $m <= 12; $m++) {
            $driver = (float) $rows->where('month', $m)->where('flow', RentalTripTypes::DRIVER)->sum('amount');
            $self = (float) $rows->where('month', $m)->where('flow', RentalTripTypes::SELF)->sum('amount');
            $monthly[] = ['month' => $m, 'driver' => round($driver, 2), 'self' => round($self, 2), 'total' => round($driver + $self, 2)];
        }

        $result = [
            'year' => $year,
            'totals' => $this->totals($providerId),
            'monthly' => $monthly,
        ];

        if ($month !== null) {
            $result['month'] = $month;
            $result['daily'] = $this->daily($providerId, $year, $month);
        }

        return $result;
    }

    /** One entry per day of the month, driver-driven and self-driven apart, zero on days with no trips. */
    private function daily(mixed $providerId, int $year, int $month): array
    {
        $earning = self::EARNING;

        $rows = TripTransaction::query()
            ->where('provider_id', $providerId)
            ->whereYear('created_at', $year)
            ->whereMonth('created_at', $month)
            ->selectRaw("DAY(created_at) as day, COALESCE(driven_by, ?) as flow, SUM({$earning}) as amount", [RentalTripTypes::DRIVER])
            ->groupBy('day', 'flow')
            ->toBase()
            ->get();

        $daily = [];
        for ($day = 1, $days = Carbon::create($year, $month)->daysInMonth; $day <= $days; $day++) {
            $driver = (float) $rows->where('day', $day)->where('flow', RentalTripTypes::DRIVER)->sum('amount');
            $self = (float) $rows->where('day', $day)->where('flow', RentalTripTypes::SELF)->sum('amount');
            $daily[] = ['day' => $day, 'driver' => round($driver, 2), 'self' => round($self, 2), 'total' => round($driver + $self, 2)];
        }

        return $daily;
    }

    /**
     * `overview()` as currency, for the provider details screen.
     *
     * @return array<string, string>
     */
    public function overviewFormatted(mixed $providerId): array
    {
        return app(CurrencyService::class)->formatMap($this->overview($providerId));
    }
}
