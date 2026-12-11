<?php

namespace App\Services\Order;

use App\Models\Expense;
use App\Services\BaseService;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;

class ExpenseService extends BaseService
{
    public function create(array $data): bool
    {
        $expense = new Expense;
        $expense->amount = $data['amount'] ?? null;
        $expense->type = $data['type'] ?? null;
        $expense->order_id = $data['order_id'] ?? null;
        $expense->created_by = $data['created_by'] ?? null;
        $expense->store_id = $data['store_id'] ?? null;
        $expense->delivery_man_id = $data['delivery_man_id'] ?? null;
        $expense->user_id = $data['user_id'] ?? null;
        $expense->description = $data['description'] ?? '';
        $expense->ride_id = $data['ride_id'] ?? null;
        $expense->created_at = now();
        $expense->updated_at = now();

        return $expense->save();
    }

    public function getStoreList(array $filters = [], array $paginate = []): LengthAwarePaginator
    {
        $terms = array_filter(explode(' ', $filters['search'] ?? ''));

        return Expense::with(['order:id,user_id,is_guest,delivery_address', 'order.customer:id,f_name,l_name', 'trip.customer:id,f_name,l_name', 'serviceBooking.customer:id,f_name,l_name'])
            ->where('created_by', 'vendor')
            ->notRefunded()
            ->whereIn('store_id', (array) ($filters['store_id'] ?? []))
            ->where('amount', '>', 0)
            ->when(isset($filters['from'], $filters['to']), fn ($query) => $query
                ->whereBetween('created_at', [$filters['from'].' 00:00:00', $filters['to'].' 23:59:29']))
            ->when($terms !== [], fn ($query) => $query->where(function ($inner) use ($terms) {
                foreach ($terms as $term) {
                    $inner->orWhere('order_id', 'like', "%{$term}%");
                }
            }))
            ->orderBy('created_at', 'desc')
            ->paginate($this->pageSize($paginate), ['*'], 'page', $this->pageNumber($paginate));
    }

    public function queryWithoutAddon(): mixed
    {
        return Expense::withoutAddon();
    }

    /**
     * The panel's expense report, which is NOT `getStoreList()` above.
     *
     * `getStoreList()` serves the vendor API: it eager-loads a narrow column set, filters by a
     * plain `from`/`to` range and searches `order_id` only. The panel offers named date ranges via
     * `applyDateFilter` and searches across the expense type, the order id and the customer's name
     * and phone on three different relations. Widening the API method to cover both would change
     * what the app receives, so the panel gets its own query (the same call made in the vendor tax
     * report slice).
     */
    public function getStorePanelList(array $filters = [], array $paginate = []): LengthAwarePaginator
    {
        return $this->storePanelQuery($filters)
            ->with(['order.customer', 'trip.customer', 'serviceBooking.customer'])
            ->orderBy('created_at', 'desc')
            ->paginate($this->pageSize($paginate), ['*'], 'page', $this->pageNumber($paginate))
            ->withQueryString();
    }

    /** The export's eager loads differ from the list's — the spreadsheet needs fewer relations. */
    public function getStorePanelExportList(array $filters = []): Collection
    {
        return $this->storePanelQuery($filters)
            ->with(['order', 'trip.customer', 'serviceBooking.customer'])
            ->orderBy('created_at', 'desc')
            ->get();
    }

    /** Totals per expense type, for the cards above the table. */
    public function storePanelTypeSummary(array $filters = []): mixed
    {
        return $this->storePanelQuery($filters)
            ->toBase()
            ->reorder()
            ->selectRaw('type, COUNT(*) as entries, SUM(amount) as amount')
            ->groupBy('type')
            ->orderByDesc('amount')
            ->get();
    }

    /**
     * The one filter the report, its summary and its export all share. It used to be copied
     * verbatim between the list action and the export action — about fifty lines each — so the
     * two could silently disagree.
     */
    private function storePanelQuery(array $filters = []): mixed
    {
        // Split, but NOT array_filter()ed: without a callback that drops the string "0", so the
        // search "abc 0" would quietly lose a term. The `when` condition is the raw value for the
        // same reason — "0" is falsy in PHP, and the old code skipped the search entirely for it.
        $terms = explode(' ', (string) ($filters['search'] ?? ''));

        return Expense::notRefunded()
            ->where('created_by', 'vendor')
            ->whereIn('store_id', (array) ($filters['store_id'] ?? []))
            ->where('amount', '>', 0)
            ->applyDateFilter($filters['filter'] ?? null, $filters['from'] ?? null, $filters['to'] ?? null)
            ->when($filters['search'] ?? null, fn ($query) => $query->where(function ($group) use ($terms) {
                foreach ($terms as $term) {
                    $group->orWhere(fn ($sub) => $this->searchOneTerm($sub, $term));
                }
            }));
    }

    private function searchOneTerm(mixed $query, string $term): mixed
    {
        $byPerson = fn ($person) => $person->where('f_name', 'like', "%{$term}%")
            ->orWhere('l_name', 'like', "%{$term}%")
            ->orWhere('phone', 'like', "%{$term}%");

        $query->where('type', 'like', "%{$term}%")
            ->orWhere('order_id', 'like', "%{$term}%")
            ->orWhereHas('order.customer', $byPerson)
            ->orWhereHas('order', fn ($order) => $order
                ->where('delivery_address->contact_person_name', 'like', "%{$term}%")
                ->orWhere('delivery_address->contact_person_phone', 'like', "%{$term}%"))
            ->orWhereHas('user', $byPerson);

        // A guest booking a rental keeps its contact details on the trip, not on a user row.
        if (addon_published_status('Rental')) {
            $query->orWhereHas('trip.customer', $byPerson)
                ->orWhereHas('trip', fn ($trip) => $trip
                    ->where('user_info->contact_person_name', 'like', "%{$term}%")
                    ->orWhere('user_info->contact_person_phone', 'like', "%{$term}%"));
        }

        if (addon_published_status('Service')) {
            $query->orWhereHas('serviceBooking.customer', $byPerson)
                ->orWhereHas('serviceBooking', fn ($booking) => $booking
                    ->where('user_info->contact_person_name', 'like', "%{$term}%")
                    ->orWhere('user_info->contact_person_phone', 'like', "%{$term}%")
                    ->orWhere('user_info->contact_person_number', 'like', "%{$term}%"));
        }

        return $query;
    }
}
