<?php

namespace App\Http\Controllers\Vendor\Subscription;

use App\Services\Payment\SettingService;
use App\Support\Vendor\StoreContext;
use App\Http\Controllers\Controller;
use App\Http\Requests\Panel\Vendor\Subscription\PackageBuyRequest;
use App\Services\Payment\StoreSubscriptionService;
use App\Services\Payment\SubscriptionBillingAndRefundHistoryService;
use App\Services\Payment\SubscriptionPackageService;
use App\Services\Store\StoreWalletService;
use App\Services\System\BusinessSettingService;
use Brian2694\Toastr\Facades\Toastr;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;

/**
 * Choosing and paying for a subscription package.
 *
 * Split out of the old `Vendor/SubscriptionController`; see `SubscriptionController` in this folder.
 *
 * Stays on `Controller`: neither action is a listing, so `BaseController` would only force an
 * `index()` that no route reaches (§5 D1).
 *
 * Both actions took a store id from the request and looked it up with no vendor check. A probe
 * confirmed that a vendor could pull up **another vendor's** package panel and start a purchase
 * against it, so both now require the id to be the signed-in store.
 */
class PackageController extends Controller
{
    public function __construct(
        protected StoreSubscriptionService $storeSubscriptionService,
        protected SubscriptionPackageService $subscriptionPackageService,
        protected SubscriptionBillingAndRefundHistoryService $billingHistoryService,
        protected StoreWalletService $storeWalletService,
        protected BusinessSettingService $businessSettingService,
        protected SettingService $paymentSettingService,
    ) {
    }

    /** The drawer that opens when a package card is clicked. */
    public function packageView(mixed $id, mixed $store_id): JsonResponse
    {
        $store = $this->ownStore($store_id);
        $package = $this->subscriptionPackageService->findActiveOrFail($id);
        $subscription = $this->storeSubscriptionService->findLatestForStore($store->id);

        $conditions = $this->storeSubscriptionService->conditionsCheck(store_id: $store->id, package_id: $package->id);
        $disableItemCount = data_get($conditions, 'disable_item_count') > 0
            && (! $subscription || $package->id != $subscription->package_id)
                ? data_get($conditions, 'disable_item_count')
                : null;

        return response()->json([
            'disable_item_count' => $disableItemCount,
            'view' => view('vendor-views.subscription.subscriber.partials._package_selected', [
                'store' => $store,
                'store_subscription' => $subscription,
                'package' => $package,
                'store_id' => $store->id,
                'balance' => $this->walletBalance($store),
                'payment_methods' => $this->paymentSettingService->getActiveGateways(),
                'pending_bill' => $this->billingHistoryService->pendingBillTotal($store->id),
                'store_business_model' => $store->store_business_model,
                'admin_commission' => $this->businessSettingService->value('admin_commission', false) ?? 0,
                'cash_backs' => $this->cashBacks($store, $subscription, $package),
            ])->render(),
        ]);
    }

    public function packageBuy(PackageBuyRequest $request): RedirectResponse
    {
        $store = $this->ownStore($request->store_id);
        $package = $this->subscriptionPackageService->findWithTranslations($request->package_id);
        $pendingBill = $this->billingHistoryService->pendingBillTotal($store->id);
        // No store id here: the route has none, so passing one only ever became a stray `?227`. The
        // payment layer appends its own `?flag=` to whatever it is given, so with that already in
        // the link the URL came back with two `?` and `flag` was unreadable -- a failed payment
        // reached this page looking like nothing had happened (QA Vendor-67). The page works out
        // the store from the session.
        $returnUrl = route('vendor.subscriptionackage.subscriberDetail');

        if ($request->payment_gateway !== 'wallet') {
            return redirect()->away($this->storeSubscriptionService->generatePaymentLink(
                store_id: $store->id,
                package_id: $package->id,
                payment_gateway: $request->payment_gateway,
                url: $returnUrl,
                pending_bill: $pendingBill,
                type: $request?->type,
                payment_platform: 'web',
            ));
        }

        $wallet = $this->storeWalletService->findOrNewForVendor($store->vendor_id);
        $balance = $this->businessSettingService->value('wallet_status', false) == 1 ? $wallet?->balance ?? 0 : 0;

        if ($balance < ($package?->price + $pendingBill)) {
            Toastr::error(translate('messages.Insufficient wallet balance'));

            return to_route('vendor.subscriptionackage.subscriberDetail', $store->id);
        }

        $reference = 'wallet_payment_by_vendor';
        $planData = $this->storeSubscriptionService->applyPlan(
            store_id: $store->id,
            package_id: $package->id,
            payment_method: $reference,
            discount: 0,
            pending_bill: $pendingBill,
            reference: $reference,
            type: $request?->type,
        );

        if ($planData != false) {
            $wallet->total_withdrawn = $wallet?->total_withdrawn + $package->price + $pendingBill;
            $wallet?->save();

            Toastr::success($request?->type == 'renew'
                ? translate('Subscription package renewed successfully.')
                : translate('Subscription package shifted successfully.'));
        } else {
            Toastr::error(translate('Something went wrong'));
        }

        return to_route('vendor.subscriptionackage.subscriberDetail', $store->id);
    }

    /** What the store would be credited for the time left on the plan it is leaving. */
    private function cashBacks(mixed $store, mixed $subscription, mixed $package): array
    {
        if ($store->store_business_model != 'subscription'
            || $subscription?->status != 1
            || $subscription?->is_canceled != 0
            || $subscription?->is_trial != 0
            || $subscription?->package_id == $package->id) {
            return [];
        }

        return $this->storeSubscriptionService->calculateRefundAmount(store: $store, return_data: true);
    }

    private function walletBalance(mixed $store): mixed
    {
        return $this->businessSettingService->value('wallet_status', false) == 1
            ? $this->storeWalletService->findForVendor($store->vendor_id)?->balance ?? 0
            : 0;
    }

    /** See SubscriptionController::ownStore() — `Store` has no vendor scope of its own. */
    private function ownStore(mixed $storeId): mixed
    {
        $store = StoreContext::store();

        abort_unless($store && (int) $storeId === (int) $store->id, 404);

        return $store;
    }
}
