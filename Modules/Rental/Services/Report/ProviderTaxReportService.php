<?php

namespace Modules\Rental\Services\Report;

use App\CentralLogics\Helpers;
use App\Models\Store;
// `Carbon\Carbon` to match what the core report's `dateRange()` returns -- see §76.
use App\Services\Report\AdminTaxReportService;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Support\Facades\DB;
use Modules\Rental\Entities\Trips;

/**
 * The provider-wise tax report for rental trips: the admin's (doc section 78) and, since doc
 * section 85, the provider's own.
 *
 * Admin: two screens, every provider with its trip count, fare total and tax total, and one
 * provider's trips with their tax lines. Provider: its own trips only, under `own*` below.
 * Each has an export.
 *
 * **Taxable here means `completed`, `refund_requested` or `refund_request_canceled`** -- a trip
 * whose refund was asked for still had its tax collected, so it stays in the figures. The Service
 * module's twin counts `completed` only (§78).
 */
class ProviderTaxReportService
{
    private const TAXABLE_STATUSES = ['completed', 'refund_requested', 'refund_request_canceled'];

    public function __construct(
        protected AdminTaxReportService $coreTaxReport,
    ) {}

    /**
     * The window, plus the raw `m/d/Y - m/d/Y` string the screen echoes back into its date picker.
     *
     * The core report's `dateRange()` with a null range type is exactly this report's logic --
     * `$dates` or the last seven days -- so it is reused rather than copied a fourth time. The
     * `this_fiscal_year` branch it also carries is unreachable from here because these screens have
     * no such control.
     *
     * @return array{0: Carbon, 1: Carbon, 2: string}
     */
    public function dateRange(?string $dates): array
    {
        [$startDate, $endDate] = $this->coreTaxReport->dateRange(null, $dates);

        return [
            $startDate,
            $endDate,
            $dates ?? now()->subDays(6)->format('m/d/Y').' - '.now()->format('m/d/Y'),
        ];
    }

    /**
     * The provider the report is filtered to. `all` -- or anything non-numeric -- means every
     * provider; a numeric id that is not there is a 404, which is what a stale filter has always
     * answered.
     */
    public function findProvider($id): ?Store
    {
        return is_numeric($id) ? Store::findOrFail($id) : null;
    }

    /**
     * The same lookup for the detail screens, which print only these three columns.
     */
    public function findProviderBasic($id): ?Store
    {
        return is_numeric($id) ? Store::select('id', 'name', 'phone')->findOrFail($id) : null;
    }

    /**
     * The grand totals and the per-provider query behind the list screen.
     *
     * Two queries rather than one: the totals are over the trips, the rows are over the stores
     * joined to them, so a store with no taxable trip in the window is absent from the rows and
     * contributes nothing to the totals either.
     *
     * The search matches the **store's** name, reached through a correlated `whereExists` on the
     * totals side and a plain `where` on the rows side -- the same term, two shapes, as written.
     *
     * @return array{result: mixed, storeQuery: mixed}
     */
    public function providerWiseTaxData($store, $startDate, $endDate, array $search): array
    {
        $query = DB::table('trips')
            ->selectRaw('COUNT(*) as total_orders,
                        SUM(trip_amount) as total_order_amount,
                        SUM(tax_amount) as total_tax')
            ->whereIn('trip_status', self::TAXABLE_STATUSES);

        if (isset($store)) {
            $query->where('provider_id', $store->id);
        }

        if (isset($startDate) && isset($endDate)) {
            $query->whereBetween('created_at', [$startDate, $endDate]);
        }

        // `isset($search)`, not `!empty($search)`: `$search` is always an array here, so this arm
        // always applies -- and for an empty search box it becomes `LIKE '%%'`, which matches every
        // store. Same rows either way, so it is left as written. The Service twin uses
        // `!empty()` over a filtered array and skips the arm instead.
        if (isset($search)) {
            $query->whereExists(function ($subQuery) use ($search) {
                $subQuery->select(DB::raw(1))
                    ->from('stores')
                    ->whereRaw('stores.id = trips.provider_id')
                    ->where(function ($q) use ($search) {
                        foreach ($search as $value) {
                            $q->orWhere('stores.name', 'like', "%{$value}%");
                        }
                    });
            });
        }

        $storeQuery = DB::table('stores as stores')
            ->selectRaw(' stores.id as store_id,
                            stores.name as store_name,
                            stores.phone as store_phone,
                            COUNT(DISTINCT trips.id) as total_orders,
                            SUM(trips.trip_amount) as total_order_amount,
                            SUM(trips.tax_amount) as total_tax_amount')
            ->join('trips as trips', function ($join) use ($startDate, $endDate) {
                $join->on('trips.provider_id', '=', 'stores.id')
                    ->whereIn('trips.trip_status', self::TAXABLE_STATUSES);

                if ($startDate && $endDate) {
                    $join->whereBetween('trips.created_at', [$startDate, $endDate]);
                }
            })
            ->when(isset($store), fn ($query) => $query->where('stores.id', $store->id))
            ->when(! empty($search), function ($query) use ($search) {
                $query->where(function ($q) use ($search) {
                    foreach ($search as $searchTerm) {
                        $q->orWhere('stores.name', 'like', "%{$searchTerm}%");
                    }
                });
            })->groupBy('stores.id');

        return [
            'result' => $query->first(),
            'storeQuery' => $storeQuery,
        ];
    }

    /**
     * Attach each provider's tax breakdown by tax name.
     *
     * One grouped query for the whole page rather than one per provider; `$storeIds` is why the
     * caller has to page first and ask for the breakdown second.
     *
     * The screen and the export differ only in how they map: a paginator needs its collection
     * replaced in place, a cursor is mapped straight through. `$export` picks between them.
     */
    public function attachTaxBreakdown($startDate, $endDate, array $storeIds, $storeQuery, bool $export = false)
    {
        $taxGrouped = [];

        $taxQuery = DB::table('order_taxes as order_taxes')
            ->selectRaw('trips.provider_id, order_taxes.tax_name, SUM(order_taxes.tax_amount) as total_tax_amount')
            ->join('trips', 'order_taxes.order_id', '=', 'trips.id')
            ->where('order_taxes.order_type', Trips::class)
            ->whereIn('trips.trip_status', self::TAXABLE_STATUSES)
            ->when($startDate && $endDate, function ($query) use ($startDate, $endDate) {
                $query->whereBetween('trips.created_at', [$startDate, $endDate]);
            })
            ->whereIn('trips.provider_id', $storeIds)
            ->groupBy('trips.provider_id', 'order_taxes.tax_name')
            ->get();

        foreach ($taxQuery as $tax) {
            $taxGrouped[$tax->provider_id][] = [
                'tax_name' => $tax->tax_name,
                'total_tax_amount' => (float) $tax->total_tax_amount,
            ];
        }

        $shape = fn ($store) => (object) [
            'store_id' => $store->store_id,
            'store_name' => $store->store_name,
            'store_phone' => $store->store_phone,
            'total_orders' => (int) $store->total_orders,
            'store_total_tax_amount' => $store->total_tax_amount,
            'total_order_amount' => (float) $store->total_order_amount,
            'tax_data' => $taxGrouped[$store->store_id] ?? [],
        ];

        if ($export) {
            return $storeQuery->map($shape);
        }

        return $storeQuery->setCollection($storeQuery->getCollection()->map($shape));
    }

    /**
     * One provider's totals and its trips, with the tax lines the detail table prints.
     *
     * The tax lines are only eager-loaded when the TaxModule addon is published -- without it the
     * relation has nothing to show and the join is wasted.
     *
     * @return array{summary: mixed, orders: mixed}
     */
    public function providerTaxData($storeId, $startDate, $endDate): array
    {
        $summary = DB::table('trips')
            ->where('provider_id', $storeId)
            ->whereIn('trip_status', self::TAXABLE_STATUSES)
            ->when($startDate && $endDate, fn ($q) => $q->whereBetween('created_at', [$startDate, $endDate]))
            ->selectRaw('COUNT(*) as total_orders, SUM(trip_amount) as total_order_amount, SUM(tax_amount) as total_tax')
            ->first();

        $orders = Trips::when(addon_published_status('TaxModule'), fn ($q) => $q->with([
            'orderTaxes' => function (MorphMany $query) {
                $query->where('order_type', Trips::class)
                    ->select('id', 'order_id', 'tax_name', 'tax_amount', 'tax_on', 'tax_type', 'taxable_type');
            },
        ]))
            ->where('provider_id', $storeId)
            ->whereIn('trip_status', self::TAXABLE_STATUSES)
            ->when($startDate && $endDate, fn ($q) => $q->whereBetween('created_at', [$startDate, $endDate]))
            ->select(['id', 'trip_amount', 'tax_amount', 'extra_time_tax', 'trip_type', 'created_at'])
            ->latest('created_at');

        return ['summary' => $summary, 'orders' => $orders];
    }

    // ================================================================= the provider's own report
    //
    // The provider panel's tax screen (doc section 85). The store is read here, from the panel's
    // session, so the screen cannot be pointed at another provider's trips.

    /**
     * Everything `rental::provider.report.tax-report.vendor-tax-detail-report` prints.
     *
     * @return array<string, mixed>
     */
    public function ownScreen(?string $dates, ?string $search): array
    {
        [$startDate, $endDate, $dateRange] = $this->dateRange($dates);
        $store = Helpers::get_store_data();
        $data = $this->vendorTaxData($store->id, $startDate, $endDate, $this->searchWords($search));

        return [
            'store' => $store,
            'startDate' => $startDate,
            'endDate' => $endDate,
            'dateRange' => $dateRange,
            'totalOrders' => $data['summary']->total_orders,
            'totalOrderAmount' => $data['summary']->total_order_amount,
            'totalTax' => $data['summary']->total_tax,
            'taxSummary' => $data['taxSummary'],
            'orders' => $data['orders']->paginate(config('default_pagination'))->withQueryString(),
        ];
    }

    /**
     * The sheet: the same rows as a cursor, the window formatted for the header, and the store for
     * the filename.
     *
     * @return array{store: Store, data: array<string, mixed>}
     */
    public function ownExport(?string $dates, ?string $search): array
    {
        [$startDate, $endDate] = $this->dateRange($dates);
        $store = Helpers::get_store_data();
        $data = $this->vendorTaxData($store->id, $startDate, $endDate, $this->searchWords($search), export: true);

        return [
            'store' => $store,
            'data' => [
                'orders' => $data['orders']->cursor(),
                'search' => $search,
                'from' => Carbon::parse($startDate)->format('Y-m-d'),
                'to' => Carbon::parse($endDate)->format('Y-m-d'),
                'summary' => $data['summary'],
            ],
        ];
    }

    /**
     * One provider's own totals, trips and per-tax-name breakdown.
     *
     * **NOT `providerTaxData()`** above, which is the admin's detail screen: that one has no
     * search, selects four columns rather than six (this table also prints the trip and payment
     * status) and never builds the breakdown. Kept apart on purpose (rule D15).
     *
     * The search is the box's words matched against the trip id. Note that `count($search)` is
     * **always** at least 1 -- `explode()` never returns an empty array -- so the clause is always
     * applied and an empty box becomes `LIKE '%%'`, which matches everything. Same rows, as
     * written.
     *
     * The breakdown is skipped for an export, because the sheet does not print it; that is also
     * why `taxSummary` falls back to `[]`.
     *
     * @return array{summary: mixed, orders: mixed, taxSummary: mixed}
     */
    public function vendorTaxData($storeId, $startDate, $endDate, array $search, bool $export = false): array
    {
        $summary = DB::table('trips')
            ->when(is_array($storeId),
                fn ($query) => $query->whereIn('provider_id', $storeId),
                fn ($query) => $query->where('provider_id', $storeId))
            ->whereIn('trip_status', self::TAXABLE_STATUSES)
            ->when($startDate && $endDate, fn ($q) => self::completedBetween($q, $startDate, $endDate))
            ->when(count($search), fn ($q) => $this->matchTripId($q, $search, 'id'))
            ->selectRaw('COUNT(*) as total_orders, SUM(trip_amount) as total_order_amount, SUM(tax_amount) as total_tax, SUM(extra_time_tax) as extra_time_tax')
            ->first();

        $orders = Trips::when(addon_published_status('TaxModule'), fn ($q) => $q->with([
            'orderTaxes' => function (MorphMany $query) {
                $query->where('order_type', Trips::class)
                    ->select('id', 'order_id', 'tax_name', 'tax_amount', 'tax_on', 'tax_type', 'taxable_type');
            },
        ]))
            ->when(is_array($storeId),
                fn ($query) => $query->whereIn('provider_id', $storeId),
                fn ($query) => $query->where('provider_id', $storeId))
            ->when(count($search), fn ($q) => $this->matchTripId($q, $search, 'id'))
            ->whereIn('trip_status', self::TAXABLE_STATUSES)
            ->when($startDate && $endDate, fn ($q) => self::completedBetween($q, $startDate, $endDate))
            ->select(['id', 'trip_amount', 'tax_amount', 'extra_time_tax', 'trip_type', 'created_at', 'trip_status', 'payment_status'])
            ->latest('created_at');

        $taxSummary = [];
        if (! $export) {
            // `$orders->pluck('id')` runs the row query a second time. Left as it was: narrowing
            // the breakdown to the rows on screen is what makes the figures agree with the table.
            $taxSummary = DB::table('order_taxes')
                ->select('tax_name', DB::raw('SUM(tax_amount) as total_tax'))
                ->where('order_type', Trips::class)
                ->when(count($search), fn ($q) => $this->matchTripId($q, $search, 'order_id'))
                ->when(is_array($storeId),
                    fn ($query) => $query->whereIn('store_id', $storeId),
                    fn ($query) => $query->where('store_id', $storeId))
                // The trip ids already carry the period.
                ->whereIn('order_id', $orders->pluck('id')->toArray())
                ->groupBy('tax_name')
                ->get();

            $extraTimeTax = round((float) $summary->extra_time_tax, 2);
            if ($extraTimeTax > 0) {
                $taxSummary->push((object) ['tax_name' => translate('Extra time tax'), 'total_tax' => $extraTimeTax]);
            }

            $unlisted = round((float) $summary->total_tax - (float) $taxSummary->sum('total_tax'), 2);
            if ($unlisted > 0.01) {
                $taxSummary->push((object) ['tax_name' => translate('Other tax'), 'total_tax' => $unlisted]);
            }
        }

        return ['summary' => $summary, 'orders' => $orders, 'taxSummary' => $taxSummary];
    }

    /**
     * The provider's VAT report dates a trip by its completion -- its transaction -- as the earning
     * report does, so both show the same tax for the same period (QA vendor panel row 34). The
     * admin's provider-wise screens above still date by booking.
     */
    public static function completedBetween(mixed $query, mixed $startDate, mixed $endDate): mixed
    {
        return $query->whereExists(fn ($transaction) => $transaction->select(DB::raw(1))
            ->from('trip_transactions')
            ->whereColumn('trip_transactions.trip_id', 'trips.id')
            ->whereBetween('trip_transactions.created_at', [$startDate, $endDate]));
    }

    /** The search box's words, which the three `own*` queries match against a trip id. */
    private function searchWords(?string $search): array
    {
        return explode(' ', $search ?? '');
    }

    private function matchTripId($query, array $search, string $column)
    {
        return $query->where(function ($q) use ($search, $column) {
            foreach ($search as $value) {
                $q->orWhere($column, 'like', "%{$value}%");
            }
        });
    }
}
