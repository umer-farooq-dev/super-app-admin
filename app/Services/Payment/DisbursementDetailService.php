<?php

namespace App\Services\Payment;

use App\Models\DisbursementDetails;
use App\Services\BaseService;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;
use App\Services\System\BusinessSettingService;

class DisbursementDetailService extends BaseService
{
    public function getList(array $filters = [], array $paginate = []): LengthAwarePaginator
    {
        return $this->ownerList('delivery_man_id', $filters['delivery_man_id'] ?? null, ['delivery_man.storage', 'withdraw_method'], $paginate);
    }
    /** A vendor's payouts: one line per payout for all their stores (multi-store plan, decision #17). */
    public function getStoreList(array $filters = [], array $paginate = []): LengthAwarePaginator
    {
        return $this->ownerList('vendor_id', $filters['vendor_id'] ?? null, ['vendor:id,f_name,l_name,phone,email', 'withdraw_method'], $paginate);
    }
    public function storeStatusTotals(array $filters = []): array
    {
        return $this->getTotals('vendor_id', $filters['vendor_id'] ?? null);
    }
    public function statusTotals(array $filters = []): array
    {
        return $this->getTotals('delivery_man_id', $filters['delivery_man_id'] ?? null);
    }
    public function storeWaitingDays(): int
    {
        return (int) app(BusinessSettingService::class)->value('store_disbursement_waiting_time', false);
    }
    public function normalizeMethodFields(mixed $rows): mixed
    {
        $rows->each(function ($row) {
            if ($row->withdraw_method?->method_fields && ! is_array($row->withdraw_method->method_fields)) {
                $row->withdraw_method->method_fields = json_decode($row->withdraw_method->method_fields, true);
            }
        });

        return $rows;
    }
    /**
     * The panel's payout report, which is NOT `getStoreList()` above.
     *
     * `getStoreList()` serves the vendor API: no filters at all, and it eager-loads the store with
     * its translations and storage because the app renders the store alongside each payout. The
     * panel already knows which store it is looking at, and instead needs the status, method and
     * date filters plus the keyword search. Two different jobs, two queries.
     */
    public function getStorePanelList(array $filters = [], array $paginate = []): LengthAwarePaginator
    {
        return $this->storePanelQuery($filters)
            ->with(['withdraw_method'])
            ->latest()
            ->paginate($this->pageSize($paginate), ['*'], 'page', $this->pageNumber($paginate))
            ->withQueryString();
    }

    /** The export also names the store in the spreadsheet header, so it loads that relation too. */
    public function getStorePanelExportList(array $filters = []): Collection
    {
        return $this->storePanelQuery($filters)
            ->with(['vendor.stores:id,vendor_id,name', 'withdraw_method'])
            ->latest()
            ->get();
    }

    /**
     * Payout count and total per status, keyed by status, for the cards above the table.
     *
     * Deliberately not `storeStatusTotals()`: that one ignores the filters and returns three fixed
     * keys, which is what the API needs. This follows whatever the user has filtered to and carries
     * the per-status payout count the cards show.
     */
    public function storePanelStatusSummary(array $filters = []): mixed
    {
        return $this->storePanelQuery($filters)
            ->toBase()
            ->reorder()
            ->selectRaw('status, COUNT(*) as payouts, SUM(disbursement_amount) as amount')
            ->groupBy('status')
            ->get()
            ->keyBy('status');
    }

    /**
     * The filter the report, its summary and its export all share — previously copied verbatim
     * between the list action and the export action.
     */
    /**
     * The store's payout history on the wallet screen.
     *
     * Separate from `getStorePanelList()`: that one is the *report*, with status, method and date
     * filters and only `withdraw_method` loaded. This screen loads `store.vendor` too and offers
     * nothing but the keyword search.
     */
    public function getStoreHistoryList(array $filters = [], array $paginate = []): LengthAwarePaginator
    {
        return $this->storeHistoryQuery($filters)
            ->paginate($this->pageSize($paginate), ['*'], 'page', $this->pageNumber($paginate));
    }

    public function getStoreHistoryRows(array $filters = []): Collection
    {
        return $this->storeHistoryQuery($filters)->get();
    }

    private function storeHistoryQuery(array $filters = []): mixed
    {
        $terms = isset($filters['search']) ? explode(' ', (string) $filters['search']) : [];

        // Payouts are the vendor's, one for all their stores (multi-store plan, decision #17).
        return DisbursementDetails::with('vendor.stores:id,vendor_id,name,phone', 'withdraw_method')
            ->where('vendor_id', $filters['vendor_id'] ?? null)
            ->when($terms !== [], fn ($query) => $query->where(function ($group) use ($terms) {
                foreach ($terms as $term) {
                    $group->orWhere('disbursement_id', 'like', "%{$term}%")
                        ->orWhere('status', 'like', "%{$term}%");
                }
            }))
            ->latest();
    }

    private function storePanelQuery(array $filters = []): mixed
    {
        // Not array_filter()ed on purpose: that drops the string "0", and the `when` takes the raw
        // value because "0" is falsy in PHP and the old code skipped the search for it.
        $terms = explode(' ', (string) ($filters['search'] ?? ''));
        $methodId = $filters['payment_method_id'] ?? 'all';
        $status = $filters['status'] ?? 'all';

        return DisbursementDetails::where('vendor_id', $filters['vendor_id'] ?? null)
            ->when($methodId !== 'all', fn ($query) => $query->whereHas(
                'withdraw_method',
                fn ($method) => $method->where('withdrawal_method_id', $methodId)
            ))
            ->when($status !== 'all', fn ($query) => $query->where('status', $status))
            ->applyDateFilter($filters['filter'] ?? null, $filters['from'] ?? null, $filters['to'] ?? null)
            ->when($filters['search'] ?? null, fn ($query) => $query->where(function ($group) use ($terms) {
                foreach ($terms as $term) {
                    $group->orWhere('disbursement_id', 'like', "%{$term}%")
                        ->orWhere('status', 'like', "%{$term}%");
                }
            }));
    }

    private function ownerList(string $ownerColumn, mixed $ownerId, array $relations, array $paginate): LengthAwarePaginator
    {
        return DisbursementDetails::with($relations)
            ->where($ownerColumn, $ownerId)
            ->latest()
            ->paginate($this->pageSize($paginate), ['*'], 'page', $this->pageNumber($paginate));
    }
    private function getTotals(string $ownerColumn, mixed $ownerId): array
    {
        $row = DisbursementDetails::where($ownerColumn, $ownerId)
            ->toBase()
            ->selectRaw("
                sum(case when status = 'pending' then disbursement_amount else 0 end) as pending_total,
                sum(case when status = 'completed' then disbursement_amount else 0 end) as completed_total,
                sum(case when status = 'canceled' then disbursement_amount else 0 end) as canceled_total
            ")
            ->first();

        return [
            'pending' => (float) ($row->pending_total ?? 0),
            'completed' => (float) ($row->completed_total ?? 0),
            'canceled' => (float) ($row->canceled_total ?? 0),
        ];
    }

    /**
     * A vendor's disbursement history for the admin store screen and its export.
     *
     * The two built this chain identically and differed only in the tail -- the screen paginates
     * newest-first, the export takes the lot -- so the query stops before the ordering.
     */
    public function adminVendorHistoryQuery(mixed $vendorId, ?string $search, array $key)
    {
        return DisbursementDetails::with(['vendor.stores:id,vendor_id,name,phone', 'withdraw_method'])
            ->where('vendor_id', $vendorId)
            ->when($search, function ($q) use ($key) {
                $q->where(function ($q) use ($key) {
                    foreach ($key as $value) {
                        $q->orWhere('disbursement_id', 'like', "%{$value}%")
                            ->orWhere('status', 'like', "%{$value}%");
                    }
                });
            });
    }

    /**
     * The payouts on one store batch, under the view screen's filters.
     *
     * Searches the vendor and every store the vendor owns, because the screen lists a payout by
     * store name while the row belongs to the vendor. `$store` narrows by that store's **vendor**,
     * not by the store itself -- a payout is per vendor, so filtering by store id would match
     * nothing.
     */
    public function storePayoutQuery(mixed $batchId, ?string $search, array $key, mixed $store, mixed $moduleId, mixed $paymentMethodId)
    {
        return DisbursementDetails::where(['disbursement_id' => $batchId])
            ->when($search, function ($query) use ($key) {
                $query->where(function ($query) use ($key) {
                    $query->whereHas('vendor', function ($q) use ($key) {
                        foreach ($key as $value) {
                            $q->orWhere('f_name', 'like', "%{$value}%")
                                ->orWhere('l_name', 'like', "%{$value}%")
                                ->orWhere('email', 'like', "%{$value}%")
                                ->orWhere('phone', 'like', "%{$value}%");
                        }
                    })->orWhereHas('vendor.stores', function ($q) use ($key) {
                        $q->where(function ($q) use ($key) {
                            foreach ($key as $value) {
                                $q->orWhere('name', 'like', "%{$value}%")
                                    ->orWhere('email', 'like', "%{$value}%")
                                    ->orWhere('phone', 'like', "%{$value}%");
                            }
                        });
                    });
                });
            })
            ->when($store, fn ($query) => $query->where('vendor_id', $store->vendor_id))
            ->when(is_numeric($moduleId), fn ($query) => $query->whereHas('vendor.stores', fn ($q) => $q->where('module_id', $moduleId)))
            ->when(is_numeric($paymentMethodId), function ($query) use ($paymentMethodId) {
                $query->whereHas('withdraw_method', fn ($q) => $q->where('withdrawal_method_id', $paymentMethodId));
            })
            ->latest();
    }

    /**
     * The payouts on one delivery-man batch.
     *
     * **Not** `storePayoutQuery()`: a courier payout points at a delivery man directly, so it
     * searches and filters on that one relation and has no module filter at all.
     *
     * `$with` is the caller's: the screen loads the rider's photo and zone, the export does not.
     */
    public function deliveryManPayoutQuery(array $with, mixed $batchId, ?string $search, array $key, mixed $deliveryManId, mixed $paymentMethodId)
    {
        return DisbursementDetails::with($with)
            ->where(['disbursement_id' => $batchId])
            ->when($search, function ($q) use ($key) {
                $q->whereHas('delivery_man', function ($q) use ($key) {
                    $q->where(function ($q) use ($key) {
                        foreach ($key as $value) {
                            $q->orWhere('f_name', 'like', "%{$value}%")
                                ->orWhere('l_name', 'like', "%{$value}%")
                                ->orWhere('email', 'like', "%{$value}%")
                                ->orWhere('phone', 'like', "%{$value}%");
                        }
                    });
                });
            })
            ->when((isset($deliveryManId) && is_numeric($deliveryManId)), function ($query) use ($deliveryManId) {
                $query->where('delivery_man_id', $deliveryManId);
            })
            ->when((isset($paymentMethodId) && is_numeric($paymentMethodId)), function ($query) use ($paymentMethodId) {
                $query->whereHas('withdraw_method', function ($q) use ($paymentMethodId) {
                    return $q->where('withdrawal_method_id', $paymentMethodId);
                });
            })
            ->latest();
    }
}
