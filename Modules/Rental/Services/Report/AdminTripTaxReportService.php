<?php

namespace Modules\Rental\Services\Report;

use App\Services\Report\AdminTaxReportService;
// `Carbon\Carbon`, matching what the core report's `dateRange()` returns.
// `Illuminate\Support\Carbon` is a *subclass*, so hinting that rejects the very instances this
// file is handed -- which is exactly what went wrong on §76's first pass.
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Modules\Rental\Entities\TripTransaction;
use Modules\TaxModule\Entities\Tax;

/**
 * The admin tax report for rental trips (doc section 77).
 *
 * The third copy of the core admin tax report in this codebase -- same five routes, same method
 * names, same window, same UNION-ALL-per-rate SQL -- over `trip_transactions`.
 *
 * §35 twin check, same conclusion as §76: `dateRange()` and `taxList()` are identical in all three
 * and are reused from `App\Services\Report\AdminTaxReportService`; the rates, the SQL and the
 * detail queries read a different table and are this module's own.
 *
 * **Where this differs from the Service module's copy (§76), and it is kept:** the detail screens
 * here accumulate the header total **row by row** as the page is walked, so the figure is the
 * current page's, not the window's. The Service copy works it out from the window aggregate. Both
 * stay as they are.
 */
class AdminTripTaxReportService
{
    private const SERVICE_CHARGE_COLUMN = 'additional_charge';

    private const COMMISSION_COLUMN = 'admin_commission';

    public function __construct(
        protected AdminTaxReportService $coreTaxReport,
    ) {
    }

    /**
     * Reused: character for character what the core report does.
     *
     * @return array{0: Carbon, 1: Carbon}
     */
    public function dateRange(?string $dateRangeType, ?string $dates): array
    {
        return $this->coreTaxReport->dateRange($dateRangeType, $dates);
    }

    /**
     * Reused for the same reason.
     */
    public function taxList(?string $q, bool $withAll)
    {
        return $this->coreTaxReport->taxList($q, $withAll);
    }

    /**
     * Which tax rows apply to each source.
     *
     * **Not** the core `taxRates()`: that one resolves five sources. Three are resolved here and
     * only two are ever summed -- `tax_on_subscription` is resolved, handed to the view for the
     * filter form's `tax_rate` echo.
     */
    public function taxRates(Request $request): array
    {
        $allTaxIds = collect([
            ...($request->tax_rate ?? []),
            ...($request->tax_on_subscription ?? []),
            ...($request->tax_on_service_charge ?? []),
            ...($request->tax_on_order_commission ?? []),
        ])->unique()->filter()->values();

        $taxRates = Tax::whereIn('id', $allTaxIds)->select('id', 'name', 'tax_rate')->get()->keyBy('id');

        // `all_source` means every source uses the one shared select.
        $single = $request->calculate_tax_on == 'all_source';

        return [
            'tax_on_subscription' => $taxRates->only($single ? ($request->tax_rate ?? []) : ($request->tax_on_subscription ?? [])),
            'tax_on_service_charge' => $taxRates->only($single ? ($request->tax_rate ?? []) : ($request->tax_on_service_charge ?? [])),
            'tax_on_order_commission' => $taxRates->only($single ? ($request->tax_rate ?? []) : ($request->tax_on_order_commission ?? [])),
        ];
    }

    /**
     * The report body: the two summed sources grouped by source and rate, plus the grand totals.
     *
     * The report screen and its export each had their own copy.
     *
     * @return array{combinedResults: array, totalBase: float|int, totalTax: float|int}
     */
    public function combinedTotals(array $taxRates, Carbon $startDate, Carbon $endDate): array
    {
        $combinedResults = $this->tripTaxes(
            $taxRates['tax_on_service_charge'],
            $taxRates['tax_on_order_commission'],
            $startDate,
            $endDate,
        );

        $totalBase = 0;
        $totalTax = 0;

        foreach ($combinedResults as $category) {
            $totalBase += $category['total_base_amount'];
            foreach ($category['taxes'] as $taxGroup) {
                foreach ($taxGroup as $tax) {
                    $totalTax += $tax['total_tax_amount'];
                }
            }
        }

        return compact('combinedResults', 'totalBase', 'totalTax');
    }

    /**
     * Moved, not retyped: positional bindings, where a reordered one is a silently wrong number
     * rather than an error.
     */
    private function tripTaxes($tax_on_service_charge, $tax_on_order_commission, $startDate, $endDate)
    {
        $subqueries = [];

        if (count($tax_on_service_charge)) {
            $subqueries[] = $this->buildTaxSubquery($tax_on_service_charge, self::SERVICE_CHARGE_COLUMN, 'service_charge', $startDate, $endDate);
        }

        if (count($tax_on_order_commission)) {
            $subqueries[] = $this->buildTaxSubquery($tax_on_order_commission, self::COMMISSION_COLUMN, 'admin_commission', $startDate, $endDate);
        }

        if (! count($subqueries)) {
            return [];
        }

        $finalSql = ' SELECT
            tax_type,
            tax_name,
            tax_rate,
            SUM(base_amount) AS total_base_amount,
            SUM(total_tax_amount) AS total_tax_amount
        FROM (  '.implode(' UNION ALL ', $subqueries).' ) AS combined_tax_data
        GROUP BY tax_type, tax_name, tax_rate
        ORDER BY tax_type, tax_name  ';

        $bindings = [];
        foreach (
            [
                [$tax_on_service_charge, self::SERVICE_CHARGE_COLUMN],
                [$tax_on_order_commission, self::COMMISSION_COLUMN],
            ] as [$taxes, $taxType]
        ) {
            foreach ($taxes as $tax) {
                $bindings = array_merge($bindings, [
                    $tax->name,
                    (float) $tax->tax_rate,
                    $taxType,
                    (float) $tax->tax_rate,
                ]);

                if ($startDate && $endDate) {
                    $bindings = array_merge($bindings, [
                        $startDate->format('Y-m-d H:i:s'),
                        $endDate->format('Y-m-d H:i:s'),
                    ]);
                }
            }
        }

        if ($bindings) {
            $orderData = collect(DB::select($finalSql, $bindings))
                ->groupBy(['tax_type', 'tax_name'])
                ->map(function ($typeGroup) {
                    $baseAmount = $typeGroup->first()->first()->total_base_amount;

                    return [
                        'total_base_amount' => $baseAmount,
                        'taxes' => $typeGroup->map(function ($nameGroup) {
                            return $nameGroup->map(function ($item) {
                                return [
                                    'tax_rate' => $item->tax_rate,
                                    'total_tax_amount' => $item->total_tax_amount,
                                ];
                            });
                        }),
                    ];
                })
                ->toArray();
        }

        return $orderData ?? [];
    }

    /**
     * One arm of the UNION, one row per selected rate.
     *
     * **Four parameters, five arguments at both call sites** -- the same arity trap as the core
     * report's D-24. PHP discards the extra one, so the source label never arrives: `$startDate`
     * here holds `'service_charge'` and `$endDate` holds the real start date. Both are truthy, so
     * the date clause is still emitted and the real dates are bound by the caller's binding loop --
     * the numbers are right. What is wrong is only the label: the caller binds
     * `additional_charge` as `tax_type`, so the service-charge rows print under "Additional charge".
     *
     * Kept exactly, signature included. Three modules now share this mislabel by two different
     * mechanisms; §14 has them as one decision.
     */
    private function buildTaxSubquery($taxes, $amountColumn, $startDate, $endDate)
    {
        if (count($taxes)) {
            return implode(' UNION ALL ', array_fill(0, count($taxes), " SELECT ? AS tax_name, ? AS tax_rate, ? AS tax_type, {$amountColumn} AS base_amount, ({$amountColumn} * ? / 100) AS total_tax_amount  FROM trip_transactions
            WHERE status IS NULL  ".($startDate && $endDate ? 'AND created_at BETWEEN ? AND ?' : '').' '));
        }

        return '';
    }

    /**
     * One source's rows, for the details screen and for its export.
     *
     * `?source=vendor_subscription` used to be a hard 500 on both the screen and the export: the
     * original dispatched it to `$this->getSubsctiprionData()`, a method **defined nowhere** -- not
     * in the controller, not in a parent, not in a trait (defect D-32). It is now treated as what
     * it is, a source this report does not have: it falls through to the service-charge branch,
     * which is what every other unrecognised source already did. No subscription report is
     * invented -- this report produces no `vendor_subscription` category and its tax rates carry no
     * `tax_on_subscription` key (the core report, which does both, has a real
     * `subscriptionDetails()`). The branch and the orphan
     * `admin-subscription-tax-report-details.blade.php` it used to render stay in §14 as deletion
     * candidates.
     *
     * So: `admin_commission` gets the commission column, everything else gets service charge.
     *
     * @return array{data: mixed, total_tax_amount: mixed, total_amount: mixed, total_count: mixed, total_order_amount: mixed}
     */
    public function detailsForSource(?string $source, array $taxRates, Carbon $startDate, Carbon $endDate, bool $export = false): array
    {
        return $source == 'admin_commission'
            ? $this->sourceDetails(self::COMMISSION_COLUMN, $taxRates['tax_on_order_commission'], $startDate, $endDate, $export)
            : $this->sourceDetails(self::SERVICE_CHARGE_COLUMN, $taxRates['tax_on_service_charge'], $startDate, $endDate, $export);
    }

    /**
     * The two detail queries were the same code against a different column, so they are one.
     *
     * `$total_tax_amount` is accumulated **as the rows are walked**, which means on the paginated
     * screen it totals the current page only. That is what it did; the Service module's copy works
     * it out from the window aggregate instead (§76).
     */
    private function sourceDetails(string $column, $tax_data, Carbon $startDate, Carbon $endDate, bool $export): array
    {
        $isCommission = $column === self::COMMISSION_COLUMN;

        $results = DB::selectOne("  SELECT
                COUNT(*) AS total_count,
                SUM(trip_amount) AS total_order_amount,
                SUM({$column}) AS source_amount
            FROM trip_transactions
            WHERE status IS NULL
            AND created_at BETWEEN ? AND ?
            LIMIT 1
        ", [
            $startDate->format('Y-m-d H:i:s'),
            $endDate->format('Y-m-d H:i:s'),
        ]);

        $total_tax_amount = 0;

        $orderData = TripTransaction::whereNull('status')
            ->whereBetween('created_at', [$startDate, $endDate])
            ->select($isCommission
                ? ['trip_id', 'trip_amount', 'tax', 'admin_commission', 'additional_charge']
                : ['trip_id', 'trip_amount', 'additional_charge']);

        $calculateTaxes = function ($transaction) use ($tax_data, $column, &$total_tax_amount) {
            $taxes = [];

            foreach ($tax_data as $tax) {
                $rate = (float) $tax['tax_rate'];
                $amount = ($transaction->{$column} * $rate) / 100;

                $taxes[] = [
                    'tax_name' => $tax['name'],
                    'tax_rate' => $rate,
                    'tax_amount' => round($amount, 2),
                ];
                $total_tax_amount += $amount;
            }

            $transaction->calculated_taxes = $taxes;

            return $transaction;
        };

        if ($export === false) {
            $orderData = $orderData->paginate(config('default_pagination'));
            $orderData->getCollection()->transform($calculateTaxes);
        } else {
            $orderData = $orderData->cursor()->map($calculateTaxes);
        }

        return [
            'data' => $orderData,
            'total_tax_amount' => $total_tax_amount,
            // The commission screen reported its count straight, the service-charge one through a
            // `?? 0` that could never fire. Same value either way.
            'total_count' => $results->total_count ?? 0,
            'total_amount' => $results->source_amount,
            'total_order_amount' => $results->total_order_amount,
        ];
    }
}
