<?php

namespace App\Services\DeliveryMan;

use App\Models\ProvideDMEarning;
use App\Services\BaseService;
use Illuminate\Pagination\LengthAwarePaginator;
use App\CentralLogics\Helpers;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class ProvideDMEarningService extends BaseService
{
    /** The admin ledger: rider-name search, newest first, with the rider and their zone loaded. */
    public function getAdminList(array $filters = [], array $paginate = []): LengthAwarePaginator
    {
        return $this->nameQuery($filters)
            ->with('delivery_man.storage', 'delivery_man.zone')
            ->latest()
            ->paginate($this->pageSize($paginate), ['*'], 'page', $this->pageNumber($paginate));
    }

    /** The ajax table under the search box — every match, not a page of them, as before. */
    public function searchAdminList(array $filters = []): mixed
    {
        $terms = explode(' ', (string) ($filters['search'] ?? ''));

        return ProvideDMEarning::with('delivery_man')
            ->whereHas('delivery_man', fn ($query) => $this->matchRiderName($query, $terms))
            ->get();
    }

    /**
     * The export's rows, with `delivery_man` eager-loaded.
     *
     * `file-exports/deliveryman-payment` reads `$at->delivery_man->f_name`, `->l_name` and
     * `->phone` per row, and neither this nor the original loaded the relation — so the export
     * answered 500 wherever lazy loading is prevented and an N+1 everywhere else. Only the rider's
     * own columns are read, so one level is enough (doc section 51).
     */
    public function exportRows(array $filters = []): mixed
    {
        return $this->nameQuery($filters)->with('delivery_man')->latest()->get();
    }

    /**
     * Two aggregate rows for the summary strip — the whole ledger and the current month. Both
     * ignore the search box; the count badge on the table is what tracks that.
     */
    public function adminSummary(): array
    {
        return [
            'all' => ProvideDMEarning::selectRaw(
                'COUNT(*) as payments, SUM(amount) as amount, COUNT(DISTINCT delivery_man_id) as recipients'
            )->first(),
            'month' => ProvideDMEarning::whereYear('created_at', now()->year)
                ->whereMonth('created_at', now()->month)
                ->selectRaw('COUNT(*) as payments, SUM(amount) as amount')
                ->first(),
        ];
    }

    public function find(mixed $id): ?ProvideDMEarning
    {
        return ProvideDMEarning::find($id);
    }

    public function delete(ProvideDMEarning $earning): bool
    {
        return (bool) $earning->delete();
    }

    /**
     * Record a payout and move it out of the rider's wallet.
     *
     * The **order of the checks is the original's and matters**: the rider is loaded with
     * `findOrFail` and the balance compared BEFORE `$validator->fails()` is consulted. So a missing
     * or unknown `deliveryman_id` answers **404**, not a validation error — which is why this is a
     * service method and not a FormRequest. A FormRequest validates before the action runs and
     * would turn that 404 into a 422 (doc section 47.1).
     *
     * @return array one of ['errors' => [...]], ['error' => Throwable], ['paid' => true]
     */
    public function payOut(array $input): array
    {
        return $this->pay($input, app(DeliveryManService::class)->findOrFailBasic($input['deliveryman_id'] ?? null));
    }

    /**
     * The payout itself, once the recipient is known.
     *
     * Split out so a module that pays a narrower actor can reuse the money path without copying it:
     * `RiderEarningService` resolves a `Rider` (`is_ride = 1`) and calls this. The recipient is
     * resolved by the caller **before** this runs, which is what keeps the 404 ordering described
     * on `payOut()`.
     */
    protected function pay(array $input, $dm): array
    {
        $validator = Validator::make($input, [
            'deliveryman_id' => 'required',
            'method' => 'max:191',
            'ref' => 'max:191',
            'amount' => 'required|numeric|between:0.01,999999999999.99',
        ]);

        $currentBalance = $dm->wallet ? $dm->wallet->total_earning - $dm->wallet->total_withdrawn : 0;

        // `(float)` and not just `?? 0`: `round('ten', 2)` is a TypeError on PHP 8, and the amount
        // arrives straight off the form. A non-numeric value casts to 0.0, falls past this check and
        // is answered by the `numeric` rule below as a validation error instead of a 500 (D-56).
        if (round($currentBalance, 2) < round((float) ($input['amount'] ?? 0), 2)) {
            $validator->getMessageBag()->add('amount', 'Insufficient balance!');

            return ['errors' => Helpers::error_processor($validator)];
        }

        if ($validator->fails()) {
            return ['errors' => Helpers::error_processor($validator)];
        }

        $earning = new ProvideDMEarning;
        $earning->delivery_man_id = $dm->id;
        $earning->method = $input['method'] ?? null;
        $earning->ref = $input['ref'] ?? null;
        $earning->amount = $input['amount'] ?? null;

        try {
            DB::beginTransaction();
            $earning->save();
            $dm->wallet->increment('total_withdrawn', $input['amount']);
            DB::commit();
        } catch (\Exception $e) {
            DB::rollBack();

            return ['error' => $e];
        }

        return ['paid' => true];
    }

    /**
     * `$relation` is `delivery_man` here and `rider` on the ride-share screen -- the same column,
     * narrowed to `is_ride = 1`. Only the search branch names it; with no search neither screen
     * filters by actor type, which is how both have always listed the whole ledger.
     */
    protected function nameQuery(array $filters, string $relation = 'delivery_man'): Builder
    {
        // The key being present is what means "the box was submitted", not the value being
        // non-null. `ConvertEmptyStringsToNull` turns `?search=` into null before the controller
        // sees it, so testing the value skipped the clause for a blank search -- and both screens
        // have always applied it, matching `%%` against every name.
        $requested = array_key_exists('search', $filters);
        $terms = $requested ? explode(' ', (string) ($filters['search'] ?? '')) : [];

        return ProvideDMEarning::when($requested, fn ($query) => $query
            ->whereHas($relation, fn ($inner) => $this->matchRiderName($inner, $terms)));
    }

    /**
     * The original's clause shape, kept exactly: the first term is `where` and the rest are
     * `orWhere`, so a two-word search is "(f_name like A) or (l_name like A) or (f_name like B)..."
     * rather than an AND of both words. Tightening it would change which rows the screen lists.
     */
    protected function matchRiderName(mixed $query, array $terms): mixed
    {
        foreach ($terms as $term) {
            $query->where('f_name', 'like', "%{$term}%")->orWhere('l_name', 'like', "%{$term}%");
        }

        return $query;
    }

    public function recordAdjustment(mixed $deliveryManId, mixed $amount, bool $isPartial): void
    {
        ProvideDMEarning::insert([
            'delivery_man_id' => $deliveryManId,
            'amount' => $amount,
            'ref' => $isPartial ? 'delivery_man_wallet_adjustment_partial' : 'delivery_man_wallet_adjustment_full',
            'method' => 'adjustment',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function getAdjustmentList(array $filters = [], array $paginate = []): LengthAwarePaginator
    {
        $terms = isset($filters['search']) ? explode(' ', (string) $filters['search']) : [];

        return ProvideDMEarning::when($terms !== [], fn ($query) => $query->where(function ($inner) use ($terms) {
            foreach ($terms as $term) {
                $inner->orWhere('ref', 'like', "%{$term}%");
            }
        }))
            ->where('delivery_man_id', $filters['delivery_man_id'] ?? null)
            ->where('method', 'adjustment')
            ->whereIn('ref', ['delivery_man_wallet_adjustment_partial', 'delivery_man_wallet_adjustment_full'])
            ->latest()
            ->paginate($this->pageSize($paginate), ['*'], 'page', $this->pageNumber($paginate));
    }
}
