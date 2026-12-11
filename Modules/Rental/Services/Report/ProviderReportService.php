<?php

namespace Modules\Rental\Services\Report;

use App\CentralLogics\Helpers;
use App\Models\User;
use App\Models\Zone;
use App\Services\BaseService;
use App\Services\Vendor\VendorEarningReportService;
use Illuminate\Http\Request;
use Modules\Rental\Entities\Trips;
use App\Traits\Report\ReportGeneratorTrait;
use Modules\Rental\Traits\RentalReportGeneratorTrait;

class ProviderReportService extends BaseService
{
    use ReportGeneratorTrait, RentalReportGeneratorTrait;

    public function earningReport(array $filters = [], array $paginate = []): array
    {
        $providerId = $filters['provider_id'] ?? null;
        $filter = $filters['filter'] ?? 'all_time';
        $from = $filters['from'] ?? null;
        $to = $filters['to'] ?? null;
        $moduleId = $filters['module_id'] ?? 'all';
        $search = $filters['search'] ?? null;
        $type = $this->rental_provider_transaction_type($filters['type'] ?? null);
        $limit = $this->pageSize($paginate);
        $offset = $this->pageNumber($paginate);

        $earning = $type === 'order'
            ? $this->getRentalProviderEarningTransactions($search, $providerId, $filter, $from, $to, false, $limit, $offset, $moduleId)
            : null;
        $expense = $type === 'expense'
            ? $this->getRentalProviderExpenseTransactions($search, $providerId, $filter, $from, $to, false, $limit, $offset, $moduleId)
            : null;
        $subscription = $type === 'subscription'
            ? $this->getRentalProviderSubscriptionTransactions($search, $providerId, $filter, $from, $to, false, $limit, $offset, $moduleId)
            : null;

        return [
            'summary' => $this->buildRentalProviderSummary($providerId, $filter, $from, $to, $moduleId),
            'earning_breakdown' => $this->buildRentalProviderEarningBreakdown($providerId, $filter, $from, $to, $moduleId),
            'expense_breakdown' => $this->buildRentalProviderExpenseBreakdown($providerId, $filter, $from, $to, $moduleId),
            'trend' => $this->getRentalProviderTrendData($providerId, $filter, $from, $to, $moduleId),
            'recent_transactions' => [
                'active_type' => $type === 'order' ? 'earning' : $type,
                'earning' => $earning ? $this->rental_provider_format_paginated_transactions($earning, $limit, $offset) : null,
                'expense' => $expense ? $this->rental_provider_format_paginated_transactions($expense, $limit, $offset) : null,
                'subscription' => $subscription ? $this->rental_provider_format_paginated_transactions($subscription, $limit, $offset) : null,
            ],
            'total_size' => match ($type) {
                'order' => $earning?->total() ?? 0,
                'expense' => $expense?->total() ?? 0,
                'subscription' => $subscription?->total() ?? 0,
                default => 0,
            },
            'limit' => $limit,
            'offset' => $offset,
        ];
    }

    // ================================================================= the trip report
    //
    // The provider panel's trip report and its sheet (doc section 91). The screen built the same
    // ~40-line filter chain **three** times -- once for the page, once for a full fetch it only
    // counted, once for the export -- so there is one chain here and three callers.

    /**
     * The filters both surfaces read, resolved once.
     *
     * Three things are preserved exactly as they were found:
     *
     *  - a cold session is primed with the **1st to the 30th** of the current month. `date('Y-m-30')`
     *    is the 30th whatever the month, so in February the window ends on the 2nd of March and in
     *    a 31-day month it ends a day early. Changing it moves the default report;
     *  - `zone_id` falls back to `auth('admin')->zone_id`, on a screen only a **vendor** can open,
     *    so the fallback is always null and the default is `all`;
     *  - a `zone_id` or `customer_id` that is numeric but gone is a **404** (`findOrFail`), which
     *    is what a stale filter has always answered.
     *
     * `$applySearch` is the one place the two surfaces genuinely differ: the screen skips an empty
     * search box, the sheet applies it as `LIKE '%%'`.
     *
     * @return array<string, mixed>
     */
    public function tripReportContext(Request $request, bool $applySearch): array
    {
        if (session()->has('from_date') == false) {
            session()->put('from_date', date('Y-m-01'));
            session()->put('to_date', date('Y-m-30'));
        }

        $zoneId = $request->query('zone_id', auth('admin')?->user()?->zone_id ?: 'all');
        $customerId = $request->query('customer_id', 'all');
        $provider = Helpers::get_store_data();

        return [
            'from' => session('from_date'),
            'to' => session('to_date'),
            'filter' => $request->query('filter', 'all_time'),
            'zone_id' => $zoneId,
            'zone' => is_numeric($zoneId) ? Zone::findOrFail($zoneId) : null,
            'customer_id' => $customerId,
            'customer' => is_numeric($customerId) ? User::findOrFail($customerId) : null,
            'provider' => $provider,
            'provider_ids' => $provider
                ? [$provider->id]
                : app(VendorEarningReportService::class)->providerIds(moduleType: 'rental', picked: $request->query('store_id')),
            'module_id' => $request['module_id'],
            'driven_by' => $request['driven_by'],
            'search' => $request['search'] ?? null,
            'search_words' => explode(' ', $request['search'] ?? ''),
            'apply_search' => $applySearch,
        ];
    }

    /**
     * The one filter chain.
     *
     * `provider` is **not** eager-loaded: every row is filtered to the authenticated store, which
     * is already hydrated, and loading it again re-ran that Store's translate and storage global
     * scopes. `shareTripProvider()` hands each row that instance instead.
     *
     * The window is matched on `schedule_at`, not `created_at`, and only `filter=custom` uses the
     * session's range.
     */
    private function tripReportQuery(array $ctx, array $relations = [])
    {
        return Trips::with($relations)
            ->when($ctx['module_id'], fn ($query) => $query->module($ctx['module_id']))
            ->when($ctx['zone'], fn ($query) => $query->where('zone_id', $ctx['zone']->id))
            ->whereIn('provider_id', $ctx['provider_ids'])
            ->when($ctx['customer'], fn ($query) => $query->where('user_id', $ctx['customer']->id))
            ->when(in_array($ctx['driven_by'], ['driver', 'self'], true),
                fn ($query) => $query->where('driven_by', $ctx['driven_by']))
            ->when($ctx['filter'] == 'custom' && $ctx['from'] && $ctx['to'],
                fn ($query) => $query->whereBetween('schedule_at', [$ctx['from'].' 00:00:00', $ctx['to'].' 23:59:59']))
            ->when($ctx['filter'] == 'this_year', fn ($query) => $query->whereYear('schedule_at', now()->format('Y')))
            ->when($ctx['filter'] == 'this_month', fn ($query) => $query
                ->whereMonth('schedule_at', now()->format('m'))->whereYear('schedule_at', now()->format('Y')))
            ->when($ctx['filter'] == 'previous_year', fn ($query) => $query->whereYear('schedule_at', date('Y') - 1))
            ->when($ctx['filter'] == 'this_week', fn ($query) => $query->whereBetween('schedule_at',
                [now()->startOfWeek()->format('Y-m-d H:i:s'), now()->endOfWeek()->format('Y-m-d H:i:s')]))
            ->when($ctx['apply_search'], fn ($query) => $query->where(function ($group) use ($ctx) {
                foreach ($ctx['search_words'] as $word) {
                    $group->orWhere('id', 'like', "%{$word}%");
                }
            }))
            ->orderBy('schedule_at', 'desc');
    }

    /** The page's rows. */
    public function tripReportPage(array $ctx)
    {
        $trips = $this->tripReportQuery($ctx, ['customer', 'trip_details', 'trip_transaction', 'proDiscount'])
            ->paginate(config('default_pagination'))->withQueryString();

        $this->shareTripProvider($trips, $ctx['provider']);

        return $trips;
    }

    /** The sheet's rows. */
    public function tripReportExportRows(array $ctx)
    {
        $trips = $this->tripReportQuery($ctx, ['customer', 'trip_details', 'trip_transaction', 'proDiscount'])->get();

        $this->shareTripProvider($trips, $ctx['provider']);

        return $trips;
    }

    /**
     * The five status counts the page prints above the table.
     *
     * One aggregate, where the screen used to `get()` **every** matching trip into memory and count
     * the collection five times -- the rows were never shown, only counted (doc section 91).
     *
     * @return array<string, int>
     */
    public function tripReportStatusCounts(array $ctx): array
    {
        $row = $this->tripReportQuery($ctx)->toBase()
            ->selectRaw("
                SUM(trip_status = 'canceled') as canceled,
                SUM(trip_status = 'completed') as completed,
                SUM(trip_status IN ('confirmed', 'pending')) as progress,
                SUM(trip_status = 'payment_failed') as failed,
                SUM(trip_status = 'ongoing') as ongoing
            ")->first();

        return [
            'total_canceled_count' => (int) ($row->canceled ?? 0),
            'total_completed_count' => (int) ($row->completed ?? 0),
            'total_progress_count' => (int) ($row->progress ?? 0),
            'total_failed_count' => (int) ($row->failed ?? 0),
            'total_ongoing_count' => (int) ($row->ongoing ?? 0),
        ];
    }

    /**
     * Hand every trip the Store instance the query was already filtered by.
     *
     * The export view reads `$trip->provider->name`, so simply dropping `provider` from the eager
     * load would turn one duplicate query into one lazy load per row. Attaching the instance keeps
     * the relation populated and costs nothing.
     */
    private function shareTripProvider($trips, $provider): void
    {
        if (! $provider) {
            return;
        }

        foreach ($trips as $trip) {
            $trip->setRelation('provider', $provider);
        }
    }

    /** What the sheet prints in its header. */
    public function tripReportExportHeader(array $ctx): array
    {
        return [
            'search' => $ctx['search'],
            'from' => ($ctx['filter'] == 'custom' && $ctx['from']) ? $ctx['from'] : null,
            'to' => ($ctx['filter'] == 'custom' && $ctx['to']) ? $ctx['to'] : null,
            'zone' => is_numeric($ctx['zone_id']) ? Helpers::get_zones_name($ctx['zone_id']) : null,
            'provider' => is_numeric($ctx['provider']?->id) ? Helpers::get_stores_name($ctx['provider']->id) : null,
            'customer' => is_numeric($ctx['customer_id']) ? Helpers::get_customer_name($ctx['customer_id']) : null,
            'filter' => $ctx['filter'],
        ];
    }
}
