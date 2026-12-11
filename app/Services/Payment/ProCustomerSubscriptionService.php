<?php

namespace App\Services\Payment;

use App\Models\ProCustomerSubscription;
use App\Models\ProCustomerSubscriptionPlan;
use App\Models\User;
use App\Services\BaseService;
use App\Traits\Payment\PaymentRedirectLinkTrait;
use App\Traits\Payment\ProCustomerSubscriptionTrait;
use Carbon\Carbon;
use Illuminate\Http\Request;
use RuntimeException;
use App\Models\ProCustomerTransaction;
use App\Services\System\BusinessSettingService;

class ProCustomerSubscriptionService extends BaseService
{
    use PaymentRedirectLinkTrait;
    use ProCustomerSubscriptionTrait;
    private const SUCCESS_HOOK = 'pro_customer_subscription_success';
    private const FAILURE_HOOK = 'pro_customer_subscription_failed';
    private const RECEIVER_ID = '100';
    private const ATTRIBUTE = 'pro_customer_subscription_payment';
    private const RECOVERABLE_ERRORS = ['insufficient_wallet_balance', 'free_trial_already_used'];
    public function findForUser(mixed $userId): mixed
    {
        return ProCustomerSubscription::where('user_id', $userId)->first();
    }
    public function memberFeatureEnabled(): bool
    {
        return (int) app(BusinessSettingService::class)->value('pro_member_status') === 1;
    }
    public function digitalPaymentEnabled(): bool
    {
        return app(BusinessSettingService::class)->digitalPaymentEnabled();
    }
    public function brandName(): string
    {
        $businessName = app(BusinessSettingService::class)->value('business_name') ?: 'Mart';

        return trim($businessName) . ' ' . translate('messages.Pro');
    }
    public function freeTrialUsed(mixed $userId): bool
    {
        return $userId ? $this->hasUsedFreeTrial($userId) : false;
    }
    public function getOffer(mixed $userId, ?string $moduleType): array
    {
        return $this->getProCustomerOffer(
            userId: $userId,
            moduleType: $moduleType,
            showOnlyActivePlan: false
        );
    }
    public function findActive(mixed $userId): ?ProCustomerSubscription
    {
        return $this->latestForUserQuery($userId)->where('status', 'active')->first();
    }
    public function subscriptionMode(mixed $userId, mixed $planId): string
    {
        $current = $this->latestForUserQuery($userId)->first(['id', 'plan_id']);

        return match (true) {
            ! $current => 'start',
            (int) $current->plan_id === (int) $planId => 'renew',
            default => 'shift',
        };
    }
    public function activate(User $user, ProCustomerSubscriptionPlan $plan, string $paymentMethod, string $mode): array
    {
        try {
            $subscription = $this->applyProCustomerPlan($user, $plan, ['payment_method' => $paymentMethod], $mode);
        } catch (RuntimeException $exception) {
            if (! in_array($exception->getMessage(), self::RECOVERABLE_ERRORS, true)) {
                throw $exception;
            }

            return ['error' => $exception->getMessage()];
        }

        return ['subscription' => $subscription];
    }
    public function cancel(ProCustomerSubscription $subscription): void
    {
        $this->cancelProCustomerSubscription($subscription);
    }
    public function gatewayRedirectLink(User $user, ProCustomerSubscriptionPlan $plan, array $payment, string $mode): ?string
    {
        return $this->paymentRedirectLink($user, [
            'success_hook' => self::SUCCESS_HOOK,
            'failure_hook' => self::FAILURE_HOOK,
            'receiver_id' => self::RECEIVER_ID,
            'attribute' => self::ATTRIBUTE,
            'attribute_id' => (string) $user->id,
            'amount' => (float) $plan->price,
            'payment_method' => $payment['payment_method'] ?? null,
            'payment_platform' => $payment['payment_platform'] ?? null,
            'callback' => $payment['callback'] ?? null,
            'additional_data' => ['plan_id' => (int) $plan->id, 'mode' => $mode],
        ]);
    }
    public function findLatestForUser(mixed $userId, bool $activeOnly = false): ?ProCustomerSubscription
    {
        return $this->latestForUserQuery($userId)
            ->when($activeOnly, function ($query) {
                $query->where('status', 'active')
                    ->where(fn ($sub) => $sub->whereNull('end_at')->orWhereDate('end_at', '>=', now()));
            })
            ->first();
    }
    public function markExpired(array $subscriptionIds): void
    {
        ProCustomerSubscription::whereIn('id', $subscriptionIds)
            ->update(['status' => 'expired', 'auto_renew' => 0]);
    }
    public function expiredQuery(mixed $now): mixed
    {
        return ProCustomerSubscription::where('status', 'active')
            ->whereNotNull('end_at')
            ->whereDate('end_at', '<', $now);
    }
    public function getExpiringForReminder(mixed $windowStart, mixed $windowEnd): mixed
    {
        return ProCustomerSubscription::select(['id', 'user_id'])
            ->with(['user:id,f_name,l_name,cm_firebase_token,current_language_key'])
            ->where('status', 'active')
            ->whereBetween('end_at', [$windowStart, $windowEnd])
            ->whereHas('user', fn ($query) => $query
                ->whereNotNull('cm_firebase_token')
                ->where('cm_firebase_token', '!=', '@'))
            ->lazy();
    }
    public function findLatestOrNewForUser(mixed $userId): ProCustomerSubscription
    {
        return $this->findLatestForUser($userId) ?? new ProCustomerSubscription(['user_id' => $userId]);
    }

    private function latestForUserQuery(mixed $userId): mixed
    {
        return ProCustomerSubscription::where('user_id', $userId)->latest('id');
    }

    // ================================================================= the admin panel
    //
    // The subscriber list, its statistics, and the three subscription actions (doc section 72).

    /**
     * The filtered subscriber query the list and the export share.
     *
     * `tab` and `subscription_status` / `renewal_status` are separate filters that can disagree --
     * `?tab=active&renewal_status=expired` narrows to both, which is how the screen's chips work.
     *
     * A `dates` value that is not `m/d/Y - m/d/Y` is ignored rather than refused, so a half-typed
     * range in the picker does not empty the screen.
     */
    public function adminQuery(Request $request)
    {
        $search = $request->input('search');
        $tab = $request->input('tab', 'all');
        $planId = $request->input('plan_id');
        $renewalStatus = $request->input('renewal_status');

        $query = ProCustomerSubscription::query()
            ->with(['user.storage', 'plan'])
            ->withTotalOrders()
            ->when($search, fn ($q) => $q->search(ltrim($search, '#'), ['user' => ['f_name', 'l_name', 'email', 'phone']], ['plan_name', 'id']))
            ->when($tab === 'active', fn ($q) => $q->where('status', 'active'))
            ->when($tab === 'expired', fn ($q) => $q->whereIn('status', ['expired', 'canceled']))
            ->when($request->input('subscription_status'), fn ($q) => $q->where('status', $request->input('subscription_status')))
            ->when(! is_null($planId) && $planId !== '', fn ($q) => $q->where('plan_id', $planId))
            ->when($renewalStatus === 'upcoming', fn ($q) => $q->where('status', 'active')->whereDate('end_at', '<=', now()->addDays(7)))
            ->when($renewalStatus === 'expired', fn ($q) => $q->whereDate('end_at', '<', now()))
            ->orderByDesc('id');

        [$from, $to] = $this->adminDateRange($request->input('dates'));
        if ($from && $to) {
            $query->whereBetween('start_at', [$from, $to]);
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
     * `m/d/Y - m/d/Y`, widened to whole days. Anything else is [null, null] and the filter is
     * skipped -- including a parse failure, which is caught on purpose.
     *
     * @return array{0: mixed, 1: mixed}
     */
    public function adminDateRange(?string $range): array
    {
        if (! $range) {
            return [null, null];
        }

        $parts = explode(' - ', $range);
        if (count($parts) !== 2) {
            return [null, null];
        }

        try {
            return [
                Carbon::createFromFormat('m/d/Y', trim($parts[0]))->startOfDay(),
                Carbon::createFromFormat('m/d/Y', trim($parts[1]))->endOfDay(),
            ];
        } catch (\Throwable $e) {
            return [null, null];
        }
    }

    /**
     * The cards above the subscriber list, and the same figures per plan.
     *
     * "Active" means `status = active` **and** not yet past `end_at`: a row whose end date has
     * passed but whose status has not been swept yet is counted inactive, so the number matches
     * what the customer actually has. Everything else is "inactive", which is why the two always
     * add up to the total.
     *
     * "New" is the active subscriptions started in the last two months, not the last 30 days --
     * the earnings figures beside it use 30 days. Both as they were.
     *
     * Four aggregate queries, no per-plan loop.
     */
    public function adminStats(): array
    {
        $now = now();
        $twoMonthsAgo = $now->copy()->subMonths(2)->startOfDay();
        $thirtyDaysAgo = $now->copy()->subDays(30)->startOfDay();

        $counts = ProCustomerSubscription::selectRaw("
            COUNT(*) as total,
            SUM(CASE WHEN status = 'active' AND end_at >= ? THEN 1 ELSE 0 END) as active,
            SUM(CASE WHEN NOT (status = 'active' AND end_at >= ?) THEN 1 ELSE 0 END) as inactive,
            SUM(CASE WHEN created_at >= ? AND status = 'active' AND end_at >= ? THEN 1 ELSE 0 END) as new_count
        ", [$now, $now, $twoMonthsAgo, $now])->first();

        // Earnings are paid plans only: a free trial has a transaction row with a zero amount.
        $earnings = ProCustomerTransaction::where('payment_status', 'success')
            ->where('plan_type', 'paid')
            ->selectRaw('
                COALESCE(SUM(amount), 0) as total_earned,
                COALESCE(SUM(CASE WHEN paid_at >= ? THEN amount ELSE 0 END), 0) as earned_last_30
            ', [$thirtyDaysAgo])->first();

        $planSubs = ProCustomerSubscription::selectRaw("
                plan_id,
                COUNT(*) as total,
                SUM(CASE WHEN status = 'active' AND end_at >= ? THEN 1 ELSE 0 END) as active,
                SUM(CASE WHEN NOT (status = 'active' AND end_at >= ?) THEN 1 ELSE 0 END) as inactive
            ", [$now, $now])
            ->whereNotNull('plan_id')
            ->groupBy('plan_id')
            ->get()
            ->keyBy('plan_id');

        $planEarnings = ProCustomerTransaction::where('payment_status', 'success')
            ->where('plan_type', 'paid')
            ->whereNotNull('plan_id')
            ->selectRaw('
                plan_id,
                COALESCE(SUM(amount), 0) as earned,
                COALESCE(SUM(CASE WHEN paid_at >= ? THEN amount ELSE 0 END), 0) as earned_last_30
            ', [$thirtyDaysAgo])
            ->groupBy('plan_id')
            ->get()
            ->keyBy('plan_id');

        return [
            'total' => (int) ($counts->total ?? 0),
            'active' => (int) ($counts->active ?? 0),
            'inactive' => (int) ($counts->inactive ?? 0),
            'new' => (int) ($counts->new_count ?? 0),
            'total_earned' => (float) ($earnings->total_earned ?? 0),
            'earned_last_30' => (float) ($earnings->earned_last_30 ?? 0),
            'plan_wise' => [
                'total' => $planSubs->map(fn ($r) => (int) $r->total)->toArray(),
                'active' => $planSubs->map(fn ($r) => (int) $r->active)->toArray(),
                'inactive' => $planSubs->map(fn ($r) => (int) $r->inactive)->toArray(),
                'earned' => $planEarnings->map(fn ($r) => (float) $r->earned)->toArray(),
                'earned_last_30' => $planEarnings->map(fn ($r) => (float) $r->earned_last_30)->toArray(),
            ],
        ];
    }

    /**
     * Every plan id the statistics mention, including ones whose plan row is gone.
     */
    public function adminStatPlanIds(array $stats): array
    {
        return array_unique(array_merge(
            array_keys($stats['plan_wise']['total'] ?? []),
            array_keys($stats['plan_wise']['earned'] ?? [])
        ));
    }

    public function adminFindWithUser(mixed $id): ProCustomerSubscription
    {
        return ProCustomerSubscription::with('user')->findOrFail($id);
    }

    /**
     * The customer's most recent subscription, whatever its state -- the plan screen shows the last
     * one even when it has lapsed.
     */
    public function adminLatestForUser(mixed $userId): ?ProCustomerSubscription
    {
        return ProCustomerSubscription::where('user_id', $userId)
            ->with('plan')
            ->latest('id')
            ->first();
    }

    /**
     * Put a customer on a plan, or take them off one.
     *
     * **Not** `activate()`: that one is the customer paying for themselves and can hand back a
     * gateway redirect. The admin either charges the customer's wallet or records the payment as
     * taken outside the system, so there is never a redirect, and the two recoverable refusals come
     * back as a code for the screen to turn into a message.
     *
     * @return array{ok: bool, error?: string}
     */
    public function adminApplyPlan(User $user, ProCustomerSubscriptionPlan $plan, array $payment, string $mode): array
    {
        try {
            $this->applyProCustomerPlan($user, $plan, $payment, $mode);
        } catch (RuntimeException $e) {
            if (in_array($e->getMessage(), self::RECOVERABLE_ERRORS, true)) {
                return ['ok' => false, 'error' => $e->getMessage()];
            }
            throw $e;
        }

        return ['ok' => true];
    }

    public function adminCancel(ProCustomerSubscription $subscription): void
    {
        $this->cancelProCustomerSubscription($subscription);
    }

    public function adminUsedFreeTrial(mixed $userId): bool
    {
        return $this->hasUsedFreeTrial((int) $userId);
    }
}
