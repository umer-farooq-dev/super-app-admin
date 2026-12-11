<?php

namespace App\Http\Controllers\Api\V1\Vendor\Subscription;

use App\Events\Store\StoreSubscriptionCanceled;
use App\Http\Controllers\Api\BaseApiController;
use App\Http\Requests\Vendor\Subscription\BusinessPlanRequest;
use App\Http\Requests\Vendor\Subscription\CancelSubscriptionRequest;
use App\Http\Requests\Vendor\Subscription\ProductLimitRequest;
use App\Models\Store;
use App\Services\Payment\StoreSubscriptionService;
use App\Traits\Api\ApiRequestContextTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use App\Services\Store\StoreService;
use App\Services\Vendor\VendorEmployeeService;
use App\Services\Vendor\VendorService;

class SubscriptionController extends BaseApiController
{
    use ApiRequestContextTrait;

    public function __construct(private readonly StoreSubscriptionService $storeSubscriptionService) {}

    public function businessPlan(BusinessPlanRequest $request): JsonResponse
    {
        $store = app(StoreService::class)->findStoreById($request->input('store_id'));

        if (! $store || ! $this->mayChoosePlan($request, $store)) {
            return $this->responseFormatter(config('response.default_404'));
        }

        $result = $this->storeSubscriptionService->choosePlan($store, [
            'business_plan' => $request->input('business_plan'),
            'package_id' => $request->input('package_id'),
            'payment_gateway' => $request->input('payment_gateway'),
            'payment_platform' => $request->input('payment_platform') ?? 'web',
            'callback' => $request->has('callback') ? $request->input('callback') : session('callback'),
            'type' => $request->input('type'),
        ]);

        if ($result['unresolved'] ?? false) {
            return $this->responseFormatter(config('response.default_404'));
        }

        if ($result['free_trial_already_used'] ?? false) {
            return $this->errorResponse(
                config('response.forbidden_403'),
                translate('messages.This store has already used its free trial'),
                'payment_gateway'
            );
        }

        if ($result['insufficient_balance'] ?? false) {
            return $this->errorResponse(
                config('response.forbidden_403'),
                translate('messages.Insufficient wallet balance'),
                'wallet'
            );
        }

        return $this->responseFormatter(config('response.default_200'), $result);
    }

    public function cancel(CancelSubscriptionRequest $request): JsonResponse
    {
        $store = $this->ownedStore($request);

        if (! $store) {
            return $this->responseFormatter(config('response.default_404'));
        }

        $this->storeSubscriptionService->cancel([
            'subscription_id' => $request->input('subscription_id'),
            'store_id' => $store->id,
        ]);

        StoreSubscriptionCanceled::dispatch($store);

        return $this->responseFormatter(config('response.default_update_200'));
    }

    public function checkProductLimits(ProductLimitRequest $request): JsonResponse
    {
        $store = $this->ownedStore($request);

        if (! $store) {
            return $this->responseFormatter(config('response.default_404'));
        }

        return $this->responseFormatter(
            config('response.default_200'),
            $this->storeSubscriptionService->productLimitSummary([
                'store_id' => $store->id,
                'package_id' => $request->input('package_id'),
            ])
        );
    }

    /**
     * business_plan runs without the vendor.api middleware because the app calls it straight
     * after sign-up, before the vendor has a token. Without a check, anyone could switch any
     * live store to commission or spend its owner's wallet on a package. So: a token that
     * resolves to a vendor must own the store; with no usable token, only a store still in
     * the post-registration "no plan chosen" state may be touched.
     */
    private function mayChoosePlan(Request $request, Store $store): bool
    {
        $token = (string) $request->bearerToken();
        $vendorId = null;

        if ($token !== '') {
            $vendorId = $request->header('vendorType') === 'employee'
                ? app(VendorEmployeeService::class)->vendorIdByAuthToken($token)
                : app(VendorService::class)->idByAuthToken($token);
        }

        if ($vendorId !== null) {
            return (int) $vendorId === (int) $store->vendor_id;
        }

        if ($store->store_business_model === 'none') {
            return true;
        }

        // An unapproved store already on commission may send commission again -- the app repeats
        // the step when the vendor goes back -- and choosePlan() makes that a no-op.
        return $store->store_business_model === 'commission'
            && (int) $store->status === 0
            && $request->input('business_plan') === 'commission';
    }

    private function ownedStore(Request $request): mixed
    {
        $store = $this->vendorStore($request);

        return $store && (string) $store->id === (string) $request->input('store_id') ? $store : null;
    }
}
