<?php

namespace App\Http\Controllers\Api\V1\Vendor\Profile;

use App\Http\Controllers\Api\BaseApiController;
use App\Http\Requests\Vendor\Profile\AnnouncementRequest;
use App\Http\Requests\Vendor\Profile\FcmTokenRequest;
use App\Http\Requests\Vendor\Profile\ProfileUpdateRequest;
use App\Http\Resources\Vendor\Profile\ProfileResource;
use App\Services\Store\StoreService;
use App\Services\Vendor\VendorEmployeeService;
use App\Services\Vendor\VendorService;
use App\Services\Vendor\VendorSettingsService;
use App\Traits\Api\ApiRequestContextTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ProfileController extends BaseApiController
{
    use ApiRequestContextTrait;

    public function __construct(
        private readonly VendorService $vendorService,
        private readonly VendorEmployeeService $vendorEmployeeService,
        private readonly StoreService $storeService,
        private readonly VendorSettingsService $vendorSettings
    ) {}

    public function show(Request $request): JsonResponse
    {
        $vendor = $request->input('vendor')->loadMissing('storage');
        $store = $this->vendorStore($request);
        $isServiceProvider = ($store->module_type ?? null) === 'service' && service_addon_active();
        $detailedStore = $this->storeService->findForVendorProfile($store->id);

        return $this->responseFormatter(config('response.default_200'), new ProfileResource($vendor, [
            'stats' => $this->vendorService->orderStats(match (true) {
                $isServiceProvider => 'service',
                ($store->module_type ?? null) === 'rental' && addon_published_status('Rental') => 'rental',
                default => 'order',
            }, $store->id),
            // Tells the app whether to offer the store's own opening hours (off: the vendor's common hours apply).
            'store' => $this->storeService->storePayload($store) + ['can_edit_opening_hours' => $this->vendorSettings->storeMayEditHours($store)],
            'translations' => $detailedStore?->translations,
            'has_subscription_transactions' => $this->vendorService->hasSubscriptionTransactions($store->id),
            'subscription' => $detailedStore?->store_sub_update_application,
            'subscription_other_data' => $this->vendorService->subscriptionSummary($detailedStore),
            'out_of_stock_count' => $this->vendorService->outOfStockCount($detailedStore),
        ] + $this->employeeContext($request)));
    }

    public function update(ProfileUpdateRequest $request): JsonResponse
    {
        $payload = $request->payload();
        if ($employee = $request->input('vendor_employee')) {
            $this->vendorEmployeeService->updateProfile($employee, $payload);

            if (($payload['password'] ?? null) !== null) {
                $this->vendorEmployeeService->setPassword($employee, $payload['password']);
            }
        } else {
            $this->vendorService->updateProfile($request->input('vendor'), $payload);
        }

        return $this->responseFormatter(['message' => translate('Updated successfully')] + config('response.default_update_200'));
    }

    public function updateActiveStatus(Request $request): JsonResponse
    {
        $active = $this->storeService->toggleActive($this->vendorStore($request));

        return $this->responseFormatter([
            'message' => $active ? translate('messages.Store opened') : translate('messages.Store temporarily closed'),
        ] + config('response.default_update_200'));
    }

    public function updateAnnouncement(AnnouncementRequest $request): JsonResponse
    {
        $this->storeService->updateAnnouncement($this->vendorStore($request), $request->validated());

        return $this->responseFormatter(['message' => translate('Updated successfully')] + config('response.default_update_200'));
    }

    public function updateFcmToken(FcmTokenRequest $request): JsonResponse
    {
        if (! $request->hasHeader('vendorType')) {
            return $this->errorResponse(config('response.forbidden_403'), translate('messages.vendor_type_required'), 'vendor_type');
        }

        $this->vendorService->updateFirebaseToken([
            'vendor_type' => $request->header('vendorType'),
            'vendor_id' => $this->vendorId($request),
            'vendor_employee_id' => $request->input('vendor_employee')?->id,
        ], $request->input('fcm_token'));

        return $this->responseFormatter(['message' => 'Updated successfully'] + config('response.default_update_200'));
    }

    public function earnings(Request $request): JsonResponse
    {
        return $this->responseFormatter(
            config('response.default_200'),
            $this->storeService->earningSummary($this->vendorId($request))
        );
    }

    public function destroy(Request $request): JsonResponse
    {
        if ($request->input('vendor_employee')) {
            return $this->ownerOnly();
        }

        return $this->serviceResponse(
            $this->vendorService->deleteAccount($request->input('vendor')),
            config('response.default_delete_200')
        );
    }

    /**
     * VendorTokenIsValid puts the owner into $request['vendor'] for employees too, so without
     * this an employee token edited or deleted the owner's account.
     */
    private function ownerOnly(): JsonResponse
    {
        return $this->errorResponse(
            config('response.forbidden_403'),
            translate('messages.Only the store owner can do this'),
            'owner_only'
        );
    }

    private function employeeContext(Request $request): array
    {
        $employee = $request->input('vendor_employee');

        if (! $employee) {
            return [];
        }

        $employee->loadMissing('role');

        return [
            'employee_role' => $employee->role?->only(['id', 'name']),
            'roles' => $employee->role ? json_decode($employee->role->modules) : [],
            'employee_info' => json_decode($employee),
        ];
    }
}
