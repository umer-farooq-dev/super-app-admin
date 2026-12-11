<?php

namespace Modules\Rental\Http\Controllers\Api\V1\Vendor\Store;

use App\Http\Controllers\Api\BaseApiController;
use App\Http\Requests\Vendor\Store\ScheduleAddRequest;
use App\Services\Vendor\VendorSettingsService;
use App\Traits\Api\ApiRequestContextTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use App\Services\Store\StoreScheduleService;

class ScheduleController extends BaseApiController
{
    use ApiRequestContextTrait;

    public function __construct(
        private readonly VendorSettingsService $vendorSettings
    ) {
    }

    /**
     * A provider's own hours are its own (settled 2026-10-19): the same rule as the main vendor
     * API and the panels, through VendorSettingsService. Response shape unchanged.
     */
    public function store(ScheduleAddRequest $request): JsonResponse
    {
        $store = $this->vendorStore($request);
        $payload = $request->payload();

        if (! $this->vendorSettings->storeMayEditHours($store)) {
            return $this->errorResponse(config('response.forbidden_403'), translate('messages.The vendor does not allow store-specific hours'), 'schedule');
        }

        if ($this->vendorSettings->addStoreSlot($store, (int) $payload['day'], $payload['opening_time'], $payload['closing_time'])) {
            return $this->errorResponse(
                config('response.bad_request_400'),
                translate('messages.Schedule overlapping warning'),
                'time'
            );
        }

        return $this->responseFormatter(
            ['message' => translate('Added successfully')] + config('response.default_store_201'),
            ['id' => app(StoreScheduleService::class)->scheduledSlotId($store->id, $payload['day'], $payload['opening_time'], $payload['closing_time'])]
        );
    }

    public function destroy(Request $request, mixed $id): JsonResponse
    {
        $store = $this->vendorStore($request);

        if (! $this->vendorSettings->storeMayEditHours($store)) {
            return $this->errorResponse(config('response.forbidden_403'), translate('messages.The vendor does not allow store-specific hours'), 'schedule');
        }

        if (! $this->vendorSettings->removeStoreSlot($store, (int) $id)) {
            return $this->errorResponse(config('response.default_404'), translate('No data found'), 'not-fond');
        }

        return $this->responseFormatter(
            ['message' => translate('Deleted successfully')] + config('response.default_delete_200')
        );
    }
}
