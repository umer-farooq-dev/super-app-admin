<?php

namespace Modules\Rental\Http\Controllers\Api\V1\Vendor\Store;

use App\Http\Controllers\Api\BaseApiController;
use App\Services\Store\StoreService;
use App\Traits\Api\ApiRequestContextTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Rental\Http\Requests\Vendor\Store\BusinessSetupUpdateRequest;
use Modules\Rental\Http\Requests\Vendor\Store\RentalConfigUpdateRequest;
use Modules\Rental\Services\RentalProviderSettingsService;

class BusinessSetupController extends BaseApiController
{
    use ApiRequestContextTrait;

    public function __construct(
        private readonly StoreService $storeService,
        private readonly RentalProviderSettingsService $rentalProviderSettingsService
    ) {
    }

    public function update(BusinessSetupUpdateRequest $request): JsonResponse
    {
        $this->storeService->updateBusinessSetup($this->vendorStore($request), $request->payload());

        return $this->responseFormatter(config('response.default_update_200'));
    }

    /**
     * The store's driver-driven and self-driven switches, with what the platform allows beside
     * them so the app can grey out what it may not turn on. A separate endpoint from
     * update-business-setup, which needs the store's name and translations on every save.
     */
    public function rentalConfig(Request $request): JsonResponse
    {
        $store = $this->vendorStore($request);

        return $this->responseFormatter(
            config('response.default_200'),
            $this->rentalProviderSettingsService->forStore($store) + ['trip_limits' => $this->rentalProviderSettingsService->tripLimits($store)]
        );
    }

    public function updateRentalConfig(RentalConfigUpdateRequest $request): JsonResponse
    {
        $store = $this->vendorStore($request);
        $this->rentalProviderSettingsService->save($store, $request->settings());
        // Optional, so app builds that only send the flow switches leave the limits alone.
        if ($request->has('trip_limits')) {
            $this->rentalProviderSettingsService->saveTripLimits($store, (array) $request->input('trip_limits'));
        }

        return $this->responseFormatter(
            config('response.default_update_200'),
            $this->rentalProviderSettingsService->forStore($store) + ['trip_limits' => $this->rentalProviderSettingsService->tripLimits($store)]
        );
    }
}
