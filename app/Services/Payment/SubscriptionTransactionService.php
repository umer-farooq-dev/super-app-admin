<?php

namespace App\Services\Payment;

use App\Models\SubscriptionTransaction;
use Illuminate\Http\Request;
use App\Services\BaseService;
// `Carbon\Carbon`, not `Illuminate\Support\Carbon` as the controller imported. The Laravel one
// is a subclass and every call used here (now/today/startOfWeek/endOfWeek/format) is inherited
// unchanged; this file already had this import.
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;

class SubscriptionTransactionService extends BaseService
{
    public function countForStore(mixed $storeId): int
    {
        return SubscriptionTransaction::where('store_id', $storeId)->count();
    }

    public function getStoreList(array $filters = [], array $paginate = []): LengthAwarePaginator
    {
        $terms = array_filter(explode(' ', $filters['search'] ?? ''));

        return SubscriptionTransaction::where('store_id', $filters['store_id'] ?? null)
            ->latest()
            ->with(['store:id,name', 'store.translations', 'package:id,package_name', 'package.translations'])
            ->when($terms !== [], fn ($query) => $query->where(function ($outer) use ($terms) {
                foreach ($terms as $term) {
                    $outer->where('id', 'like', "%{$term}%");
                }
                $outer->orWhereHas('store', function ($inner) use ($terms) {
                    foreach ($terms as $term) {
                        $inner->where('name', 'like', "%{$term}%");
                    }
                });
            }))
            ->when(isset($filters['from'], $filters['to']), fn ($query) => $query
                ->whereBetween('created_at', [$filters['from'].' 00:00:00', $filters['to'].' 23:59:29']))
            ->paginate($this->pageSize($paginate), ['*'], 'page', $this->pageNumber($paginate));
    }

    /**
     * The panel's subscription transaction list, which is NOT `getStoreList()` above.
     *
     * `getStoreList()` serves the vendor API: it eager-loads the store and package with their
     * translations, searches the id OR the store name, and takes a plain from/to range. The panel
     * needs the named ranges (`this_year`, `this_month`, `this_week`, `custom`) and the `plan_type`
     * filter, and searches the id only.
     */
    public function getStorePanelList(array $filters = [], array $paginate = []): LengthAwarePaginator
    {
        return $this->storePanelQuery($filters)
            ->latest()
            ->paginate($this->pageSize($paginate), ['*'], 'page', $this->pageNumber($paginate));
    }

    /**
     * The same rows for the spreadsheet.
     *
     * `with(['store'])` is a fix, not a copy: `file-exports/subscription_transactions.blade.php`
     * reads `$transaction?->store?->name`, and the old export never loaded that relation. Outside
     * production that is a 500 from the lazy-loading guard; in production it is one query per row.
     */
    public function getStorePanelExportList(array $filters = []): Collection
    {
        return $this->storePanelQuery($filters)
            ->with(['store'])
            ->latest()
            ->get();
    }

    /** The invoice PDF needs the buyer and the package it bought. */
    public function findForInvoice(mixed $transactionId): mixed
    {
        return SubscriptionTransaction::with(['store.vendor', 'package:id,package_name,price'])->find($transactionId);
    }

    /**
     * The filter the list and the export share — previously copied verbatim between them.
     *
     * Not `array_filter()`ed and the `when` takes the raw value: `array_filter` without a callback
     * drops the string "0", and "0" is falsy, which is how the old code behaved.
     */
    private function storePanelQuery(array $filters = []): mixed
    {
        $terms = explode(' ', (string) ($filters['search'] ?? ''));
        $filter = $filters['filter'] ?? null;
        $planType = $filters['plan_type'] ?? null;

        return SubscriptionTransaction::where('store_id', $filters['store_id'] ?? null)
            ->when($filters['search'] ?? null, fn ($query) => $query->where(function ($group) use ($terms) {
                foreach ($terms as $term) {
                    $group->where('id', 'like', "%{$term}%");
                }
            }))
            ->when($filter === 'this_year', fn ($query) => $query->whereYear('created_at', Carbon::now()->year))
            ->when($filter === 'this_month', fn ($query) => $query->whereMonth('created_at', Carbon::now()->month))
            ->when($filter === 'this_week', fn ($query) => $query
                ->whereBetween('created_at', [Carbon::now()->startOfWeek(), Carbon::now()->endOfWeek()]))
            ->when($filter === 'custom', fn ($query) => $query->whereBetween('created_at', [
                $filters['from'].' 00:00:00',
                $filters['to'].' 23:59:59',
            ]))
            ->when(in_array($planType, ['renew', 'new_plan', 'first_purchased', 'free_trial'], true),
                fn ($query) => $query->where('plan_type', $planType));
    }

    public function query(): mixed
    {
        return SubscriptionTransaction::query();
    }


    // ================================================================= the admin panel
    //
    // The transaction screens of `Admin\Subscription\SubscriptionController` (doc section 73).
    //
    // The filter chain below existed **four times** in that controller: the package transaction
    // screen, its export, one store's transaction screen, and that export. All four were the same
    // code. They differ only in which column scopes the rows (`package_id` or `store_id`), which
    // relations are eager-loaded, and whether the search reaches the store's name.

    /**
     * The filter chain all four copies shared.
     *
     * `filter` picks the window; `custom` reads `start_date`/`end_date`, which default to **today**
     * when absent, so `filter=custom` with no dates returns only today's rows rather than
     * everything. `plan_type` is applied only when it is one of the four known values, so an
     * unknown one lists everything instead of nothing.
     *
     * The search guard is `$search` itself, not the exploded words -- `'0'` is falsy in PHP, so a
     * search for a literal zero skips the filter. Preserved.
     */
    private function adminFiltered($query, Request $request, bool $searchStoreName)
    {
        $search = $request['search'];
        $key = explode(' ', $search ?? '');
        $filter = $request['filter'];
        $planType = $request['plan_type'];
        $from = $request['start_date'] ?? Carbon::now()->format('Y-m-d');
        $to = $request['end_date'] ?? Carbon::now()->format('Y-m-d');

        return $query
            ->when($search, function ($query) use ($key, $searchStoreName) {
                $query->where(function ($q) use ($key, $searchStoreName) {
                    foreach ($key as $value) {
                        $q->Where('id', 'like', "%{$value}%");
                    }

                    if ($searchStoreName) {
                        $q->orWhereHas('store', function ($q) use ($key) {
                            foreach ($key as $value) {
                                $q->where('name', 'like', "%{$value}%");
                            }
                        });
                    }
                });
            })
            ->when($filter == 'this_year', fn ($q) => $q->whereYear('created_at', Carbon::now()->year))
            ->when($filter == 'this_month', fn ($q) => $q->whereMonth('created_at', Carbon::now()->month))
            ->when($filter == 'this_week', fn ($q) => $q->whereBetween('created_at', [Carbon::now()->startOfWeek(), Carbon::now()->endOfWeek()]))
            ->when($filter == 'custom', fn ($q) => $q->whereBetween('created_at', [$from.' 00:00:00', $to.' 23:59:59']))
            ->when(in_array($planType, ['renew', 'new_plan', 'first_purchased', 'free_trial']), fn ($q) => $q->where('plan_type', $planType));
    }

    /**
     * One package's transactions. The search also reaches the store's name here, because the screen
     * lists many stores.
     */
    public function adminPackageQuery(mixed $packageId, Request $request)
    {
        return $this->adminFiltered(
            SubscriptionTransaction::with(['store.translations', 'subscription'])->where('package_id', $packageId),
            $request,
            searchStoreName: true,
        );
    }

    public function adminPackageList(mixed $packageId, Request $request)
    {
        return $this->adminPackageQuery($packageId, $request)->latest()->paginate(config('default_pagination'));
    }

    public function adminPackageExportRows(mixed $packageId, Request $request)
    {
        return $this->adminPackageQuery($packageId, $request)->latest()->get();
    }

    /**
     * One store's transactions. The search is id-only -- every row is the same store, so matching
     * its name would match all of them.
     *
     * **Not** `getStoreList()` or `getStorePanelList()`: those are the store's own screens, with
     * their own relations and no admin filter chain.
     */
    public function adminStoreQuery(mixed $storeId, Request $request)
    {
        return $this->adminFiltered(
            SubscriptionTransaction::with(['subscription', 'package:id,package_name'])->where('store_id', $storeId),
            $request,
            searchStoreName: false,
        );
    }

    public function adminStoreList(mixed $storeId, Request $request)
    {
        return $this->adminStoreQuery($storeId, $request)->latest()->paginate(config('default_pagination'));
    }

    /**
     * The same rows for the export, which loads the store rather than the package -- the sheet
     * prints the store's name in its header.
     */
    public function adminStoreExportRows(mixed $storeId, Request $request)
    {
        return $this->adminFiltered(
            SubscriptionTransaction::with(['store.translations', 'subscription'])->where('store_id', $storeId),
            $request,
            searchStoreName: false,
        )->latest()->get();
    }

    /**
     * Paid total and the last payment date for one store, shown above its transaction list.
     */
    public function adminStoreSummary(mixed $storeId, Request $request): array
    {
        $query = $this->adminStoreQuery($storeId, $request);

        return [
            'paid_total' => (clone $query)->sum('paid_amount'),
            'last_paid_at' => (clone $query)->max('created_at'),
        ];
    }

    public function adminFindForInvoice(mixed $id): ?SubscriptionTransaction
    {
        return SubscriptionTransaction::with(['store.vendor', 'package:id,package_name,price'])->find($id);
    }

    /** The invoice download answers a 404 for an unknown id. */
    public function findForInvoiceOrFail(mixed $id): SubscriptionTransaction
    {
        return SubscriptionTransaction::with(['store.vendor', 'package:id,package_name,price'])->findOrFail($id);
    }
}
