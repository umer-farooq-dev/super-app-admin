<?php

namespace App\Services\Payment;

use App\Events\Wallet\LoyaltyPointsTransferredToWallet;
use App\Models\LoyaltyPointTransaction;
use App\Services\BaseService;
use App\Traits\Payment\CustomerTransactionsTrait;
use Illuminate\Pagination\LengthAwarePaginator;
use App\Services\System\BusinessSettingService;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

class LoyaltyPointTransactionService extends BaseService
{
    use CustomerTransactionsTrait;

    private const LIST_COLUMNS = [
        'id', 'user_id', 'credit', 'debit', 'transaction_type', 'reference', 'created_at',
    ];

    private const TRANSFER_TYPE = 'point_to_wallet';

    /**
     * The admin loyalty-point report's filter chain, written once.
     *
     * The controller carried this same ten-clause `when()` chain **four times** — twice in
     * `report()` and twice in `export()` — which is the duplicate-query defect rule 11 names. One
     * builder now serves the totals, the paginated list and both export queries.
     *
     * Two faithfulness notes:
     *  - the original repeated the `this_month` branch twice in every copy. Applying the same
     *    `whereMonth`+`whereYear` pair twice cannot change the result set, so it appears once here.
     *  - the `from`/`to` pair is applied **twice over** when both the request carries them and the
     *    filter is `custom`: once from the request and once from the session fallback. That is also
     *    the original, and it also cannot change the result when the two ranges are equal — but it
     *    is a real `whereBetween` twice when they differ, so both clauses are kept.
     */
    public function reportQuery(array $filters): Builder
    {
        $from = $filters['from'] ?? null;
        $to = $filters['to'] ?? null;
        $sessionFrom = $filters['session_from'] ?? null;
        $sessionTo = $filters['session_to'] ?? null;
        $filter = $filters['filter'] ?? 'all_time';

        return LoyaltyPointTransaction::query()
            ->when($from && $to, fn ($query) => $query
                ->whereBetween('created_at', [$from.' 00:00:00', $to.' 23:59:59']))
            ->when($sessionFrom && $sessionTo && $filter === 'custom', fn ($query) => $query
                ->whereBetween('created_at', [$sessionFrom.' 00:00:00', $sessionTo.' 23:59:59']))
            ->when($filter === 'this_year', fn ($query) => $query
                ->whereYear('created_at', now()->format('Y')))
            ->when($filter === 'this_month', fn ($query) => $query
                ->whereMonth('created_at', now()->format('m'))
                ->whereYear('created_at', now()->format('Y')))
            ->when($filter === 'previous_year', fn ($query) => $query
                ->whereYear('created_at', date('Y') - 1))
            ->when($filter === 'this_week', fn ($query) => $query
                ->whereBetween('created_at', [
                    now()->startOfWeek()->format('Y-m-d H:i:s'),
                    now()->endOfWeek()->format('Y-m-d H:i:s'),
                ]))
            ->when(($filters['transaction_type'] ?? 'all') !== 'all', fn ($query) => $query
                ->where('transaction_type', $filters['transaction_type']))
            ->when(is_numeric($filters['customer_id'] ?? null), fn ($query) => $query
                ->where('user_id', $filters['customer_id']));
    }

    /** `sum(credit)` and `sum(debit)` over the same filters — returned as a collection, as before. */
    public function reportTotals(array $filters): mixed
    {
        return $this->reportQuery($filters)
            ->selectRaw('sum(credit) as total_credit, sum(debit) as total_debit')
            ->get();
    }

    public function reportList(array $filters, array $paginate = []): LengthAwarePaginator
    {
        return $this->reportQuery($filters)
            ->with('user')
            ->latest()
            ->paginate($this->pageSize($paginate), ['*'], 'page', $this->pageNumber($paginate));
    }

    /**
     * The export's rows, with `user` eager-loaded.
     *
     * Neither this nor the original loaded it, and `file-exports/customer-loyalty-transaction`
     * reads `$wt->user` per row — so the export answered 500 wherever lazy loading is prevented and
     * an N+1 everywhere else. Fixed (doc section 49, family C).
     */
    public function reportExportRows(array $filters): mixed
    {
        return $this->reportQuery($filters)->with('user')->latest()->get();
    }

    public function getList(array $filters = [], array $paginate = []): LengthAwarePaginator
    {
        return LoyaltyPointTransaction::where('user_id', $filters['user_id'] ?? null)
            ->latest()
            ->select(self::LIST_COLUMNS)
            ->paginate($this->pageSize($paginate), ['*'], 'page', $this->pageNumber($paginate));
    }

    public function canTransfer(mixed $balance, mixed $point): bool
    {
        return $balance > 0 && $point >= $this->minimumTransferablePoint() && $point <= $balance;
    }

    public function transferToWallet(User $user, mixed $point, mixed $reference): bool
    {
        try {
            $walletTransaction = $this->recordWalletTransaction($user->id, $point, 'loyalty_point', $reference);
            $this->recordLoyaltyPointTransaction($user->id, $walletTransaction->transaction_id, $point, self::TRANSFER_TYPE);

            LoyaltyPointsTransferredToWallet::dispatch($user, $walletTransaction);

            return true;
        } catch (\Exception $exception) {
            return false;
        }
    }

    private function minimumTransferablePoint(): int
    {
        return (int) app(BusinessSettingService::class)->value('loyalty_point_minimum_point', false);
    }
}
