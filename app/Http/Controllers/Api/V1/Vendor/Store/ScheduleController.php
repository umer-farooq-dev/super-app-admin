<?php

namespace App\Http\Controllers\Api\V1\Vendor\Store;

use App\Http\Controllers\Api\BaseApiController;
use App\Http\Requests\Vendor\Store\ScheduleAddRequest;
use App\Services\Vendor\VendorSettingsService;
use App\Traits\Api\ApiRequestContextTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use App\Services\Store\StoreScheduleService;

/**
 * A store on the vendor's common hours edits them for every store that follows them; one with
 * its own hours edits only its own (multi-store plan, decision #21).
 */
class ScheduleController extends BaseApiController
{
    use ApiRequestContextTrait;

    public function __construct(private readonly VendorSettingsService $vendorSettings) {}

    public function store(ScheduleAddRequest $request): JsonResponse
    {
        $store = $this->vendorStore($request);
        $payload = $request->payload();

        if (! $this->vendorSettings->storeMayEditHours($store)) {
            return $this->errorResponse(config('response.forbidden_403'), translate('messages.The vendor does not allow store-specific hours'), 'schedule');
        }

        if ($error = $this->vendorSettings->addStoreSlot($store, (int) $payload['day'], $payload['opening_time'], $payload['closing_time'])) {
            return $this->errorResponse(config('response.bad_request_400'), $error);
        }

        return $this->responseFormatter(config('response.default_store_201'), [
            'id' => app(StoreScheduleService::class)->scheduledSlotId($store->id, $payload['day'], $payload['opening_time'], $payload['closing_time']),
        ]);
    }

    public function destroy(Request $request, mixed $storeSchedule): JsonResponse
    {
        $store = $this->vendorStore($request);

        if (! $this->vendorSettings->storeMayEditHours($store)) {
            return $this->errorResponse(config('response.forbidden_403'), translate('messages.The vendor does not allow store-specific hours'), 'schedule');
        }

        if (! $this->vendorSettings->removeStoreSlot($store, (int) $storeSchedule)) {
            return $this->errorResponse(
                config('response.default_404'),
                translate('No data found'),
                'not-fond'
            );
        }

        return $this->responseFormatter(config('response.default_delete_200'));
    }
}
