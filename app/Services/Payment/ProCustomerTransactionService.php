<?php

namespace App\Services\Payment;

use Illuminate\Database\Eloquent\Builder;
use App\Models\ProCustomerTransaction;
use App\Services\BaseService;
use Illuminate\Http\Request;

class ProCustomerTransactionService extends BaseService
{
    public function findLatestForSubscription(mixed $userId, mixed $subscriptionId): ?ProCustomerTransaction
    {
        return $this->latestForSubscriptionQuery($userId, $subscriptionId)->first();
    }
    public function findLatestIdForSubscription(mixed $userId, mixed $subscriptionId): mixed
    {
        return $this->latestForSubscriptionQuery($userId, $subscriptionId)->value('id');
    }
    public function create(array $data): ProCustomerTransaction
    {
        return ProCustomerTransaction::create($data);
    }
    public function usedFreeTrial(mixed $userId): bool
    {
        return ProCustomerTransaction::where('user_id', $userId)
            ->where('plan_type', 'free_trial')
            ->exists();
    }
    public function query(): mixed
    {
        return ProCustomerTransaction::query();
    }

    private function latestForSubscriptionQuery(mixed $userId, mixed $subscriptionId): Builder
    {
        return ProCustomerTransaction::where('user_id', $userId)
            ->where('subscription_id', $subscriptionId)
            ->latest('id');
    }

    // ================================================================= the admin panel

    /**
     * The filtered transaction query the list and the export share (doc section 72).
     *
     * The search covers the customer's name/email/phone, the plan name as it was at the time, the
     * gateway reference, and -- only when the term is all digits after a leading `#` -- the
     * transaction id. A non-numeric term never reaches the id column, so `#abc` does not error.
     */
    public function adminQuery(Request $request)
    {
        $search = $request->input('search');
        $planId = $request->input('plan_id');

        $query = ProCustomerTransaction::query()
            ->with(['user.storage', 'plan', 'subscription'])
            ->when($search, function ($q) use ($search) {
                $needle = ltrim(trim($search), '#');
                $q->where(function ($qq) use ($search, $needle) {
                    $qq->whereHas('user', function ($uq) use ($search) {
                        $uq->where('f_name', 'like', "%{$search}%")
                            ->orWhere('l_name', 'like', "%{$search}%")
                            ->orWhere('email', 'like', "%{$search}%")
                            ->orWhere('phone', 'like', "%{$search}%");
                    })->orWhere('plan_name', 'like', "%{$search}%")
                        ->orWhere('transaction_reference', 'like', "%{$search}%");

                    if (ctype_digit($needle)) {
                        $qq->orWhere('id', (int) $needle);
                    }
                });
            })
            ->when(! is_null($planId) && $planId !== '', fn ($q) => $q->where('plan_id', $planId))
            ->when($request->input('plan_type'), fn ($q) => $q->where('plan_type', $request->input('plan_type')))
            ->orderByDesc('id');

        [$from, $to] = app(ProCustomerSubscriptionService::class)->adminDateRange($request->input('dates'));
        if ($from && $to) {
            $query->whereBetween('paid_at', [$from, $to]);
        }

        return $query;
    }

    public function adminList(Request $request)
    {
        return $this->adminQuery($request)->paginate(config('default_pagination'))->withQueryString();
    }

    public function adminExportRows(Request $request)
    {
        return $this->adminQuery($request)->get();
    }

    /**
     * The transaction behind the subscription the plan screen is showing.
     */
    public function adminLatestFor(mixed $userId, mixed $planId): ?ProCustomerTransaction
    {
        return ProCustomerTransaction::where('user_id', $userId)
            ->where('plan_id', $planId)
            ->latest('id')
            ->first();
    }
}
