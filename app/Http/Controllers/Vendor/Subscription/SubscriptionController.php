<?php

namespace App\Http\Controllers\Vendor\Subscription;

use App\Services\System\BusinessSettingService;
use App\Support\Vendor\StoreContext;
use App\Events\Store\StoreSubscriptionCanceled;
use App\Http\Controllers\BaseController;
use App\Services\Payment\StoreSubscriptionService;
use App\Services\Payment\SubscriptionPackageService;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Session;
use Illuminate\View\View;

/**
 * The store's own subscription: which plan it is on, cancelling it, going back to commission.
 *
 * Split out of the old `Vendor/SubscriptionController` (289 lines, ten actions). The API already
 * separates this domain into `Api/V1/Vendor/Subscription/{SubscriptionController, PackageController,
 * TransactionController}`, and D12 says follow the API tree; see the refactor doc §6a.
 */
class SubscriptionController extends BaseController
{
    public function __construct(
        protected StoreSubscriptionService $storeSubscriptionService,
        protected SubscriptionPackageService $subscriptionPackageService,
        protected BusinessSettingService $businessSettingService,
    ) {
    }

    public function index(?Request $request): View|Collection|LengthAwarePaginator|RedirectResponse|null
    {
        // Re-querying the store built a second Store instance for the row the auth user already
        // carries, paying its translate/storage scopes again. Load onto that instance instead.
        $store = StoreContext::store();

        // _plan-overview.blade.php reads $store?->vendor?->status. When the vendor guard is the one
        // logged in, that relation is the user the session guard already hydrated
        // (EloquentUserProvider), so loading it again duplicated the Vendor HasStorage scope.
        // Attached before loadMissing, which then skips it. A vendor_employee has no auth('vendor')
        // user, so it falls through and loads normally.
        $authVendor = auth('vendor')->user();

        if ($store && $authVendor && (int) $store->vendor_id === (int) $authVendor->id) {
            $store->setRelation('vendor', $authVendor);
        }

        $store?->loadMissing([
            'store_sub_update_application.package', 'vendor',
            'store_sub_update_application.last_transcations', 'module:id,module_type',
        ]);
        $store?->loadCount(['items', 'store_all_sub_trans']);

        if ($store->module_type == 'rental') {
            $store->loadCount('vehicles as items_count');
        } elseif ($store->module_type == 'service') {
            $store->loadCount('services as items_count');
        }

        $packages = $this->subscriptionPackageService->getActiveForStore($store);

        return view('vendor-views.subscription.subscriber.vendor-subscription', [
            'store' => $store,
            'packages' => $packages,
            'business_name' => $this->businessSettingService->value('business_name', false),
            'admin_commission' => $this->businessSettingService->value('admin_commission', false),
            'index' => $this->selectedPlanIndex($store, $packages),
            // Set when a gateway sent the vendor back here without a plan (QA Vendor-67); null otherwise.
            'paymentNotice' => $this->storeSubscriptionService->paymentReturnNotice($request?->query('flag'), $request?->query('token')),
        ]);
    }

    public function cancelSubscription(Request $request, mixed $id): JsonResponse
    {
        $this->storeSubscriptionService->cancel([
            'subscription_id' => $request->subscription_id,
            'store_id' => StoreContext::id(),
        ]);

        try {
            StoreSubscriptionCanceled::dispatch(StoreContext::store());
        } catch (\Exception $ex) {
            info($ex->getMessage());
        }

        return response()->json(200);
    }

    /**
     * `$id` used to be looked up with `Store::where('id', $id)` and nothing else, so a vendor could
     * switch **another vendor's** store to commission — confirmed by probe before this change. The
     * id in the URL now has to be the signed-in store or the request 404s.
     */
    public function switchToCommission(mixed $id): JsonResponse
    {
        $store = $this->ownStore($id);

        // `load`, not `loadMissing`: `StoreContext::store()` already eager-loads `store_sub`
        // and caches it on the auth guard's user model, so `loadMissing` is always a no-op and
        // would hand this a subscription row as it looked before `cancelSubscription` ran. The old
        // code re-queried the store, so it always saw current data; this keeps that. Caught by the
        // slice probe, which cancels and then switches in the same process.
        $store->load('store_sub');

        $this->storeSubscriptionService->switchStoreToCommission($store);

        return response()->json(200);
    }

    public function addToSession(Request $request): JsonResponse
    {
        // Only the dismissable banners' flags: the key came straight from the request, so any
        // session key could be set to true.
        abort_unless(in_array($request->value, [
            'subscription_renew_close_btn', 'subscription_free_trial_close_btn', 'subscription_cancel_close_btn',
            'subscription_plan_update_close_btn', 'stock_out_reminder_close_btn',
        ], true), 404);
        Session::put($request->value, true);

        return response()->json(['success' => true]);
    }

    /**
     * The store the signed-in vendor owns, or a 404.
     *
     * `Store` carries only a ZoneScope, no store or vendor scope, so an id taken from a URL is not
     * safe on its own — two stores in the same zone belong to different vendors.
     */
    private function ownStore(mixed $storeId): mixed
    {
        $store = StoreContext::store();

        abort_unless($store && (int) $storeId === (int) $store->id, 404);

        return $store;
    }

    /**
     * Which plan card the page opens on: the commission card, or the one the store is applying for.
     *
     * The try/catch is the original's — `array_search` returns false when the package is missing,
     * and `1 + false` is 1, so the fallback exists for the throwing cases rather than that one.
     */
    private function selectedPlanIndex(mixed $store, mixed $packages): int
    {
        try {
            return $store->store_business_model == 'commission'
                ? 0
                : 1 + array_search(
                    $store?->store_sub_update_application?->package_id ?? 1,
                    array_column($packages->toArray(), 'id')
                );
        } catch (\Throwable $th) {
            return 2;
        }
    }
}
