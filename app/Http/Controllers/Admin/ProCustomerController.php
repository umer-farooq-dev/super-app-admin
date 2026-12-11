<?php

namespace App\Http\Controllers\Admin;

use App\Exports\ProCustomerSubscriptionListExport;
use App\Exports\ProCustomerTransactionListExport;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Rules\ImageFile;
use App\Services\Customer\UserService;
use App\Services\System\CurrencyService;
use App\Services\Payment\ProCustomerBenefitSettingService;
use App\Services\Payment\ProCustomerSubscriptionPlanService;
use App\Services\Payment\ProCustomerSubscriptionService;
use App\Services\Payment\ProCustomerTransactionService;
use App\Services\System\DataSettingService;
use App\Services\System\ProCustomerFaqService;
use Brian2694\Toastr\Facades\Toastr;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Facades\Excel;

/**
 * The Pro customer admin screens (doc section 72).
 *
 * Five areas on one controller: the benefits setup, the plans, the subscriber list and its
 * statistics, the three subscription actions, the transaction list, and the FAQ / terms page. Each
 * already had a service, so nothing new was created -- the logic moved onto
 * `ProCustomerBenefitSettingService`, `ProCustomerSubscriptionPlanService`,
 * `ProCustomerSubscriptionService`, `ProCustomerTransactionService`, `ProCustomerFaqService` and
 * `DataSettingService`, under `admin*` names kept apart from each service's storefront methods
 * (§15 D15). Every one of those says in its docblock what it is *not*.
 *
 * What is left here is reading the request, the label maps the views print, and the redirects.
 */
class ProCustomerController extends Controller
{
    public function __construct(
        protected ProCustomerBenefitSettingService $benefitService,
        protected ProCustomerSubscriptionPlanService $planService,
        protected ProCustomerSubscriptionService $subscriptionService,
        protected ProCustomerTransactionService $transactionService,
        protected ProCustomerFaqService $faqService,
        protected DataSettingService $dataSettingService,
    ) {
    }

    // ---------------------------------------------------------------- benefits

    public function benefitsSetup()
    {
        return view('admin-views.pro-customer.benefits-setup', $this->benefitService->adminSetup() + [
            'minStep' => $this->benefitService->adminDecimalStep(),
            'currencySymbol' => app(CurrencyService::class)->symbol(),
        ] + $this->benefitLabels());
    }

    public function benefitsSetupUpdate(Request $request)
    {
        $request->validate($this->benefitService->adminRules($request));

        $this->benefitService->adminSave($request);

        Toastr::success(translate('Updated successfully'));

        return back();
    }

    /**
     * What each module is called on screen, and what its "minimum" field means.
     *
     * Three parallel maps rather than one nested one, because the view reads them separately.
     * Parcel, ride-share, rental and service each charge for a different thing, so the label and
     * the tooltip change with the module -- "minimum order amount" would be wrong for a ride.
     */
    private function benefitLabels(): array
    {
        return [
            'moduleLabels' => $this->moduleLabels(),
            'minOrderLabels' => [
                'grocery' => translate('messages.Minimum order amount'),
                'food' => translate('messages.Minimum order amount'),
                'ecommerce' => translate('messages.Minimum order amount'),
                'pharmacy' => translate('messages.Minimum order amount'),
                'parcel' => translate('messages.Minimum delivery amount'),
                'ride-share' => translate('messages.Minimum ride amount'),
                'rental' => translate('messages.Minimum trip fare'),
                'service' => translate('messages.Minimum booking amount'),
            ],
            'minOrderTooltips' => [
                'grocery' => translate('messages.Minimum order total required to qualify for the discount in this module'),
                'food' => translate('messages.Minimum order total required to qualify for the discount in this module'),
                'ecommerce' => translate('messages.Minimum order total required to qualify for the discount in this module'),
                'pharmacy' => translate('messages.Minimum order total required to qualify for the discount in this module'),
                'parcel' => translate('messages.Minimum delivery charge required to qualify for the discount'),
                'ride-share' => translate('messages.Minimum ride amount required to qualify for the discount'),
                'rental' => translate('messages.Minimum trip fare required to qualify for the discount'),
                'service' => translate('messages.Minimum booking total required to qualify for the discount'),
            ],
        ];
    }

    private function moduleLabels(): array
    {
        return [
            'grocery' => translate('messages.Grocery'),
            'food' => translate('messages.Food'),
            'ecommerce' => translate('messages.Shop'),
            'pharmacy' => translate('messages.Pharmacy'),
            'parcel' => translate('messages.Parcel'),
            'ride-share' => translate('Ride share'),
            'rental' => translate('messages.Rental'),
            'service' => translate('messages.Service'),
        ];
    }

    // ---------------------------------------------------------------- plans

    public function priceSetup()
    {
        return view('admin-views.pro-customer.price-setup', [
            'plans' => $this->planService->adminList(),
            'language' => getWebConfig('language'),
        ]);
    }

    public function planStore(Request $request)
    {
        $request->validate(...$this->planService->adminRules());

        $this->planService->adminCreate($request);

        Toastr::success(translate('Added successfully'));

        return back();
    }

    public function planEdit($id)
    {
        return response()->json($this->planService->adminFindForEdit($id));
    }

    public function planUpdate(Request $request, $id)
    {
        // findOrFail before validating, as it was: an unknown id is a 404, not a validation error.
        $this->planService->adminFindOrFail($id);

        $request->validate(...$this->planService->adminRules());

        $this->planService->adminUpdate($id, $request);

        Toastr::success(translate('Updated successfully'));

        return back();
    }

    public function planStatus($id, $status)
    {
        $this->planService->adminSetStatus($id, $status);

        Toastr::success(translate('Updated successfully'));

        return back();
    }

    public function planDestroy($id)
    {
        $this->planService->adminDelete($id);

        Toastr::success(translate('Deleted successfully'));

        return back();
    }

    // ---------------------------------------------------------------- subscribers

    public function customerList(Request $request)
    {
        $stats = $this->subscriptionService->adminStats();

        return view('admin-views.pro-customer.list', [
            'stats' => $stats,
            'subscriptions' => $this->subscriptionService->adminList($request),
            'plans' => $this->planService->adminOptionsWithDeleted(
                $this->subscriptionService->adminStatPlanIds($stats)
            ),
        ]);
    }

    public function customerExport(Request $request)
    {
        $data = [
            'subscriptions' => $this->subscriptionService->adminExportRows($request),
            'search' => $request->input('search'),
            'tab' => $request->input('tab', 'all'),
            'plan_id' => $request->input('plan_id'),
            'plan_name' => $this->planFilterName($request),
            'subscription_status' => $request->input('subscription_status'),
            'renewal_status' => $request->input('renewal_status'),
            'dates' => $request->input('dates'),
            'stats' => $this->subscriptionService->adminStats(),
        ];

        return $this->download(
            $request,
            fn () => new ProCustomerSubscriptionListExport($data),
            'ProCustomerSubscriptions',
        );
    }

    /**
     * The name of the plan the export was filtered to, so the sheet can say so. Null when no plan
     * filter was applied, or when that plan has since been deleted.
     */
    private function planFilterName(Request $request): ?string
    {
        if (! $request->filled('plan_id')) {
            return null;
        }

        return optional($this->planService->adminOptions()->firstWhere('id', (int) $request->plan_id))->plan_name;
    }

    /**
     * Three ways, not two: with no `type` at all the original redirected back and downloaded
     * nothing. Preserved.
     */
    private function download(Request $request, callable $export, string $name)
    {
        if ($request->type == 'excel') {
            return Excel::download($export(), $name.'.xlsx');
        }

        if ($request->type == 'csv') {
            return Excel::download($export(), $name.'.csv');
        }

        return back();
    }

    public function subscriptionPlanView($userId)
    {
        $customer = $this->customerOrFail($userId);

        $subscription = $this->subscriptionService->adminLatestForUser($userId);

        // A customer already on a free trial still sees that plan in the list; anyone who has used
        // one up does not see the others.
        $activeFreeTrialPlanId = ($subscription && $subscription->status === 'active' && $subscription->plan_type === 'free_trial')
            ? $subscription->plan_id
            : null;

        $statusFlags = $this->dataSettingService->proBenefitStatusFlags();

        return view('admin-views.customer.subscription-plan', [
            'customer' => $customer,
            'subscription' => $subscription,
            'latestTransaction' => $subscription
                ? $this->transactionService->adminLatestFor($userId, $subscription->plan_id)
                : null,
            'plans' => $this->planService->adminAvailableFor(
                $this->subscriptionService->adminUsedFreeTrial($userId),
                $activeFreeTrialPlanId,
            ),
            'benefitItems' => $this->benefitService->adminBenefitItems($statusFlags, $this->moduleLabels()),
            'proBrand' => $this->subscriptionService->brandName(),
            'moduleType' => 'normal',
        ]);
    }

    // ---------------------------------------------------------------- subscription actions

    public function subscriptionCancel($id)
    {
        $this->subscriptionService->adminCancel($this->subscriptionService->adminFindWithUser($id));

        Toastr::success(translate('messages.Pro customer subscription canceled successfully'));

        return back();
    }

    public function subscriptionStart(Request $request, $userId)
    {
        $request->validate(['plan_id' => 'required|exists:pro_customer_subscription_plans,id']);

        return $this->applyAndRedirect(
            $this->customerOrFail($userId),
            $this->planService->adminFindOrFail($request->plan_id),
            $request,
            'start',
            translate('messages.Pro customer subscription started successfully'),
        );
    }

    public function subscriptionRenew(Request $request, $id)
    {
        $request->validate(['plan_id' => 'required|exists:pro_customer_subscription_plans,id']);

        $current = $this->subscriptionService->adminFindWithUser($id);

        return $this->applyAndRedirect(
            $this->subscriber($current),
            $this->planService->adminFindOrFail($request->plan_id),
            $request,
            'renew',
            translate('messages.Pro customer subscription renewed successfully'),
        );
    }

    public function subscriptionShift(Request $request, $id)
    {
        $request->validate(['plan_id' => 'required|exists:pro_customer_subscription_plans,id']);

        $current = $this->subscriptionService->adminFindWithUser($id);
        $plan = $this->planService->adminFindOrFail($request->plan_id);

        if ((int) $current->plan_id === (int) $plan->id) {
            Toastr::error(translate('messages.Shift requires a different plan'));

            return back();
        }

        return $this->applyAndRedirect(
            $this->subscriber($current),
            $plan,
            $request,
            'shift',
            translate('messages.Pro customer subscription shifted successfully'),
        );
    }

    /**
     * The customer, or a 404. `UserService::find()` answers null, and every one of these screens
     * used `User::findOrFail()`.
     */
    private function customerOrFail(mixed $id): User
    {
        $user = app(UserService::class)->find($id);

        abort_if(! $user, 404);

        return $user;
    }

    /**
     * The customer a subscription belongs to, falling back to a direct lookup for a row whose
     * `user` relation came back empty.
     */
    private function subscriber($subscription): User
    {
        return $subscription->user ?? $this->customerOrFail($subscription->user_id);
    }

    /**
     * Put the customer on the plan, then say what happened.
     *
     * A paid plan needs a payment method; a free trial takes none, so the rule is only applied when
     * there is something to pay. The two refusals the service can report -- an empty wallet and a
     * free trial already used -- come back with the input so the form is not lost.
     */
    private function applyAndRedirect(User $user, $plan, Request $request, string $mode, string $successMessage)
    {
        $payment = [];

        if ($plan->plan_type !== 'free_trial') {
            $request->validate(['payment_method' => 'required|in:wallet,manual']);
            $payment['payment_method'] = $request->input('payment_method');
        }

        $result = $this->subscriptionService->adminApplyPlan($user, $plan, $payment, $mode);

        if (! $result['ok']) {
            Toastr::error(match ($result['error']) {
                'insufficient_wallet_balance' => translate('messages.Customer wallet balance is insufficient for this plan'),
                default => translate('messages.Free trial already used'),
            });

            return back()->withInput();
        }

        Toastr::success($successMessage);

        return back();
    }

    // ---------------------------------------------------------------- transactions

    public function transactions(Request $request)
    {
        return view('admin-views.pro-customer.transactions', [
            'transactions' => $this->transactionService->adminList($request),
            'plans' => $this->planService->adminOptions(),
            'filtered' => $request->hasAny(['plan_id', 'plan_type', 'dates']),
        ]);
    }

    public function transactionExport(Request $request)
    {
        $data = [
            'transactions' => $this->transactionService->adminExportRows($request),
            'search' => $request->input('search'),
            'plan_id' => $request->input('plan_id'),
            'plan_name' => $this->planFilterName($request),
            'plan_type' => $request->input('plan_type'),
            'dates' => $request->input('dates'),
        ];

        return $this->download(
            $request,
            fn () => new ProCustomerTransactionListExport($data),
            'ProCustomerTransactions',
        );
    }

    // ---------------------------------------------------------------- FAQ and terms

    public function additionalSetup(Request $request)
    {
        return view('admin-views.pro-customer.additional-setup', [
            'faqs' => $this->faqService->adminList($request->input('search')),
            'faqCount' => $this->faqService->adminCount(),
            'language' => getWebConfig('language'),
        ]);
    }

    public function faqStore(Request $request)
    {
        $this->faqService->adminValidate($request);
        $this->faqService->adminCreate($request);

        Toastr::success(translate('Added successfully'));

        return redirect(route('admin.pro-customer.additional-setup').'#pro-faq-list');
    }

    public function faqEdit($id)
    {
        return response()->json($this->faqService->adminFindForEdit($id));
    }

    public function faqUpdate(Request $request, $id)
    {
        $this->faqService->adminValidate($request);
        $this->faqService->adminUpdate($id, $request);

        Toastr::success(translate('Updated successfully'));

        return redirect(url()->previous().'#pro-faq-list');
    }

    public function faqStatus($id, $status)
    {
        $this->faqService->adminSetStatus($id, $status);

        Toastr::success(translate('messages.Faq status updated'));

        return redirect(url()->previous().'#pro-faq-list');
    }

    public function faqDestroy($id)
    {
        $this->faqService->adminDelete($id);

        Toastr::success(translate('Deleted successfully'));

        return redirect(url()->previous().'#pro-faq-list');
    }

    public function termsSetup()
    {
        return view('admin-views.pro-customer.terms-and-conditions',
            $this->dataSettingService->adminProTerms() + ['language' => getWebConfig('language')]
        );
    }

    public function termsUpdate(Request $request)
    {
        $request->validate([
            'page_title' => 'required|array',
            'page_title.0' => 'required|string|max:100',
            'page_title.*' => 'nullable|string|max:100',
            'page_description' => 'required|array',
            'page_description.0' => 'required|string',
            'page_image' => ImageFile::rules('nullable'),
        ]);

        $this->dataSettingService->adminSaveProTerms($request);

        Toastr::success(translate('Updated successfully'));

        return back();
    }
}
