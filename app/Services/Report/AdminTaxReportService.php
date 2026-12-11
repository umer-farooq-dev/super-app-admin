<?php

namespace App\Services\Report;

use App\Models\Order;
use App\Models\OrderTransaction;
use App\Models\SubscriptionTransaction;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Modules\TaxModule\Entities\Tax;

/**
 * The admin tax report: what tax was charged on commissions, service charges and subscriptions
 * (doc section 68).
 *
 * All five screens built the same thing by hand -- the same date-range block five times, and the
 * same fifty-line "combine the four sources and total them" block twice (the report and its
 * export, character for character). Those are collapsed here. The SQL is moved verbatim: it is
 * hand-built UNION ALL with positional bindings, where a reordered binding is a silently wrong
 * number rather than an error, so none of it was retyped.
 *
 * Not `ReportGeneratorTrait`: that trait builds the *earning* report off the transaction models
 * with the query builder. Nothing here goes through it -- this report reads `order_transactions`
 * and `subscription_transactions` with raw SQL and a per-row tax-rate expansion.
 */
class AdminTaxReportService
{
    /**
     * The range every screen here reads, as `m/d/Y - m/d/Y`, widened to whole days.
     *
     * `this_fiscal_year` means Jan 1 to today and ignores whatever `dates` said; everything else
     * falls back to the last seven days. Five copies of this, all identical.
     *
     * @return array{0: Carbon, 1: Carbon}
     */
    public function dateRange(?string $dateRangeType, ?string $dates): array
    {
        if ($dateRangeType == 'this_fiscal_year') {
            $dateRange = now()->startOfYear()->format('m/d/Y').' - '.now()->format('m/d/Y');
        } else {
            $dateRange = $dates ?? now()->subDays(6)->format('m/d/Y').' - '.now()->format('m/d/Y');
        }

        [$startDate, $endDate] = explode(' - ', $dateRange);

        return [
            Carbon::createFromFormat('m/d/Y', trim($startDate))->startOfDay(),
            Carbon::createFromFormat('m/d/Y', trim($endDate))->endOfDay(),
        ];
    }

    /**
     * Which tax rows apply to each source.
     *
     * Takes the request itself because it reads six separate multi-selects and `calculate_tax_on`
     * decides whether they are read at all: on `all_source` every source uses the single
     * `tax_rate` select and the per-source selects are ignored.
     */
    public function taxRates(Request $request): array
    {
        $allTaxIds = collect([
            ...($request->tax_rate ?? []),
            ...($request->tax_on_subscription ?? []),
            ...($request->tax_on_packaging_charge ?? []),
            ...($request->tax_on_service_charge ?? []),
            ...($request->tax_on_delivery_charge_commission ?? []),
            ...($request->tax_on_order_commission ?? []),
        ])->unique()->filter()->values();

        $taxRates = Tax::whereIn('id', $allTaxIds)->select('id', 'name', 'tax_rate')->get()->keyBy('id');

        if ($request->calculate_tax_on == 'all_source') {
            $tax_on_subscription = $taxRates->only($request->tax_rate ?? []);
            $tax_on_packaging_charge = $taxRates->only($request->tax_rate ?? []);
            $tax_on_service_charge = $taxRates->only($request->tax_rate ?? []);
            $tax_on_delivery_charge_commission = $taxRates->only($request->tax_rate ?? []);
            $tax_on_order_commission = $taxRates->only($request->tax_rate ?? []);
        } else {
            $tax_on_subscription = $taxRates->only($request->tax_on_subscription ?? []);
            $tax_on_packaging_charge = $taxRates->only($request->tax_on_packaging_charge ?? []);
            $tax_on_service_charge = $taxRates->only($request->tax_on_service_charge ?? []);
            $tax_on_delivery_charge_commission = $taxRates->only($request->tax_on_delivery_charge_commission ?? []);
            $tax_on_order_commission = $taxRates->only($request->tax_on_order_commission ?? []);
        }

        return [
            'tax_on_subscription' => $tax_on_subscription,
            'tax_on_packaging_charge' => $tax_on_packaging_charge,
            'tax_on_service_charge' => $tax_on_service_charge,
            'tax_on_delivery_charge_commission' => $tax_on_delivery_charge_commission,
            'tax_on_order_commission' => $tax_on_order_commission,
        ];
    }

    /**
     * The tax-rate picker's options. `all` adds a synthetic "All" entry the form reads back.
     */
    public function taxList(?string $q, bool $withAll)
    {
        $data = Tax::where('is_active', 1)
            ->where('name', 'like', '%'.$q.'%')
            ->select('id', 'name', 'tax_rate')
            ->limit(8)->get()
            ->map(function ($data) {
                return [
                    'id' => $data->id,
                    'text' => $data->name.' ('.$data->tax_rate.'%)',
                ];
            });

        if ($withAll) {
            $data[] = (object) ['id' => 'all', 'text' => translate('All')];
        }

        return $data;
    }

    /**
     * The report body: the three order-transaction sources plus vendor subscriptions, grouped by
     * source and tax rate, with the two grand totals.
     *
     * This is the block the report screen and its export each had their own copy of.
     *
     * @return array{combinedResults: array, totalBase: float|int, totalTax: float|int}
     */
    public function combinedTotals(array $taxRates, Carbon $startDate, Carbon $endDate): array
    {
        $orderTaxData = $this->orderTaxes(
            $taxRates['tax_on_service_charge'],
            $taxRates['tax_on_delivery_charge_commission'],
            $taxRates['tax_on_order_commission'],
            $startDate,
            $endDate,
        );

        $taxOnSubscriptionData = $this->subscriptionTax($taxRates['tax_on_subscription'], $startDate, $endDate);

        if ($taxOnSubscriptionData) {
            $combinedResults = array_merge(
                $orderTaxData,
                [
                    'vendor_subscription' => [
                        'total_base_amount' => array_reduce($taxOnSubscriptionData, fn ($carry, $item) => $item->total_paid_amount, 0),
                        'taxes' => array_reduce($taxOnSubscriptionData, function ($carry, $item) {
                            $carry[$item->tax_name][] = [
                                'tax_rate' => $item->tax_rate,
                                'total_tax_amount' => $item->total_tax,
                            ];

                            return $carry;
                        }, []),
                    ],
                ]
            );
        } else {
            $combinedResults = $orderTaxData;
        }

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

        return [
            'combinedResults' => $combinedResults,
            'totalBase' => $totalBase,
            'totalTax' => $totalTax,
        ];
    }

    /**
     * One source's rows, for the details screen and for its export.
     *
     * Anything that is not one of the three named sources falls through to service charge -- that
     * is what the screen did, including for a source it does not recognise, so it is kept.
     *
     * @return array{data: mixed, total_tax_amount: mixed, total_amount: mixed, total_count: mixed, total_tax_rate?: mixed, total_order_amount?: mixed, is_subscription: bool}
     */
    public function detailsForSource(?string $source, array $taxRates, Carbon $startDate, Carbon $endDate, bool $export = false): array
    {
        if ($source == 'vendor_subscription') {
            return $this->subscriptionDetails($startDate, $endDate, $taxRates['tax_on_subscription'], $export)
                + ['is_subscription' => true];
        }

        if ($source == 'admin_commission') {
            $data = $this->adminCommissionTaxData($startDate, $endDate, $taxRates['tax_on_order_commission'], $export);
        } elseif ($source == 'delivery_commission') {
            $data = $this->deliveryCommissionTaxData($startDate, $endDate, $taxRates['tax_on_delivery_charge_commission'], $export);
        } else {
            $data = $this->serviceChargeTaxData($startDate, $endDate, $taxRates['tax_on_service_charge'], $export);
        }

        return $data + ['is_subscription' => false];
    }

    /**
     * Parcel orders in range, with their taxes. Delivered and refund-stage orders only: those are
     * the ones whose tax was actually collected.
     */
    private function parcelOrders(Carbon $startDate, Carbon $endDate)
    {
        return Order::where('order_type', 'parcel')
            ->whereIn('order_status', ['delivered', 'refund_requested', 'refund_request_canceled'])
            ->whereBetween('created_at', [$startDate, $endDate]);
    }

    /**
     * @return array{totals: mixed, orders: mixed}
     */
    public function parcelScreen(Carbon $startDate, Carbon $endDate): array
    {
        $query = $this->parcelOrders($startDate, $endDate);

        return [
            'totals' => (clone $query)->selectRaw('COUNT(*) as total_orders, COALESCE(SUM(order_amount), 0) as total_order_amount, COALESCE(SUM(total_tax_amount), 0) as total_tax')->first(),
            'orders' => $query->with(['orderTaxes', 'customer:id,f_name,l_name,phone', 'parcel_category:id,name'])
                ->latest()
                ->paginate(config('default_pagination'))
                ->withQueryString(),
        ];
    }

    /**
     * The same orders for the export. `orderTaxes` is eager-loaded here because the export view
     * prints it: without it every parcel tax export was a 500 (doc section 68, D-23).
     */
    public function parcelExportRows(Carbon $startDate, Carbon $endDate)
    {
        return $this->parcelOrders($startDate, $endDate)->with('orderTaxes')->get();
    }

    /**
     * Subscription tax totals, one UNION ALL arm per selected tax rate.
     *
     * Kept as the original wrote it, including the name: `generateSubscriotionTax`'s body with the
     * typo dropped from the method name only -- it was never routed.
     */
    private function subscriptionTax($tax_on_subscription, $startDate, $endDate)
    {
        if (! count($tax_on_subscription)) {
            return [];
        }
        $finalSql = "
            SELECT
                tax_name,
                tax_rate,
                SUM(paid_amount) AS total_paid_amount,
                SUM(paid_amount * tax_rate / 100) AS total_tax
            FROM (
                ".implode(' UNION ALL ', array_fill(0, count($tax_on_subscription), '
                    SELECT
                        ? AS tax_name,
                        ? AS tax_rate,
                        paid_amount,
                        created_at
                    FROM subscription_transactions
                    WHERE is_trial = 0
                    '.($startDate && $endDate ? 'AND created_at BETWEEN ? AND ?' : '').'
                ')).'
            ) AS tax_data
            GROUP BY tax_name, tax_rate
        ';

        $bindings = [];
        foreach ($tax_on_subscription as $tax) {
            $bindings = array_merge($bindings, [
                $tax->name,
                (float) $tax->tax_rate,
                ...($startDate && $endDate ? [
                    $startDate->format('Y-m-d H:i:s'),
                    $endDate->format('Y-m-d H:i:s'),
                ] : []),
            ]);
        }
        if ($bindings) {
            $results = DB::select($finalSql, $bindings);
        }

        return $results ?? [];
    }

    /**
     * The three order-transaction sources, grouped by source and tax name.
     */
    private function orderTaxes($tax_on_service_charge, $tax_on_delivery_charge_commission, $tax_on_order_commission, $startDate, $endDate)
    {
        $subqueries = [];

        if (count($tax_on_service_charge)) {
            $subqueries[] = $this->buildTaxSubquery($tax_on_service_charge, 'additional_charge', 'service_charge', $startDate, $endDate);
        }
        if (count($tax_on_delivery_charge_commission)) {
            $subqueries[] = $this->buildTaxSubquery($tax_on_delivery_charge_commission, 'delivery_fee_comission', 'delivery_commission', $startDate, $endDate);
        }
        if (count($tax_on_order_commission)) {
            $subqueries[] = $this->buildTaxSubquery($tax_on_order_commission, '(admin_commission + admin_expense - delivery_fee_comission - additional_charge)', 'admin_commission', $startDate, $endDate);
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
                [$tax_on_service_charge, 'additional_charge'],
                [$tax_on_delivery_charge_commission, 'delivery_commission'],
                [$tax_on_order_commission, 'admin_commission'],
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
     * One UNION ALL arm per tax rate for one amount column.
     *
     * Four parameters, five arguments at every call site, and that is deliberate on this pass: PHP
     * discards the extra one, so the source label ('service_charge' and friends) never arrives and
     * `$startDate` here actually holds that label while `$endDate` holds the real start date. Both
     * are truthy, so the date clause is emitted and the real dates are bound by the caller's
     * binding loop -- the numbers come out right. What is wrong is only the label: the caller binds
     * `additional_charge` as `tax_type` for service charge, so that row shows under "Additional
     * charge" on the screen. Left exactly as it was; it is a behaviour change to fix, recorded in
     * the doc as D-24.
     */
    private function buildTaxSubquery($taxes, $amountColumn, $startDate, $endDate)
    {
        if (count($taxes)) {
            return implode(' UNION ALL ', array_fill(0, count($taxes), " SELECT ? AS tax_name, ? AS tax_rate, ? AS tax_type, {$amountColumn} AS base_amount, ({$amountColumn} * ? / 100) AS total_tax_amount  FROM order_transactions
            WHERE status IS NULL  ".($startDate && $endDate ? 'AND created_at BETWEEN ? AND ?' : '').' '));
        }

        return '';
    }

    private function subscriptionDetails($startDate, $endDate, $tax_on_subscription, $export = false)
    {
        $summary = DB::selectOne('  SELECT
                        COUNT(*) AS total_sub,
                        SUM(paid_amount) AS total_sub_amount
                    FROM subscription_transactions
                    WHERE is_trial = 0
                            AND created_at BETWEEN ? AND ?
                    LIMIT 1
                ', [
            $startDate->format('Y-m-d H:i:s'),
            $endDate->format('Y-m-d H:i:s'),
        ]);

        $total_sub_amount = (float) ($summary->total_sub_amount ?? 0);
        $total_sub_count = (float) ($summary->total_sub ?? 0);

        $total_tax_rate = $tax_on_subscription->sum(fn ($tax) => (float) $tax->tax_rate);

        $total_tax_amount = ($total_sub_amount * $total_tax_rate) / 100;
        $tax_on_subscription = $tax_on_subscription->toArray();

        $subData = SubscriptionTransaction::where('is_trial', 0)
            ->whereBetween('created_at', [$startDate, $endDate]);

        if ($export === false) {
            $subData = $subData->paginate(config('default_pagination'));
            $subData->getCollection()->transform(function ($transaction) use ($tax_on_subscription) {
                $transaction->calculated_taxes = $this->expandTaxes($tax_on_subscription, $transaction->paid_amount);

                return $transaction;
            });
        } else {
            $subData = $subData->cursor()->map(function ($transaction) use ($tax_on_subscription) {
                $transaction->calculated_taxes = $this->expandTaxes($tax_on_subscription, $transaction->paid_amount);

                return $transaction;
            });
        }

        return [
            'data' => $subData,
            'total_tax_amount' => $total_tax_amount,
            'total_amount' => $total_sub_amount,
            'total_count' => $total_sub_count,
            'total_tax_rate' => $total_tax_rate,
        ];
    }

    private function adminCommissionTaxData($startDate, $endDate, $tax_data, $export = false)
    {
        $results = DB::selectOne('  SELECT
                COUNT(*) AS total_count,
                SUM(order_amount) AS total_order_amount,
                SUM(admin_commission) + SUM(admin_expense) - SUM(delivery_fee_comission) - SUM(additional_charge) AS admin_commission
            FROM order_transactions
            WHERE status IS NULL
            AND created_at BETWEEN ? AND ?
            LIMIT 1
        ', [
            $startDate->format('Y-m-d H:i:s'),
            $endDate->format('Y-m-d H:i:s'),
        ]);

        $total_tax_amount = 0;

        $orderData = $this->transactionRows(
            ['order_id', 'order_amount', 'tax', 'admin_commission', 'admin_expense', 'delivery_fee_comission', 'additional_charge'],
            $startDate,
            $endDate,
            $tax_data,
            $export,
            $total_tax_amount,
            fn ($transaction) => $transaction->admin_commission + $transaction->admin_expense - $transaction->delivery_fee_comission - $transaction->additional_charge,
        );

        return [
            'data' => $orderData,
            'total_count' => $results->total_count,
            'total_amount' => $results->admin_commission,
            'total_tax_amount' => $total_tax_amount,
            'total_order_amount' => $results->total_order_amount,
        ];
    }

    private function deliveryCommissionTaxData($startDate, $endDate, $tax_data, $export = false)
    {
        $results = DB::selectOne(' SELECT
                    COUNT(*) AS total_count,
                    SUM(order_amount) AS total_order_amount,
                      SUM(delivery_fee_comission)  AS delivery_fee_comission
                FROM order_transactions
                WHERE status IS NULL
                     AND created_at BETWEEN ? AND ?
            LIMIT 1
            ', [
            $startDate->format('Y-m-d H:i:s'),
            $endDate->format('Y-m-d H:i:s'),
        ]);

        $total_tax_amount = 0;

        $orderData = $this->transactionRows(
            ['order_id', 'order_amount', 'delivery_fee_comission'],
            $startDate,
            $endDate,
            $tax_data,
            $export,
            $total_tax_amount,
            fn ($transaction) => $transaction->delivery_fee_comission,
        );

        return [
            'data' => $orderData,
            'total_tax_amount' => $total_tax_amount,
            'total_amount' => $results->delivery_fee_comission,
            'total_count' => $results->total_count,
            'total_order_amount' => $results->total_order_amount,
        ];
    }

    private function serviceChargeTaxData($startDate, $endDate, $tax_data, $export = false)
    {
        $results = DB::selectOne(' SELECT
                    COUNT(*) AS total_count,

                    SUM(order_amount) AS total_order_amount,
                      SUM(additional_charge)  AS additional_charge
                FROM order_transactions
                WHERE status IS NULL
                    AND created_at BETWEEN ? AND ?
                    LIMIT 1
                ', [
            $startDate->format('Y-m-d H:i:s'),
            $endDate->format('Y-m-d H:i:s'),
        ]);

        $total_tax_amount = 0;

        $orderData = $this->transactionRows(
            ['order_id', 'order_amount', 'additional_charge'],
            $startDate,
            $endDate,
            $tax_data,
            $export,
            $total_tax_amount,
            fn ($transaction) => $transaction->additional_charge,
        );

        return [
            'data' => $orderData,
            'total_tax_amount' => $total_tax_amount,
            'total_count' => $results->total_count ?? 0,
            'total_amount' => $results->additional_charge,
            'total_order_amount' => $results->total_order_amount,
        ];
    }

    /**
     * The order-transaction rows for one source, each row carrying its own tax breakdown.
     *
     * The three commission sources differed only in which columns they selected and which
     * expression the tax is charged on; `$base` supplies the second. `$total_tax_amount` is by
     * reference because the screen's running total is accumulated while the rows are walked --
     * which means on the paginated screen it totals **the current page only**, as it always did.
     */
    private function transactionRows(array $columns, $startDate, $endDate, $tax_data, bool $export, &$total_tax_amount, callable $base)
    {
        $orderData = OrderTransaction::whereNull('status')
            ->with('order')
            ->whereBetween('created_at', [$startDate, $endDate])
            ->select($columns);

        $expand = function ($transaction) use ($tax_data, &$total_tax_amount, $base) {
            $transaction->calculated_taxes = $this->expandTaxes($tax_data, $base($transaction), $total_tax_amount);

            return $transaction;
        };

        if ($export === false) {
            $orderData = $orderData->paginate(config('default_pagination'));
            $orderData->getCollection()->transform($expand);

            return $orderData;
        }

        return $orderData->cursor()->map($expand);
    }

    /**
     * One row's amount split across the selected tax rates.
     */
    private function expandTaxes($tax_data, $amount, &$total_tax_amount = null): array
    {
        $taxes = [];

        foreach ($tax_data as $tax) {
            $rate = (float) $tax['tax_rate'];
            $charged = ($amount * $rate) / 100;

            $taxes[] = [
                'tax_name' => $tax['name'],
                'tax_rate' => $rate,
                'tax_amount' => round($charged, 2),
            ];

            if ($total_tax_amount !== null) {
                $total_tax_amount += $charged;
            }
        }

        return $taxes;
    }
}
