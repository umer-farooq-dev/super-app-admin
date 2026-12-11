<?php

namespace App\Services\Payment;

use App\Models\SubscriptionBillingAndRefundHistory;
use App\Services\BaseService;
use Illuminate\Pagination\LengthAwarePaginator;

class SubscriptionBillingAndRefundHistoryService extends BaseService
{
    /** The refunds the store has been credited, for its subscription wallet screen. */
    public function getStoreRefundList(mixed $storeId, array $paginate = []): LengthAwarePaginator
    {
        return SubscriptionBillingAndRefundHistory::where('store_id', $storeId)
            ->with('package')
            ->where('transaction_type', 'refund')
            ->latest()
            ->paginate($this->pageSize($paginate), ['*'], 'page', $this->pageNumber($paginate));
    }

    public function pendingBillTotal(mixed $storeId): float
    {
        return (float) SubscriptionBillingAndRefundHistory::where([
            'store_id' => $storeId,
            'transaction_type' => 'pending_bill',
            'is_success' => 0,
        ])->sum('amount');
    }

    // ================================================================= the admin panel

    /**
     * One store's refunds, for the admin's subscription wallet screen (doc section 73).
     *
     * **Not** `getStoreRefundList()`: that is the store's own screen. This one is searchable by
     * refund id (the box accepts a leading `#`), loads only the package name, and is paired with
     * the summary below, which has to run off the same query.
     */
    public function adminRefundQuery(mixed $storeId, ?string $search)
    {
        return SubscriptionBillingAndRefundHistory::where('store_id', $storeId)
            ->with('package:id,package_name')
            ->where('transaction_type', 'refund')
            ->when($search, fn ($query) => $query->where('id', 'like', '%'.trim($search, '# ').'%'));
    }

    public function adminRefundList(mixed $storeId, ?string $search): LengthAwarePaginator
    {
        return $this->adminRefundQuery($storeId, $search)->latest()->paginate(config('default_pagination'));
    }

    /**
     * Only successful refunds count toward the total, but the "last refunded" date is taken across
     * all of them -- including a failed attempt. Unchanged.
     */
    public function adminRefundSummary(mixed $storeId, ?string $search): array
    {
        $query = $this->adminRefundQuery($storeId, $search);

        return [
            'refunded_total' => (clone $query)->where('is_success', 1)->sum('amount'),
            'last_refunded_at' => (clone $query)->max('created_at'),
        ];
    }
}
