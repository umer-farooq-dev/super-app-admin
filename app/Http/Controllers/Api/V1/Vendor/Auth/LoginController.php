<?php

namespace App\Http\Controllers\Api\V1\Vendor\Auth;

use App\Events\Store\StoreRegistered;
use App\Support\JsonArray;
use App\Http\Controllers\Api\BaseApiController;
use App\Http\Requests\Vendor\Auth\LoginRequest;
use App\Http\Requests\Vendor\Auth\VendorRegistrationOtpRequest;
use App\Http\Requests\Vendor\Auth\VendorRegistrationRequest;
use App\Services\Vendor\VendorManagementService;
use App\Services\Vendor\VendorRegistrationOtpService;
use App\Services\Store\StoreService;
use App\Services\Vendor\VendorService;
use App\Services\Vendor\VendorApprovalService;
use Illuminate\Http\JsonResponse;
use App\Services\System\ModuleService;
use App\Services\Zone\ModuleZoneService;
use App\Services\Zone\ZoneService;

class LoginController extends BaseApiController
{
    public function __construct(
        protected VendorService $vendorService,
        protected StoreService $storeService,
        protected ModuleService $moduleService,
        protected ZoneService $zoneService
    ) {}

    public function login(LoginRequest $request): JsonResponse
    {
        $type = $request->input('vendor_type');

        $account = $this->vendorService->login(
            $request->only(['email', 'password']),
            (string) $type
        );

        if (! $account) {
            return $this->credentialsError();
        }

        // The owner lands on their first approved store. An employee belongs to the vendor, not a
        // store (decision #25), so a new one has no store_id: it lands on the vendor's first store,
        // the same fallback StoreContext uses. An older employee keeps the store they were given.
        $store = $type == 'owner'
            ? app(VendorApprovalService::class)->loginStore($account)
            : ($account->store ?? app(VendorApprovalService::class)->loginStore($account->vendor));

        // An approved owner with no approved store signs in to the Business level, to add a store
        // or watch one under review (multi-store plan, Phase 7). Only the account itself can refuse.
        if ($type == 'owner' && ! $store?->isApproved()) {
            if ($refusal = app(VendorApprovalService::class)->loginRefusal($account, $store, storeRequired: false)) {
                return $this->errorResponse(config('response.forbidden_403'), $refusal, 'auth-002');
            }

            $token = $this->vendorService->generateAuthToken($account);
            $this->vendorService->saveAuthToken($account, $token);

            return $this->responseFormatter(config('response.default_200'), [
                'token' => $token,
                'level' => 'business',
                'store_id' => null,
                'zone_wise_topic' => null,
                'module_type' => null,
            ]);
        }

        if (! $store) {
            return $this->errorResponse(config('response.forbidden_403'), translate('messages.No store is associated with this account'), 'auth-002');
        }

        $token = $this->vendorService->generateAuthToken($account);
        $subscription = $this->storeSubscriptionCheck($store, $account, $token);

        if (data_get($subscription, 'type') != null) {
            $config = $this->statusConfig(data_get($subscription, 'code'));

            if (data_get($subscription, 'type') == 'errors') {
                return $this->responseFormatter($config, errors: data_get($subscription, 'data.errors'));
            }

            $this->vendorService->saveAuthToken($account, $token);

            return $this->responseFormatter($config, data_get($subscription, 'data'));
        }

        $moduleType = $type == 'owner' ? $store->module?->module_type : $store->module_type;

        if ($moduleType == 'rental' && ! addon_published_status('Rental')) {
            return $this->errorResponse(config('response.unauthorized_401'), translate('Rental module is not available'), 'auth-001');
        }

        $this->vendorService->saveAuthToken($account, $token);

        $payload = ['token' => $token, 'level' => 'store', 'store_id' => $store->id, 'zone_wise_topic' => $store->zone?->store_wise_topic];

        if ($type == 'employee') {
            $payload['role'] = JsonArray::decode($account->role?->modules);
        }

        $payload['module_type'] = $moduleType;

        return $this->responseFormatter(config('response.default_200'), $payload);
    }

    /**
     * Step one of the sign-up: check the whole form, then text a code to the phone on it.
     *
     * Nothing is created here. The form is checked now so a taken email or an oversized photo is
     * reported before an SMS is paid for, and checked again on register() because this call
     * proves nothing about the next one.
     */
    public function sendRegistrationOtp(VendorRegistrationOtpRequest $request): JsonResponse
    {
        if (! $this->zoneService->containsCoordinates($request->input('zone_id'), $request->input('latitude'), $request->input('longitude'))) {
            return $this->errorResponse(config('response.forbidden_403'), translate('messages.Please select a location within the selected zone.'), 'latitude');
        }

        $result = app(VendorRegistrationOtpService::class)->send($request->input('phone'));

        if (! $result['sent']) {
            return $this->errorResponse(config('response.method_not_allowed_405'), $result['message'], 'otp');
        }

        return $this->responseFormatter(['message' => $result['message']] + config('response.default_200'));
    }

    /**
     * Step two: the code comes back with the form and the vendor ACCOUNT is created (multi-store
     * plan, decision #1). The app adds stores once the admin approves the account; each store is
     * reviewed on its own.
     */
    public function register(VendorRegistrationRequest $request): JsonResponse
    {
        if (! $this->zoneService->containsCoordinates($request->input('zone_id'), $request->input('latitude'), $request->input('longitude'))) {
            return $this->errorResponse(config('response.forbidden_403'), translate('messages.Please select a location within the selected zone.'), 'latitude');
        }

        // The phone is proved here, not at the step that sent the code: a code the app collected
        // means nothing until the server has matched it against what it issued. A correct one is
        // spent in the process, so it cannot register a second account.
        $otp = app(VendorRegistrationOtpService::class)->verify($request->input('phone'), $request->input('otp'));

        if (! $otp['verified']) {
            return $this->errorResponse(config('response.forbidden_403'), $otp['message'], 'otp');
        }

        [$firstName, $lastName] = app(VendorManagementService::class)->splitName($request->input('name'));
        $vendor = $this->vendorService->registerVendor([
            'f_name' => $firstName,
            'l_name' => $lastName,
            'image' => $request->file('image'),
        ] + $request->validated());

        StoreRegistered::dispatch($vendor, null);

        return $this->responseFormatter(config('response.default_200'), [
            'vendor_id' => $vendor->id,
            'message' => translate('messages.Your registration is under review'),
        ]);
    }

    private function credentialsError(): JsonResponse
    {
        return $this->errorResponse(
            config('response.unauthorized_401'),
            translate('Credentials do not match, please try again'),
            'auth-001'
        );
    }

    private function storeSubscriptionCheck($store, $vendor, $token): ?array
    {
        if ($store?->store_business_model == 'none') {
            return $this->subscribedPayload($store, $token, withPackage: true);
        }

        // Approval of the vendor and of this store, in the order the panel checks them. For an
        // employee $vendor is the employee; the owner behind them decides.
        $owner = $vendor instanceof \App\Models\VendorEmployee ? $vendor->vendor : $vendor;
        $refusal = $owner ? app(VendorApprovalService::class)->loginRefusal($owner, $store) : null;

        if ($refusal !== null) {
            return $this->subscriptionError($refusal);
        }

        if ($store->status == 0 && in_array($store?->store_business_model, ['subscription', 'commission'])) {
            return $this->subscriptionError(translate('messages.Your account is suspended'));
        }

        if ($store?->store_business_model == 'subscription' && $store?->store_sub?->mobile_app === 0) {
            return [
                'type' => 'errors',
                'code' => 401,
                'data' => ['errors' => [['code' => 'no_mobile_app', 'message' => translate('Your subscription plan is not active for mobile app')]]],
            ];
        }

        if ($store?->store_business_model == 'unsubscribed' && ! isset($store?->store_sub_update_application)) {
            return $this->subscribedPayload($store, $token, withPackage: false);
        }

        return null;
    }

    private function subscribedPayload($store, $token, bool $withPackage): array
    {
        $subscribed = ['store_id' => $store?->id, 'token' => $token];

        if ($withPackage) {
            $subscribed['package_id'] = $store?->package_id;
        }

        $subscribed['zone_wise_topic'] = $store?->zone?->store_wise_topic;
        $subscribed['type'] = 'new_join';
        $subscribed['module_type'] = $store?->module?->module_type;

        return ['type' => 'subscribed', 'code' => 200, 'data' => ['subscribed' => $subscribed]];
    }

    private function subscriptionError(string $message): array
    {
        return [
            'type' => 'errors',
            'code' => 403,
            'data' => ['errors' => [['code' => 'auth-002', 'message' => $message]]],
        ];
    }
}
